<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Incidente;
use App\Notifications\Channels\BaseDatosSgsiChannel;
use App\Notifications\Channels\WebPushChannel;
use App\Support\Correo\CorreoInstitucional;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class IncidenteReportadoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Incidente $incidente)
    {
    }

    public function via(object $notifiable): array
    {
        return [BaseDatosSgsiChannel::class, WebPushChannel::class, 'mail'];
    }

    public function toBaseDatosSgsi(object $notifiable): array
    {
        return [
            'tipo' => 'incidente_reportado',
            'datos' => [
                'incidente_uuid' => $this->incidente->uuid,
                'titulo' => $this->incidente->titulo,
                'mensaje' => "Se reportó un nuevo incidente sobre un activo bajo su responsabilidad: {$this->incidente->titulo}",
            ],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return CorreoInstitucional::nuevo()
            ->asunto(\App\Support\Marca\NombreMarca::corto() . ' — Nuevo incidente reportado')
            ->categoria('Aviso del SGSI · Incidentes')
            ->titulo('Nuevo incidente reportado')
            ->previa("Se reportó un incidente sobre un activo bajo tu responsabilidad: {$this->incidente->titulo}")
            ->saludo((string) ($notifiable->nombre ?? ''))
            ->parrafo("Se reportó un nuevo incidente sobre un activo bajo tu responsabilidad: **{$this->incidente->titulo}**.")
            ->parrafo('Revísalo para evaluar su impacto y dar seguimiento a su atención.')
            ->boton('Ver el incidente', CorreoInstitucional::enlace('/incidentes/' . $this->incidente->uuid))
            ->dato('Incidente', (string) $this->incidente->titulo)
            ->mail();
    }
}
