<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · F2 · MT-05 (diseño §11.2, ADR-24, ADR-25).
 *
 * Invitaciones a una organización. El token solo viaja en el correo; aquí se
 * guarda su SHA-256. El rol se valida con FK COMPUESTA desde la creación: debe
 * ser de la misma organización. Personas en RESTRICT.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('organizacion_invitaciones', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organizacion_id')->constrained('organizaciones')->restrictOnDelete();
            $table->string('email', 150);
            $table->unsignedBigInteger('rol_id');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expira_en');
            $table->timestamp('aceptada_en')->nullable();
            $table->foreignId('aceptada_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('revocada_en')->nullable();
            $table->foreignId('revocada_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('creada_por')->constrained('usuarios')->restrictOnDelete();
            $table->timestamps();

            $table->foreign(['organizacion_id', 'rol_id'], 'invitaciones_org_rol_foreign')
                ->references(['organizacion_id', 'id'])->on('roles')->restrictOnDelete();
            $table->index(['organizacion_id', 'email'], 'invitaciones_org_email_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizacion_invitaciones');
    }
};
