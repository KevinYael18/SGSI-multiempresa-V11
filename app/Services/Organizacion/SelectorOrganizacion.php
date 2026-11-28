<?php

declare(strict_types=1);

namespace App\Services\Organizacion;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoOrganizacion;
use App\Exceptions\OrganizacionNoDisponibleException;
use App\Models\Membresia;
use App\Models\Organizacion;
use App\Models\Usuario;
use App\Support\Bitacora;
use Illuminate\Http\Request;

/**
 * Regla de selección de la organización activa (multiempresa F1, diseño §11.3
 * y §13). La organización activa vive SOLO en la sesión del servidor y se
 * valida contra la membresía en cada petición: el cliente nunca la impone.
 *
 * - Una membresía operable  → se activa sola (UPTex: el login no cambia).
 * - Varias                  → la persona elige (POST /contexto/organizacion).
 * - Ninguna                 → sin organizaciones: la API no entrega datos.
 */
class SelectorOrganizacion
{
    public const CLAVE_SESION = 'organizacion_activa_id';

    /** Membresía activa del usuario en esa organización, si la organización es operable. */
    public function membresiaVigente(Usuario $usuario, ?int $organizacionId): ?Membresia
    {
        if ($organizacionId === null) {
            return null;
        }

        return Membresia::query()
            ->where('usuario_id', $usuario->id)
            ->where('organizacion_id', $organizacionId)
            ->where('estado', EstadoMembresia::Activa->value)
            ->whereHas('organizacion', fn ($q) => $q->where('estado', EstadoOrganizacion::Activa->value))
            ->with('organizacion')
            ->first();
    }

    /**
     * Membresía activa de la petición.
     *
     * - La de la sesión, si sigue vigente.
     * - Si la sesión NO tenía organización (login nuevo, sesión anterior a la
     *   F1 o petición sin sesión): la única operable, que se guarda en la sesión.
     * - Si la sesión tenía una organización que dejó de ser válida (membresía
     *   revocada o suspendida, organización suspendida): se olvida y NO se
     *   cambia sola a otra, para que una operación pensada para A nunca se
     *   ejecute en B (MEM-04). La persona debe elegir de nuevo.
     *
     * Devuelve null si no hay ninguna, si hay varias y falta elegir, o si la
     * organización activa dejó de ser válida.
     */
    public function resolver(Request $request, Usuario $usuario): ?Membresia
    {
        $sesion = $request->hasSession() ? $request->session() : null;
        // Multiempresa: una sesión abierta desde el portal de una organización solo trabaja en ella.
        $portal = \App\Support\Organizacion\PortalOrganizacion::deSesion($request);
        if ($portal !== null) {
            $membresia = $this->membresiaVigente($usuario, $portal);
            $membresia !== null ? $sesion?->put(self::CLAVE_SESION, $portal) : $sesion?->forget(self::CLAVE_SESION);

            return $membresia;
        }
        $id = $sesion?->get(self::CLAVE_SESION);

        if ($id !== null) {
            $membresia = $this->membresiaVigente($usuario, is_numeric($id) ? (int) $id : null);
            if ($membresia !== null) {
                return $membresia;
            }
            $sesion?->forget(self::CLAVE_SESION);

            return null;
        }

        $operables = $usuario->membresiasOperables();
        if ($operables->count() !== 1) {
            return null;
        }

        $unica = $operables->first();
        $sesion?->put(self::CLAVE_SESION, $unica->organizacion_id);

        return $unica;
    }

    /** Tras un login correcto (la sesión ya se regeneró): activa la única membresía o deja elegir. */
    public function activarTrasInicioSesion(Request $request, Usuario $usuario): ?Membresia
    {
        $request->session()->forget(self::CLAVE_SESION);
        $membresia = $this->resolver($request, $usuario);
        $membresia?->forceFill(['ultimo_acceso_en' => now()])->saveQuietly();

        return $membresia;
    }

    /**
     * Cambio explícito de organización (diseño §13.3). Se valida en el servidor
     * (no se confía en el uuid recibido), se regenera la sesión y el token CSRF
     * y se registra en la bitácora.
     */
    public function cambiar(Request $request, Usuario $usuario, string $organizacionUuid): Membresia
    {
        $destino = Organizacion::query()->where('uuid', $organizacionUuid)->first();
        $portal = \App\Support\Organizacion\PortalOrganizacion::deSesion($request);
        // Con portal, la sesión no cambia a otra organización (se entra por el portal de esa otra).
        $membresia = $portal !== null && (int) $destino?->id !== $portal ? null : $this->membresiaVigente($usuario, $destino?->id);

        if ($membresia === null) {
            // Misma respuesta si la organización no existe, si no hay membresía o si no es operable.
            Bitacora::registrar('usuarios', $usuario->id, $usuario->id, 'update', [
                'evento' => 'cambio_organizacion_denegado',
                'organizacion_solicitada' => mb_substr($organizacionUuid, 0, 36),
            ]);
            throw new OrganizacionNoDisponibleException();
        }

        $origen = $request->session()->get(self::CLAVE_SESION);
        $request->session()->regenerate();
        $request->session()->regenerateToken();
        $request->session()->put(self::CLAVE_SESION, $membresia->organizacion_id);
        $membresia->forceFill(['ultimo_acceso_en' => now()])->saveQuietly();

        Bitacora::registrar('organizaciones', $membresia->organizacion_id, $usuario->id, 'update', [
            'evento' => 'organizacion_cambiada',
            'desde_organizacion_id' => is_numeric($origen) ? (int) $origen : null,
        ]);

        return $membresia;
    }

    /**
     * Datos de contexto para la SPA (login, /me y cambio de organización).
     * Solo organizaciones donde la persona puede trabajar: las suspendidas o
     * con membresía revocada no se listan (ACC-02, ACC-04).
     *
     * @return array<string, mixed>
     */
    public function resumen(Usuario $usuario, ?Membresia $activa): array
    {
        // F9b: en un acceso de soporte la organización activa es la del acceso (banner en la SPA).
        $soporte = app(\App\Support\ContextoOrganizacion::class)->soporte();
        if ($soporte !== null) {
            return [
                'organizacion_activa' => $this->describir($soporte->organizacion),
                'organizaciones' => [$this->describir($soporte->organizacion)],
                'requiere_seleccion_organizacion' => false,
                'sin_organizaciones' => false,
                'soporte' => ['uuid' => $soporte->uuid, 'expira_en' => $soporte->expira_en?->toIso8601String(),
                    'modulos' => $soporte->modulos, 'incluye_descargas' => $soporte->incluye_descargas],
            ];
        }
        $operables = $usuario->membresiasOperables();
        $portal = request() instanceof \Illuminate\Http\Request ? \App\Support\Organizacion\PortalOrganizacion::deSesion(request()) : null;
        if ($portal !== null) {
            $operables = $operables->filter(fn (Membresia $m) => (int) $m->organizacion_id === $portal)->values();
        }

        return [
            'organizacion_activa' => $activa ? $this->describir($activa->organizacion) : null,
            'organizaciones' => $operables->map(fn (Membresia $m) => $this->describir($m->organizacion))->values()->all(),
            'requiere_seleccion_organizacion' => $activa === null && $operables->count() > 1,
            'sin_organizaciones' => $operables->isEmpty(),
        ];
    }

    /** @return array{uuid: string, nombre: string, nombre_corto: ?string} */
    private function describir(Organizacion $organizacion): array
    {
        return ['uuid' => $organizacion->uuid, 'nombre' => $organizacion->nombre, 'nombre_corto' => $organizacion->nombre_corto,
            'portal' => $organizacion->slug]; // dirección de acceso: /acceso/{portal}
    }
}
