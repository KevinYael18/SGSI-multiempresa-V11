<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Support\Correo\CorreoInstitucional;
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
        return CorreoInstitucional::nuevo()
            ->asunto("Invitación a {$this->organizacion}")
            ->categoria('Invitación')
            ->titulo("Te invitaron a {$this->organizacion}")
            ->previa("Te invitaron a colaborar en {$this->organizacion} con el rol «{$this->rol}».")
            ->saludo(null)
            ->parrafo("Te invitaron a colaborar en **{$this->organizacion}** con el rol **«{$this->rol}»** en su Sistema de Gestión de Seguridad de la Información.")
            ->parrafo('Presiona el botón para ver la invitación. Si aún no tienes cuenta, la crearás en ese momento; si ya tienes una, inicia sesión para aceptarla.')
            ->boton('Ver la invitación', $this->url())
            ->dato('Organización', $this->organizacion)
            ->dato('Rol', $this->rol)
            ->nota('La invitación vence en 7 días y solo la puede usar la persona a la que se envió. Si te llega una nueva, usa siempre la más reciente.')
            ->aviso('¿No la esperabas?', ['Ignora este correo: sin aceptar la invitación no se crea ninguna cuenta ni se comparte información.'], 'info')
            ->mail();
    }
}
