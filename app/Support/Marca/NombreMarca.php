<?php

declare(strict_types=1);

namespace App\Support\Marca;

/**
 * Nombre visible del sistema de la organización ACTIVA (multiempresa): «SGSI UPTex»,
 * «EPT»… para asuntos de correo, notificaciones, archivos y la app de 2FA. Sin
 * contexto (raro: consola), el de la organización de la instalación.
 */
final class NombreMarca
{
    public static function corto(): string
    {
        $org = app(\App\Services\Organizacion\OrganizacionService::class)->actual();

        return trim((string) ($org->nombre_corto ?: $org->nombre_sistema ?: 'SGSI')) ?: 'SGSI';
    }
}
