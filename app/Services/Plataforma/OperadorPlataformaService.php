<?php

declare(strict_types=1);

namespace App\Services\Plataforma;

use App\Enums\EstadoUsuario;
use App\Models\ActivityLog;
use App\Models\OperadorPlataforma;
use App\Models\Organizacion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\ContextoOrganizacion;
use App\Support\Organizacion\PortalOrganizacion;
use App\Support\Plataforma\PermisosPlataforma;
use App\Support\Roles\PlantillasRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Operadores de plataforma (equipo de la instalación) administrados desde el
 * Centro de Control. Proceso PRIVADO y distinto de la invitación a una
 * organización: no hay registro público ni solicitud automática; solo un
 * operador con `operadores.gestionar` da de alta, cambia permisos, habilita o
 * deshabilita. Cada cambio queda en la bitácora de plataforma.
 */
final class OperadorPlataformaService
{
    public function __construct(private readonly ContextoOrganizacion $contexto)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listar(): array
    {
        return OperadorPlataforma::query()->with(['usuario:id,uuid,nombre,email,estado,ultimo_acceso,two_factor_secret,two_factor_confirmado_at', 'creador:id,nombre'])
            ->orderByDesc('activo')->orderBy('id')->get()
            ->map(fn (OperadorPlataforma $o) => $this->describir($o))->values()->all();
    }

    /** @return array<string, mixed> */
    public function describir(OperadorPlataforma $o): array
    {
        $u = $o->usuario;

        return [
            'uuid' => $u->uuid,
            'nombre' => $u->nombre,
            'email' => $u->email,
            'activo' => $o->activo,
            'cuenta' => $u->estado?->value,
            'dos_factores' => $u->tieneDosFactores(),
            'permisos' => $o->permisos(),
            'creado_en' => $o->created_at?->toIso8601String(),
            'creado_por' => $o->creador?->nombre,
            'ultimo_acceso' => $u->ultimo_acceso?->toIso8601String(),
            'pendiente_de_activar' => $u->ultimo_acceso === null,
            'desactivado_en' => $o->desactivado_en?->toIso8601String(),
        ];
    }

    /**
     * Alta de un operador. Con una cuenta existente se le concede el acceso; sin
     * cuenta, se crea una SIN contraseña utilizable y se le envía el enlace para
     * crearla (el mismo mecanismo seguro de «restablecer contraseña»). En ambos
     * casos deberá activar la verificación en dos pasos antes de usar el panel.
     *
     * @param  list<string>  $permisos
     * @return array{operador: array<string, mixed>, cuenta_nueva: bool}
     */
    public function crear(string $nombre, string $email, array $permisos, Usuario $actor): array
    {
        $email = mb_strtolower(trim($email));
        $permisos = PermisosPlataforma::normalizar($permisos);
        if ($permisos === []) {
            throw ValidationException::withMessages(['permisos' => 'Elige al menos un permiso.']);
        }

        [$operador, $nueva] = DB::transaction(function () use ($nombre, $email, $permisos, $actor) {
            $usuario = Usuario::withTrashed()->where('email', $email)->lockForUpdate()->first();
            if ($usuario !== null && ($usuario->trashed() || $usuario->estado !== EstadoUsuario::Activo)) {
                throw ValidationException::withMessages(['email' => 'Esa cuenta no está activa. Reactívala antes de darle acceso a la plataforma.']);
            }
            $nueva = $usuario === null;
            if ($nueva) {
                $usuario = Usuario::query()->create([
                    'nombre' => trim($nombre), 'email' => $email,
                    // Contraseña aleatoria que nadie conoce: la persona crea la suya con el enlace.
                    'password_hash' => Hash::make(Str::random(64)),
                    'rol_id' => $this->rolMinimo(), 'estado' => EstadoUsuario::Activo->value,
                ]);
            }
            $operador = OperadorPlataforma::query()->where('usuario_id', $usuario->id)->lockForUpdate()->first();
            if ($operador?->activo) {
                throw ValidationException::withMessages(['email' => 'Esa cuenta ya es operador de plataforma.']);
            }
            $operador ??= new OperadorPlataforma(['usuario_id' => $usuario->id]);
            $operador->forceFill([
                'activo' => true, 'permisos' => $permisos, 'creado_por' => $operador->creado_por ?? $actor->id,
                'desactivado_en' => null, 'desactivado_por' => null,
            ])->save();
            $this->registrar($operador, $actor, 'operador_creado', ['permisos' => $permisos, 'cuenta_nueva' => $nueva]);

            return [$operador, $nueva];
        });

        if ($nueva) {
            $this->enviarAcceso($operador->usuario()->firstOrFail());
        }

        return ['operador' => $this->describir($operador->refresh()->load('usuario', 'creador')), 'cuenta_nueva' => $nueva];
    }

    /** @param  list<string>  $permisos */
    public function cambiarPermisos(Usuario $objetivo, array $permisos, Usuario $actor): array
    {
        $permisos = PermisosPlataforma::normalizar($permisos);
        if ($permisos === []) {
            throw ValidationException::withMessages(['permisos' => 'Elige al menos un permiso. Para quitarle el acceso, deshabilítalo.']);
        }

        return DB::transaction(function () use ($objetivo, $permisos, $actor) {
            $operador = $this->operadorDe($objetivo);
            $antes = $operador->permisos();
            if (in_array(PermisosPlataforma::OPERADORES, $antes, true) && !in_array(PermisosPlataforma::OPERADORES, $permisos, true)) {
                $this->exigirOtroGestor($operador, 'quitarle la administración de operadores');
            }
            $operador->forceFill(['permisos' => $permisos])->save();
            $this->registrar($operador, $actor, 'operador_permisos_cambiados', ['antes' => $antes, 'despues' => $permisos]);

            return $this->describir($operador->refresh()->load('usuario', 'creador'));
        });
    }

    public function cambiarActivo(Usuario $objetivo, bool $activo, Usuario $actor): array
    {
        return DB::transaction(function () use ($objetivo, $activo, $actor) {
            $operador = $this->operadorDe($objetivo);
            if (!$activo && (int) $operador->usuario_id === (int) $actor->id) {
                throw ValidationException::withMessages(['operador' => 'No puedes deshabilitar tu propio acceso. Pídeselo a otro operador.']);
            }
            if ($operador->activo === $activo) {
                return $this->describir($operador->load('usuario', 'creador'));
            }
            if (!$activo && in_array(PermisosPlataforma::OPERADORES, $operador->permisos(), true)) {
                $this->exigirOtroGestor($operador, 'deshabilitarlo');
            }
            $operador->forceFill($activo
                ? ['activo' => true, 'desactivado_en' => null, 'desactivado_por' => null]
                : ['activo' => false, 'desactivado_en' => now(), 'desactivado_por' => $actor->id])->save();
            $this->registrar($operador, $actor, $activo ? 'operador_habilitado' : 'operador_deshabilitado', []);

            return $this->describir($operador->refresh()->load('usuario', 'creador'));
        });
    }

    /**
     * Reenvía el correo de bienvenida (enlace nuevo para crear la contraseña). Solo a una
     * cuenta que nunca ha iniciado sesión: una cuenta en uso recupera su contraseña sola.
     */
    public function reenviarAcceso(Usuario $objetivo, Usuario $actor): void
    {
        $operador = OperadorPlataforma::query()->where('usuario_id', $objetivo->id)->where('activo', true)->first()
            ?? throw ValidationException::withMessages(['operador' => 'Ese operador no está habilitado.']);
        if ($objetivo->ultimo_acceso !== null) {
            throw ValidationException::withMessages(['operador' => 'Esa cuenta ya se usó: si olvidó su contraseña, que use «¿Olvidaste tu contraseña?» en el inicio de sesión.']);
        }
        $this->enviarAcceso($objetivo);
        $this->registrar($operador, $actor, 'operador_acceso_reenviado', []);
    }

    private function enviarAcceso(Usuario $usuario): void
    {
        $org = $this->instalacion();
        $this->contexto->ejecutarEn($org, function () use ($usuario, $org) {
            $token = Password::broker()->createToken($usuario);
            $usuario->notify(new \App\Notifications\AccesoOperadorNotification($token, $org->nombre, $org->slug));
        });
    }

    private function operadorDe(Usuario $usuario): OperadorPlataforma
    {
        return OperadorPlataforma::query()->where('usuario_id', $usuario->id)->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['operador' => 'Esa cuenta no es operador de plataforma.']);
    }

    /** Siempre debe quedar al menos un operador activo que pueda administrar operadores. */
    private function exigirOtroGestor(OperadorPlataforma $operador, string $accion): void
    {
        $otros = OperadorPlataforma::query()->where('activo', true)->whereKeyNot($operador->id)->get()
            ->filter(fn (OperadorPlataforma $o) => in_array(PermisosPlataforma::OPERADORES, $o->permisos(), true))->count();
        if ($otros === 0) {
            throw ValidationException::withMessages(['operador' => "Es el único que administra operadores: no se puede {$accion}."]);
        }
    }

    private function instalacion(): Organizacion
    {
        return Organizacion::query()->where('slug', PortalOrganizacion::INSTALACION)->firstOrFail();
    }

    /** Columna heredada `usuarios.rol_id` (obligatoria): el rol de menor privilegio; NO da membresía. */
    private function rolMinimo(): int
    {
        return (int) Rol::query()->where('organizacion_id', $this->instalacion()->id)->where('clave_sistema', PlantillasRoles::CONSULTA)->value('id');
    }

    private function registrar(OperadorPlataforma $operador, Usuario $actor, string $evento, array $detalle): void
    {
        $this->contexto->comoPlataforma(fn () => ActivityLog::registrar([
            'entidad' => 'operadores_plataforma', 'entidad_id' => $operador->id, 'usuario_id' => $actor->id, 'accion' => 'update',
            'cambios' => ['evento' => $evento, 'operador' => $operador->usuario?->uuid] + $detalle, 'created_at' => now(),
        ]));
    }
}
