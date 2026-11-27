<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · F4 · MT-06 (diseño §15, §19). ADITIVA y reversible:
 * `organizacion_id` NULLABLE + índice en cada tabla organizacional y mixta.
 * No asigna datos (MT-07) ni añade restricciones (MT-10).
 * La lista está fijada aquí (instantánea del mapa del 2026-11-27).
 */
return new class () extends Migration {
    public const TABLAS = [
        'departamentos', 'user_department_scope', 'ubicaciones', 'edificios', 'laboratorios',
        'activos', 'computadoras', 'software_catalogo', 'computadora_software', 'mantenimientos_equipo',
        'riesgos', 'planes_tratamiento', 'riesgo_control', 'activo_control', 'matriz_riesgo',
        'incidentes', 'evidencias', 'comentarios', 'auditorias', 'hallazgos', 'no_conformidades', 'acciones_correctivas',
        'documentos', 'documento_version', 'configuracion_sistema', 'notificaciones', 'exportaciones_log',
        'ia_conversaciones', 'ia_analisis', 'ia_documentos_conocimiento', 'ia_fragmentos_documento', 'ia_registros_uso',
        // mixtas (NULL = global / plataforma)
        'amenazas', 'vulnerabilidades', 'activity_log',
    ];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            if (Schema::hasColumn($tabla, 'organizacion_id')) {
                continue;
            }
            $tieneId = Schema::hasColumn($tabla, 'id'); // las tablas pivote no tienen `id`
            Schema::table($tabla, function (Blueprint $t) use ($tabla, $tieneId) {
                $columna = $t->unsignedBigInteger('organizacion_id')->nullable();
                if ($tieneId) {
                    $columna->after('id');
                }
                $t->index('organizacion_id', "{$tabla}_organizacion_id_index");
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLAS) as $tabla) {
            if (Schema::hasColumn($tabla, 'organizacion_id')) {
                Schema::table($tabla, function (Blueprint $t) use ($tabla) {
                    $t->dropIndex("{$tabla}_organizacion_id_index");
                    $t->dropColumn('organizacion_id');
                });
            }
        }
    }
};
