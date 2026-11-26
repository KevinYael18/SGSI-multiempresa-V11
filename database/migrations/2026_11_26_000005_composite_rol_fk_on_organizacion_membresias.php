<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · F2 · MT-03B (P-8 / ADR-24, diseño §11.1).
 *
 * Convierte la FK SIMPLE membresía → rol de la F1 en la FK COMPUESTA
 * (organizacion_id, rol_id) → roles(organizacion_id, id): desde aquí la BD
 * garantiza que el rol de una membresía es de SU organización (MEM-03).
 * Verificación previa: 0 membresías con rol de otra organización; si no, se
 * detiene sin tocar nada. No cambia datos. Reversión: vuelve a la FK simple.
 */
return new class () extends Migration {
    public function up(): void
    {
        $cruzadas = DB::table('organizacion_membresias as m')
            ->join('roles as r', 'r.id', '=', 'm.rol_id')
            ->whereColumn('r.organizacion_id', '<>', 'm.organizacion_id')
            ->count();
        if ($cruzadas !== 0) {
            throw new RuntimeException("MT-03B abortada: {$cruzadas} membresías tienen un rol de otra organización.");
        }

        Schema::table('organizacion_membresias', function (Blueprint $table) {
            $table->dropForeign(['rol_id']);
            $table->foreign(['organizacion_id', 'rol_id'], 'membresias_org_rol_foreign')
                ->references(['organizacion_id', 'id'])->on('roles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('organizacion_membresias', function (Blueprint $table) {
            $table->dropForeign('membresias_org_rol_foreign');
            // MySQL creó un índice con el nombre de la FK compuesta y no lo borra con ella.
            $table->dropIndex('membresias_org_rol_foreign');
            // El índice de la FK simple de la F1 (organizacion_membresias_rol_id_foreign) sigue existiendo.
            $table->foreign('rol_id')->references('id')->on('roles')->restrictOnDelete();
        });
    }
};
