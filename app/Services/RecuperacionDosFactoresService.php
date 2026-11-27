<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoUsuario;
use App\Exceptions\RecuperacionDosFactoresNoDisponibleException;
use App\Models\Membresia;
use App\Models\Organizacion;
use App\Models\SolicitudRecuperacionDosFactores as Solicitud;
use App\Models\Usuario;
use App\Notifications\RecuperacionDosFactoresNotification as Aviso;
use App\Support\Bitacora;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Recuperación ASISTIDA de la 2FA (multiempresa F2, P-7 / ADR-21, diseño §30.2):
 *
 *  1. la persona la solicita sin sesión, con su correo y su contraseña
 *     (respuesta idéntica exista o no la cuenta);
 *  2. confirma con un enlace de un solo uso enviado al correo de la cuenta;
 *  3. un administrador de alguna de sus organizaciones ATESTIGUA su identidad
 *     (no ejecuta nada);
 *  4. espera obligatoria de 24 h desde la confirmación, con aviso y enlace para cancelar;
 *  5. un OPERADOR de plataforma ejecuta: solo desactiva la 2FA.
 *
 * Nadie puede atestiguar ni ejecutar su propia solicitud (servicio + CHECK en la BD).
 * Prohibido: preguntas de seguridad, enviar secretos o códigos, restablecer al momento.
 */
class RecuperacionDosFactoresService
{
    public const HORAS_ESPERA = 24;
    public const DIAS_VIGENCIA = 7;

    /** Mismo hash bcrypt de relleno que AuthService (verificación en tiempo constante). */
    private const HASH_RELLENO = '$2y$12$18ebhsl.W/hdUH.GB./8XOv/N8YFozpTiiPIMl58ZSnW.ljf8MMfu';

    public function solicitar(string $email, string $password): void
    {
        $usuario = Usuario::query()->where('email', $email)->first();
        // Tiempo constante (como el login): no revela qué correos existen.
        $valida = Hash::check($password, $usuario?->getAuthPassword() ?? self::HASH_RELLENO);
        if ($usuario === null || !$valida || $usuario->estado !== EstadoUsuario::Activo || !$usuario->tieneDosFactores()) {
            return;
        }
        $abierta = Solicitud::query()->where('usuario_id', $usuario->id)
            ->whereIn('estado', [Solicitud::PENDIENTE_CONFIRMACION, Solicitud::CONFIRMADA])
            ->where('expira_en', '>', now())->exists();
        if ($abierta) {
            return; // una sola solicitud vigente a la vez
        }

        [$confirmacion, $cancelacion] = [bin2hex(random_bytes(32)), bin2hex(random_bytes(32))];
        $solicitud = Solicitud::query()->create([
            'usuario_id' => $usuario->id,
            'estado' => Solicitud::PENDIENTE_CONFIRMACION,
            'token_confirmacion_hash' => hash('sha256', $confirmacion),
            'token_cancelacion_hash' => hash('sha256', $cancelacion),
            'expira_en' => now()->addDays(self::DIAS_VIGENCIA),
        ]);
        $this->registrar($solicitud, null, 'recuperacion_2fa_solicitada');
        $usuario->notify(new Aviso(Aviso::CONFIRMAR, $confirmacion, $cancelacion));
    }

    /**
     * Paso 2: confirmación desde el correo. Inicia la espera de 24 h. Devuelve un
     * token de cancelación NUEVO (el anterior deja de servir) para el aviso.
     */
    public function confirmar(string $token): Solicitud
    {
        return DB::transaction(function () use ($token) {
            $solicitud = Solicitud::query()->where('token_confirmacion_hash', hash('sha256', $token))->lockForUpdate()->first();
            if ($solicitud === null || $solicitud->estado !== Solicitud::PENDIENTE_CONFIRMACION || !$solicitud->vigente()) {
                throw new RecuperacionDosFactoresNoDisponibleException();
            }
            $cancelacion = bin2hex(random_bytes(32));
            $solicitud->forceFill([
                'estado' => Solicitud::CONFIRMADA,
                'confirmada_en' => now(),
                'ejecutable_desde' => now()->addHours(self::HORAS_ESPERA),
                'token_cancelacion_hash' => hash('sha256', $cancelacion),
            ])->save();
            $this->registrar($solicitud, null, 'recuperacion_2fa_confirmada');
            $solicitud->usuario->notify(new Aviso(Aviso::AVISO, null, $cancelacion));
            $this->registrar($solicitud, null, 'recuperacion_2fa_aviso_enviado');

            return $solicitud;
        });
    }

    public function cancelar(string $token): void
    {
        DB::transaction(function () use ($token) {
            $solicitud = Solicitud::query()->where('token_cancelacion_hash', hash('sha256', $token))->lockForUpdate()->first();
            if ($solicitud === null || !$solicitud->vigente()) {
                throw new RecuperacionDosFactoresNoDisponibleException();
            }
            $solicitud->forceFill(['estado' => Solicitud::CANCELADA, 'cancelada_en' => now()])->save();
            $this->registrar($solicitud, null, 'recuperacion_2fa_cancelada');
        });
    }

    /** Solicitudes confirmadas, sin atestar y vigentes de miembros ACTIVOS de la organización. */
    public function pendientesDeAtestacion(Organizacion $organizacion): Collection
    {
        return Solicitud::query()
            ->where('estado', Solicitud::CONFIRMADA)->whereNull('atestada_por')->where('expira_en', '>', now())
            ->whereHas('usuario.membresias', fn ($q) => $q->where('organizacion_id', $organizacion->id)->where('estado', EstadoMembresia::Activa->value))
            ->with('usuario:id,uuid,nombre,email')->orderBy('confirmada_en')->get();
    }

    /** Paso 3: el administrador de una organización de la persona confirma su identidad (no ejecuta). */
    public function atestiguar(Solicitud $solicitud, Usuario $administrador, Organizacion $organizacion): Solicitud
    {
        return DB::transaction(function () use ($solicitud, $administrador, $organizacion) {
            $solicitud = Solicitud::query()->lockForUpdate()->findOrFail($solicitud->id);
            if ($solicitud->estado !== Solicitud::CONFIRMADA || !$solicitud->vigente() || $solicitud->atestada()) {
                throw new RecuperacionDosFactoresNoDisponibleException('La solicitud no está pendiente de validación.');
            }
            if ((int) $solicitud->usuario_id === (int) $administrador->id) {
                throw new RecuperacionDosFactoresNoDisponibleException('No puedes validar tu propia solicitud de recuperación.');
            }
            $esMiembro = Membresia::query()->where('organizacion_id', $organizacion->id)->where('usuario_id', $solicitud->usuario_id)
                ->where('estado', EstadoMembresia::Activa->value)->exists();
            if (!$esMiembro) {
                throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(Solicitud::class);
            }
            $solicitud->forceFill(['atestada_por' => $administrador->id, 'atestada_en' => now(), 'organizacion_atestacion_id' => $organizacion->id])->save();
            $this->registrar($solicitud, $administrador, 'recuperacion_2fa_atestada', ['organizacion_id' => $organizacion->id]);

            return $solicitud;
        });
    }

    /** Pendientes de ejecución para el operador (metadatos, sin datos operativos). */
    public function pendientesDeEjecucion(): Collection
    {
        return Solicitud::query()->where('estado', Solicitud::CONFIRMADA)->where('expira_en', '>', now())
            ->with('usuario:id,uuid,nombre,email')->orderBy('ejecutable_desde')->get();
    }

    /** Paso 5: el operador ejecuta (solo tras confirmación, atestación y 24 h). */
    public function ejecutar(Solicitud $solicitud, Usuario $operador): Solicitud
    {
        return DB::transaction(function () use ($solicitud, $operador) {
            $solicitud = Solicitud::query()->lockForUpdate()->findOrFail($solicitud->id);
            if ($solicitud->estado !== Solicitud::CONFIRMADA || !$solicitud->vigente()) {
                throw new RecuperacionDosFactoresNoDisponibleException('La solicitud no está lista para ejecutarse.');
            }
            if (!$solicitud->atestada()) {
                throw new RecuperacionDosFactoresNoDisponibleException('Falta la validación de un administrador de una organización de la persona.');
            }
            if ($solicitud->ejecutable_desde === null || $solicitud->ejecutable_desde->isFuture()) {
                throw new RecuperacionDosFactoresNoDisponibleException('Aún no terminan las 24 horas de espera obligatoria.');
            }
            if ((int) $solicitud->usuario_id === (int) $operador->id) {
                throw new RecuperacionDosFactoresNoDisponibleException('No puedes ejecutar tu propia solicitud de recuperación.');
            }

            $usuario = $solicitud->usuario;
            $usuario->forceFill([
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
                'two_factor_confirmado_at' => null, 'two_factor_ultimo_paso' => null,
            ])->save();
            $solicitud->forceFill(['estado' => Solicitud::EJECUTADA, 'ejecutada_por' => $operador->id, 'ejecutada_en' => now()])->save();
            $this->registrar($solicitud, $operador, 'recuperacion_2fa_ejecutada');
            $usuario->notify(new Aviso(Aviso::EJECUTADA));

            return $solicitud;
        });
    }

    /** @param array<string, mixed> $extra */
    private function registrar(Solicitud $solicitud, ?Usuario $actor, string $evento, array $extra = []): void
    {
        Bitacora::registrar('usuarios', (int) $solicitud->usuario_id, $actor?->id, 'update', [
            'evento' => $evento, 'solicitud' => $solicitud->uuid, 'ambito' => 'plataforma',
        ] + $extra);
    }
}
