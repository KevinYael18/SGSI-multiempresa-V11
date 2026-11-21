<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\CodigoDosFactoresInvalidoException;
use App\Exceptions\DosFactoresYaActivoException;
use App\Models\Usuario;
use App\Support\Bitacora;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Verificación en dos pasos con TOTP (RFC 6238, compatible con Google
 * Authenticator, Microsoft Authenticator, Authy…). Control A.8.5.
 *
 * - El secreto se guarda cifrado (cast `encrypted` del modelo).
 * - Cada código TOTP solo se acepta una vez: se guarda el último paso de 30 s
 *   usado y se rechaza cualquier código de ese paso o anteriores.
 * - Los códigos de recuperación se guardan como hash SHA-256 y se muestran
 *   en claro una única vez (al generarlos).
 */
class DosFactoresService
{
    public const CANTIDAD_CODIGOS_RECUPERACION = 8;
    private const BYTES_POR_CODIGO = 5; // 10 caracteres hexadecimales ≈ 40 bits
    private const LONGITUD_SECRETO = 32;
    private const TAMANO_QR_PX = 220;

    public function __construct(private readonly Google2FA $totp)
    {
    }

    /**
     * Genera un secreto nuevo (pendiente de confirmar) y los datos para
     * registrarlo en la app autenticadora.
     *
     * @return array{secreto: string, otpauth_url: string, qr: string}
     */
    public function iniciarActivacion(Usuario $usuario): array
    {
        if ($usuario->tieneDosFactores()) {
            throw new DosFactoresYaActivoException();
        }

        $secreto = $this->totp->generateSecretKey(self::LONGITUD_SECRETO);
        $usuario->forceFill([
            'two_factor_secret' => $secreto,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmado_at' => null,
            'two_factor_ultimo_paso' => null,
        ])->save();

        $url = $this->totp->getQRCodeUrl((string) config('app.name', 'SGSI UPTex'), $usuario->email, $secreto);
        $svg = (string) QrCode::format('svg')->size(self::TAMANO_QR_PX)->margin(1)->generate($url);

        return [
            'secreto' => $secreto,
            'otpauth_url' => $url,
            'qr' => 'data:image/svg+xml;base64,' . base64_encode($svg),
        ];
    }

    /**
     * Activa el 2FA si el código corresponde al secreto pendiente.
     *
     * @return list<string> códigos de recuperación en claro (solo se muestran ahora)
     */
    public function confirmarActivacion(Usuario $usuario, string $codigo): array
    {
        if ($usuario->tieneDosFactores()) {
            throw new DosFactoresYaActivoException();
        }
        if ($usuario->two_factor_secret === null || !$this->consumirCodigoTotp($usuario, $codigo)) {
            throw new CodigoDosFactoresInvalidoException();
        }

        $codigos = $this->generarCodigosRecuperacion();
        $usuario->forceFill([
            'two_factor_confirmado_at' => now(),
            'two_factor_recovery_codes' => array_map(self::hashCodigo(...), $codigos),
        ])->save();

        Bitacora::registrar('usuarios', $usuario->id, $usuario->id, 'update', ['evento' => '2fa_activado']);

        return $codigos;
    }

    /** Segundo paso del login: código TOTP de la app o, en su defecto, un código de recuperación. */
    public function verificarInicioSesion(Usuario $usuario, ?string $codigo, ?string $codigoRecuperacion): bool
    {
        if (!$usuario->tieneDosFactores()) {
            return false;
        }

        if ($codigoRecuperacion !== null && $codigoRecuperacion !== '') {
            return $this->consumirCodigoRecuperacion($usuario, $codigoRecuperacion);
        }

        return $codigo !== null && $this->consumirCodigoTotp($usuario, $codigo);
    }

    /** @return list<string> códigos nuevos en claro; los anteriores dejan de servir. */
    public function regenerarCodigosRecuperacion(Usuario $usuario): array
    {
        $codigos = $this->generarCodigosRecuperacion();
        $usuario->forceFill(['two_factor_recovery_codes' => array_map(self::hashCodigo(...), $codigos)])->save();

        Bitacora::registrar('usuarios', $usuario->id, $usuario->id, 'update', ['evento' => '2fa_codigos_regenerados']);

        return $codigos;
    }

    /**
     * Quita el 2FA. `$actor` distinto del titular = restablecimiento por un
     * administrador (p. ej. el usuario perdió su celular y sus códigos).
     */
    public function desactivar(Usuario $usuario, Usuario $actor): void
    {
        $usuario->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmado_at' => null,
            'two_factor_ultimo_paso' => null,
        ])->save();

        $evento = $actor->id === $usuario->id ? '2fa_desactivado' : '2fa_restablecido_por_administrador';
        Bitacora::registrar('usuarios', $usuario->id, $actor->id, 'update', ['evento' => $evento]);
    }

    /**
     * Acepta el código solo si pertenece a un paso de tiempo POSTERIOR al último
     * usado. La actualización condicional en SQL hace que, ante dos peticiones
     * simultáneas con el mismo código, solo una gane.
     */
    private function consumirCodigoTotp(Usuario $usuario, string $codigo): bool
    {
        $codigo = preg_replace('/\s+/', '', $codigo) ?? '';
        if (!preg_match('/^\d{6}$/', $codigo)) {
            return false;
        }

        // Con un paso previo (aunque sea 0) la librería devuelve el paso aceptado (int).
        $ultimoPaso = (int) ($usuario->two_factor_ultimo_paso ?? 0);
        $paso = $this->totp->verifyKeyNewer((string) $usuario->two_factor_secret, $codigo, $ultimoPaso);
        if (!is_int($paso)) {
            return false;
        }

        $actualizadas = DB::table($usuario->getTable())
            ->where('id', $usuario->id)
            ->where(fn ($q) => $q->whereNull('two_factor_ultimo_paso')->orWhere('two_factor_ultimo_paso', '<', $paso))
            ->update(['two_factor_ultimo_paso' => $paso]);

        $usuario->setRawAttributes(array_merge($usuario->getAttributes(), ['two_factor_ultimo_paso' => $paso]), true);

        return $actualizadas === 1;
    }

    private function consumirCodigoRecuperacion(Usuario $usuario, string $codigo): bool
    {
        $hash = self::hashCodigo($codigo);

        return DB::transaction(function () use ($usuario, $hash) {
            $bloqueado = Usuario::query()->whereKey($usuario->id)->lockForUpdate()->firstOrFail();
            $hashes = $bloqueado->two_factor_recovery_codes ?? [];
            $restantes = array_values(array_filter($hashes, fn (string $h) => !hash_equals($h, $hash)));

            if (count($restantes) === count($hashes)) {
                return false;
            }

            $bloqueado->forceFill(['two_factor_recovery_codes' => $restantes])->save();
            Bitacora::registrar('usuarios', $usuario->id, $usuario->id, 'update', [
                'evento' => '2fa_codigo_recuperacion_usado',
                'codigos_restantes' => count($restantes),
            ]);

            return true;
        });
    }

    /** @return list<string> */
    private function generarCodigosRecuperacion(): array
    {
        return array_map(function () {
            $hex = strtoupper(bin2hex(random_bytes(self::BYTES_POR_CODIGO)));

            return substr($hex, 0, 5) . '-' . substr($hex, 5);
        }, range(1, self::CANTIDAD_CODIGOS_RECUPERACION));
    }

    /** Normaliza (sin guiones/espacios, mayúsculas) antes de hashear: «abcde-12345» = «ABCDE12345». */
    private static function hashCodigo(string $codigo): string
    {
        return hash('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo) ?? ''));
    }
}
