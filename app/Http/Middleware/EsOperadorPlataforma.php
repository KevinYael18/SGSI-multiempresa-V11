<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\AutorizacionInsuficienteException;
use App\Exceptions\DosFactoresRequeridoException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas /api/v1/plataforma/* (multiempresa F2, ADR-04, ADR-21): solo un
 * operador de plataforma ACTIVO y con 2FA confirmada. Va después de
 * auth:sanctum y AsegurarCuentaActiva; NO pasa por ResolverOrganizacionActiva
 * (el operador no trabaja dentro de una organización) ni por Gate::before.
 */
class EsOperadorPlataforma
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        if ($usuario === null || !$usuario->esOperadorPlataforma()) {
            throw new AutorizacionInsuficienteException('usar las funciones de plataforma');
        }
        if (!$usuario->tieneDosFactores()) {
            throw new DosFactoresRequeridoException('Las funciones de plataforma exigen la verificación en dos pasos confirmada.');
        }

        return $next($request);
    }
}
