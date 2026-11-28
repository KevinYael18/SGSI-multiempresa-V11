<?php

declare(strict_types=1);

use App\Support\Plataforma\PermisosPlataforma;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Centro de Control: permisos explícitos por operador de plataforma. Aditiva
 * (columna nueva); los operadores existentes conservan TODO lo que ya podían
 * hacer (se les asignan todos los permisos). Rollback: se elimina la columna.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('operadores_plataforma', function (Blueprint $table) {
            $table->json('permisos')->nullable()->after('activo');
        });
        DB::table('operadores_plataforma')->update(['permisos' => json_encode(PermisosPlataforma::todos())]);
    }

    public function down(): void
    {
        Schema::table('operadores_plataforma', function (Blueprint $table) {
            $table->dropColumn('permisos');
        });
    }
};
