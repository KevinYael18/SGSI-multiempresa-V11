<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Http\Resources\UsuarioResource;
use App\Models\Membresia;
use App\Models\Usuario;
use App\Services\Organizacion\SelectorOrganizacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Respuesta de login, /me y cambio de organización: los mismos campos de
 * siempre (UsuarioResource) más el contexto organizacional (multiempresa F1).
 * Los campos nuevos son ADITIVOS: la SPA actual sigue funcionando sin leerlos.
 */
final class RespuestaSesion
{
    public static function crear(Request $request, Usuario $usuario, ?Membresia $activa): JsonResponse
    {
        $datos = (new UsuarioResource($usuario->load('rol.permisos')))->resolve($request);

        // F2 (P-7): la SPA lleva al enrolamiento si la membresía activa exige 2FA.
        $datos['dos_factores_requerido'] = $activa !== null && $usuario->requiereDosFactores() && !$usuario->tieneDosFactores();
        // F9a: la SPA muestra el panel de plataforma solo a operadores activos (la API lo exige igualmente).
        $datos['es_operador_plataforma'] = $usuario->esOperadorPlataforma();
        // Centro de Control: qué acciones mostrar (la API vuelve a exigir cada permiso).
        $datos['permisos_plataforma'] = $datos['es_operador_plataforma'] ? $usuario->permisosPlataforma() : [];

        return response()->json(['data' => $datos + app(SelectorOrganizacion::class)->resumen($usuario, $activa)]);
    }
}
