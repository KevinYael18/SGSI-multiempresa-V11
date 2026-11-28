<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\AutorizacionInsuficienteException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Centro de Control: permiso explícito del operador para una acción
 * (`PermisoPlataforma::class.':organizaciones.crear'`). Va después de
 * EsOperadorPlataforma (operador activo con 2FA).
 */
class PermisoPlataforma
{
    public function handle(Request $request, Closure $next, string $permiso): Response
    {
        if (!$request->user()?->tienePermisoPlataforma($permiso)) {
            throw new AutorizacionInsuficienteException('realizar esta acción en el Centro de Control');
        }

        return $next($request);
    }
}
