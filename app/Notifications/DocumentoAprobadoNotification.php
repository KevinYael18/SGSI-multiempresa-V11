<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Documento;
use App\Notifications\Channels\BaseDatosSgsiChannel;
use App\Notifications\Channels\WebPushChannel;
use App\Support\Correo\CorreoInstitucional;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DocumentoAprobadoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Documento $documento)
    {
    }

    public function via(object $notifiable): array
    {
        return [BaseDatosSgsiChannel::class, WebPushChannel::class, 'mail'];
    }

    public function toBaseDatosSgsi(object $notifiable): array
    {
        return [
            'tipo' => 'documento_aprobado',
            'datos' => [
                'documento_uuid' => $this->documento->uuid,
                'mensaje' => "El documento \"{$this->documento->titulo}\" fue aprobado y está listo para publicarse.",
            ],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return CorreoInstitucional::nuevo()
            ->asunto(\App\Support\Marca\NombreMarca::corto() . ' — Documento aprobado')
            ->categoria('Aviso del SGSI · Documentos')
            ->titulo('Documento aprobado')
            ->previa("El documento «{$this->documento->titulo}» fue aprobado y está listo para publicarse.")
            ->saludo((string) ($notifiable->nombre ?? ''))
            ->parrafo("El documento **«{$this->documento->titulo}»** fue aprobado y está listo para publicarse.")
            ->boton('Ver el documento', CorreoInstitucional::enlace('/documentos/' . $this->documento->uuid))
            ->dato('Documento', (string) $this->documento->titulo)
            ->dato('Estado', 'Aprobado')
            ->mail();
    }
}
