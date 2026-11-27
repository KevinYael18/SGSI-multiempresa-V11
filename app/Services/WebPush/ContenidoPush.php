<?php

declare(strict_types=1);

namespace App\Services\WebPush;

/**
 * Traduce una notificación del sistema (el mismo arreglo que guarda
 * BaseDatosSgsiChannel) al contenido del push: título, texto, pantalla que se
 * abre al tocarlo y si es urgente (suena aunque el celular ahorre batería).
 */
final class ContenidoPush
{
    private const LONGITUD_MAX_CUERPO = 180;

    /** tipo => [título, urgente] */
    private const TIPOS = [
        'incidente_reportado' => ['Nuevo incidente reportado', true],
        'riesgo_critico_detectado' => ['Riesgo crítico detectado', true],
        'accion_correctiva_vencida' => ['Acción correctiva vencida', false],
        'documento_aprobado' => ['Documento aprobado', false],
        'nueva_version_documento' => ['Nueva versión de documento', false],
    ];

    /**
     * @param array{tipo:string, datos:array<string,mixed>} $notificacion
     * @return array{titulo:string, cuerpo:string, url:string, urgente:bool, etiqueta:string}
     */
    public static function desde(array $notificacion): array
    {
        $tipo = $notificacion['tipo'];
        $datos = $notificacion['datos'];
        [$titulo, $urgente] = self::TIPOS[$tipo] ?? [\App\Support\Marca\NombreMarca::corto(), false];

        return [
            'titulo' => $titulo,
            'cuerpo' => mb_strimwidth((string) ($datos['mensaje'] ?? $titulo), 0, self::LONGITUD_MAX_CUERPO, '…'),
            'url' => self::url($tipo, $datos),
            'urgente' => $urgente,
            // Agrupa en el celular los avisos del mismo elemento.
            'etiqueta' => $tipo . '-' . ($datos['incidente_uuid'] ?? $datos['riesgo_id'] ?? $datos['documento_uuid'] ?? $datos['documento_id'] ?? $datos['accion_correctiva_id'] ?? ''),
        ];
    }

    /** Ruta interna de la SPA (siempre relativa: el service worker la resuelve en su propio origen). */
    private static function url(string $tipo, array $datos): string
    {
        $uuid = static fn (string $clave): ?string => isset($datos[$clave]) && preg_match('/^[0-9a-f-]{36}$/i', (string) $datos[$clave])
            ? (string) $datos[$clave]
            : null;

        return match ($tipo) {
            'incidente_reportado' => ($id = $uuid('incidente_uuid')) ? "/incidentes/{$id}" : '/incidentes',
            'riesgo_critico_detectado' => '/riesgos',
            'accion_correctiva_vencida' => '/acciones-correctivas',
            'documento_aprobado' => ($id = $uuid('documento_uuid')) ? "/documentos/{$id}" : '/documentos',
            'nueva_version_documento' => '/documentos',
            default => '/notificaciones',
        };
    }
}
