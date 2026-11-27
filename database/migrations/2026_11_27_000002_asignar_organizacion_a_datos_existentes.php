<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Multiempresa · F4 · MT-07 (diseño §20 pasos 7–8). Asigna los datos existentes
 * a la ÚNICA organización (UPTex), por lotes y en transacción por tabla.
 * - Aborta si hay ≠ 1 organizaciones (nunca adivina).
 * - Mixtas `amenazas` y `vulnerabilidades`: se quedan en NULL (catálogo global).
 * - `activity_log`: los eventos existentes son de UPTex.
 * - Verifica 0 filas sin organización en cada tabla organizacional.
 * Reversión: vuelve a NULL la columna (los datos no cambian).
 */
return new class () extends Migration {
    private const ORGANIZACIONALES = [
        'departamentos', 'user_department_scope', 'ubicaciones', 'edificios', 'laboratorios',
        'activos', 'computadoras', 'software_catalogo', 'computadora_software', 'mantenimientos_equipo',
        'riesgos', 'planes_tratamiento', 'riesgo_control', 'activo_control', 'matriz_riesgo',
        'incidentes', 'evidencias', 'comentarios', 'auditorias', 'hallazgos', 'no_conformidades', 'acciones_correctivas',
        'documentos', 'documento_version', 'configuracion_sistema', 'notificaciones', 'exportaciones_log',
        'ia_conversaciones', 'ia_analisis', 'ia_documentos_conocimiento', 'ia_fragmentos_documento', 'ia_registros_uso',
        'activity_log',
    ];

    public function up(): void
    {
        $organizaciones = DB::table('organizaciones')->pluck('id');
        $hayDatos = collect(self::ORGANIZACIONALES)->contains(fn ($t) => DB::table($t)->exists());
        if (!$hayDatos) {
            return; // instalación nueva o pruebas
        }
        if ($organizaciones->count() !== 1) {
            throw new RuntimeException("MT-07 abortada: se esperaba exactamente 1 organización y hay {$organizaciones->count()}.");
        }
        $id = (int) $organizaciones->first();

        foreach (self::ORGANIZACIONALES as $tabla) {
            DB::transaction(function () use ($tabla, $id) {
                // Tablas sin `id` (pivote): una sola sentencia.
                DB::table($tabla)->whereNull('organizacion_id')->update(['organizacion_id' => $id]);
                $pendientes = DB::table($tabla)->whereNull('organizacion_id')->count();
                if ($pendientes !== 0) {
                    throw new RuntimeException("MT-07 abortada: {$pendientes} filas sin organización en {$tabla}.");
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::ORGANIZACIONALES as $tabla) {
            DB::table($tabla)->update(['organizacion_id' => null]);
        }
    }
};
