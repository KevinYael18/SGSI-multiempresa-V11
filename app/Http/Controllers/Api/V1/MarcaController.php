<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\EditarMarcaRequest;
use App\Services\Marca\MarcaService;
use App\Support\Marca\GeneradorPaleta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Identidad visual: análisis del logo, vista previa, aplicación, historial y reversión. Solo administradores. */
class MarcaController extends Controller
{
    public function __construct(private readonly MarcaService $marca, private readonly GeneradorPaleta $paleta)
    {
    }

    public function show(): JsonResponse
    {
        $this->authorize('gestionar-configuracion');

        return response()->json(['data' => $this->marca->estado()]);
    }

    public function analizarLogo(Request $request): JsonResponse
    {
        $this->authorize('gestionar-configuracion');
        $request->validate(['logo' => ['required', 'file']], ['logo.required' => 'Selecciona el archivo del logotipo.']);
        $borrador = $this->marca->analizarLogo($request->file('logo'), $request->user());

        return response()->json(['data' => $this->marca->presentar($borrador), 'mensaje' => 'Logotipo analizado. Revisa la vista previa antes de aplicar.'], 201);
    }

    /** Tokens para una combinación sin guardarla (vista previa en vivo). */
    public function previsualizar(EditarMarcaRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $base = ($datos['colores'] ?? []) + $this->marca->colores($this->marca->borrador() ?? $this->marca->activa());

        return response()->json(['data' => $this->paleta->tokens($base, $datos['preset'] ?? 'automatica')]);
    }

    public function editarBorrador(EditarMarcaRequest $request): JsonResponse
    {
        $borrador = $this->marca->editarBorrador($request->validated(), $request->user());

        return response()->json(['data' => $this->marca->presentar($borrador)]);
    }

    public function descartarBorrador(Request $request): JsonResponse
    {
        $this->authorize('gestionar-configuracion');
        $this->marca->descartarBorrador($request->user());

        return response()->json(['mensaje' => 'Cambios descartados.']);
    }

    public function aplicar(Request $request): JsonResponse
    {
        $this->authorize('gestionar-configuracion');
        $id = (int) $request->validate(['borrador_id' => ['required', 'integer']])['borrador_id'];
        $activa = $this->marca->aplicar($id, $request->user());

        return response()->json(['data' => $this->marca->presentar($activa), 'publica' => $this->marca->publica(), 'mensaje' => 'Identidad visual aplicada en toda la plataforma.']);
    }

    public function historial(): JsonResponse
    {
        $this->authorize('gestionar-configuracion');

        return response()->json(['data' => $this->marca->historial()]);
    }

    public function revertir(Request $request, int $marca): JsonResponse
    {
        $this->authorize('gestionar-configuracion');
        $activa = $this->marca->revertir($marca, $request->user());

        return response()->json(['data' => $this->marca->presentar($activa), 'publica' => $this->marca->publica(), 'mensaje' => "Se restauró la identidad de la versión seleccionada (nueva versión {$activa->version})."]);
    }

    public function restablecer(Request $request): JsonResponse
    {
        $this->authorize('gestionar-configuracion');
        $this->marca->restablecer($request->user());

        return response()->json(['publica' => $this->marca->publica(), 'mensaje' => 'Se restableció la identidad visual inicial.']);
    }
}
