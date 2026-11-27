<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarPushSuscripcionRequest;
use App\Http\Responses\ApiResponse;
use App\Models\PushSuscripcion;
use App\Notifications\Channels\WebPushChannel;
use App\Services\WebPush\EnviadorWebPush;
use App\Services\WebPush\ResultadoEnvioPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Suscripciones Web Push del dispositivo actual. Siempre sobre el usuario
 * autenticado: no hay IDs en la ruta y solo se puede borrar lo propio.
 */
class PushSuscripcionController extends Controller
{
    private const LONGITUD_MAX_USER_AGENT = 255;

    #[OA\Get(path: '/api/v1/push/clave-publica', tags: ['Notificaciones'], summary: 'Clave pública VAPID (null si push no está configurado)')]
    public function clavePublica(): JsonResponse
    {
        $clave = WebPushChannel::configurado() ? (string) config('sgsi.web_push.clave_publica') : null;

        return response()->json(['data' => ['clave_publica' => $clave]]);
    }

    #[OA\Post(path: '/api/v1/push/suscripciones', tags: ['Notificaciones'], summary: 'Registra (o reasigna) la suscripción push de este dispositivo')]
    public function guardar(GuardarPushSuscripcionRequest $request): JsonResponse
    {
        $endpoint = $request->string('endpoint')->toString();

        // updateOrCreate por hash: si otra cuenta usó antes este navegador, la
        // suscripción pasa a la cuenta actual y la anterior deja de recibir avisos.
        PushSuscripcion::query()->updateOrCreate(
            ['endpoint_hash' => PushSuscripcion::hashDe($endpoint)],
            [
                'usuario_id' => $request->user()->id,
                'endpoint' => $endpoint,
                'p256dh' => $request->string('keys.p256dh')->toString(),
                'auth' => $request->string('keys.auth')->toString(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, self::LONGITUD_MAX_USER_AGENT),
            ]
        );

        return ApiResponse::mensaje('Notificaciones activadas en este dispositivo.', 201);
    }

    #[OA\Post(path: '/api/v1/push/prueba', tags: ['Notificaciones'], summary: 'Envía un push de prueba a los dispositivos del usuario')]
    public function prueba(Request $request, EnviadorWebPush $enviador): JsonResponse
    {
        $carga = [
            'titulo' => 'Prueba de notificación',
            'cuerpo' => 'Las notificaciones de ' . \App\Support\Marca\NombreMarca::corto() . ' llegan correctamente a este dispositivo.',
            'url' => '/notificaciones',
            'urgente' => false,
            'etiqueta' => 'prueba',
        ];

        $suscripciones = PushSuscripcion::query()->where('usuario_id', $request->user()->id)->get();
        $entregadas = 0;
        foreach ($suscripciones as $suscripcion) {
            $resultado = $enviador->enviar($suscripcion, $carga);
            if ($resultado === ResultadoEnvioPush::Expirada) {
                $suscripcion->delete();
            }
            $entregadas += $resultado === ResultadoEnvioPush::Entregado ? 1 : 0;
        }

        return response()->json(['data' => ['dispositivos' => $entregadas]]);
    }

    #[OA\Delete(path: '/api/v1/push/suscripciones', tags: ['Notificaciones'], summary: 'Quita la suscripción push de este dispositivo')]
    public function eliminar(Request $request): JsonResponse
    {
        $datos = $request->validate(['endpoint' => ['required', 'string', 'max:2048']]);

        PushSuscripcion::query()
            ->where('usuario_id', $request->user()->id)
            ->where('endpoint_hash', PushSuscripcion::hashDe($datos['endpoint']))
            ->delete();

        return ApiResponse::sinContenido();
    }
}
