<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\SoporteNoPermitidoException;
use App\Models\ActivityLog;
use App\Models\Evidencia;
use App\Support\ContextoOrganizacion;
use App\Support\Modulos\CatalogoModulos;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Multiempresa F9b (diseño §30.1): restricciones del contexto de SOPORTE, después
 * del route model binding. Sin contexto de soporte no hace nada.
 *
 *  - lista de denegación: IA, QR, plataforma, administración de la organización
 *    (usuarios, roles, invitaciones, configuración, perfil);
 *  - descargas y exportaciones solo con `incluye_descargas`;
 *  - el módulo de la ruta debe estar en `modulos`; una ruta sin módulo solo si es
 *    de la lista permitida (contexto, dashboard y búsqueda — PD-05, catálogos);
 *  - cada petición queda en la bitácora de la organización (ámbito soporte, con IP).
 */
final class RestringirAccesoSoporte
{
    private const DENEGADAS = '#^api/v1/(ia/|plataforma/|activos/[^/]+/qr$|usuarios|roles|permisos|invitaciones|configuracion|perfil|bitacora|accesos-soporte|organizacion/(?!contexto$|publica$))#';

    private const SIN_MODULO_PERMITIDAS = '#^api/v1/(me|logout|organizacion/contexto|organizacion/publica|dashboard(/.*)?|busqueda(/.*)?|catalogos/(?!usuarios).*|indicadores(/.*)?)$#';

    public function __construct(private readonly ContextoOrganizacion $contexto)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $acceso = $this->contexto->soporte();
        if ($acceso === null) {
            return $next($request);
        }
        $uri = $request->route()?->uri() ?? '';
        $esDescarga = self::verificarRuta($request, $acceso); // también aquí (defensa en profundidad)
        $modulos = $this->modulosDeRuta($request);
        if ($modulos === null) {
            if (!preg_match(self::SIN_MODULO_PERMITIDAS, $uri)) {
                throw new SoporteNoPermitidoException();
            }
        } else {
            foreach ($modulos as $m) {
                if (!$acceso->incluyeModulo($m)) {
                    throw new SoporteNoPermitidoException("El módulo «{$m}» no está incluido en este acceso de soporte.");
                }
            }
        }

        $respuesta = $next($request);

        $registro = new ActivityLog(['entidad' => 'accesos_soporte', 'entidad_id' => $acceso->id, 'usuario_id' => $request->user()?->id,
            'accion' => 'update', 'cambios' => ['evento' => $esDescarga ? 'soporte_descarga' : 'soporte_consulta', 'ruta' => $uri, 'estado_http' => $respuesta->getStatusCode()],
            'created_at' => now()]);
        $registro->forceFill(['ambito' => 'soporte', 'acceso_soporte_id' => $acceso->id])->save();

        return $respuesta;
    }

    /**
     * Lista de denegación y descargas: se aplica ANTES del route model binding
     * (desde ResolverOrganizacionActiva) para que nunca se resuelva ni se toque
     * un modelo en una ruta prohibida. Devuelve si la ruta es una descarga.
     */
    public static function verificarRuta(Request $request, \App\Models\AccesoSoporte $acceso): bool
    {
        $uri = $request->route()?->uri() ?? $request->path();
        if (preg_match(self::DENEGADAS, $uri)) {
            throw new SoporteNoPermitidoException();
        }
        $esDescarga = str_contains($uri, 'descargar') || str_contains($uri, 'export') || preg_match('#\.(pdf|xlsx|csv)$#', $uri) === 1 || str_starts_with($uri, 'api/v1/reportes');
        if ($esDescarga && !$acceso->incluye_descargas) {
            throw new SoporteNoPermitidoException('Las descargas y exportaciones no están incluidas en este acceso de soporte.');
        }

        return $esDescarga;
    }

    /** Módulos de la ruta (AsegurarModuloActivo); null si la ruta no declara ninguno. @return list<string>|null */
    private function modulosDeRuta(Request $request): ?array
    {
        $declarados = null;
        foreach ($request->route()?->gatherMiddleware() ?? [] as $mw) {
            if (!is_string($mw) || !str_starts_with($mw, AsegurarModuloActivo::class)) {
                continue;
            }
            $parametros = str_contains($mw, ':') ? explode(',', substr($mw, strpos($mw, ':') + 1)) : [];
            $declarados = [...($declarados ?? []), ...$parametros];
        }
        if ($declarados === null || $declarados !== []) {
            return $declarados;
        }
        // AsegurarModuloActivo sin parámetros: el módulo depende de la entidad (como en ese middleware).
        $tipo = $request->route('tipo');
        if (is_string($tipo) && isset(CatalogoModulos::POR_TIPO_ENTIDAD[$tipo])) {
            return [CatalogoModulos::POR_TIPO_ENTIDAD[$tipo]];
        }
        $evidencia = $request->route('evidencia');
        if ($evidencia instanceof Evidencia && isset(CatalogoModulos::POR_MODELO[$evidencia->evidenciable_type])) {
            return [CatalogoModulos::POR_MODELO[$evidencia->evidenciable_type]];
        }

        return ['__desconocido__']; // fail-closed: nunca se concede
    }
}
