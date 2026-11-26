<?php

declare(strict_types=1);

use App\Support\Roles\PlantillasRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · F2 · MT-03 (ADR-03, ADR-24, diseño §12 y §19).
 *
 * Cada rol pasa a pertenecer a una organización:
 *  1. `organizacion_id` (nullable) y `clave_sistema`;
 *  2. backfill: todos los roles existentes → la única organización (aborta si
 *     hay ≠ 1 con roles existentes) y `clave_sistema` por correspondencia de
 *     nombre con las plantillas (los personalizados quedan con NULL);
 *  3. `organizacion_id` NOT NULL + FK RESTRICT; `UNIQUE(organizacion_id, id)`
 *     (requisito de MySQL para la FK compuesta de MT-03B),
 *     `UNIQUE(organizacion_id, nombre)` en lugar de `UNIQUE(nombre)` y
 *     `UNIQUE(organizacion_id, clave_sistema)` (varios NULL permitidos).
 *
 * No cambia ids, nombres ni `role_permission`. Reversible mientras exista una
 * sola organización (si no, `down()` se niega para no romper `UNIQUE(nombre)`).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->foreignId('organizacion_id')->nullable()->after('id');
            $table->string('clave_sistema', 50)->nullable()->after('nombre');
        });

        try {
            $this->asignarOrganizacionYClaves();
        } catch (\Throwable $e) {
            Schema::table('roles', fn (Blueprint $table) => $table->dropColumn(['organizacion_id', 'clave_sistema']));
            throw $e;
        }

        Schema::table('roles', function (Blueprint $table) {
            $table->unsignedBigInteger('organizacion_id')->nullable(false)->change();
            $table->foreign('organizacion_id')->references('id')->on('organizaciones')->restrictOnDelete();
            $table->dropUnique('roles_nombre_unique');
            $table->unique(['organizacion_id', 'id'], 'roles_org_id_unique');
            $table->unique(['organizacion_id', 'nombre'], 'roles_org_nombre_unique');
            $table->unique(['organizacion_id', 'clave_sistema'], 'roles_org_clave_unique');
        });
    }

    private function asignarOrganizacionYClaves(): void
    {
        if (!DB::table('roles')->exists()) {
            return;
        }
        $organizaciones = DB::table('organizaciones')->pluck('id');
        if ($organizaciones->count() !== 1) {
            throw new RuntimeException("MT-03 abortada: se esperaba exactamente 1 organización y hay {$organizaciones->count()}.");
        }

        DB::transaction(function () use ($organizaciones) {
            DB::table('roles')->update(['organizacion_id' => $organizaciones->first()]);
            foreach (DB::table('roles')->get(['id', 'nombre']) as $rol) {
                $clave = PlantillasRoles::claveDeNombre($rol->nombre);
                if ($clave !== null) {
                    DB::table('roles')->where('id', $rol->id)->update(['clave_sistema' => $clave]);
                }
            }
            $sinOrg = DB::table('roles')->whereNull('organizacion_id')->count();
            $duplicadas = DB::table('roles')->whereNotNull('clave_sistema')
                ->select('clave_sistema')->groupBy('clave_sistema')->havingRaw('COUNT(*) > 1')->count();
            if ($sinOrg !== 0 || $duplicadas !== 0) {
                throw new RuntimeException("MT-03 abortada: {$sinOrg} roles sin organización y {$duplicadas} claves duplicadas.");
            }
        });
    }

    public function down(): void
    {
        $nombresRepetidos = DB::table('roles')->select('nombre')->groupBy('nombre')->havingRaw('COUNT(*) > 1')->count();
        if ($nombresRepetidos > 0) {
            throw new RuntimeException('MT-03: no se puede revertir; hay nombres de rol repetidos entre organizaciones y UNIQUE(nombre) fallaría.');
        }
        Schema::table('roles', function (Blueprint $table) {
            $table->dropForeign(['organizacion_id']);
            $table->dropUnique('roles_org_clave_unique');
            $table->dropUnique('roles_org_nombre_unique');
            $table->dropUnique('roles_org_id_unique');
            $table->unique('nombre', 'roles_nombre_unique');
            $table->dropColumn(['organizacion_id', 'clave_sistema']);
        });
    }
};
