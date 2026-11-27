<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Caché versionada POR ORGANIZACIÓN (multiempresa F3, ADR-11, diseño §22).
 *
 * Cada clave y cada versión llevan el id de la organización activa: invalidar
 * la caché de A nunca toca la de B (CAC-02) y una cifra de A nunca se sirve a B
 * (CAC-01). Sin organización activa → excepción (fail-closed).
 * Desde la F7 el código de dominio usa esta clase y no CacheVersionado::clave.
 */
final class CacheOrganizacion
{
    /**
     * La clave lleva la versión de la organización Y la versión global del espacio:
     * `CacheVersionado::invalidar($espacio)` (sin organización: consola, cambios de
     * cuentas globales) invalida el espacio en TODAS las organizaciones (seguro:
     * solo cuesta recalcular).
     */
    public static function clave(string $espacio, string $sufijo): string
    {
        return CacheVersionado::clave(self::espacio($espacio), 'g' . CacheVersionado::version($espacio) . ':' . $sufijo);
    }

    public static function invalidar(string $espacio, ?int $organizacionId = null): void
    {
        CacheVersionado::invalidar(self::espacio($espacio, $organizacionId));
    }

    public static function version(string $espacio): int
    {
        return CacheVersionado::version(self::espacio($espacio));
    }

    private static function espacio(string $espacio, ?int $organizacionId = null): string
    {
        $id = $organizacionId ?? app(ContextoOrganizacion::class)->exigir()->id;

        return "org{$id}:{$espacio}";
    }
}
