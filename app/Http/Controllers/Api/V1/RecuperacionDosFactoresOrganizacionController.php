<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AutorizacionInsuficienteException;
use App\Http\Controllers\Controller;
use App\Models\SolicitudRecuperacionDosFactores;
use App\Services\RecuperacionDosFactoresService;
use App\Support\ContextoOrganizacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Atestación (paso 3) por un ADMINISTRADOR de la organización activa, con 2FA
 * (ExigirDosFactores). Solo ve solicitudes de miembros de su organización.
 */
class RecuperacionDosFactoresOrganizacionController extends Controller
{
    public function __construct(private readonly RecuperacionDosFactoresService $recuperacion, private readonly ContextoOrganizacion $contexto)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->exigirAdministrador($request);

        return response()->json(['data' => $this->recuperacion->pendientesDeAtestacion($this->contexto->exigir())->map(fn ($s) => [
            'uuid' => $s->uuid, 'usuario' => ['nombre' => $s->usuario->nombre, 'email' => $s->usuario->email],
            'confirmada_en' => $s->confirmada_en?->toIso8601String(), 'ejecutable_desde' => $s->ejecutable_desde?->toIso8601String(),
        ])->values()]);
    }

    public function atestiguar(Request $request, string $uuid): JsonResponse
    {
        $this->exigirAdministrador($request);
        $solicitud = SolicitudRecuperacionDosFactores::query()->where('uuid', $uuid)->firstOrFail();
        $this->recuperacion->atestiguar($solicitud, $request->user(), $this->contexto->exigir());

        return response()->json(['mensaje' => 'Identidad validada. Un operador de la plataforma completará la recuperación tras la espera de 24 horas.']);
    }

    private function exigirAdministrador(Request $request): void
    {
        if (!$request->user()->esAdministradorDeOrganizacion()) {
            throw new AutorizacionInsuficienteException('validar solicitudes de recuperación de la verificación en dos pasos');
        }
    }
}
