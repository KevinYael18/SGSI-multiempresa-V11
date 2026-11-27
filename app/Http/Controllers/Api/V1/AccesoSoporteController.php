<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AccesoSoporte;
use App\Services\Plataforma\AccesoSoporteService;
use App\Support\ContextoOrganizacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Multiempresa F9b: la ORGANIZACIÓN decide sobre los accesos de soporte a sus
 * datos (aprobar, rechazar, revocar). Solo su administrador; un acceso de otra
 * organización no existe (404, SOP-04).
 */
class AccesoSoporteController extends Controller
{
    public function __construct(private readonly AccesoSoporteService $servicio, private readonly ContextoOrganizacion $contexto)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->exigirAdministrador($request);

        return response()->json(['data' => AccesoSoporte::query()->with(['organizacion', 'solicitante', 'aprobador'])
            ->where('organizacion_id', $this->contexto->exigir()->id)->latest('id')->limit(50)->get()
            ->map(fn (AccesoSoporte $a) => $this->servicio->describir($a))->values()]);
    }

    public function aprobar(Request $request, string $uuid): JsonResponse
    {
        return $this->responder($this->servicio->aprobar($this->deLaOrganizacion($request, $uuid), $request->user()));
    }

    public function rechazar(Request $request, string $uuid): JsonResponse
    {
        return $this->responder($this->servicio->rechazar($this->deLaOrganizacion($request, $uuid), $request->user()));
    }

    public function revocar(Request $request, string $uuid): JsonResponse
    {
        $motivo = $request->validate(['motivo' => ['nullable', 'string', 'max:120']])['motivo'] ?? null;

        return $this->responder($this->servicio->revocar($this->deLaOrganizacion($request, $uuid), $request->user(), $motivo));
    }

    private function deLaOrganizacion(Request $request, string $uuid): AccesoSoporte
    {
        $this->exigirAdministrador($request);

        return AccesoSoporte::query()->where('uuid', $uuid)->where('organizacion_id', $this->contexto->exigir()->id)->firstOrFail();
    }

    private function exigirAdministrador(Request $request): void
    {
        abort_unless($request->user()->esAdministradorDeOrganizacion(), 403, 'Solo el administrador de la organización decide sobre los accesos de soporte.');
    }

    private function responder(AccesoSoporte $a): JsonResponse
    {
        return response()->json(['data' => $this->servicio->describir($a->load(['organizacion', 'solicitante', 'aprobador']))]);
    }
}
