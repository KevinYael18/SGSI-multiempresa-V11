<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarUnidadRequest;
use App\Models\Departamento;
use App\Support\Bitacora;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Estructura organizacional: unidades jerárquicas (dirección, área, sucursal…)
 * sobre la tabla `departamentos`, que ya usan activos, ubicaciones,
 * laboratorios y alcances de usuario. Las claves foráneas existentes no cambian.
 */
class UnidadOrganizacionalController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('gestionar-configuracion');
        $unidades = Departamento::query()
            ->withCount(['activos', 'ubicaciones', 'usuariosConAlcance', 'hijos'])
            ->orderBy('orden')->orderBy('nombre')->get();

        return response()->json(['data' => $unidades->map(fn (Departamento $d) => $this->presentar($d))->values()]);
    }

    public function store(GuardarUnidadRequest $request): JsonResponse
    {
        $unidad = Departamento::query()->create($request->validated() + ['activo' => true]);
        Bitacora::registrar('departamentos', $unidad->id, $request->user()->id, 'create', ['evento' => 'unidad_creada'] + $unidad->only(['clave', 'nombre', 'tipo_unidad', 'parent_id']));

        return response()->json(['data' => $this->presentar($unidad->loadCount(['activos', 'ubicaciones', 'usuariosConAlcance', 'hijos']))], 201);
    }

    public function update(GuardarUnidadRequest $request, Departamento $departamento): JsonResponse
    {
        $datos = $request->validated();
        $antes = $departamento->only(array_keys($datos));
        $departamento->update($datos);
        $cambios = Bitacora::diferencias($antes, $departamento->only(array_keys($datos)));
        if ($cambios !== []) {
            Bitacora::registrar('departamentos', $departamento->id, $request->user()->id, 'update', ['evento' => 'unidad_actualizada'] + $cambios);
        }

        return response()->json(['data' => $this->presentar($departamento->loadCount(['activos', 'ubicaciones', 'usuariosConAlcance', 'hijos']))]);
    }

    /**
     * Solo se elimina una unidad SIN registros asociados ni subunidades: los
     * activos, ubicaciones y laboratorios conservan su historial. Si está en
     * uso, se ofrece desactivarla (deja de ofrecerse en formularios nuevos).
     */
    public function destroy(Request $request, Departamento $departamento): JsonResponse
    {
        $this->authorize('gestionar-configuracion');
        $enUso = [
            'activos' => $departamento->activos()->count(),
            'ubicaciones' => $departamento->ubicaciones()->count(),
            'usuarios con alcance' => $departamento->usuariosConAlcance()->count(),
            'subunidades' => $departamento->hijos()->count(),
            'laboratorios' => \App\Models\Laboratorio::query()->where('departamento_id', $departamento->id)->count(),
        ];
        $enUso = array_filter($enUso);
        if ($enUso !== []) {
            return response()->json(['error' => [
                'code' => 'UNIDAD_EN_USO',
                'message' => 'La unidad tiene registros asociados y no se puede eliminar; puedes desactivarla para que no se use en registros nuevos.',
                'details' => $enUso,
            ]], 409);
        }
        Bitacora::registrar('departamentos', $departamento->id, $request->user()->id, 'delete', ['evento' => 'unidad_eliminada'] + $departamento->only(['clave', 'nombre']));
        $departamento->delete();

        return response()->json(['mensaje' => 'Unidad eliminada.']);
    }

    private function presentar(Departamento $d): array
    {
        return $d->only(['id', 'clave', 'nombre', 'tipo_unidad', 'descripcion', 'parent_id', 'activo', 'orden']) + [
            'uso' => [
                'activos' => $d->activos_count ?? 0, 'ubicaciones' => $d->ubicaciones_count ?? 0,
                'usuarios' => $d->usuarios_con_alcance_count ?? 0, 'subunidades' => $d->hijos_count ?? 0,
            ],
        ];
    }
}
