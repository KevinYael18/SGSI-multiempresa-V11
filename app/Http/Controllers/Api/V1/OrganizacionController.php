<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActualizarOrganizacionRequest;
use App\Models\Organizacion;
use App\Services\Marca\MarcaService;
use App\Services\Organizacion\ModuloService;
use App\Services\Organizacion\OrganizacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Configuración de la organización. Lectura pública mínima (login), lectura
 * completa para usuarios autenticados y edición solo para administradores.
 */
class OrganizacionController extends Controller
{
    public function __construct(
        private readonly OrganizacionService $organizaciones,
        private readonly MarcaService $marca,
        private readonly ModuloService $modulos,
    ) {
    }

    /** Sin sesión: nombre, logos y versión del tema. Nada sensible. */
    public function publica(Request $request): JsonResponse
    {
        return $this->enOrganizacionPedida($request, fn () => response()->json(['data' => $this->marca->publica()])->header('Cache-Control', 'no-cache'));
    }

    /**
     * Multiempresa: los recursos PÚBLICOS de marca (tema, logos) no tienen sesión;
     * `?org={uuid}` indica de qué organización son (la marca es pública por diseño:
     * login, correos). Sin `org`, la de la instalación. Un uuid inexistente → 404.
     */
    private function enOrganizacionPedida(Request $request, callable $fn): mixed
    {
        $uuid = $request->query('org');
        $slug = $request->query('portal'); // portal de acceso: /acceso/{slug}
        if ((!is_string($uuid) || $uuid === '') && (!is_string($slug) || $slug === '')) {
            return $fn();
        }
        if (is_string($uuid) && $uuid !== '') {
            abort_unless(\Illuminate\Support\Str::isUuid($uuid), 404);
            $organizacion = \App\Models\Organizacion::query()->where('uuid', $uuid)->firstOrFail();
        } else {
            $organizacion = \App\Models\Organizacion::query()->where('slug', mb_strtolower((string) $slug))->firstOrFail();
        }

        return app(\App\Support\ContextoOrganizacion::class)->ejecutarEn($organizacion, $fn);
    }

    /** Hoja de estilos de la marca activa (mismo origen: cumple la CSP sin estilos en línea). */
    public function tema(Request $request): Response
    {
        return $this->enOrganizacionPedida($request, fn () => $this->temaActual($request));
    }

    private function temaActual(Request $request): Response
    {
        $version = $this->marca->versionPublica();
        $versionada = $request->query('v') === $version;

        return response($this->marca->css(), 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            // URL versionada: el navegador la guarda; cualquier cambio de marca cambia la versión.
            'Cache-Control' => $versionada ? 'public, max-age=31536000, immutable' : 'no-cache',
            'ETag' => '"' . md5($version) . '"',
        ]);
    }

    /** Variantes del logo ACTIVO (públicas: el login y los correos las necesitan). */
    public function logo(Request $request, string $variante): BinaryFileResponse
    {
        return $this->enOrganizacionPedida($request, function () use ($variante) {
            $ruta = $this->marca->rutaLogo($variante);
            abort_if($ruta === null, 404);

            return $this->imagen($ruta);
        });
    }

    /** Variantes del logo del BORRADOR: solo administradores (vista previa). */
    public function logoBorrador(string $variante): BinaryFileResponse
    {
        $this->authorize('gestionar-configuracion');
        $borrador = $this->marca->borrador();
        $ruta = $borrador ? $this->marca->rutaLogo($variante, $borrador) : null;
        abort_if($ruta === null, 404);

        return $this->imagen($ruta, privada: true);
    }

    /** Contexto para la SPA tras iniciar sesión: módulos activos y estado del asistente. */
    public function contexto(Request $request): JsonResponse
    {
        $org = $this->organizaciones->actual();

        return response()->json(['data' => [
            'organizacion' => $this->datos($org, completo: false),
            'modulos_activos' => $this->modulos->activos(),
            'asistente' => [
                'pendiente' => $org->configurada_en === null,
                'paso' => $org->asistente_paso,
                'puede_configurar' => $request->user()->can('gestionar-configuracion'),
            ],
            'marca' => $this->marca->publica(),
        ]]);
    }

    public function show(): JsonResponse
    {
        $this->authorize('gestionar-configuracion');

        return response()->json(['data' => $this->datos($this->organizaciones->actual(), completo: true), 'opciones' => [
            'tipos' => OrganizacionService::TIPOS,
            'tipos_unidad' => OrganizacionService::TIPOS_UNIDAD,
            'formatos_fecha' => OrganizacionService::FORMATOS_FECHA,
            'zonas_horarias' => \DateTimeZone::listIdentifiers(\DateTimeZone::AMERICA | \DateTimeZone::EUROPE | \DateTimeZone::UTC),
        ]]);
    }

    public function update(ActualizarOrganizacionRequest $request): JsonResponse
    {
        $org = $this->organizaciones->actualizar($request->validated(), $request->user());

        return response()->json(['data' => $this->datos($org, completo: true), 'mensaje' => 'Configuración de la organización guardada.']);
    }

    public function avanzarAsistente(Request $request): JsonResponse
    {
        $this->authorize('gestionar-configuracion');
        $paso = (int) $request->validate(['paso' => ['required', 'integer', 'between:1,8']])['paso'];
        $org = $this->organizaciones->avanzarAsistente($paso, $request->user());

        return response()->json(['data' => ['paso' => $org->asistente_paso, 'pendiente' => $org->configurada_en === null]]);
    }

    public function finalizarAsistente(Request $request): JsonResponse
    {
        $this->authorize('gestionar-configuracion');
        $org = $this->organizaciones->finalizarAsistente($request->user());

        return response()->json(['data' => ['pendiente' => false, 'configurada_en' => $org->configurada_en?->toIso8601String()]]);
    }

    private function datos(Organizacion $org, bool $completo): array
    {
        $basicos = $org->only(['uuid', 'nombre', 'nombre_comercial', 'nombre_sistema', 'nombre_corto', 'tipo', 'zona_horaria', 'formato_fecha']);
        if (! $completo) {
            return $basicos;
        }
        $org->loadMissing('responsableSeguridad', 'responsableSgsi');

        return $basicos + $org->only(['descripcion', 'sector', 'correo', 'telefono', 'direccion', 'sitio_web', 'responsable_seguridad_id', 'responsable_sgsi_id']) + [
            'responsable_seguridad' => $org->responsableSeguridad?->nombre,
            'responsable_sgsi' => $org->responsableSgsi?->nombre,
            'preferencias' => array_merge(
                array_map(static fn ($d) => $d['defecto'], OrganizacionService::PREFERENCIAS),
                array_intersect_key($org->preferencias ?? [], OrganizacionService::PREFERENCIAS),
            ),
            'configurada_en' => $org->configurada_en?->toIso8601String(),
        ];
    }

    private function imagen(string $ruta, bool $privada = false): BinaryFileResponse
    {
        return response()->file($ruta, [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => $privada ? 'private, no-store' : 'public, max-age=86400',
        ]);
    }
}
