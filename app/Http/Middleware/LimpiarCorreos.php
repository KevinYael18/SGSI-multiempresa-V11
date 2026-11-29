<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un correo pegado desde el iPhone (Mail, Gmail, Contactos) puede traer caracteres
 * invisibles de dirección de texto (U+202A…, U+2068…, U+200B…). Se quitan, junto con
 * los espacios, del campo `email` antes de validar: así el correo se reconoce igual
 * que escrito a mano. Solo afecta a ese campo.
 */
class LimpiarCorreos
{
    private const INVISIBLES = '/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u';

    public function handle(Request $request, Closure $next): Response
    {
        foreach ([$request->request, $request->query] as $bolsa) {
            $valor = $bolsa->get('email');
            if (is_string($valor)) {
                $bolsa->set('email', trim((string) preg_replace(self::INVISIBLES, '', $valor)));
            }
        }
        if ($request->isJson() && is_string($request->json('email'))) {
            $request->json()->set('email', trim((string) preg_replace(self::INVISIBLES, '', (string) $request->json('email'))));
        }

        return $next($request);
    }
}
