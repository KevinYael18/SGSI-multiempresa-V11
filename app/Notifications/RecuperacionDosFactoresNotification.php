<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correos de la recuperación asistida de la 2FA (multiempresa F2, ADR-21).
 * Nunca contienen el secreto ni códigos: solo enlaces de un solo uso para
 * confirmar o cancelar la solicitud.
 */
class RecuperacionDosFactoresNotification extends Notification
{
    public const CONFIRMAR = 'confirmar';
    public const AVISO = 'aviso';
    public const EJECUTADA = 'ejecutada';

    public function __construct(
        private readonly string $tipo,
        private readonly ?string $tokenConfirmacion = null,
        private readonly ?string $tokenCancelacion = null,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(string $ruta, string $token): string
    {
        return rtrim((string) config('app.url'), '/') . '/recuperar-2fa/' . $ruta . '?token=' . urlencode($token);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $nombre = app(\App\Services\Marca\MarcaService::class)->paraCorreo()['nombre_corto'] ?? 'SGSI';
        $mensaje = (new MailMessage())->greeting('Hola, ' . $notifiable->nombre);

        return match ($this->tipo) {
            self::CONFIRMAR => $mensaje->subject("Confirma la recuperación de tu verificación en dos pasos · {$nombre}")
                ->line('Recibimos una solicitud para recuperar el acceso a tu cuenta sin tu app de verificación en dos pasos.')
                ->action('Confirmar la solicitud', $this->url('confirmar', (string) $this->tokenConfirmacion))
                ->line('Si no fuiste tú, cancela la solicitud con este enlace: ' . $this->url('cancelar', (string) $this->tokenCancelacion))
                ->line('Por seguridad, después de confirmarla habrá una espera de 24 horas y un administrador deberá validarla.'),
            self::AVISO => $mensaje->subject("Tu verificación en dos pasos se desactivará en 24 horas · {$nombre}")
                ->line('Confirmaste la solicitud. Dentro de 24 horas, y tras la validación de un administrador, un operador de la plataforma desactivará tu verificación en dos pasos.')
                ->line('Si no fuiste tú, cancélala ahora: ' . $this->url('cancelar', (string) $this->tokenCancelacion)),
            default => $mensaje->subject("Se desactivó tu verificación en dos pasos · {$nombre}")
                ->line('Tu verificación en dos pasos se desactivó. En tu próximo inicio de sesión deberás configurarla de nuevo si tu rol la exige.')
                ->line('Si no reconoces esta acción, comunícate de inmediato con el administrador de tu organización.'),
        };
    }
}
