<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolesPermisosSeeder::class, ClausulasControlesIsoSeeder::class, AmenazasVulnerabilidadesSeeder::class, FeatureFlagsSeeder::class]);

        // Datos de dominio: dentro de la organización principal (multiempresa F5, fail-closed).
        $principal = \App\Models\Organizacion::query()->where('slug', 'principal')->firstOrFail();
        app(\App\Support\ContextoOrganizacion::class)->ejecutarEn($principal, fn () => $this->call([
            DepartamentosUbicacionesSeeder::class,
            MatrizRiesgoSeeder::class,
            UsuariosDemoSeeder::class,
            ConfiguracionSistemaSeeder::class,
        ]));
    }
}