<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · F2 · MT-02 (ADR-04, ADR-21, ADR-25).
 *
 * Operador de plataforma: atributo de la IDENTIDAD, no un rol de organización.
 * Nace sin filas; el operador se da de alta con `sgsi:crear-operador`, que
 * exige 2FA confirmada. Referencias a personas en RESTRICT (ADR-25).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('operadores_plataforma', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->unique()->constrained('usuarios')->restrictOnDelete();
            $table->boolean('activo')->default(true);
            $table->foreignId('creado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('desactivado_en')->nullable();
            $table->foreignId('desactivado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamps();
            $table->index('activo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operadores_plataforma');
    }
};
