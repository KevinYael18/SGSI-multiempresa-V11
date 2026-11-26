<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · F1 · MT-01 (docs/plataforma/diseno-arquitectonico-multiempresa.md §10.1).
 *
 * ADITIVA y reversible: solo añade columnas de estado y trazabilidad a
 * `organizaciones`. Las filas existentes (UPTex) quedan en `activa`, el valor
 * por defecto, así que nada cambia para quien ya opera.
 *
 * Estados válidos (App\Enums\EstadoOrganizacion): en_configuracion, activa,
 * suspendida, desactivada, en_baja. En la F1 solo `activa` es operable; las
 * transiciones y el panel de plataforma llegan en fases posteriores (F9a).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('organizaciones', function (Blueprint $table) {
            $table->string('estado', 20)->default('activa')->after('asistente_paso');
            $table->timestamp('estado_cambiado_en')->nullable()->after('estado');
            // Diseño §10.1: SET NULL (columna de trazabilidad de una tabla existente).
            $table->foreignId('estado_cambiado_por')->nullable()->after('estado_cambiado_en')
                ->constrained('usuarios')->nullOnDelete();
            $table->string('motivo_estado', 500)->nullable()->after('estado_cambiado_por');
            $table->date('baja_programada_para')->nullable()->after('motivo_estado');
            // ADR-18: límites preparados (claves fijas validadas en el código), sin uso en la F1.
            $table->json('limites')->nullable()->after('baja_programada_para');
            $table->index('estado');
        });
    }

    public function down(): void
    {
        Schema::table('organizaciones', function (Blueprint $table) {
            $table->dropIndex(['estado']);
            $table->dropConstrainedForeignId('estado_cambiado_por');
            $table->dropColumn(['estado', 'estado_cambiado_en', 'motivo_estado', 'baja_programada_para', 'limites']);
        });
    }
};
