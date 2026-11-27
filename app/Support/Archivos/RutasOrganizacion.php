<?php

declare(strict_types=1);

namespace App\Support\Archivos;

use App\Models\Organizacion;
use App\Support\ContextoOrganizacion;

/**
 * Prefijo privado de los archivos de cada organización (multiempresa F6,
 * diseño §19): `orgs/{uuid}/{tipo}/…` en el disco privado. El uuid (no el id)
 * evita enumerar organizaciones por la ruta.
 */
final class RutasOrganizacion
{
    public static function prefijo(Organizacion $organizacion): string
    {
        return 'orgs/' . $organizacion->uuid;
    }

    /** Carpeta de la organización ACTIVA para un tipo de archivo (fail-closed sin contexto). */
    public static function carpeta(string $tipo): string
    {
        return self::prefijo(app(ContextoOrganizacion::class)->exigir()) . '/' . trim($tipo, '/');
    }

    /**
     * Ruta del archivo de un registro SOLO si está dentro del prefijo de SU
     * organización; si no (ruta heredada sin migrar, manipulada o de otra
     * organización) devuelve null y se registra: el archivo se trata como no
     * disponible, nunca se sirve.
     */
    public static function rutaSegura(\Illuminate\Database\Eloquent\Model $registro, string $columna = 'path_storage'): ?string
    {
        $ruta = $registro->getAttribute($columna);
        $organizacion = $registro->relationLoaded('organizacion') ? $registro->getRelation('organizacion')
            : Organizacion::query()->find($registro->getAttribute('organizacion_id'));
        if (self::perteneceA($ruta, $organizacion)) {
            return $ruta;
        }
        if ($ruta !== null) {
            \Illuminate\Support\Facades\Log::warning('Archivo fuera del prefijo de su organización: no se sirve.', [
                'tabla' => $registro->getTable(), 'id' => $registro->getKey(),
            ]);
        }

        return null;
    }

    /** ¿La ruta está dentro del prefijo de esa organización (sin saltos de directorio)? */
    public static function perteneceA(?string $ruta, ?Organizacion $organizacion): bool
    {
        if ($ruta === null || $organizacion === null || str_contains($ruta, '..') || str_starts_with($ruta, '/')) {
            return false;
        }

        return str_starts_with($ruta, self::prefijo($organizacion) . '/');
    }
}
