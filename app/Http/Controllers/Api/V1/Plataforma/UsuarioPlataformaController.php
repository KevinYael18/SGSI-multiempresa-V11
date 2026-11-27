<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Plataforma;

use App\Enums\EstadoUsuario;
use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\GestionCuentasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Suspensión GLOBAL de una cuenta (P-1 / ADR-15, diseño §11.4): exclusiva del
 * operador de plataforma. Bloquea la identidad en TODAS sus organizaciones y
 * cierra sus sesiones; sus membresías se conservan con su estado.
 * Respuesta con metadatos de la cuenta, sin datos operativos (ADR-05).
 */
class UsuarioPlataformaController extends Controller
{
    #[OA\Post(path: '/api/v1/plataforma/usuarios/{uuid}/suspender', tags: ['Plataforma'], summary: 'Suspende la cuenta global (solo operador con 2FA)')]
    public function suspender(Request $request, string $uuid, GestionCuentasService $cuentas): JsonResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:255']]);
        $usuario = Usuario::query()->where('uuid', $uuid)->firstOrFail();
        if ($usuario->estado !== EstadoUsuario::Activo) {
            return $this->respuesta($usuario);
        }

        return $this->respuesta($cuentas->suspender($usuario, $request->user(), $datos['motivo']));
    }

    #[OA\Post(path: '/api/v1/plataforma/usuarios/{uuid}/reactivar', tags: ['Plataforma'], summary: 'Reactiva la cuenta global (solo operador con 2FA)')]
    public function reactivar(Request $request, string $uuid, GestionCuentasService $cuentas): JsonResponse
    {
        $usuario = Usuario::query()->where('uuid', $uuid)->firstOrFail();
        if ($usuario->estado === EstadoUsuario::Activo) {
            return $this->respuesta($usuario);
        }

        return $this->respuesta($cuentas->reactivar($usuario, $request->user()));
    }

    private function respuesta(Usuario $usuario): JsonResponse
    {
        return response()->json(['data' => [
            'uuid' => $usuario->uuid,
            'estado' => $usuario->estado->value,
            'suspendido_at' => $usuario->suspendido_at?->toIso8601String(),
            'motivo_suspension' => $usuario->motivo_suspension,
        ]]);
    }
}
