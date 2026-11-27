<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\DosFactoresRequeridoException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 2FA obligatoria sin bloqueo (multiempresa F2, P-7 / ADR-21, diseño §30.2).
 *
 * Va después de ResolverOrganizacionActiva. Si la membresía activa exige 2FA
 * (administrador, o `politica_2fa = todos`) y la persona no la tiene
 * confirmada, solo puede usar su perfil y la 2FA: contexto de ENROLAMIENTO
 * (403 DOS_FACTORES_REQUERIDO en el resto). /me y /logout no pasan por aquí.
 *
 * Tras entrar con un código de recuperación, la sesión queda igual de
 * restringida hasta generar códigos nuevos (R2FA-01).
 */
class ExigirDosFactores
{
    public const SESION_REGENERAR_CODIGOS = 'dos_factores.regenerar_codigos';

    /** Rutas del contexto de enrolamiento (además de /me, /logout y el cambio de organización). */
    private const PERMITIDAS = ['api/v1/perfil', 'api/v1/perfil/2fa', 'api/v1/perfil/2fa/*', 'api/v1/organizacion/contexto'];

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        if ($usuario === null || $request->is(...self::PERMITIDAS)) {
            return $next($request);
        }

        if ($usuario->requiereDosFactores() && !$usuario->tieneDosFactores()) {
            throw new DosFactoresRequeridoException();
        }
        if ($request->hasSession() && $request->session()->get(self::SESION_REGENERAR_CODIGOS)) {
            throw new DosFactoresRequeridoException('Entraste con un código de recuperación: genera códigos nuevos en «Mi perfil» → «Verificación en dos pasos» antes de continuar.');
        }

        return $next($request);
    }
}
