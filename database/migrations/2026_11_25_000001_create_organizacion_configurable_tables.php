<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Plataforma configurable (docs/plataforma/arquitectura-configurable.md).
 *
 * Migración ADITIVA: no elimina ni renombra columnas, no borra registros y no
 * cambia identificadores. Sobre los datos actuales:
 *  - crea UNA organización con la identidad de UPTex (valores iniciales);
 *  - si la instalación ya tiene usuarios, la marca como configurada para que el
 *    asistente inicial NO aparezca en instalaciones que ya operan;
 *  - los módulos sin fila se consideran ACTIVOS (nada cambia al migrar);
 *  - departamentos gana jerarquía opcional (parent_id) y tipo de unidad; los
 *    registros existentes quedan como unidades raíz activas.
 *
 * Todas las tablas nuevas llevan organizacion_id para que una evolución
 * multi-organización no obligue a rediseñarlas (hoy hay una sola organización).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('organizaciones', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('slug', 60)->unique();
            $table->string('nombre', 160);
            $table->string('nombre_comercial', 160)->nullable();
            $table->string('nombre_sistema', 120);
            $table->string('nombre_corto', 40);
            $table->text('descripcion')->nullable();
            $table->string('tipo', 30)->default('otra');
            $table->string('sector', 80)->nullable();
            $table->string('correo', 160)->nullable();
            $table->string('telefono', 40)->nullable();
            $table->string('direccion', 255)->nullable();
            $table->string('sitio_web', 255)->nullable();
            $table->foreignId('responsable_seguridad_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->foreignId('responsable_sgsi_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('zona_horaria', 64)->default('America/Mexico_City');
            $table->string('formato_fecha', 20)->default('d/m/Y');
            // Preferencias con claves conocidas y validadas (OrganizacionService::PREFERENCIAS).
            $table->json('preferencias')->nullable();
            $table->timestamp('configurada_en')->nullable();
            $table->unsignedTinyInteger('asistente_paso')->default(1);
            $table->timestamps();
        });

        // Versiones de identidad visual: borrador → activa → archivada.
        // Nunca se borran: permiten revertir y auditar cambios de marca.
        Schema::create('organizacion_marcas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organizacion_id')->constrained('organizaciones')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('estado', 12)->default('borrador');
            $table->string('preset', 30)->default('automatica');
            // Colores base validados (#RRGGBB): primario, secundario, acento.
            $table->json('colores');
            // Resultado del análisis del logo (colores detectados y su proporción).
            $table->json('analisis')->nullable();
            // Rutas relativas en el disco privado (branding/<uuid>/...).
            $table->json('logos')->nullable();
            $table->json('marca_agua')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('aplicada_en')->nullable();
            $table->timestamps();
            $table->unique(['organizacion_id', 'version']);
            $table->index(['organizacion_id', 'estado']);
        });

        Schema::create('organizacion_modulos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organizacion_id')->constrained('organizaciones')->cascadeOnDelete();
            $table->string('clave', 40);
            $table->boolean('activo')->default(true);
            $table->foreignId('actualizado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organizacion_id', 'clave']);
        });

        Schema::table('departamentos', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('nombre')->constrained('departamentos')->restrictOnDelete();
            $table->string('tipo_unidad', 30)->nullable()->after('parent_id');
            $table->string('descripcion', 255)->nullable()->after('tipo_unidad');
            $table->boolean('activo')->default(true)->after('descripcion');
            $table->unsignedSmallInteger('orden')->default(0)->after('activo');
        });

        $nombreActual = DB::table('configuracion_sistema')->where('clave', 'nombre_institucion')->value('valor');
        $yaOpera = DB::table('usuarios')->exists();

        DB::table('organizaciones')->insert([
            'uuid' => (string) Str::uuid(),
            'slug' => 'principal',
            'nombre' => $nombreActual ?: 'Universidad Politécnica de Texcoco',
            'nombre_comercial' => null,
            'nombre_sistema' => 'Sistema de Gestión de Seguridad de la Información',
            'nombre_corto' => 'SGSI UPTex',
            'tipo' => 'educativa',
            'zona_horaria' => 'America/Mexico_City',
            'formato_fecha' => 'd/m/Y',
            'configurada_en' => $yaOpera ? now() : null,
            'asistente_paso' => $yaOpera ? 8 : 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('departamentos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['tipo_unidad', 'descripcion', 'activo', 'orden']);
        });
        Schema::dropIfExists('organizacion_modulos');
        Schema::dropIfExists('organizacion_marcas');
        Schema::dropIfExists('organizaciones');
    }
};
