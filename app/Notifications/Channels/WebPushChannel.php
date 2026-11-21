<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Models\PushSuscripcion;
use App\Models\Usuario;
use App\Services\WebPush\ContenidoPush;
use App\Services\WebPush\EnviadorWebPush;
use App\Services\WebPush\ResultadoEnvioPush;
use Illuminate\Notifications\Notification;

/**
 * Canal «push»: reenvía a cada dispositivo suscrito del usuario la misma
 * notificación que BaseDatosSgsiChannel guarda en la bandeja interna.
 * Corre dentro del job en cola de la notificación (ShouldQueue), así que no
 * retrasa la petición que la originó.
 */
class WebPushChannel
{
    public function __construct(private readonly EnviadorWebPush $enviador)
    {
    }

    public static function configurado(): bool
    {
        return filled(config('sgsi.web_push.clave_publica')) && filled(config('sgsi.web_push.clave_privada'));
    }

    public function send(Usuario $notifiable, Notification $notification): void
    {
        if (!self::configurado() || !method_exists($notification, 'toBaseDatosSgsi')) {
            return;
        }

        $suscripciones = PushSuscripcion::query()->where('usuario_id', $notifiable->id)->get();
        if ($suscripciones->isEmpty()) {
            return;
        }

        $carga = ContenidoPush::desde($notification->toBaseDatosSgsi($notifiable));

        foreach ($suscripciones as $suscripcion) {
            // El navegador canceló la suscripción (desinstaló la app, revocó el permiso…).
            if ($this->enviador->enviar($suscripcion, $carga) === ResultadoEnvioPush::Expirada) {
                $suscripcion->delete();
            }
        }
    }
}
