<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Correo de invitación a una organización (multiempresa F2). El token solo viaja aquí. */
class InvitacionOrganizacionNotification extends Notification
{
    public function __construct(private readonly string $token, private readonly string $organizacion, private readonly string $rol)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(): string
    {
        return rtrim((string) config('app.url'), '/') . '/invitacion?token=' . urlencode($this->token);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject("Invitación a {$this->organizacion}")
            ->line("Te invitaron a colaborar en {$this->organizacion} con el rol «{$this->rol}».")
            ->action('Ver la invitación', $this->url())
            ->line('La invitación vence en 7 días. Si no la esperabas, ignora este correo.');
    }
}
