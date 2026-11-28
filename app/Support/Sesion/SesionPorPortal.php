<?php

declare(strict_types=1);

namespace App\Support\Sesion;

use App\Support\Organizacion\PortalOrganizacion;
use Illuminate\Http\Request;

/**
 * Multiempresa: una sesión INDEPENDIENTE por portal de organización en el mismo
 * navegador. Cada pestaña de la SPA envía su portal en `X-SGSI-Portal`; con él se
 * eligen los nombres de la cookie de sesión y de la cookie XSRF. Así se puede
 * tener abierta la organización de la instalación y otra (con otra cuenta) sin
 * que una sustituya a la otra.
 *
 * No concede nada: el portal solo elige QUÉ cookie se usa. La sesión de cada
 * cookie sigue fijada a su organización y la membresía se valida en cada petición.
 * El portal de la instalación conserva los nombres de siempre (sesiones vigentes).
 */
final class SesionPorPortal
{
    public const CABECERA = 'X-SGSI-Portal';

    private const FORMATO = '/^[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?$/';

    /** Portal pedido por la pestaña, o null (portal de la instalación / sin cabecera / formato inválido). */
    public static function portal(Request $request): ?string
    {
        $portal = $request->headers->get(self::CABECERA);
        if (!is_string($portal) || $portal === PortalOrganizacion::INSTALACION || !preg_match(self::FORMATO, $portal)) {
            return null;
        }

        return $portal;
    }

    public static function cookieSesion(string $base, ?string $portal): string
    {
        return $portal === null ? $base : "{$base}-{$portal}";
    }

    public static function cookieXsrf(?string $portal): string
    {
        return $portal === null ? 'XSRF-TOKEN' : "XSRF-TOKEN-{$portal}";
    }
}
