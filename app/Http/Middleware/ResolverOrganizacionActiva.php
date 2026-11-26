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
}
