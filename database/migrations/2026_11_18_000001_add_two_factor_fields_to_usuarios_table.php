<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verificación en dos pasos (TOTP) — control A.8.5 «Autenticación segura».
 * Solo columnas opcionales: las cuentas existentes siguen entrando con
 * contraseña hasta que cada usuario active su 2FA desde «Mi perfil».
 *  - two_factor_secret: secreto TOTP, cifrado con APP_KEY (cast `encrypted`).
 *  - two_factor_recovery_codes: hashes SHA-256 de los códigos de un solo uso.
 *  - two_factor_confirmado_at: NULL = 2FA no activo (o activación sin confirmar).
 *  - two_factor_ultimo_paso: último paso TOTP aceptado (evita reusar un código).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            if (!Schema::hasColumn('usuarios', 'two_factor_secret')) {
                $table->text('two_factor_secret')->nullable()->after('password_hash');
                $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
                $table->dateTime('two_factor_confirmado_at')->nullable()->after('two_factor_recovery_codes');
                $table->unsignedBigInteger('two_factor_ultimo_paso')->nullable()->after('two_factor_confirmado_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmado_at', 'two_factor_ultimo_paso']);
        });
    }
};
