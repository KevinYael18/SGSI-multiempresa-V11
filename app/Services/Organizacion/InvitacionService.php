<?php

declare(strict_types=1);

namespace App\Services\Organizacion;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoUsuario;
use App\Models\Invitacion;
use App\Models\Membresia;
use App\Models\Organizacion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Notifications\InvitacionOrganizacionNotification;
use App\Support\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Invitaciones a una organización (multiempresa F2, MT-05, diseño §11.2, MEM-01).
 *
 * - La respuesta al invitar es SIEMPRE la misma: no revela si la cuenta existe
 *   ni si ya es miembro.
 * - El rol debe ser de la organización (servicio + FK compuesta).
 * - Aceptar exige el MISMO correo: sesión iniciada con esa cuenta, o crear la
 *   cuenta si no existe. Volver a invitar a una persona revocada reactiva la
 *   MISMA fila de membresía.
 */
class InvitacionService
{
    public function __construct(private readonly MembresiaService $membresias)
    {
    }

    public function invitar(Organizacion $organizacion, string $email, Rol $rol, Usuario $actor): void
    {
        if ((int) $rol->organizacion_id !== (int) $organizacion->id) {
            throw ValidationException::withMessages(['rol_id' => 'El rol seleccionado no pertenece a esta organización.']);
        }
        $email = mb_strtolower(trim($email));

        DB::transaction(function () use ($organizacion, $email, $rol, $actor) {
            $existente = Usuario::query()->where('email', $email)->first();
            $yaEsMiembro = $existente !== null && Membresia::query()->where('organizacion_id', $organizacion->id)
                ->where('usuario_id', $existente->id)->where('estado', EstadoMembresia::Activa->value)->exists();
            if ($yaEsMiembro) {
                return; // misma respuesta para quien invita; no se envía nada
            }
            // Una sola invitación vigente por correo y organización: las anteriores se revocan.
            Invitacion::query()->where('organizacion_id', $organizacion->id)->where('email', $email)
                ->whereNull('aceptada_en')->whereNull('revocada_en')
                ->update(['revocada_en' => now(), 'revocada_por' => $actor->id]);

            $token = bin2hex(random_bytes(40));
            $invitacion = Invitacion::query()->create([
                'organizacion_id' => $organizacion->id, 'email' => $email, 'rol_id' => $rol->id,
                'token_hash' => hash('sha256', $token), 'expira_en' => now()->addDays(Invitacion::DIAS_VIGENCIA),
                'creada_por' => $actor->id,
            ]);
            Bitacora::registrar('organizaciones', $organizacion->id, $actor->id, 'update', [
                'evento' => 'invitacion_creada', 'invitacion' => $invitacion->uuid, 'rol_id' => $rol->id,
            ]);
            Notification::route('mail', $email)->notify(new InvitacionOrganizacionNotification($token, $organizacion->nombre, $rol->nombre));
        });
    }

    public function revocar(Invitacion $invitacion, Usuario $actor): void
    {
        if (!$invitacion->vigente()) {
            return;
        }
        $invitacion->forceFill(['revocada_en' => now(), 'revocada_por' => $actor->id])->save();
        Bitacora::registrar('organizaciones', (int) $invitacion->organizacion_id, $actor->id, 'update', [
            'evento' => 'invitacion_revocada', 'invitacion' => $invitacion->uuid,
        ]);
    }

    /** Invitación vigente a partir del token del correo, o excepción genérica. */
    public function porToken(string $token): Invitacion
    {
        $invitacion = Invitacion::query()->with(['organizacion', 'rol'])->where('token_hash', hash('sha256', $token))->first();
        if ($invitacion === null || $invitacion->organizacion === null) {
            throw ValidationException::withMessages(['token' => 'La invitación no es válida, ya se usó, se revocó o venció.']);
        }
        // Quien tiene el enlace ya conoce la invitación: se le dice exactamente qué pasó.
        if ($invitacion->aceptada_en !== null) {
            throw ValidationException::withMessages(['token' => 'Esta invitación ya se aceptó. Inicia sesión con tu cuenta para entrar.']);
        }
        if ($invitacion->revocada_en !== null) {
            $hayMasReciente = Invitacion::query()->where('organizacion_id', $invitacion->organizacion_id)->where('email', $invitacion->email)
                ->whereKeyNot($invitacion->id)->whereNull('aceptada_en')->whereNull('revocada_en')->where('expira_en', '>', now())->exists();
            throw ValidationException::withMessages(['token' => $hayMasReciente
                ? 'Este enlace se reemplazó por una invitación más reciente. Abre el último correo de invitación que recibiste.'
                : 'Esta invitación se canceló. Pide a quien te invitó que te envíe una nueva.']);
        }
        if (!$invitacion->vigente()) {
            throw ValidationException::withMessages(['token' => 'Esta invitación venció. Pide a quien te invitó que te la reenvíe.']);
        }
        // La invitación es válida, pero la organización aún no admite miembros: se dice
        // con claridad (solo lo ve quien tiene el enlace) y el MISMO enlace servirá después.
        if (!$invitacion->organizacion->esOperable()) {
            throw ValidationException::withMessages(['token' => $invitacion->organizacion->estado === \App\Enums\EstadoOrganizacion::EnConfiguracion
                ? "La organización «{$invitacion->organizacion->nombre}» aún no está activa. Cuando el administrador de la plataforma la active, este mismo enlace funcionará."
                : "La organización «{$invitacion->organizacion->nombre}» no está disponible por ahora. Contacta al administrador de la plataforma."]);
        }

        return $invitacion;
    }

    /** Aceptación con la sesión de la MISMA cuenta a la que se invitó. */
    public function aceptar(string $token, Usuario $usuario): Membresia
    {
        return DB::transaction(function () use ($token, $usuario) {
            $invitacion = $this->porToken($token);
            if (mb_strtolower($usuario->email) !== $invitacion->email) {
                throw ValidationException::withMessages(['token' => 'Esta invitación es para otro correo. Inicia sesión con la cuenta invitada.']);
            }

            return $this->completar($invitacion, $usuario);
        });
    }

    /** Aceptación creando la cuenta, solo si el correo invitado aún no tiene cuenta. */
    public function registrarYAceptar(string $token, string $nombre, string $password): Usuario
    {
        return DB::transaction(function () use ($token, $nombre, $password) {
            $invitacion = $this->porToken($token);
            $existente = Usuario::withTrashed()->where('email', $invitacion->email)->lockForUpdate()->first();
            if ($existente !== null && !$this->cuentaSinEstrenar($existente)) {
                throw ValidationException::withMessages(['token' => 'Ya existe una cuenta con este correo: inicia sesión para aceptar la invitación. Si no recuerdas tu contraseña, usa «¿Olvidaste tu contraseña?».']);
            }
            if ($existente !== null) {
                // Cuenta creada por otra vía (p. ej. alta de operador) que su dueño nunca usó: el enlace
                // llegó a su correo (igual que un restablecimiento), así que aquí crea su contraseña.
                $existente->forceFill(['password_hash' => Hash::make($password), 'ultimo_acceso' => now()])->save();
                Bitacora::registrar('usuarios', $existente->id, $existente->id, 'update', ['evento' => 'password_creada_por_invitacion']);
                $this->completar($invitacion, $existente);

                return $existente;
            }
            $usuario = Usuario::query()->create([
                'nombre' => $nombre, 'email' => $invitacion->email, 'password_hash' => Hash::make($password),
                'rol_id' => $invitacion->rol_id, 'estado' => EstadoUsuario::Activo->value,
            ]);
            $usuario->forceFill(['ultimo_acceso' => now()])->save();
            $this->completar($invitacion, $usuario);

            return $usuario;
        });
    }

    /** Cuenta activa que su dueño aún no ha usado (nunca inició sesión) y sin 2FA. */
    private function cuentaSinEstrenar(Usuario $usuario): bool
    {
        return !$usuario->trashed() && $usuario->estado === EstadoUsuario::Activo
            && $usuario->ultimo_acceso === null && !$usuario->tieneDosFactores();
    }

    /** ¿Tiene esta persona una invitación vigente a esa organización? (para entrar por su portal y aceptarla). */
    public static function tieneInvitacionVigente(Usuario $usuario, Organizacion $organizacion): bool
    {
        return Invitacion::query()->where('organizacion_id', $organizacion->id)->where('email', mb_strtolower($usuario->email))
            ->whereNull('aceptada_en')->whereNull('revocada_en')->where('expira_en', '>', now())->exists();
    }

    private function completar(Invitacion $invitacion, Usuario $usuario): Membresia
    {
        $existente = Membresia::query()->where('organizacion_id', $invitacion->organizacion_id)->where('usuario_id', $usuario->id)->lockForUpdate()->first();
        if ($existente !== null) {
            // Se reactiva la MISMA fila (sin duplicados); el rol es el de la invitación.
            $membresia = $this->membresias->reactivarPorInvitacion($existente, $invitacion->rol);
        } else {
            $membresia = $this->membresias->crear($usuario, $invitacion->organizacion, $invitacion->rol);
        }
        $invitacion->forceFill(['aceptada_en' => now(), 'aceptada_por' => $usuario->id])->save();
        Bitacora::registrar('organizaciones', (int) $invitacion->organizacion_id, $usuario->id, 'update', [
            'evento' => 'invitacion_aceptada', 'invitacion' => $invitacion->uuid, 'membresia_reactivada' => $existente !== null,
        ]);
        // Centro de Control: la incorporación del administrador de una organización también
        // consta en la bitácora de plataforma (solo metadatos: ni correo ni datos de la cuenta).
        if ($invitacion->rol?->clave_sistema === \App\Support\Roles\PlantillasRoles::ADMINISTRADOR) {
            app(\App\Services\Plataforma\BitacoraPlataforma::class)->organizacion($invitacion->organizacion, $usuario->id, 'invitacion_aceptada');
        }

        return $membresia;
    }
}
