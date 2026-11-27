<?php

declare(strict_types=1);

namespace App\Services\Organizacion;

use App\Models\Organizacion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Support\Roles\PlantillasRoles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Copia las plantillas de roles (PlantillasRoles) a una organización
 * (multiempresa F2, ADR-03): cada organización tiene SUS roles, que puede
 * personalizar sin afectar a las demás. Idempotente: no duplica ni altera roles
 * ya instalados (se identifican por clave_sistema).
 */
class InstaladorRolesOrganizacion
{
    /** @return Collection<string, Rol> roles por clave_sistema */
    public function instalar(Organizacion $organizacion): Collection
    {
        return DB::transaction(function () use ($organizacion) {
            $roles = collect();
            foreach (PlantillasRoles::PLANTILLAS as $clave => $plantilla) {
                $rol = Rol::query()->deOrganizacion($organizacion->id)->conClave($clave)->first();
                if ($rol === null) {
                    $rol = new Rol(['nombre' => $plantilla['nombre']]);
                    $rol->forceFill(['organizacion_id' => $organizacion->id, 'clave_sistema' => $clave])->save();
                    $rol->permisos()->sync($this->permisosDe($plantilla['permisos']));
                }
                $roles[$clave] = $rol;
            }

            return $roles;
        });
    }

    /**
     * Ids de permiso de un patrón de plantilla ('*', 'modulo.*', '*.accion' o clave exacta).
     *
     * @param  string|list<string>  $patrones
     * @return list<int>
     */
    private function permisosDe(string|array $patrones): array
    {
        if ($patrones === '*') {
            return Permiso::query()->pluck('id')->all();
        }
        $ids = collect();
        foreach ((array) $patrones as $patron) {
            $consulta = Permiso::query();
            if (str_ends_with($patron, '.*')) {
                $consulta->where('modulo', substr($patron, 0, -2));
            } elseif (str_starts_with($patron, '*.')) {
                $consulta->where('clave', 'like', '%.' . substr($patron, 2));
            } else {
                $consulta->where('clave', $patron);
            }
            $ids = $ids->merge($consulta->pluck('id'));
        }

        return $ids->unique()->values()->all();
    }
}
