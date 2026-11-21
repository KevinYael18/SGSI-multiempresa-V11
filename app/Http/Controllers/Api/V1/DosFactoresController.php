<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AutorizacionInsuficienteException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmarPasswordRequest;
use App\Http\Resources\UsuarioResource;
use App\Http\Responses\ApiResponse;
use App\Models\Usuario;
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

        return response()->json(['data' => ['codigos_recuperacion' => $codigos]]);
    }

    #[OA\Post(path: '/api/v1/perfil/2fa/desactivar', tags: ['Perfil'], summary: 'Desactiva el 2FA de la cuenta propia (pide la contraseña)')]
    public function desactivar(ConfirmarPasswordRequest $request): JsonResponse
    {
        $this->dosFactores->desactivar($request->user(), $request->user());

        return ApiResponse::mensaje('La verificación en dos pasos se desactivó.');
    }

    #[OA\Patch(path: '/api/v1/usuarios/{usuario}/2fa/restablecer', tags: ['Usuarios'], summary: 'Quita el 2FA de otro usuario (celular perdido)')]
    public function restablecer(Request $request, Usuario $usuario): JsonResponse
    {
        // Gate::before deja pasar a cualquier Administrador; sin este freno, quien
        // tomara una sesión de administrador podría quitarse el 2FA sin contraseña.
        if ($request->user()->id === $usuario->id) {
            throw new AutorizacionInsuficienteException('restablecer tu propio 2FA (hazlo desde «Mi perfil»)');
        }
        $this->authorize('update', $usuario);

        $this->dosFactores->desactivar($usuario, $request->user());

        return ApiResponse::item(new UsuarioResource($usuario->fresh()->load('rol.permisos')));
    }
}
