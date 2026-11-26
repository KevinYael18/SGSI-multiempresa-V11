<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Organizacion\ModuloService;
use App\Support\Modulos\CatalogoModulos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Módulos activables. Consultar y cambiar: solo administradores. */
class ModuloController extends Controller
{
    public function __construct(private readonly ModuloService $modulos)
    {
    }

    public function index(): JsonResponse
    {
        $this->authorize('gestionar-configuracion');

        return response()->json(['data' => $this->modulos->listado()]);
    }

    public function impacto(Request $request, string $clave): JsonResponse
    {
        $this->authorize('gestionar-configuracion');
        abort_unless(CatalogoModulos::existe($clave), 404);

        return response()->json(['data' => $this->modulos->impacto($clave, $request->boolean('activar'))]);
    }

    public function update(Request $request, string $clave): JsonResponse
    {
        $this->authorize('gestionar-configuracion');
        abort_unless(CatalogoModulos::existe($clave), 404);
        $datos = $request->validate(['activo' => ['required', 'boolean'], 'cascada' => ['sometimes', 'boolean']]);
        $this->modulos->cambiar($clave, (bool) $datos['activo'], $request->user(), (bool) ($datos['cascada'] ?? false));

        return response()->json(['data' => $this->modulos->listado(), 'modulos_activos' => $this->modulos->activos(), 'mensaje' => $datos['activo'] ? 'Módulo activado.' : 'Módulo desactivado. Sus datos se conservan.']);
    }
}
