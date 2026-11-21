<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notificaciones push (Web Push): una fila por dispositivo/navegador suscrito.
 *  - endpoint: URL del servicio push del navegador (FCM, Mozilla, Apple…).
 *    Puede superar 255 caracteres, por eso es TEXT y la unicidad se garantiza
 *    con su hash SHA-256 (un mismo dispositivo = una sola fila).
 *  - p256dh / auth: claves públicas del navegador para cifrar el contenido
 *    (RFC 8291); el servicio push nunca ve el texto de la notificación.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_suscripciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->string('p256dh', 255);
            $table->string('auth', 64);
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_suscripciones');
    }
};
