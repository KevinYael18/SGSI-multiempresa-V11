<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Usuario;

class UsuarioPolicy
{
    public function viewAny(Usuario $actor): bool
    {
        return $actor->tienePermiso('usuarios.ver');
    }

    public function update(Usuario $actor, Usuario $objetivo): bool
    {
        // Un rol al que se le delegue `usuarios.editar` no puede tocar cuentas de
        // Administrador (cambiar su correo o contraseña = tomar la cuenta).
        // El Administrador pasa por Gate::before.
        return $actor->tienePermiso('usuarios.editar') && !self::esAdministrador($objetivo);
    }

    /**
     * Solo un administrador de la organización puede otorgar el rol de
     * administrador (escalamiento vertical). Por clave_sistema, nunca por nombre.
     * Que el rol sea DE la organización activa lo valida la request (y la FK compuesta).
     */
    public static function puedeAsignarRol(Usuario $actor, mixed $rolId): bool
    {
        if ($rolId === null || $rolId === '' || $actor->esAdministradorDeOrganizacion()) {
            return true;
        }

        return \App\Models\Rol::query()->whereKey($rolId)->value('clave_sistema') !== \App\Support\Roles\PlantillasRoles::ADMINISTRADOR;
    }

    /** ¿La persona es administradora EN LA ORGANIZACIÓN ACTIVA? (rol de su membresía allí). */
    public static function esAdministrador(Usuario $usuario): bool
    {
        $organizacionId = app(\App\Support\ContextoOrganizacion::class)->id();

        return (bool) $usuario->membresiaEn($organizacionId)?->rol?->esAdministrador();
    }

    public function suspender(Usuario $actor, Usuario $objetivo): bool
    {
        return $actor->tienePermiso('usuarios.suspender') && $actor->id !== $objetivo->id;
    }
}