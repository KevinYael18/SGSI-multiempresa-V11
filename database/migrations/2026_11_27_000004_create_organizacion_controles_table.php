<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · F4 · MT-09 (ADR-09). El catálogo `controles_iso` queda global
 * y de solo lectura; el ESTADO de implementación pasa a ser de cada organización.
 * Se copia el estado actual de los 93 controles a la organización de UPTex.
 * La columna antigua `controles_iso.estado_implementacion` se CONSERVA (sin uso
 * desde la F5) hasta validar; no se borra.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('organizacion_controles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organizacion_id')->constrained('organizaciones')->restrictOnDelete();
            $t->foreignId('control_id')->constrained('controles_iso')->restrictOnDelete();
            $t->string('estado_implementacion', 20)->default('no_implementado');
            $t->text('justificacion')->nullable();
            $t->foreignId('responsable_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $t->foreignId('actualizado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $t->timestamps();
            $t->unique(['organizacion_id', 'control_id'], 'organizacion_controles_org_control_unique');
        });

        $organizaciones = DB::table('organizaciones')->pluck('id');
        if (DB::table('controles_iso')->exists() && $organizaciones->count() === 1) {
            $id = (int) $organizaciones->first();
            DB::statement('INSERT INTO organizacion_controles (organizacion_id, control_id, estado_implementacion, created_at, updated_at)
                SELECT ?, id, estado_implementacion, NOW(), NOW() FROM controles_iso', [$id]);
            $copiados = DB::table('organizacion_controles')->count();
            $controles = DB::table('controles_iso')->count();
            $distintos = DB::table('organizacion_controles as oc')->join('controles_iso as c', 'c.id', '=', 'oc.control_id')
                ->whereColumn('oc.estado_implementacion', '<>', 'c.estado_implementacion')->count();
            if ($copiados !== $controles || $distintos !== 0) {
                Schema::dropIfExists('organizacion_controles');
                throw new RuntimeException("MT-09 abortada: {$copiados}/{$controles} controles copiados, {$distintos} con estado distinto.");
            }
        } elseif ($organizaciones->count() > 1) {
            Schema::dropIfExists('organizacion_controles');
            throw new RuntimeException('MT-09 abortada: hay más de una organización.');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('organizacion_controles');
    }
};
