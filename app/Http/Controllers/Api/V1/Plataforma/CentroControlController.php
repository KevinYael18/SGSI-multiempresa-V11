<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\Invitacion;
use App\Models\Usuario;
use App\Services\Plataforma\CentroControlService;
use App\Services\Plataforma\OperadorPlataformaService;
use App\Support\Paginacion;
use App\Support\Plataforma\PermisosPlataforma;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Centro de Control de la plataforma: indicadores globales, invitaciones de
 * incorporación y operadores de plataforma. Operador activo con 2FA
 * (EsOperadorPlataforma); cada acción, además, con su permiso (PermisoPlataforma).
 */
class CentroControlController extends Controller
{
    public function __construct(
        private readonly CentroControlService $centro,
        private readonly OperadorPlataformaService $operadores,
    ) {
    }

    public function resumen(): JsonResponse
    {
        return response()->json(['data' => $this->centro->resumen()]);
    }

    public function invitaciones(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'estado' => ['nullable', Rule::in(['pendiente', 'aceptada', 'cancelada', 'vencida'])],
            'organizacion' => ['nullable', 'uuid'],
        ]);
        $pagina = $this->centro->invitaciones($datos['estado'] ?? null, $datos['organizacion'] ?? null, Paginacion::porPagina($request, 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn (Invitacion $i) => $this->centro->describirInvitacion($i))->values(),
            'meta' => ['current_page' => $pagina->currentPage(), 'last_page' => $pagina->lastPage(), 'total' => $pagina->total()],
        ]);
    }

    public function reenviarInvitacion(Request $request, string $uuid): JsonResponse
    {
        $this->centro->reenviar($uuid, $request->user());

        return response()->json(['data' => ['mensaje' => 'Se envió un enlace nuevo; el anterior dejó de funcionar.']], 202);
    }

    public function cancelarInvitacion(Request $request, string $uuid): JsonResponse
    {
        $this->centro->cancelar($uuid, $request->user());

        return response()->json(['data' => ['mensaje' => 'Invitación cancelada: su enlace ya no funciona.']]);
    }

    // ---------------------------------------------------------------- Operadores de plataforma

    public function operadores(): JsonResponse
    {
        return response()->json(['data' => $this->operadores->listar(), 'permisos' => PermisosPlataforma::catalogo()]);
    }

    public function crearOperador(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'email', 'max:150'],
            'permisos' => ['required', 'array', 'min:1'],
            'permisos.*' => ['string', Rule::in(PermisosPlataforma::todos())],
        ]);
        $resultado = $this->operadores->crear($datos['nombre'], $datos['email'], $datos['permisos'], $request->user());

        return response()->json(['data' => $resultado['operador'], 'cuenta_nueva' => $resultado['cuenta_nueva']], 201);
    }

    public function permisosOperador(Request $request, string $uuid): JsonResponse
    {
        $datos = $request->validate([
            'permisos' => ['required', 'array', 'min:1'],
            'permisos.*' => ['string', Rule::in(PermisosPlataforma::todos())],
        ]);

        return response()->json(['data' => $this->operadores->cambiarPermisos($this->usuario($uuid), $datos['permisos'], $request->user())]);
    }

    public function habilitarOperador(Request $request, string $uuid): JsonResponse
    {
        return response()->json(['data' => $this->operadores->cambiarActivo($this->usuario($uuid), true, $request->user())]);
    }

    public function deshabilitarOperador(Request $request, string $uuid): JsonResponse
    {
        return response()->json(['data' => $this->operadores->cambiarActivo($this->usuario($uuid), false, $request->user())]);
    }

    public function reenviarAccesoOperador(Request $request, string $uuid): JsonResponse
    {
        $this->operadores->reenviarAcceso($this->usuario($uuid), $request->user());

        return response()->json(['data' => ['mensaje' => 'Se envió de nuevo el correo con el enlace para crear su contraseña.']], 202);
    }

    private function usuario(string $uuid): Usuario
    {
        return Usuario::query()->where('uuid', $uuid)->firstOrFail();
    }
}
