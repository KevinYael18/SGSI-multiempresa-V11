<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · F2 · MT-12 (P-7 / ADR-21, diseño §30.2).
 *
 * - `organizaciones.politica_2fa`: `administradores` (por defecto) o `todos`.
 * - `solicitudes_recuperacion_2fa`: recuperación ASISTIDA de la 2FA de una
 *   identidad (correo de un solo uso, atestación de un administrador, 24 h de
 *   espera y ejecución por un operador). Tokens guardados como SHA-256.
 *   Personas en RESTRICT (ADR-25) y CHECK: ni quien atestigua ni quien ejecuta
 *   pueden ser el propio solicitante (MySQL solo admite el CHECK con RESTRICT).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('organizaciones', function (Blueprint $table) {
            $table->string('politica_2fa', 20)->default('administradores')->after('estado');
        });

        Schema::create('solicitudes_recuperacion_2fa', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->string('estado', 30)->default('pendiente_confirmacion');
            $table->char('token_confirmacion_hash', 64)->unique();
            $table->char('token_cancelacion_hash', 64)->unique();
            $table->timestamp('confirmada_en')->nullable();
            $table->foreignId('atestada_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('organizacion_atestacion_id')->nullable()->constrained('organizaciones')->restrictOnDelete();
            $table->timestamp('atestada_en')->nullable();
            $table->timestamp('ejecutable_desde')->nullable();
            $table->foreignId('ejecutada_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('ejecutada_en')->nullable();
            $table->timestamp('cancelada_en')->nullable();
            $table->timestamp('expira_en');
            $table->timestamps();
            $table->index(['usuario_id', 'estado'], 'recuperacion_2fa_usuario_estado_index');
            $table->index('estado');
        });

        DB::statement('ALTER TABLE solicitudes_recuperacion_2fa
            ADD CONSTRAINT recuperacion_2fa_atestador_distinto CHECK (atestada_por IS NULL OR atestada_por <> usuario_id),
            ADD CONSTRAINT recuperacion_2fa_ejecutor_distinto CHECK (ejecutada_por IS NULL OR ejecutada_por <> usuario_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_recuperacion_2fa');
        Schema::table('organizaciones', fn (Blueprint $table) => $table->dropColumn('politica_2fa'));
    }
};
