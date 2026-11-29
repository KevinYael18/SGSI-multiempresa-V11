<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\DocumentoVersion;
use App\Notifications\Channels\BaseDatosSgsiChannel;
use App\Notifications\Channels\WebPushChannel;
use App\Support\Correo\CorreoInstitucional;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NuevaVersionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly DocumentoVersion $version)
    {
    }

    public function via(object $notifiable): array
    {
        return [BaseDatosSgsiChannel::class, WebPushChannel::class, 'mail'];
    }

    public function toBaseDatosSgsi(object $notifiable): array
    {
        return [
            'tipo' => 'nueva_version_documento',
            'datos' => [
                'documento_id' => $this->version->documento_id,
                'numero_version' => $this->version->numero_version,
                'mensaje' => "Hay una nueva versión (v{$this->version->numero_version}) pendiente de revisión.",
            ],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $documento = $this->version->documento;

        return CorreoInstitucional::nuevo()
            ->asunto(\App\Support\Marca\NombreMarca::corto() . ' — Nueva versión de documento pendiente de revisión')
            ->categoria('Aviso del SGSI · Documentos')
            ->titulo('Nueva versión pendiente de revisión')
            ->previa("Hay una nueva versión (v{$this->version->numero_version}) pendiente de revisión.")
            ->saludo((string) ($notifiable->nombre ?? ''))
            ->parrafo('Hay una nueva versión ' . ($documento ? "del documento **«{$documento->titulo}»** " : '') . "(**v{$this->version->numero_version}**) pendiente de revisión.")
            ->boton('Revisar la versión', CorreoInstitucional::enlace($documento ? '/documentos/' . $documento->uuid : '/documentos'))
            ->dato('Versión', 'v' . $this->version->numero_version)
            ->dato('Estado', 'Pendiente de revisión')
            ->mail();
    }
}
