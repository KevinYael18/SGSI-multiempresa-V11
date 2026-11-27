<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\OperadorPlataforma;
use App\Models\Usuario;
use App\Support\Bitacora;
use Illuminate\Console\Command;

/**
 * Último recurso de PD-02 (multiempresa F2, ADR-21): desactiva la 2FA de un
 * OPERADOR de plataforma que perdió su app y sus códigos cuando no hay otro
 * operador que ejecute la recuperación asistida.
 *
 * - Solo con acceso a la consola del servidor (no existe por la API).
 * - Solo para operadores: la 2FA de cualquier otra persona se recupera por la
 *   vía asistida (correo + atestación + 24 h + operador).
 * - Motivo obligatorio y confirmación explícita; queda en la bitácora.
 * - El operador queda SIN 2FA: no puede usar /plataforma/* hasta enrolarse de nuevo.
 */
class RecuperarDosFactoresOperadorCommand extends Command
{
    protected $signature = 'sgsi:recuperar-2fa-operador
        {email : correo del operador}
        {--motivo= : motivo (obligatorio, mínimo 20 caracteres)}
        {--force : no pedir confirmación interactiva}';

    protected $description = 'Último recurso (PD-02): desactiva la 2FA de un operador de plataforma. Auditado.';

    public function handle(): int
    {
        $usuario = Usuario::query()->where('email', (string) $this->argument('email'))->first();
        if ($usuario === null || !OperadorPlataforma::query()->where('usuario_id', $usuario->id)->exists()) {
            $this->error('Ese correo no corresponde a un operador de plataforma. Para otras cuentas use la recuperación asistida.');

            return self::FAILURE;
        }
        $motivo = trim((string) $this->option('motivo'));
        if (mb_strlen($motivo) < 20) {
            $this->error('Indique --motivo con al menos 20 caracteres.');

            return self::FAILURE;
        }
        if (!$usuario->tieneDosFactores()) {
            $this->info('La cuenta ya no tiene la verificación en dos pasos activa.');

            return self::SUCCESS;
        }
        if (!$this->option('force') && !$this->confirm("¿Desactivar la 2FA del operador {$usuario->email}? Deberá enrolarse de nuevo.")) {
            $this->warn('Cancelado.');

            return self::FAILURE;
        }

        $usuario->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmado_at' => null,
            'two_factor_ultimo_paso' => null,
        ])->save();

        Bitacora::registrar('usuarios', $usuario->id, null, 'update', [
            'evento' => '2fa_operador_recuperada_por_consola',
            'motivo' => $motivo,
            'operadores_activos' => OperadorPlataforma::activos(),
            'origen' => 'consola',
        ]);
        $this->info('2FA desactivada. El operador debe enrolarse de nuevo antes de usar las funciones de plataforma.');

        return self::SUCCESS;
    }
}
