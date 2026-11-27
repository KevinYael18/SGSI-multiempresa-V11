<?php

declare(strict_types=1);

namespace App\Events;

use App\Events\Contracts\GeneraNotificacion;
use App\Models\Riesgo;
use App\Models\Usuario;
use App\Notifications\RiesgoCriticoNotification;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class RiesgoCriticoDetectado implements GeneraNotificacion
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Riesgo $riesgo)
    {
    }

    public function destinatarios(): Collection
    {
        // Multiempresa F2: miembros ACTIVOS de la organización actual con el rol de sistema
        // responsable_sgsi (por clave, no por nombre). Destinatarios por organización: F7.
        $organizacionId = app(\App\Services\Organizacion\OrganizacionService::class)->actual()->id;

        return Usuario::query()->whereHas('membresias', fn ($m) => $m->where('organizacion_id', $organizacionId)
            ->where('estado', \App\Enums\EstadoMembresia::Activa->value)
            ->whereHas('rol', fn ($q) => $q->where('clave_sistema', \App\Support\Roles\PlantillasRoles::RESPONSABLE_SGSI)))->get();
    }

    public function notificacion(): Notification
    {
        return new RiesgoCriticoNotification($this->riesgo);
    }
}