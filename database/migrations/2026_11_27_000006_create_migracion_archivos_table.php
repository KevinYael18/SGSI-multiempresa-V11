<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · F6 · MT-11: tabla de equivalencias de la migración de archivos
 * (plan F6: «copiar → hash → actualizar ruta; tabla de equivalencias»). Permite
 * revertir `path_storage` / `foto_perfil_path` a la ruta original. Es de la
 * PLATAFORMA (solo consola), no de una organización.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('migracion_archivos', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 30); // evidencia | documento_version | foto_perfil | huerfano_publico
            $t->string('tabla', 64)->nullable();
            $t->unsignedBigInteger('registro_id')->nullable();
            $t->string('disco_origen', 30);
            $t->string('ruta_origen', 255);
            $t->string('disco_destino', 30);
            $t->string('ruta_destino', 255);
            $t->char('sha256', 64);
            $t->unsignedBigInteger('tamano_bytes');
            $t->string('respaldo_publico', 255)->nullable(); // copia privada del original público (fotos)
            $t->string('estado', 12)->default('copiado'); // copiado | revertido
            $t->timestamps();
            $t->index(['tabla', 'registro_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('migracion_archivos');
    }
};
