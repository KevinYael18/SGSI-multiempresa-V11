<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\RespuestaSesion;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\ContextoOrganizacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/** Cambio de la organización activa de la sesión (multiempresa F1, diseño §13.3). */
class ContextoOrganizacionController extends Controller
{
    #[OA\Post(
        path: '/api/v1/contexto/organizacion',
        tags: ['Auth'],
        summary: 'Activa una organización de la que la cuenta es miembro (regenera la sesión)',
        responses: [
            new OA\Response(response: 200, description: 'Organización activa cambiada'),
            new OA\Response(response: 403, description: 'Sin membresía activa u organización no operable'),
        ]
    )]
    public function cambiar(Request $request, SelectorOrganizacion $selector, ContextoOrganizacion $contexto): JsonResponse
    {
        $datos = $request->validate(['organizacion' => ['required', 'string', 'uuid']]);

        $usuario = $request->user();
        $membresia = $selector->cambiar($request, $usuario, $datos['organizacion']);
        $contexto->establecer($membresia->organizacion, $membresia);

        return RespuestaSesion::crear($request, $usuario, $membresia);
    }
}
