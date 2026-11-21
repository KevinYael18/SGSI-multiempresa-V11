<?php

declare(strict_types=1);

namespace App\Services\WebPush;

use App\Models\PushSuscripcion;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Envía un push cifrado (RFC 8291, aes128gcm) firmado con VAPID (RFC 8292)
 * a UNA suscripción. Aislado en su propia clase para poder simularlo en las
 * pruebas sin llamar a servicios externos.
 */
class EnviadorWebPush
{
    private const TIMEOUT_SEGUNDOS = 10;
    private const LONGITUD_MAX_TOPIC = 32;

    /** @param array{titulo:string, cuerpo:string, url:string, urgente:bool, etiqueta:string} $carga */
    public function enviar(PushSuscripcion $suscripcion, array $carga): ResultadoEnvioPush
    {
        try {
            $reporte = $this->cliente()->sendOneNotification(
                Subscription::create([
                    'endpoint' => $suscripcion->endpoint,
                    'publicKey' => $suscripcion->p256dh,
                    'authToken' => $suscripcion->auth,
                    'contentEncoding' => 'aes128gcm',
                ]),
                json_encode($carga, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                [
                    'TTL' => (int) config('sgsi.web_push.ttl_segundos', 86400),
                    // «high» despierta al celular aunque esté en ahorro de batería.
                    'urgency' => $carga['urgente'] ? 'high' : 'normal',
                    // Un aviso nuevo del mismo tema reemplaza al pendiente de entregar.
                    'topic' => substr(preg_replace('/[^A-Za-z0-9_-]/', '', $carga['etiqueta']) ?? '', 0, self::LONGITUD_MAX_TOPIC),
                ]
            );
        } catch (Throwable $e) {
            Log::warning('Web Push: no se pudo enviar.', ['suscripcion_id' => $suscripcion->id, 'error' => $e->getMessage()]);

            return ResultadoEnvioPush::Fallida;
        }

        if ($reporte->isSuccess()) {
            return ResultadoEnvioPush::Entregado;
        }
        if ($reporte->isSubscriptionExpired()) {
            return ResultadoEnvioPush::Expirada;
        }

        Log::warning('Web Push: el servicio push rechazó el envío.', [
            'suscripcion_id' => $suscripcion->id,
            'motivo' => $reporte->getReason(),
        ]);

        return ResultadoEnvioPush::Fallida;
    }

    private function cliente(): WebPush
    {
        return new WebPush(
            ['VAPID' => [
                'subject' => (string) config('sgsi.web_push.sujeto'),
                'publicKey' => (string) config('sgsi.web_push.clave_publica'),
                'privateKey' => (string) config('sgsi.web_push.clave_privada'),
            ]],
            [],
            self::TIMEOUT_SEGUNDOS,
            // Defensa adicional contra SSRF: nunca seguir redirecciones del servicio push.
            ['allow_redirects' => false]
        );
    }
}
