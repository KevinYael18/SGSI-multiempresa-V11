<?php

declare(strict_types=1);

namespace App\Support\Organizacion;

use App\Enums\EstadoMembresia;
use App\Models\Membresia;
use App\Models\Organizacion;
use App\Models\Usuario;
use Illuminate\Http\Request;

/**
 * Portal de acceso de cada organización (multiempresa): `/acceso/{slug}`.
 *
 * Cada organización tiene su propia entrada: su marca en el inicio de sesión y
 * en la recuperación de contraseña, y SOLO sus miembros pueden entrar por ella.
 * La sesión queda fijada a esa organización (no se mezcla con otras aunque la
 * persona sea miembro de varias). Sin portal indicado = el de la instalación.
 */
final class PortalOrganizacion
{
    public const SESION = 'portal_organizacion_id';

    public const INSTALACION = 'principal';

    /** Organización del portal pedido (campo `organizacion` = slug) o null si no existe. */
    public static function deSolicitud(Request $request): ?Organizacion
    {
        $slug = $request->input('organizacion');
        $slug = is_string($slug) && trim($slug) !== '' ? mb_strtolower(trim($slug)) : self::INSTALACION;

        return Organizacion::query()->where('slug', $slug)->first();
    }

    /** ¿Puede esta persona entrar por ese portal? Miembro activo de una organización operable, o el operador por el de la instalación. */
    public static function admite(?Organizacion $portal, Usuario $usuario): bool
    {
        if ($portal === null) {
            return false;
        }
        if ($portal->esOperable() && Membresia::query()->where('organizacion_id', $portal->id)->where('usuario_id', $usuario->id)
            ->where('estado', EstadoMembresia::Activa->value)->exists()) {
            return true;
        }

        if ($portal->slug === self::INSTALACION && $usuario->esOperadorPlataforma()) {
            return true;
        }

        // Invitada a esta organización (aún no miembro): entra por su portal para aceptar la
        // invitación (o recuperar su contraseña). Sin membresía no ve datos: solo puede aceptar.
        return $portal->esOperable() && \App\Services\Organizacion\InvitacionService::tieneInvitacionVigente($usuario, $portal);
    }

    public static function fijar(Request $request, Organizacion $portal): void
    {
        $request->session()->put(self::SESION, $portal->id);
    }

    public static function deSesion(Request $request): ?int
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESION) : null;

        return is_numeric($id) ? (int) $id : null;
    }

    public static function url(Organizacion $organizacion): string
    {
        return rtrim((string) config('app.url'), '/') . '/acceso/' . rawurlencode($organizacion->slug);
    }
}
