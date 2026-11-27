<?php

declare(strict_types=1);

namespace App\Services\Organizacion;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoUsuario;
use App\Models\Membresia;
use App\Models\Organizacion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\Bitacora;
use App\Support\Roles\PlantillasRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Punto ÚNICO de cambio de rol y estado de las membresías (multiempresa F2,
 * P-1 / ADR-15, ADR-24, diseño §11).
 *
 * - El rol debe ser de la MISMA organización (también lo impone la FK compuesta).
 * - Nunca queda una organización sin un administrador con membresía activa.
 * - `usuarios.rol_id` es un ESPEJO heredado de la membresía en la organización
 *   principal (para poder volver al código anterior). Solo se escribe aquí, en la
 *   misma transacción. Deja de usarse cuando se retire la columna (tras la F10).
 * - El estado de la membresía es independiente de la cuenta global
 *   (`usuarios.estado`, que solo cambia el operador de plataforma).
 */
class MembresiaService
{
    /** Alta de la membresía de una identidad en una organización, con un rol de esa organización. */
    public function crear(Usuario $usuario, Organizacion $organizacion, Rol $rol, ?Usuario $actor = null): Membresia
    {
        $this->exigirRolDe($rol, $organizacion->id);

        return DB::transaction(function () use ($usuario, $organizacion, $rol, $actor) {
            $membresia = Membresia::query()->create([
                'organizacion_id' => $organizacion->id,
                'usuario_id' => $usuario->id,
                'rol_id' => $rol->id,
                'estado' => EstadoMembresia::Activa,
                'activada_en' => now(),
            ]);
            $this->reflejarRolHeredado($membresia);
            if ($actor !== null) {
                Bitacora::registrar('usuarios', $usuario->id, $actor->id, 'update', [
                    'evento' => 'membresia_creada', 'organizacion_id' => $organizacion->id, 'rol_id' => $rol->id,
                ]);
            }

            return $membresia;
        });
    }

    /**
     * Procesos del sistema (seeders, `sgsi:crear-admin`, fábricas de pruebas):
     * garantiza que la identidad tenga una membresía ACTIVA con ese rol en la
     * organización del rol. Sin actor humano, sin bitácora de membresía.
     */
    public function asegurar(Usuario $usuario, Rol $rol): Membresia
    {
        return DB::transaction(function () use ($usuario, $rol) {
            $membresia = Membresia::query()->firstOrNew(['organizacion_id' => $rol->organizacion_id, 'usuario_id' => $usuario->id]);
            $membresia->fill(['rol_id' => $rol->id, 'estado' => $membresia->exists ? $membresia->estado : EstadoMembresia::Activa]);
            $membresia->activada_en ??= now();
            $membresia->save();
            $this->reflejarRolHeredado($membresia);

            return $membresia;
        });
    }

    /**
     * Aceptación de una invitación por alguien que ya tuvo membresía (p. ej.
     * revocada): se reactiva la MISMA fila con el rol invitado (diseño §11.1).
     */
    public function reactivarPorInvitacion(Membresia $membresia, Rol $rol): Membresia
    {
        $this->exigirRolDe($rol, (int) $membresia->organizacion_id);

        return DB::transaction(function () use ($membresia, $rol) {
            $membresia->forceFill([
                'rol_id' => $rol->id, 'estado' => EstadoMembresia::Activa, 'activada_en' => now(),
                'suspendida_en' => null, 'suspendida_por' => null, 'revocada_en' => null, 'revocada_por' => null, 'motivo' => null,
            ])->save();
            $this->reflejarRolHeredado($membresia);

            return $membresia;
        });
    }

    public function cambiarRol(Membresia $membresia, Rol $rol, Usuario $actor): Membresia
    {
        $this->exigirRolDe($rol, (int) $membresia->organizacion_id);
        if ((int) $membresia->rol_id === (int) $rol->id) {
            return $membresia;
        }

        return DB::transaction(function () use ($membresia, $rol, $actor) {
            $membresia = Membresia::query()->lockForUpdate()->findOrFail($membresia->id);
            $anterior = $membresia->rol;
            if ($anterior?->esAdministrador() && !$rol->esAdministrador()) {
                $this->exigirOtroAdministrador($membresia, 'rol_id', 'No se puede quitar el rol de administrador al único administrador activo de la organización.');
            }
            $membresia->fill(['rol_id' => $rol->id])->save();
            $this->reflejarRolHeredado($membresia);
            Bitacora::registrar('usuarios', (int) $membresia->usuario_id, $actor->id, 'update', [
                'evento' => 'rol_membresia_cambiado', 'organizacion_id' => (int) $membresia->organizacion_id,
                'rol_id' => ['antes' => $anterior?->id, 'despues' => $rol->id],
            ]);

            // F9b (§30.1.1): si dejó de ser administradora, sus aprobaciones de soporte caen.
            app(\App\Services\Plataforma\AccesoSoporteService::class)->revocarPorPersona((int) $membresia->usuario_id, (int) $membresia->organizacion_id, 'aprobador_no_vigente');

            return $membresia->fresh('rol');
        });
    }

    /** P-1: el administrador suspende la membresía en SU organización; no toca la cuenta global. */
    public function suspender(Membresia $membresia, Usuario $actor, ?string $motivo): Membresia
    {
        $this->exigirOtraPersona($membresia, $actor, 'No puedes suspender tu propia membresía.');

        return $this->cambiarEstado($membresia, $actor, EstadoMembresia::Suspendida, 'membresia_suspendida', $motivo, [
            'suspendida_en' => now(), 'suspendida_por' => $actor->id,
        ]);
    }

    public function reactivar(Membresia $membresia, Usuario $actor): Membresia
    {
        return $this->cambiarEstado($membresia, $actor, EstadoMembresia::Activa, 'membresia_reactivada', null, [
            'suspendida_en' => null, 'suspendida_por' => null, 'revocada_en' => null, 'revocada_por' => null,
            'activada_en' => now(),
        ]);
    }

    /** Revocación: deja de ser miembro (no aparece en el selector); su historia se conserva. */
    public function revocar(Membresia $membresia, Usuario $actor, ?string $motivo): Membresia
    {
        $this->exigirOtraPersona($membresia, $actor, 'No puedes revocar tu propia membresía.');

        return $this->cambiarEstado($membresia, $actor, EstadoMembresia::Revocada, 'membresia_revocada', $motivo, [
            'revocada_en' => now(), 'revocada_por' => $actor->id,
        ]);
    }

    /** Administradores con membresía activa (y cuenta global activa) en una organización. */
    public static function administradoresActivos(int $organizacionId): int
    {
        return Membresia::query()
            ->where('organizacion_id', $organizacionId)
            ->where('estado', EstadoMembresia::Activa->value)
            ->whereHas('rol', fn ($q) => $q->where('clave_sistema', PlantillasRoles::ADMINISTRADOR))
            ->whereHas('usuario', fn ($q) => $q->where('estado', EstadoUsuario::Activo->value))
            ->count();
    }

    /** @param array<string, mixed> $campos */
    private function cambiarEstado(Membresia $membresia, Usuario $actor, EstadoMembresia $nuevo, string $evento, ?string $motivo, array $campos): Membresia
    {
        return DB::transaction(function () use ($membresia, $actor, $nuevo, $evento, $motivo, $campos) {
            $membresia = Membresia::query()->lockForUpdate()->findOrFail($membresia->id);
            $anterior = $membresia->estado;
            if ($anterior === $nuevo) {
                return $membresia;
            }
            if ($nuevo !== EstadoMembresia::Activa && $anterior === EstadoMembresia::Activa && $membresia->rol?->esAdministrador()) {
                $this->exigirOtroAdministrador($membresia, 'usuario', 'No se puede dejar la organización sin un administrador activo.');
            }
            $motivo = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;
            $membresia->forceFill($campos + ['estado' => $nuevo, 'motivo' => $nuevo === EstadoMembresia::Activa ? null : $motivo])->save();

            Bitacora::registrar('usuarios', (int) $membresia->usuario_id, $actor->id, 'update', [
                'evento' => $evento,
                'organizacion_id' => (int) $membresia->organizacion_id,
                'estado' => ['antes' => $anterior->value, 'despues' => $nuevo->value],
                'motivo' => $motivo,
            ]);
            if ($nuevo !== EstadoMembresia::Activa) {
                // F9b (§30.1.1): sin membresía activa no puede seguir aprobando soporte.
                app(\App\Services\Plataforma\AccesoSoporteService::class)->revocarPorPersona((int) $membresia->usuario_id, (int) $membresia->organizacion_id, 'aprobador_no_vigente');
            }

            return $membresia->fresh('rol');
        });
    }

    private function exigirRolDe(Rol $rol, int $organizacionId): void
    {
        if ((int) $rol->organizacion_id !== $organizacionId) {
            throw ValidationException::withMessages(['rol_id' => 'El rol seleccionado no pertenece a esta organización.']);
        }
    }

    private function exigirOtroAdministrador(Membresia $membresia, string $campo, string $mensaje): void
    {
        if (self::administradoresActivos((int) $membresia->organizacion_id) <= 1) {
            throw ValidationException::withMessages([$campo => $mensaje]);
        }
    }

    private function exigirOtraPersona(Membresia $membresia, Usuario $actor, string $mensaje): void
    {
        if ((int) $membresia->usuario_id === (int) $actor->id) {
            throw ValidationException::withMessages(['usuario' => $mensaje]);
        }
    }

    /** Espejo heredado: `usuarios.rol_id` = rol de la membresía en la organización principal. */
    private function reflejarRolHeredado(Membresia $membresia): void
    {
        $principal = Organizacion::query()->where('slug', 'principal')->value('id');
        if ($principal !== null && (int) $membresia->organizacion_id === (int) $principal) {
            Usuario::withTrashed()->whereKey($membresia->usuario_id)->update(['rol_id' => $membresia->rol_id]);
        }
    }
}
