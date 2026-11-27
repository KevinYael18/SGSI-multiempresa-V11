<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EstadoUsuario;
use App\Models\ActivityLog;
use App\Models\Usuario;
use App\Services\PerfilService;
use App\Support\ContextoOrganizacion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * PD-06 (diseño §30.1.1): supresión de datos personales SIN borrar la fila.
 * Sustituye nombre, correo y foto por valores seudónimos; cierra sesiones y
 * deja la cuenta suspendida. Ids, membresías, bitácora y accesos de soporte se
 * conservan (la evidencia sigue siendo válida). Procedimiento auditado del
 * operador: exige --operador (uuid de un operador vigente), --motivo y --confirmar.
 */
class SeudonimizarUsuarioCommand extends Command
{
    protected $signature = 'sgsi:seudonimizar-usuario {uuid} {--operador=} {--motivo=} {--confirmar}';

    protected $description = 'Seudonimiza una identidad (supresión de datos personales) conservando la evidencia.';

    public function handle(ContextoOrganizacion $contexto): int
    {
        $usuario = Usuario::query()->withTrashed()->where('uuid', $this->argument('uuid'))->first();
        $operador = Usuario::query()->where('uuid', (string) $this->option('operador'))->first();
        $motivo = trim((string) $this->option('motivo'));
        if ($usuario === null) {
            $this->error('No existe esa identidad.');

            return self::FAILURE;
        }
        if ($operador === null || !$operador->esOperadorPlataforma() || !$operador->tieneDosFactores()) {
            $this->error('--operador debe ser el uuid de un operador de plataforma vigente con 2FA.');

            return self::FAILURE;
        }
        if (mb_strlen($motivo) < 10) {
            $this->error('--motivo es obligatorio (al menos 10 caracteres).');

            return self::FAILURE;
        }
        if ($usuario->is($operador)) {
            $this->error('Un operador no puede seudonimizarse a sí mismo.');

            return self::FAILURE;
        }
        if (!$this->option('confirmar')) {
            $this->warn("[simulación] Se seudonimizaría la identidad #{$usuario->id}: nombre, correo y foto; sesiones cerradas; cuenta suspendida. Añade --confirmar.");

            return self::SUCCESS;
        }

        DB::transaction(function () use ($usuario, $operador, $motivo, $contexto) {
            $foto = PerfilService::ubicacionFoto($usuario);
            $usuario->forceFill([
                'nombre' => "Persona seudonimizada #{$usuario->id}",
                'email' => "seudonimizado+{$usuario->uuid}@invalid.invalid",
                'password_hash' => Hash::make(Str::random(64)),
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmado_at' => null,
                'foto_perfil_path' => null,
                'estado' => EstadoUsuario::Suspendido->value, 'suspendido_at' => now(), 'suspendido_por' => $operador->id,
                'motivo_suspension' => 'Datos personales suprimidos (seudonimización).',
            ])->save();
            DB::table(config('session.table', 'sessions'))->where('user_id', $usuario->id)->delete();
            $usuario->tokens()->delete();
            app(\App\Services\Plataforma\AccesoSoporteService::class)->revocarPorPersona($usuario->id, null, 'identidad_seudonimizada');
            if ($foto !== null) {
                Storage::disk($foto[0])->delete($foto[1]);
            }
            $contexto->comoPlataforma(fn () => ActivityLog::registrar([
                'entidad' => 'usuarios', 'entidad_id' => $usuario->id, 'usuario_id' => $operador->id, 'accion' => 'update',
                'cambios' => ['evento' => 'identidad_seudonimizada', 'motivo' => $motivo], 'created_at' => now(),
            ]));
        });
        $this->info("Identidad #{$usuario->id} seudonimizada.");

        return self::SUCCESS;
    }
}
