<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Organizacion;
use App\Services\Plataforma\OrganizacionPlataformaService;
use App\Support\Paginacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Panel de plataforma (multiempresa F9a, diseño §30): organizaciones, su estado,
 * estadísticas AGREGADAS, primer administrador y bitácora de plataforma.
 * Solo operadores activos con 2FA (middleware EsOperadorPlataforma).
 */
class OrganizacionPlataformaController extends Controller
{
    public function __construct(private readonly OrganizacionPlataformaService $servicio)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => Organizacion::query()->orderBy('id')->get()
            ->map(fn (Organizacion $o) => $this->servicio->describir($o))->values()]);
    }

    public function show(string $uuid): JsonResponse
    {
        return response()->json(['data' => $this->servicio->describir($this->buscar($uuid), true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:150'],
            'nombre_corto' => ['nullable', 'string', 'max:20'],
            'nombre_sistema' => ['nullable', 'string', 'max:60'],
            'tipo' => ['nullable', 'string', 'max:40'],
            'sector' => ['nullable', 'string', 'max:80'],
        ]);
        $organizacion = $this->servicio->crear($datos, $request->user());

        return response()->json(['data' => $this->servicio->describir($organizacion, true)], 201);
    }

    public function cambiarEstado(Request $request, string $uuid, string $accion): JsonResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:10', 'max:500']]);
        $organizacion = $this->servicio->cambiarEstado($this->buscar($uuid), $accion, $datos['motivo'], $request->user());

        return response()->json(['data' => $this->servicio->describir($organizacion)]);
    }

    public function invitarAdministrador(Request $request, string $uuid): JsonResponse
    {
        $datos = $request->validate(['email' => ['required', 'email', 'max:150']]);
        $this->servicio->invitarPrimerAdministrador($this->buscar($uuid), $datos['email'], $request->user());

        return response()->json(['data' => ['mensaje' => 'Invitación enviada al primer administrador.']], 202);
    }

    public function bitacora(Request $request): JsonResponse
    {
        $pagina = $this->servicio->bitacora(Paginacion::porPagina($request, 25));

        return response()->json([
            // Solo metadatos: nunca el detalle `cambios` completo (puede traer correos o datos de cuentas).
            'data' => collect($pagina->items())->map(fn (ActivityLog $r) => [
                'id' => $r->id, 'entidad' => $r->entidad, 'accion' => $r->accion,
                'evento' => $r->cambios['evento'] ?? null, 'organizacion' => $r->cambios['organizacion'] ?? null,
                'usuario' => $r->usuario?->nombre ?? 'Sistema', 'origen' => $r->origen, 'creado_en' => $r->created_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $pagina->currentPage(), 'last_page' => $pagina->lastPage(), 'total' => $pagina->total()],
        ]);
    }

    private function buscar(string $uuid): Organizacion
    {
        return Organizacion::query()->where('uuid', $uuid)->firstOrFail();
    }
}
