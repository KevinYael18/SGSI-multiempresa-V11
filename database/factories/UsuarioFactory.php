<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

class UsuarioFactory extends Factory
{
    protected $model = Usuario::class;

    public function definition(): array
    {
        return [
            'nombre' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'password_hash' => Hash::make('password'),
            'rol_id' => Rol::factory(),
            'estado' => 'activo',
        ];
    }

    /**
     * Multiempresa F2: cada usuario de fábrica recibe su membresía en la
     * organización de su rol (equivale al backfill de la F1 para los datos
     * existentes). El estado de la membresía sigue al de la cuenta.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Usuario $usuario) {
            $rol = \App\Models\Rol::query()->find($usuario->rol_id);
            if ($rol === null) {
                return;
            }
            $membresia = app(\App\Services\Organizacion\MembresiaService::class)->asegurar($usuario, $rol);
            if (($usuario->estado?->value ?? $usuario->estado) === 'suspendido') {
                $membresia->forceFill(['estado' => \App\Enums\EstadoMembresia::Suspendida])->save();
            }
            // F2 (P-7 / ADR-21): un administrador de organización que opera tiene la 2FA
            // confirmada. Las pruebas del enrolamiento la quitan explícitamente.
            if ($rol->esAdministrador() && $usuario->two_factor_confirmado_at === null) {
                $usuario->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmado_at' => now()])->saveQuietly();
            }
        });
    }
}