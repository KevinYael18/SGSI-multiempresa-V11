<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · F9b · MT-13 (diseño §30.1, ADR-05, ADR-25 / P-3, P-6, P-9).
 * - FK a usuarios RESTRICT (nunca SET NULL/CASCADE: MySQL rechazaría el CHECK y
 *   se perdería la evidencia).
 * - CHECK contra la autoaprobación (aprobado_por ≠ solicitado_por).
 * - FK activity_log.acceso_soporte_id → accesos_soporte RESTRICT.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('accesos_soporte', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('organizacion_id')->constrained('organizaciones')->restrictOnDelete();
            $t->foreignId('solicitado_por')->constrained('usuarios')->restrictOnDelete();
            $t->foreignId('aprobado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->foreignId('revocado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->text('motivo');
            $t->json('modulos');
            $t->boolean('incluye_descargas')->default(false);
            $t->string('estado', 12)->default('solicitado');
            $t->timestamp('solicitado_en')->nullable();
            $t->timestamp('aprobado_en')->nullable();
            $t->timestamp('iniciado_en')->nullable();
            $t->timestamp('expira_en')->nullable();
            $t->timestamp('finalizado_en')->nullable();
            $t->timestamp('revocado_en')->nullable();
            $t->string('motivo_revocacion', 120)->nullable();
            $t->timestamps();
            $t->index(['organizacion_id', 'estado']);
            $t->index(['solicitado_por', 'estado']);
        });
        DB::statement('ALTER TABLE accesos_soporte ADD CONSTRAINT accesos_soporte_sin_autoaprobacion CHECK (aprobado_por IS NULL OR aprobado_por <> solicitado_por)');

        Schema::table('activity_log', function (Blueprint $t) {
            $t->foreign('acceso_soporte_id', 'activity_log_acceso_soporte_foreign')->references('id')->on('accesos_soporte')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', fn (Blueprint $t) => $t->dropForeign('activity_log_acceso_soporte_foreign'));
        Schema::dropIfExists('accesos_soporte');
    }
};
