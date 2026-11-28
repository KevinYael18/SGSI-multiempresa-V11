<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\AccesoSoporte;
use App\Models\Organizacion;
use App\Services\Plataforma\AccesoSoporteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Multiempresa F9b: el operador solicita, inicia y finaliza SUS accesos de soporte. */
class AccesoSoportePlataformaController extends Controller
{
    public function __construct(private readonly AccesoSoporteService $servicio)
    {
    }

    public function index(Request $request): JsonResponse
    {
        // Centro de Control: ?alcance=equipo muestra las del equipo (con el mismo permiso de soporte);
        // por defecto, las propias. Cada operador solo inicia o finaliza las suyas (servicio).
        $equipo = $request->query('alcance') === 'equipo';

        return response()->json(['data' => AccesoSoporte::query()->with(['organizacion', 'solicitante', 'aprobador'])
            ->when(!$equipo, fn ($q) => $q->where('solicitado_por', $request->user()->id))->latest('id')->limit(100)->get()
            ->map(fn (AccesoSoporte $a) => $this->servicio->describir($a) + ['propio' => (int) $a->solicitado_por === (int) $request->user()->id])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'organizacion' => ['required', 'uuid'],
            'motivo' => ['required', 'string', 'min:20', 'max:1000'],
            'modulos' => ['required', 'array', 'min:1'],
            'modulos.*' => ['string', 'max:40'],
            'incluye_descargas' => ['sometimes', 'boolean'],
        ]);
        $organizacion = Organizacion::query()->where('uuid', $datos['organizacion'])->firstOrFail();
        $acceso = $this->servicio->solicitar($request->user(), $organizacion, $datos['motivo'], $datos['modulos'], (bool) ($datos['incluye_descargas'] ?? false));

        return response()->json(['data' => $this->servicio->describir($acceso->load('organizacion'))], 201);
    }

    public function iniciar(Request $request, string $uuid): JsonResponse
    {
        $acceso = $this->servicio->iniciar($this->propio($request, $uuid), $request->user(), $request);

        return response()->json(['data' => $this->servicio->describir($acceso->load('organizacion'))]);
    }

    public function finalizar(Request $request, string $uuid): JsonResponse
    {
        $acceso = $this->servicio->finalizar($this->propio($request, $uuid), $request->user(), $request);

        return response()->json(['data' => $this->servicio->describir($acceso->load('organizacion'))]);
    }

    private function propio(Request $request, string $uuid): AccesoSoporte
    {
        return AccesoSoporte::query()->where('uuid', $uuid)->where('solicitado_por', $request->user()->id)->firstOrFail();
    }
}
