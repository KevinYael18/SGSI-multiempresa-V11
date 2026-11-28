<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Sesion\SesionPorPortal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Global y ANTES de StartSession: fija el nombre de la cookie de sesión del
 * portal de esta pestaña (ver SesionPorPortal). Sin cabecera, el de siempre.
 */
class UsarSesionDelPortal
{
    public function handle(Request $request, Closure $next): Response
    {
        $portal = SesionPorPortal::portal($request);
        if ($portal !== null) {
            config(['session.cookie' => SesionPorPortal::cookieSesion((string) config('session.cookie'), $portal)]);
        }

        return $next($request);
    }
}
