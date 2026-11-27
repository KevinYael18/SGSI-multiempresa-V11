<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\SolicitudRecuperacionDosFactores;
use App\Services\RecuperacionDosFactoresService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Ejecución (paso 5) por un operador de plataforma con 2FA (EsOperadorPlataforma). */
class RecuperacionDosFactoresPlataformaController extends Controller
{
    public function __construct(private readonly RecuperacionDosFactoresService $recuperacion)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->recuperacion->pendientesDeEjecucion()->map(fn ($s) => [
            'uuid' => $s->uuid, 'usuario' => ['uuid' => $s->usuario->uuid, 'nombre' => $s->usuario->nombre, 'email' => $s->usuario->email],
            'confirmada_en' => $s->confirmada_en?->toIso8601String(), 'atestada' => $s->atestada(),
            'ejecutable_desde' => $s->ejecutable_desde?->toIso8601String(),
        ])->values()]);
    }

    public function ejecutar(Request $request, string $uuid): JsonResponse
    {
        $solicitud = SolicitudRecuperacionDosFactores::query()->where('uuid', $uuid)->firstOrFail();
        $this->recuperacion->ejecutar($solicitud, $request->user());

        return response()->json(['mensaje' => 'Se desactivó la verificación en dos pasos de la cuenta. Deberá configurarla de nuevo en su próximo inicio de sesión.']);
    }
}
