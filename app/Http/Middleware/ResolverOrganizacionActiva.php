<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ContextoCambiadoException;
use App\Exceptions\SeleccionOrganizacionRequeridaException;
use App\Exceptions\SinOrganizacionesException;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\ContextoOrganizacion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resuelve y valida la organización activa en CADA petición autenticada
 * (multiempresa F1, diseño §13.1, ADR-06). Va después de AsegurarCuentaActiva.
 *
 * - Lee la organización de la sesión y comprueba que la membresía siga activa
 *   y la organización sea operable (sin caché: una revocación surte efecto en
 *   la siguiente petición).
 * - Si no es válida, aplica la regla de una, varias o ninguna membresía.
 * - Si la SPA envía X-Organizacion-Esperada y no coincide → 409 sin ejecutar.
 * - Fija ContextoOrganizacion y lo limpia al terminar.
 *
 * Modo `opcional` (rutas /me, /logout y cambio de contexto): resuelve el
 * contexto si existe, pero no exige uno ni compara la cabecera.
 *
 * F1: no cambia permisos ni filtra datos (eso es F2 y F3–F5).
 */
class ResolverOrganizacionActiva
{
    public const CABECERA_ESPERADA = 'X-Organizacion-Esperada';

    public function __construct(
        private readonly SelectorOrganizacion $selector,
        private readonly ContextoOrganizacion $contexto,
    ) {
    }

    public function handle(Request $request, Closure $next, string $modo = 'estricto'): Response
    {
        $usuario = $request->user();
        if ($usuario === null) {
            return $next($request); // la autenticación la exige auth:sanctum
        }

        $opcional = $modo === 'opcional';

        // F9b (diseño §30.1): sesión de SOPORTE. Se valida en CADA petición (sin caché);
        // contexto de solo lectura de la organización del acceso, sin membresía.
        if ($request->hasSession() && $request->session()->has(\App\Services\Plataforma\AccesoSoporteService::SESION)) {
            return $this->manejarSoporte($request, $next, $usuario, $opcional);
        }

        $membresia = $this->selector->resolver($request, $usuario);

        if ($membresia === null && !$opcional) {
            throw $usuario->membresiasOperables()->isEmpty()
                ? new SinOrganizacionesException()
                : new SeleccionOrganizacionRequeridaException();
        }

        if (!$opcional && $membresia !== null) {
            $esperada = $request->header(self::CABECERA_ESPERADA);
            if (is_string($esperada) && $esperada !== '' && !hash_equals($membresia->organizacion->uuid, $esperada)) {
                throw new ContextoCambiadoException();
            }
        }

        if ($membresia !== null) {
            $this->contexto->establecer($membresia->organizacion, $membresia);
        }

        try {
            return $next($request);
        } finally {
            $this->contexto->limpiar();
        }
    }

    private function manejarSoporte(Request $request, Closure $next, \App\Models\Usuario $usuario, bool $opcional): Response
    {
        $clave = \App\Services\Plataforma\AccesoSoporteService::SESION;
        try {
            $acceso = app(\App\Services\Plataforma\AccesoSoporteService::class)->validarParaPeticion($usuario, (int) $request->session()->get($clave));
        } catch (\App\Exceptions\SoporteFinalizadoException $e) {
            $request->session()->forget($clave);
            if ($opcional && $request->is('api/v1/logout')) {
                return $next($request); // siempre se puede cerrar la sesión
            }
            throw $e;
        }
        $esLogout = $opcional && $request->is('api/v1/logout');
        if ($esLogout) {
            // Cerrar la sesión FINALIZA el acceso de soporte (no queda abierto para otra sesión).
            app(\App\Services\Plataforma\AccesoSoporteService::class)->finalizar($acceso, $usuario, $request);

            return $next($request);
        }
        if (!$esLogout && !in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            throw new \App\Exceptions\SoporteSoloLecturaException();
        }
        RestringirAccesoSoporte::verificarRuta($request, $acceso); // antes del binding
        $esperada = $request->header(self::CABECERA_ESPERADA);
        if (!$opcional && is_string($esperada) && $esperada !== '' && !hash_equals($acceso->organizacion->uuid, $esperada)) {
            throw new ContextoCambiadoException();
        }

        $this->contexto->establecerSoporte($acceso->organizacion, $acceso);
        try {
            return $next($request);
        } finally {
            $this->contexto->limpiar();
        }
    }
}
