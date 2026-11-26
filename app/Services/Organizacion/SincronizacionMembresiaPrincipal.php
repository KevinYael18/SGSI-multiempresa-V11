<?php

declare(strict_types=1);

namespace App\Services\Organizacion;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoUsuario;
use App\Models\Membresia;
use App\Models\Organizacion;
use App\Models\Usuario;

/**
 * Multiempresa · F1 (ADR-24): mantiene el invariante «cada usuario tiene una
 * membresía en la organización principal con el mismo rol y un estado
 * equivalente» mientras `usuarios.rol_id` y `usuarios.estado` sigan siendo la
 * fuente de la autorización.
 *
 * Se invoca desde los eventos de App\Models\Usuario, que guarda dentro de una
 * transacción: si la membresía no puede escribirse, tampoco se guarda el
 * usuario. Cubre todos los caminos de alta y cambio por Eloquent (gestión de
 * cuentas, comandos, seeders y factories).
 *
 * Desaparece en la F2, cuando el rol y el estado de cada organización vivan
 * solo en la membresía (diseño §11.1, §11.4).
 */
class SincronizacionMembresiaPrincipal
{
    public function alCrear(Usuario $usuario): void
    {
        $organizacion = $this->organizacionPrincipal();
        if ($organizacion === null) {
            return; // instalación sin organización (no ocurre: la crea la migración de 2026-11-25)
        }

        Membresia::query()->firstOrCreate(
            ['organizacion_id' => $organizacion->id, 'usuario_id' => $usuario->id],
            ['rol_id' => $usuario->rol_id, 'activada_en' => now()] + $this->camposDeEstado($usuario),
        );
    }

    public function alActualizar(Usuario $usuario): void
    {
        $organizacion = $this->organizacionPrincipal();
        if ($organizacion === null) {
            return;
        }

        /** @var Membresia|null $membresia */
        $membresia = Membresia::query()
            ->where('organizacion_id', $organizacion->id)
            ->where('usuario_id', $usuario->id)
            ->lockForUpdate()
            ->first();

        if ($membresia === null) {
            $this->alCrear($usuario);

            return;
        }

        $cambios = ['rol_id' => $usuario->rol_id];
        // Una membresía revocada (posible desde la F2) no se reactiva por un cambio de la cuenta.
        if ($membresia->estado !== EstadoMembresia::Revocada) {
            $cambios += $this->camposDeEstado($usuario);
        }
        $membresia->fill($cambios)->save();
    }

    /** @return array<string, mixed> */
    private function camposDeEstado(Usuario $usuario): array
    {
        if ($usuario->estado === EstadoUsuario::Suspendido) {
            return [
                'estado' => EstadoMembresia::Suspendida,
                'suspendida_en' => $usuario->suspendido_at ?? now(),
                'suspendida_por' => $usuario->suspendido_por,
                'motivo' => $usuario->motivo_suspension,
            ];
        }

        return ['estado' => EstadoMembresia::Activa, 'suspendida_en' => null, 'suspendida_por' => null, 'motivo' => null];
    }

    private function organizacionPrincipal(): ?Organizacion
    {
        return Organizacion::query()->where('slug', 'principal')->first();
    }
}
