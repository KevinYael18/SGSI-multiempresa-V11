<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

class RolController extends Controller
{
    #[OA\Get(path: '/api/v1/roles', tags: ['Roles'], summary: 'Lista todos los roles con sus permisos asignados')]
    public function index(): JsonResponse
    {
        Gate::authorize('gestionar-roles');

        $roles = Rol::query()->with('permisos')->orderBy('nombre')->get();

        return response()->json([
            'data' => $roles->map(fn ($rol) => [
                'id' => $rol->id,
                'nombre' => $rol->nombre,
                'descripcion' => $rol->descripcion,
                'permisos' => $rol->permisos->pluck('clave'),
            ]),
        ]);
    }

    #[OA\Get(path: '/api/v1/permisos', tags: ['Roles'], summary: 'Catálogo completo de permisos disponibles (para la matriz de edición)')]
    public function permisosDisponibles(): JsonResponse
    {
        Gate::authorize('gestionar-roles');

        return response()->json([
            'data' => Permiso::query()->orderBy('modulo')->orderBy('clave')->get(['id', 'clave', 'modulo']),
        ]);
    }

    #[OA\Put(path: '/api/v1/roles/{rol}', tags: ['Roles'], summary: 'Reemplaza el conjunto completo de permisos de un rol')]
    public function actualizarPermisos(Request $request, Rol $rol): JsonResponse
    {
        Gate::authorize('gestionar-roles');

        if ($rol->nombre === 'Administrador') {
            abort(422, 'El rol Administrador siempre tiene acceso total (Gate::before) y no se gestiona por permisos individuales.');
        }

        $request->validate(['permisos' => ['array'], 'permisos.*' => ['integer', 'exists:permisos,id']]);
        $antes = $rol->permisos()->pluck('clave')->sort()->values()->all();

        $rol->permisos()->sync($request->input('permisos', []));
        $despues = $rol->permisos()->pluck('clave')->sort()->values()->all();

        // Trazabilidad (ISO 27001 A.8.15): un cambio de permisos altera lo que
        // puede hacer cada usuario de ese rol.
        \App\Support\Bitacora::registrar('roles', $rol->id, $request->user()->id, 'update', [
            'evento' => 'permisos_rol_actualizados',
            'agregados' => array_values(array_diff($despues, $antes)),
            'retirados' => array_values(array_diff($antes, $despues)),
        ]);

        return response()->json(['data' => [
            'id' => $rol->id,
            'nombre' => $rol->nombre,
            'permisos' => $rol->permisos()->pluck('clave'),
        ]]);
    }
    /** Roles del sistema: los usan reglas del dashboard y de la seguridad; no se eliminan ni se renombran. */
    private const ROLES_BASE = ['Administrador', 'Auditor', 'Consulta', 'Director', 'Responsable de Activo', 'Responsable SGSI'];

    /**
     * Rol adicional adaptado a la organización (p. ej. «Responsable de riesgos»).
     * Nace con los permisos indicados (mínimo privilegio: sin permisos si no se
     * indica ninguno). Nunca puede llamarse como un rol base, porque
     * «Administrador» recibe acceso total vía Gate::before.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('gestionar-roles');
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[\pL\pN ._-]+$/u', 'unique:roles,nombre', function ($atributo, $valor, $fallar) {
                if (in_array(mb_strtolower(trim((string) $valor)), array_map('mb_strtolower', self::ROLES_BASE), true)) {
                    $fallar('Ese nombre está reservado para un rol del sistema.');
                }
            }],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'permisos' => ['sometimes', 'array'],
            'permisos.*' => ['integer', 'exists:permisos,id'],
        ]);
        $rol = Rol::query()->create(['nombre' => trim($datos['nombre']), 'descripcion' => $datos['descripcion'] ?? null]);
        $rol->permisos()->sync($datos['permisos'] ?? []);
        \App\Support\Bitacora::registrar('roles', $rol->id, $request->user()->id, 'create', [
            'evento' => 'rol_creado', 'nombre' => $rol->nombre, 'permisos' => $rol->permisos()->pluck('clave')->sort()->values()->all(),
        ]);

        return response()->json(['data' => [
            'id' => $rol->id, 'nombre' => $rol->nombre, 'descripcion' => $rol->descripcion, 'permisos' => $rol->permisos()->pluck('clave'),
        ]], 201);
    }

    /** Solo roles adicionales y sin usuarios asignados (no se deja a nadie sin rol). */
    public function destroy(Request $request, Rol $rol): JsonResponse
    {
        Gate::authorize('gestionar-roles');
        if (in_array($rol->nombre, self::ROLES_BASE, true)) {
            abort(422, 'Los roles del sistema no se pueden eliminar.');
        }
        if ($rol->usuarios()->exists()) {
            abort(422, 'El rol tiene usuarios asignados. Cámbialos de rol antes de eliminarlo.');
        }
        \App\Support\Bitacora::registrar('roles', $rol->id, $request->user()->id, 'delete', ['evento' => 'rol_eliminado', 'nombre' => $rol->nombre]);
        $rol->permisos()->detach();
        $rol->delete();

        return response()->json(['mensaje' => 'Rol eliminado.']);
    }
}
