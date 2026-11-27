<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\RecuperacionDosFactoresService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Recuperación asistida de la 2FA: pasos públicos (sin sesión) de la persona (F2, ADR-21). */
class RecuperacionDosFactoresController extends Controller
{
    public const MENSAJE_SOLICITUD = 'Si los datos corresponden a una cuenta con verificación en dos pasos, recibirás un correo para confirmar la solicitud. '
        . 'Por seguridad, la recuperación requiere la validación de un administrador y una espera de 24 horas.';

    public function __construct(private readonly RecuperacionDosFactoresService $recuperacion)
    {
    }

    /** Respuesta idéntica exista o no la cuenta (R2FA-05). */
    public function solicitar(Request $request): JsonResponse
    {
        $datos = $request->validate(['email' => ['required', 'email', 'max:150'], 'password' => ['required', 'string', 'max:255']]);
        $this->recuperacion->solicitar($datos['email'], $datos['password']);

        return ApiResponse::mensaje(self::MENSAJE_SOLICITUD);
    }

    public function confirmar(Request $request): JsonResponse
    {
        $token = (string) $request->validate(['token' => ['required', 'string', 'size:64']])['token'];
        $solicitud = $this->recuperacion->confirmar($token);

        return response()->json(['data' => ['ejecutable_desde' => $solicitud->ejecutable_desde?->toIso8601String()],
            'mensaje' => 'Solicitud confirmada. Tras la validación de un administrador y 24 horas de espera, un operador desactivará tu verificación en dos pasos.']);
    }

    public function cancelar(Request $request): JsonResponse
    {
        $token = (string) $request->validate(['token' => ['required', 'string', 'size:64']])['token'];
        $this->recuperacion->cancelar($token);

        return ApiResponse::mensaje('La solicitud de recuperación se canceló. Tu verificación en dos pasos no cambia.');
    }
}
