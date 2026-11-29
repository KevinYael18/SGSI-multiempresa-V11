<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Support\Correo\CorreoInstitucional;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Centro de Control: bienvenida a un operador de plataforma NUEVO. Lleva el enlace
 * seguro (token del Password Broker) para crear su contraseña y los pasos para
 * entrar. Se envía dentro de la organización de la instalación (su marca).
 */
class AccesoOperadorNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $token, private readonly string $organizacion, private readonly string $portal)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(object $notifiable): string
    {
        return rtrim((string) config('app.url'), '/')
            . '/restablecer-password?token=' . urlencode($this->token)
            . '&email=' . urlencode((string) $notifiable->getEmailForPasswordReset())
            . '&org=' . urlencode($this->portal) . '&bienvenida=1';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutos = (int) config('auth.passwords.' . config('auth.defaults.passwords', 'users') . '.expire', 60);
        $acceso = rtrim((string) config('app.url'), '/') . '/acceso/' . rawurlencode($this->portal);

        return CorreoInstitucional::nuevo()
            ->asunto("Tu acceso al Centro de Control · {$this->organizacion}")
            ->categoria('Centro de Control')
            ->titulo('Bienvenida como operador de plataforma')
            ->previa('Crea tu contraseña para entrar al Centro de Control.')
            ->saludo((string) ($notifiable->nombre ?? ''))
            ->parrafo("Te dieron acceso como **operador de plataforma** de {$this->organizacion}.")
            ->parrafo('**1.** Crea tu contraseña con el botón de abajo.')
            ->parrafo("**2.** Inicia sesión en {$acceso}")
            ->parrafo('**3.** Activa la verificación en dos pasos (te la pedirá el sistema) y entrarás al Centro de Control.')
            ->boton('Crear mi contraseña', $this->url($notifiable))
            ->dato('Vigencia del enlace', RestablecerPasswordNotification::describirVigencia($minutos) . ' · un solo uso')
            ->dato('Cuenta', (string) $notifiable->getEmailForPasswordReset())
            ->nota('Si el enlace vence, pide a otro operador que use «Reenviar acceso».')
            ->aviso('¿No esperabas este correo?', ['Ignóralo: sin la contraseña nadie puede entrar con tu cuenta.'], 'info')
            ->mail();
    }
}
