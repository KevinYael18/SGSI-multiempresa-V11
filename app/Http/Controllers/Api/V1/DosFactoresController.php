<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmarPasswordRequest;
use App\Http\Responses\ApiResponse;
use App\Services\DosFactoresService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Verificación en dos pasos de la cuenta propia («Mi perfil») y
 * restablecimiento por un administrador. El segundo paso del inicio de
 * sesión vive en AuthController.
 */
class DosFactoresController extends Controller
{
    public function __construct(private readonly DosFactoresService $dosFactores)
    {
    }

    #[OA\Post(path: '/api/v1/perfil/2fa', tags: ['Perfil'], summary: 'Inicia la activación del 2FA: devuelve secreto y QR (pide la contraseña)')]
    public function activar(ConfirmarPasswordRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->dosFactores->iniciarActivacion($request->user())]);
    }

    #[OA\Post(path: '/api/v1/perfil/2fa/confirmar', tags: ['Perfil'], summary: 'Confirma el 2FA con un código de la app; devuelve los códigos de recuperación')]
    public function confirmar(Request $request): JsonResponse
    {
        $datos = $request->validate(
            ['codigo' => ['required', 'string', 'max:10']],
            ['codigo.required' => 'Escribe el código de 6 dígitos que muestra tu app.']
        );

        $codigos = $this->dosFactores->confirmarActivacion($request->user(), $datos['codigo']);

        return response()->json(['data' => ['codigos_recuperacion' => $codigos]]);
    }

    #[OA\Post(path: '/api/v1/perfil/2fa/codigos-recuperacion', tags: ['Perfil'], summary: 'Genera nuevos códigos de recuperación (invalida los anteriores)')]
    public function regenerarCodigos(ConfirmarPasswordRequest $request): JsonResponse
    {
        $codigos = $this->dosFactores->regenerarCodigosRecuperacion($request->user());
        // R2FA-01: con códigos nuevos se levanta la restricción tras usar uno de recuperación.
        if ($request->hasSession()) {
            $request->session()->forget(\App\Http\Middleware\ExigirDosFactores::SESION_REGENERAR_CODIGOS);
        }

        return response()->json(['data' => ['codigos_recuperacion' => $codigos]]);
    }

    #[OA\Post(path: '/api/v1/perfil/2fa/desactivar', tags: ['Perfil'], summary: 'Desactiva el 2FA de la cuenta propia (pide la contraseña)')]
    public function desactivar(ConfirmarPasswordRequest $request): JsonResponse
    {
        // F2 (P-7): quien está obligado a tener 2FA no puede desactivarla.
        if ($request->user()->requiereDosFactores()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['password' => 'Tu rol en esta organización exige la verificación en dos pasos: no puedes desactivarla.']);
        }
        $this->dosFactores->desactivar($request->user(), $request->user());

        return ApiResponse::mensaje('La verificación en dos pasos se desactivó.');
    }
}
