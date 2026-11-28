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

    public function cambiarPortal(Request $request, string $uuid): JsonResponse
    {
        $datos = $request->validate(['portal' => ['required', 'string', 'max:40']]);

        return response()->json(['data' => $this->servicio->describir($this->servicio->cambiarPortal($this->buscar($uuid), $datos['portal'], $request->user()))]);
    }

    public function invitarAdministrador(Request $request, string $uuid): JsonResponse
    {
        $datos = $request->validate(['email' => ['required', 'email', 'max:150']]);
        $this->servicio->invitarPrimerAdministrador($this->buscar($uuid), $datos['email'], $request->user());

        return response()->json(['data' => ['mensaje' => 'Invitación enviada al primer administrador.']], 202);
    }

    public function bitacora(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'evento' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
            'organizacion' => ['nullable', 'uuid'],
            'operador' => ['nullable', 'uuid'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);
        $pagina = $this->servicio->bitacora(Paginacion::porPagina($request, 25), $filtros);
        $nombres = Organizacion::query()->whereIn('uuid', collect($pagina->items())->pluck('cambios.organizacion')->filter()->unique())->pluck('nombre', 'uuid');

        return response()->json([
            // Solo metadatos: nunca el detalle `cambios` completo (puede traer correos o datos de cuentas).
            'data' => collect($pagina->items())->map(fn (ActivityLog $r) => [
                'id' => $r->id, 'entidad' => $r->entidad, 'accion' => $r->accion,
                'evento' => $r->cambios['evento'] ?? null, 'organizacion' => $r->cambios['organizacion'] ?? null,
                'organizacion_nombre' => $nombres[$r->cambios['organizacion'] ?? ''] ?? null,
                'usuario' => $r->usuario?->nombre ?? 'Sistema', 'usuario_uuid' => $r->usuario?->uuid, 'origen' => $r->origen, 'creado_en' => $r->created_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $pagina->currentPage(), 'last_page' => $pagina->lastPage(), 'total' => $pagina->total()],
        ]);
    }

    // ---------------------------------------------------------------- App Android de cada organización

    public function appAndroid(string $uuid, \App\Support\ContextoOrganizacion $contexto): JsonResponse
    {
        $org = $this->buscar($uuid);
        $app = $contexto->ejecutarEn($org, fn () => app(\App\Services\Plataforma\AppMovilService::class)->vigente());

        return response()->json(['data' => $app?->describir() ?? ['disponible' => false]]);
    }

    public function publicarAppAndroid(Request $request, string $uuid): JsonResponse
    {
        $datos = $request->validate([
            'apk' => ['required', 'file', 'max:' . (\App\Services\Plataforma\AppMovilService::TAMANO_MAXIMO / 1024)],
            'version' => ['required', 'string', 'max:30'],
        ]);
        $app = app(\App\Services\Plataforma\AppMovilService::class)->publicar($this->buscar($uuid), $datos['apk']->getRealPath(), $datos['version'], $request->user());

        return response()->json(['data' => $app->describir()], 201);
    }

    // ---------------------------------------------------------------- Módulos (solo plataforma)

    public function modulos(string $uuid, \App\Support\ContextoOrganizacion $contexto): JsonResponse
    {
        $org = $this->buscar($uuid);

        return response()->json(['data' => $contexto->ejecutarEn($org, fn () => app(\App\Services\Organizacion\ModuloService::class)->listado())]);
    }

    public function impactoModulo(Request $request, string $uuid, string $clave, \App\Support\ContextoOrganizacion $contexto): JsonResponse
    {
        abort_unless(\App\Support\Modulos\CatalogoModulos::existe($clave), 404);
        $org = $this->buscar($uuid);

        return response()->json(['data' => $contexto->ejecutarEn($org, fn () => app(\App\Services\Organizacion\ModuloService::class)->impacto($clave, $request->boolean('activar')))]);
    }

    public function cambiarModulo(Request $request, string $uuid, string $clave, \App\Support\ContextoOrganizacion $contexto): JsonResponse
    {
        abort_unless(\App\Support\Modulos\CatalogoModulos::existe($clave), 404);
        $datos = $request->validate(['activo' => ['required', 'boolean'], 'cascada' => ['sometimes', 'boolean']]);
        $org = $this->buscar($uuid);
        $respuesta = $contexto->ejecutarEn($org, function () use ($clave, $datos, $request) {
            $servicio = app(\App\Services\Organizacion\ModuloService::class);
            $servicio->cambiar($clave, (bool) $datos['activo'], $request->user(), (bool) ($datos['cascada'] ?? false));

            return ['data' => $servicio->listado(), 'modulos_activos' => $servicio->activos()];
        });

        return response()->json($respuesta + ['mensaje' => $datos['activo'] ? 'Módulo activado para la organización.' : 'Módulo desactivado. Sus datos se conservan.']);
    }

    private function buscar(string $uuid): Organizacion
    {
        return Organizacion::query()->where('uuid', $uuid)->firstOrFail();
    }
}
