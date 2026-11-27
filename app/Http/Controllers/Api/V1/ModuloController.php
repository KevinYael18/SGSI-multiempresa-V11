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
        // Multiempresa: los módulos de cada organización los decide el ADMINISTRADOR DE LA
        // PLATAFORMA (/plataforma/organizaciones/{uuid}/modulos); la organización solo los consulta.
        throw new \App\Exceptions\ModulosDePlataformaException();
    }
}
