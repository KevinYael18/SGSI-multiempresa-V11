<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EstadoUsuario;
use App\Models\OperadorPlataforma;
use App\Models\Usuario;
use App\Support\Bitacora;
use Illuminate\Console\Command;

/**
 * Alta de un operador de plataforma (multiempresa F2, ADR-04, ADR-21, PD-02).
 *
 * Solo desde la consola del servidor. Exige una cuenta ACTIVA con 2FA
 * CONFIRMADA (el operador no puede existir sin ella). PD-02: la plataforma
 * debe tener al menos DOS operadores activos para que uno pueda ejecutar la
 * recuperación asistida de la 2FA del otro; con menos se avisa.
 */
class CrearOperadorCommand extends Command
{
    protected $signature = 'sgsi:crear-operador {email : correo de una cuenta existente con 2FA confirmada}';

    protected $description = 'Da de alta (o reactiva) un operador de plataforma. Exige 2FA confirmada.';

    public function handle(): int
    {
        $usuario = Usuario::query()->where('email', (string) $this->argument('email'))->first();
        if ($usuario === null || $usuario->estado !== EstadoUsuario::Activo) {
            $this->error('No existe una cuenta activa con ese correo.');

            return self::FAILURE;
        }
        if (!$usuario->tieneDosFactores()) {
            $this->error('La cuenta no tiene la verificación en dos pasos confirmada. Debe activarla en «Mi perfil» antes de ser operador (ADR-21).');

            return self::FAILURE;
        }

        $operador = OperadorPlataforma::query()->firstOrNew(['usuario_id' => $usuario->id]);
        // Alta desde la consola del servidor (arranque del equipo): todos los permisos del Centro de
        // Control. Una reactivación conserva los permisos que ya tenía.
        $operador->forceFill([
            'activo' => true, 'desactivado_en' => null, 'desactivado_por' => null,
            'permisos' => $operador->exists && $operador->permisos !== null ? $operador->permisos : \App\Support\Plataforma\PermisosPlataforma::todos(),
        ])->save();
        Bitacora::registrar('operadores_plataforma', $operador->id, null, 'create', [
            'evento' => 'operador_plataforma_activado', 'usuario_id' => $usuario->id, 'origen' => 'consola',
        ]);
        $this->info("Operador de plataforma activo: {$usuario->email}.");

        $activos = OperadorPlataforma::activos();
        if ($activos < 2) {
            $this->warn("Hay {$activos} operador(es) activo(s). PD-02 exige al menos 2: si el único operador pierde su 2FA y sus códigos, solo queda el comando sgsi:recuperar-2fa-operador.");
        }

        return self::SUCCESS;
    }
}
