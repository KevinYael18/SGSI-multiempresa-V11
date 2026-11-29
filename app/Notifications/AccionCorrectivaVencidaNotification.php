<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\AccionCorrectiva;
use App\Notifications\Channels\BaseDatosSgsiChannel;
use App\Notifications\Channels\WebPushChannel;
use App\Support\Correo\CorreoInstitucional;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccionCorrectivaVencidaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly AccionCorrectiva $accion)
    {
    }

    public function via(object $notifiable): array
    {
        return [BaseDatosSgsiChannel::class, WebPushChannel::class, 'mail'];
    }

    public function toBaseDatosSgsi(object $notifiable): array
    {
        return [
            'tipo' => 'accion_correctiva_vencida',
            'datos' => [
                'accion_correctiva_id' => $this->accion->id,
                'mensaje' => "La acción correctiva #{$this->accion->id} venció el {$this->accion->fecha_compromiso->toDateString()}.",
            ],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $fecha = $this->accion->fecha_compromiso->locale('es')->translatedFormat('j \d\e F \d\e Y');

        return CorreoInstitucional::nuevo()
            ->asunto(\App\Support\Marca\NombreMarca::corto() . ' — Acción correctiva vencida')
            ->categoria('Aviso del SGSI · Auditorías')
            ->titulo('Acción correctiva vencida')
            ->previa("La acción correctiva #{$this->accion->id} bajo tu responsabilidad venció el {$fecha}.")
            ->saludo((string) ($notifiable->nombre ?? ''))
            ->parrafo("La acción correctiva **#{$this->accion->id}** bajo tu responsabilidad venció el **{$fecha}**.")
            ->parrafo('Revisa su avance y actualiza su estado o su fecha compromiso para mantener el seguimiento de la no conformidad.')
            // La SPA no tiene vista de detalle por acción (solo el listado, igual que el push).
            ->boton('Ver acciones correctivas', CorreoInstitucional::enlace('/acciones-correctivas'))
            ->dato('Acción correctiva', "#{$this->accion->id}")
            ->dato('Fecha compromiso', $fecha)
            ->mail();
    }
}
