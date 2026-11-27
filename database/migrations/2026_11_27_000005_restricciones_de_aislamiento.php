<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · F4 · MT-10 (diseño §16, §17, §20; ADR-07, ADR-08). Capa L3.
 *
 * Precondiciones (si una falla, NO se toca nada):
 *  - 0 filas sin organización en las tablas organizacionales;
 *  - 0 relaciones cruzadas en las relaciones que pasarán a FK compuesta;
 *  - 0 duplicados en los futuros únicos por organización.
 *
 * Cambios:
 *  1. `organizacion_id` NOT NULL (no en las mixtas) y FK → organizaciones RESTRICT;
 *  2. `UNIQUE(organizacion_id, id)` en los padres;
 *  3. únicos globales → únicos por organización (ADR-08);
 *  4. FK simples RESTRICT/CASCADE → FK COMPUESTAS con la misma acción (MySQL
 *     rechaza entonces un hijo de A con un padre de B, aunque el código falle).
 *     Las relaciones SET NULL conservan su FK simple (diseño §16) y se vigilan
 *     con `sgsi:verificar-aislamiento`.
 *
 * Reversible: `down()` restablece exactamente las FK y únicos originales.
 * Lista fijada contra el esquema real de UPTex (2026-11-27).
 */
return new class () extends Migration {
    private const NOT_NULL = [
        'departamentos', 'user_department_scope', 'ubicaciones', 'edificios', 'laboratorios',
        'activos', 'computadoras', 'software_catalogo', 'computadora_software', 'mantenimientos_equipo',
        'riesgos', 'planes_tratamiento', 'riesgo_control', 'activo_control', 'matriz_riesgo',
        'incidentes', 'evidencias', 'comentarios', 'auditorias', 'hallazgos', 'no_conformidades', 'acciones_correctivas',
        'documentos', 'documento_version', 'configuracion_sistema', 'notificaciones', 'exportaciones_log',
        'ia_conversaciones', 'ia_analisis', 'ia_documentos_conocimiento', 'ia_fragmentos_documento', 'ia_registros_uso',
    ];

    private const MIXTAS = ['amenazas', 'vulnerabilidades', 'activity_log'];

    private const PADRES = [
        'departamentos', 'edificios', 'activos', 'computadoras', 'software_catalogo', 'riesgos',
        'auditorias', 'hallazgos', 'no_conformidades', 'documentos', 'ia_documentos_conocimiento',
    ];

    /** [tabla, índice global actual, columnas, índice por organización nuevo] */
    private const UNICOS = [
        ['departamentos', 'departamentos_clave_unique', ['clave'], 'departamentos_org_clave_unique'],
        ['edificios', 'edificios_clave_unique', ['clave'], 'edificios_org_clave_unique'],
        ['edificios', 'edificios_nombre_unique', ['nombre'], 'edificios_org_nombre_unique'],
        ['computadoras', 'computadoras_numero_inventario_unique', ['numero_inventario'], 'computadoras_org_inventario_unique'],
        ['computadoras', 'computadoras_numero_serie_unique', ['numero_serie'], 'computadoras_org_serie_unique'],
        ['computadoras', 'computadoras_direccion_mac_unique', ['direccion_mac'], 'computadoras_org_mac_unique'],
        ['software_catalogo', 'software_catalogo_nombre_fabricante_unique', ['nombre', 'fabricante'], 'software_org_nombre_fabricante_unique'],
        ['configuracion_sistema', 'configuracion_sistema_clave_unique', ['clave'], 'configuracion_org_clave_unique'],
        ['matriz_riesgo', 'matriz_riesgo_probabilidad_impacto_unique', ['probabilidad', 'impacto'], 'matriz_org_prob_impacto_unique'],
    ];

    /** [hija, columna, padre, FK simple actual, acción ON DELETE] */
    private const COMPUESTAS = [
        ['departamentos', 'parent_id', 'departamentos', 'departamentos_parent_id_foreign', 'restrict'],
        ['user_department_scope', 'departamento_id', 'departamentos', 'user_department_scope_departamento_id_foreign', 'cascade'],
        ['ubicaciones', 'departamento_id', 'departamentos', 'ubicaciones_departamento_id_foreign', 'restrict'],
        ['laboratorios', 'departamento_id', 'departamentos', 'laboratorios_departamento_id_foreign', 'restrict'],
        ['laboratorios', 'edificio_id', 'edificios', 'laboratorios_edificio_id_foreign', 'restrict'],
        ['activos', 'departamento_id', 'departamentos', 'activos_departamento_id_foreign', 'restrict'],
        ['computadoras', 'activo_id', 'activos', 'computadoras_activo_id_foreign', 'cascade'],
        ['computadora_software', 'computadora_id', 'computadoras', 'computadora_software_computadora_id_foreign', 'cascade'],
        ['computadora_software', 'software_id', 'software_catalogo', 'computadora_software_software_id_foreign', 'restrict'],
        ['mantenimientos_equipo', 'computadora_id', 'computadoras', 'mantenimientos_equipo_computadora_id_foreign', 'cascade'],
        ['riesgos', 'activo_id', 'activos', 'riesgos_activo_id_foreign', 'cascade'],
        ['planes_tratamiento', 'riesgo_id', 'riesgos', 'planes_tratamiento_riesgo_id_foreign', 'cascade'],
        ['riesgo_control', 'riesgo_id', 'riesgos', 'riesgo_control_riesgo_id_foreign', 'cascade'],
        ['activo_control', 'activo_id', 'activos', 'activo_control_activo_id_foreign', 'cascade'],
        ['hallazgos', 'auditoria_id', 'auditorias', 'hallazgos_auditoria_id_foreign', 'cascade'],
        ['no_conformidades', 'hallazgo_id', 'hallazgos', 'no_conformidades_hallazgo_id_foreign', 'cascade'],
        ['acciones_correctivas', 'no_conformidad_id', 'no_conformidades', 'acciones_correctivas_no_conformidad_id_foreign', 'cascade'],
        ['documento_version', 'documento_id', 'documentos', 'documento_version_documento_id_foreign', 'cascade'],
        ['ia_fragmentos_documento', 'documento_id', 'ia_documentos_conocimiento', 'ia_fragmentos_documento_documento_id_foreign', 'cascade'],
    ];

    public function up(): void
    {
        $this->verificarPrecondiciones();

        foreach ([...self::NOT_NULL, ...self::MIXTAS] as $tabla) {
            $nula = in_array($tabla, self::MIXTAS, true);
            Schema::table($tabla, function (Blueprint $t) use ($tabla, $nula) {
                $t->unsignedBigInteger('organizacion_id')->nullable($nula)->change();
                $t->foreign('organizacion_id', "{$tabla}_organizacion_id_foreign")->references('id')->on('organizaciones')->restrictOnDelete();
            });
        }

        foreach (self::PADRES as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->unique(['organizacion_id', 'id'], "{$tabla}_org_id_unique"));
        }

        foreach (self::UNICOS as [$tabla, $global, $columnas, $nuevo]) {
            Schema::table($tabla, function (Blueprint $t) use ($global, $columnas, $nuevo) {
                $t->dropUnique($global);
                $t->unique(['organizacion_id', ...$columnas], $nuevo);
            });
        }

        foreach (self::COMPUESTAS as [$hija, $columna, $padre, $simple, $accion]) {
            Schema::table($hija, function (Blueprint $t) use ($hija, $columna, $padre, $simple, $accion) {
                $t->dropForeign($simple);
                $fk = $t->foreign(['organizacion_id', $columna], $this->nombreCompuesta($hija, $columna))->references(['organizacion_id', 'id'])->on($padre);
                $accion === 'cascade' ? $fk->cascadeOnDelete() : $fk->restrictOnDelete();
            });
        }

        // El alcance por unidad exige que la persona sea MIEMBRO de esa organización.
        Schema::table('user_department_scope', function (Blueprint $t) {
            $t->foreign(['organizacion_id', 'usuario_id'], 'uds_org_membresia_foreign')
                ->references(['organizacion_id', 'usuario_id'])->on('organizacion_membresias')->cascadeOnDelete();
        });
    }

    private function verificarPrecondiciones(): void
    {
        $problemas = [];
        foreach (self::NOT_NULL as $tabla) {
            $nulos = DB::table($tabla)->whereNull('organizacion_id')->count();
            if ($nulos > 0) {
                $problemas[] = "{$tabla}: {$nulos} filas sin organización";
            }
        }
        foreach (self::COMPUESTAS as [$hija, $columna, $padre]) {
            $cruces = DB::table("{$hija} as h")->join("{$padre} as p", 'p.id', '=', "h.{$columna}")
                ->whereColumn('p.organizacion_id', '<>', 'h.organizacion_id')->count();
            if ($cruces > 0) {
                $problemas[] = "{$hija}.{$columna}: {$cruces} relaciones cruzadas";
            }
        }
        foreach (self::UNICOS as [$tabla, , $columnas]) {
            $duplicados = DB::table($tabla)->select('organizacion_id', ...$columnas)
                ->groupBy('organizacion_id', ...$columnas)->havingRaw('COUNT(*) > 1')->get()->count();
            if ($duplicados > 0) {
                $problemas[] = "{$tabla}(" . implode(',', $columnas) . "): {$duplicados} duplicados por organización";
            }
        }
        $sinMembresia = DB::table('user_department_scope as u')->whereNotExists(fn ($q) => $q->selectRaw('1')
            ->from('organizacion_membresias as m')->whereColumn('m.organizacion_id', 'u.organizacion_id')->whereColumn('m.usuario_id', 'u.usuario_id'))->count();
        if ($sinMembresia > 0) {
            $problemas[] = "user_department_scope: {$sinMembresia} alcances de personas sin membresía";
        }
        if ($problemas !== []) {
            throw new RuntimeException("MT-10 abortada (sin cambios):\n- " . implode("\n- ", $problemas));
        }
    }

    private function nombreCompuesta(string $hija, string $columna): string
    {
        return substr("{$hija}_org_{$columna}_fk", 0, 64);
    }

    public function down(): void
    {
        Schema::table('user_department_scope', function (Blueprint $t) {
            $t->dropForeign('uds_org_membresia_foreign');
        });
        $this->quitarIndiceSiExiste('user_department_scope', 'uds_org_membresia_foreign');

        foreach (array_reverse(self::COMPUESTAS) as [$hija, $columna, $padre, $simple, $accion]) {
            $nombre = $this->nombreCompuesta($hija, $columna);
            Schema::table($hija, fn (Blueprint $t) => $t->dropForeign($nombre));
            $this->quitarIndiceSiExiste($hija, $nombre);
            Schema::table($hija, function (Blueprint $t) use ($columna, $padre, $simple, $accion) {
                $fk = $t->foreign($columna, $simple)->references('id')->on($padre);
                $accion === 'cascade' ? $fk->cascadeOnDelete() : $fk->restrictOnDelete();
            });
        }

        foreach (self::UNICOS as [$tabla, $global, $columnas, $nuevo]) {
            Schema::table($tabla, function (Blueprint $t) use ($global, $columnas, $nuevo) {
                $t->dropUnique($nuevo);
                $t->unique($columnas, $global);
            });
        }

        foreach (self::PADRES as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dropUnique("{$tabla}_org_id_unique"));
        }

        foreach ([...self::NOT_NULL, ...self::MIXTAS] as $tabla) {
            Schema::table($tabla, function (Blueprint $t) use ($tabla) {
                $t->dropForeign("{$tabla}_organizacion_id_foreign");
                $t->unsignedBigInteger('organizacion_id')->nullable()->change();
            });
        }
    }

    private function quitarIndiceSiExiste(string $tabla, string $indice): void
    {
        $existe = DB::table('information_schema.statistics')->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $tabla)->where('index_name', $indice)->exists();
        if ($existe) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dropIndex($indice));
        }
    }
};
