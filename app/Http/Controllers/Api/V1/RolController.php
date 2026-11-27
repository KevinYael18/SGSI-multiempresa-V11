<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Support\ContextoOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

/**
 * Roles de la ORGANIZACIÓN ACTIVA (multiempresa F2, ADR-03). Un rol de otra
 * organización responde 404 (regla explícita: el Gate::before del
 * administrador no la salta). Las plantillas se identifican por clave_sistema.
 */
class RolController extends Controller
{
    private function organizacionId(): int
    {
        return app(ContextoOrganizacion::class)->exigir()->id;
    }

    /** El rol debe ser de la organización activa; si no, 404 (no revela roles ajenos). */
    private function rolDelContexto(Rol $rol): Rol
    {
        if ((int) $rol->organizacion_id !== $this->organizacionId()) {
            throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(Rol::class);
        }

        return $rol;
    }

    #[OA\Get(path: '/api/v1/roles', tags: ['Roles'], summary: 'Lista todos los roles con sus permisos asignados')]
    public function index(): JsonResponse
    {
        Gate::authorize('gestionar-roles');

        $roles = Rol::query()->deOrganizacion($this->organizacionId())->with('permisos')->orderBy('nombre')->get();

        return response()->json([
            'data' => $roles->map(fn ($rol) => [
                'id' => $rol->id,
                'nombre' => $rol->nombre,
                'descripcion' => $rol->descripcion,
                'clave_sistema' => $rol->clave_sistema,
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
        $this->rolDelContexto($rol);

        if ($rol->esAdministrador()) {
            abort(422, 'El rol de administrador de la organización siempre tiene acceso total (Gate::before) y no se gestiona por permisos individuales.');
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
    /**
     * Roles del sistema (plantillas, con clave_sistema): los usan reglas del
     * dashboard y de la seguridad; no se eliminan ni se renombran. Sus nombres
     * iniciales están reservados para que un rol personalizado no pueda
     * hacerse pasar por uno de ellos.
     */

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
            'nombre' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[\pL\pN ._-]+$/u',
                Rule::unique('roles', 'nombre')->where('organizacion_id', $this->organizacionId()),
                function ($atributo, $valor, $fallar) {
                    if (PlantillasRoles::nombreReservado((string) $valor)) {
                        $fallar('Ese nombre está reservado para un rol del sistema.');
                    }
                }],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'permisos' => ['sometimes', 'array'],
            'permisos.*' => ['integer', 'exists:permisos,id'],
        ]);
        // Rol personalizado de la organización activa: sin clave_sistema (el
        // servidor fija la organización; nunca la envía el cliente).
        $rol = new Rol(['nombre' => trim($datos['nombre']), 'descripcion' => $datos['descripcion'] ?? null]);
        $rol->forceFill(['organizacion_id' => $this->organizacionId(), 'clave_sistema' => null])->save();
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
        $this->rolDelContexto($rol);
        if ($rol->esPlantilla()) {
            abort(422, 'Los roles del sistema no se pueden eliminar.');
        }
        if ($rol->membresias()->exists() || $rol->usuarios()->exists()) {
            abort(422, 'El rol tiene usuarios asignados. Cámbialos de rol antes de eliminarlo.');
        }
        \App\Support\Bitacora::registrar('roles', $rol->id, $request->user()->id, 'delete', ['evento' => 'rol_eliminado', 'nombre' => $rol->nombre]);
        $rol->permisos()->detach();
        $rol->delete();

        return response()->json(['mensaje' => 'Rol eliminado.']);
    }
}
