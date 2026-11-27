<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · MT-14: app móvil (APK) PROPIA de cada organización. La publica el
 * operador de la plataforma; solo los miembros de esa organización la ven y descargan.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('organizacion_apps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organizacion_id')->constrained('organizaciones')->restrictOnDelete();
            $t->string('plataforma', 20)->default('android');
            $t->string('version', 30);
            $t->string('ruta', 255);
            $t->char('sha256', 64);
            $t->unsignedBigInteger('tamano_bytes');
            $t->foreignId('publicada_por')->constrained('usuarios')->restrictOnDelete();
            $t->boolean('vigente')->default(true);
            $t->timestamps();
            $t->index(['organizacion_id', 'plataforma', 'vigente']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizacion_apps');
    }
};
