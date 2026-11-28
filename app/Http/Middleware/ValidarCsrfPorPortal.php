<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Sesion\SesionPorPortal;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * La misma verificación CSRF de Laravel; solo cambia el NOMBRE de la cookie XSRF
 * según el portal (una por sesión). El token se sigue comparando con el de SU sesión.
 */
class ValidarCsrfPorPortal extends ValidateCsrfToken
{
    protected function newCookie($request, $config)
    {
        return new Cookie(
            SesionPorPortal::cookieXsrf(SesionPorPortal::portal($request)),
            $request->session()->token(),
            $this->availableAt(60 * $config['lifetime']),
            $config['path'],
            $config['domain'],
            $config['secure'],
            false,
            false,
            $config['same_site'] ?? null,
            $config['partitioned'] ?? false
        );
    }
}
