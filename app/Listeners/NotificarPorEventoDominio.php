<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\Contracts\GeneraNotificacion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

/**
 * ShouldQueue: el envío (BD + correo vía Mailpit/SMTP) ocurre en background,
 * nunca bloquea la respuesta HTTP del endpoint que disparó el evento.
 */
class NotificarPorEventoDominio implements ShouldQueue
{
    public function handle(GeneraNotificacion $evento): void
    {
        // Multiempresa F5: solo MIEMBROS activos de la organización del evento (la
        // del payload del job). Sin organización no se notifica a nadie (fail-closed).
        $organizacionId = app(\App\Support\ContextoOrganizacion::class)->id();
        if ($organizacionId === null) {
            return;
        }
        $destinatarios = collect($evento->destinatarios())
            ->filter(fn ($u) => $u instanceof \App\Models\Usuario && $u->membresiaEn($organizacionId)?->estaActiva() === true);
        if ($destinatarios->isNotEmpty()) {
            Notification::send($destinatarios, $evento->notificacion());
        }
    }
}