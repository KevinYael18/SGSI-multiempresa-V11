<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Riesgo;
use App\Notifications\Channels\BaseDatosSgsiChannel;
use App\Notifications\Channels\WebPushChannel;
use App\Support\Correo\CorreoInstitucional;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RiesgoCriticoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Riesgo $riesgo)
    {
    }

    public function via(object $notifiable): array
    {
        return [BaseDatosSgsiChannel::class, WebPushChannel::class, 'mail'];
    }

    public function toBaseDatosSgsi(object $notifiable): array
    {
        return [
            'tipo' => 'riesgo_critico_detectado',
            'datos' => [
                'riesgo_id' => $this->riesgo->id,
                'activo_id' => $this->riesgo->activo_id,
                'mensaje' => "Se detectó un riesgo crítico (#{$this->riesgo->id}) sin tratamiento asignado.",
            ],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return CorreoInstitucional::nuevo()
            ->asunto(\App\Support\Marca\NombreMarca::corto() . ' — Riesgo crítico sin tratamiento')
            ->categoria('Aviso del SGSI · Riesgos')
            ->titulo('Riesgo crítico sin tratamiento')
            ->previa("Se detectó un riesgo crítico (#{$this->riesgo->id}) sin tratamiento asignado.")
            ->saludo((string) ($notifiable->nombre ?? ''))
            ->parrafo("Se detectó un **riesgo crítico (#{$this->riesgo->id})** sin tratamiento asignado.")
            ->parrafo('Por favor asigna un tratamiento (Mitigar, Transferir, Evitar o Aceptar) lo antes posible.')
            // La SPA no tiene ruta /riesgos/{id} (solo el listado, igual que el push).
            ->boton('Revisar riesgos', CorreoInstitucional::enlace('/riesgos'))
            ->aviso('Atención prioritaria', ['Un riesgo crítico sin tratamiento expone a la organización. Atiéndelo conforme al plan de tratamiento de riesgos.'], 'peligro')
            ->mail();
    }
}
