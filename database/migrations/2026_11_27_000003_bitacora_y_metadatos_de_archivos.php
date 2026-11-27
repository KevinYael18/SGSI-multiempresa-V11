<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa · F4 · MT-08 (diseño §25, §25.1, I-10; ADR-16, ADR-19).
 * - `activity_log`: ámbito (organizacion | plataforma | soporte), origen
 *   (web | api | job | scheduler | consola), acceso_soporte_id (sin FK hasta
 *   MT-13, F9b) y contexto.
 * - `activity_log_red`: IP de origen en tabla SEPARADA y purgable (P-4, I-01).
 * - Metadatos de archivos para validar recuperaciones: `evidencias.tamano_bytes`;
 *   `documento_version.hash_sha256`, `mime_type`, `tamano_bytes`. Se rellenan
 *   SOLO para archivos presentes con `sgsi:completar-metadatos-archivos`;
 *   A1–A7 (ausentes) quedan en NULL.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $t) {
            $t->string('ambito', 20)->default('organizacion')->after('organizacion_id');
            $t->string('origen', 20)->default('web')->after('ambito');
            $t->unsignedBigInteger('acceso_soporte_id')->nullable()->after('origen');
            $t->json('contexto')->nullable()->after('cambios');
            $t->index(['organizacion_id', 'created_at'], 'activity_log_org_fecha_index');
            $t->index(['organizacion_id', 'entidad', 'entidad_id'], 'activity_log_org_entidad_index');
            $t->index('acceso_soporte_id');
        });

        Schema::create('activity_log_red', function (Blueprint $t) {
            $t->unsignedBigInteger('activity_log_id')->primary();
            $t->string('ip', 45);
            $t->timestamp('created_at')->index();
            $t->foreign('activity_log_id')->references('id')->on('activity_log')->cascadeOnDelete();
        });

        Schema::table('evidencias', fn (Blueprint $t) => $t->unsignedBigInteger('tamano_bytes')->nullable()->after('hash_sha256'));
        Schema::table('documento_version', function (Blueprint $t) {
            $t->char('hash_sha256', 64)->nullable()->after('path_storage');
            $t->string('mime_type', 120)->nullable()->after('hash_sha256');
            $t->unsignedBigInteger('tamano_bytes')->nullable()->after('mime_type');
        });
    }

    public function down(): void
    {
        Schema::table('documento_version', fn (Blueprint $t) => $t->dropColumn(['hash_sha256', 'mime_type', 'tamano_bytes']));
        Schema::table('evidencias', fn (Blueprint $t) => $t->dropColumn('tamano_bytes'));
        Schema::dropIfExists('activity_log_red');
        Schema::table('activity_log', function (Blueprint $t) {
            $t->dropIndex('activity_log_org_fecha_index');
            $t->dropIndex('activity_log_org_entidad_index');
            $t->dropIndex(['acceso_soporte_id']);
            $t->dropColumn(['ambito', 'origen', 'acceso_soporte_id', 'contexto']);
        });
    }
};
