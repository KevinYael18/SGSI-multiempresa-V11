<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\AccionCorrectivaVencida;
use App\Repositories\Contracts\AccionCorrectivaRepositoryInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Disparado por el Scheduler (php artisan schedule:work, corriendo dentro
 * del único contenedor `app` vía supervisord — ver docs/02...). Marca
 * vencidas las acciones correctivas fuera de plazo; la notificación real
 * (BD + correo) la genera el listener NotificarPorEventoDominio al
 * escuchar AccionCorrectivaVencida (GeneraNotificacion), no este Job.
 */
class NotificarAccionesVencidasJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(AccionCorrectivaRepositoryInterface $acciones, \App\Services\Organizacion\ModuloService $modulos): void
    {
        $ctx = app(\App\Support\ContextoOrganizacion::class);
        if ($ctx->tieneContexto()) {
            $this->procesar($acciones, $modulos);

            return;
        }
        // Multiempresa F5: el Scheduler no tiene organización; se procesa CADA
        // organización operable dentro de su propio contexto (nunca «todas» juntas).
        \App\Models\Organizacion::query()->orderBy('id')->get()
            ->filter(fn (\App\Models\Organizacion $o) => $o->esOperable())
            ->each(fn (\App\Models\Organizacion $o) => $ctx->ejecutarEn($o, fn () => $this->procesar($acciones, $modulos)));
    }

    private function procesar(AccionCorrectivaRepositoryInterface $acciones, \App\Services\Organizacion\ModuloService $modulos): void
    {
        // Con el módulo de auditorías desactivado no se marcan ni se notifican vencimientos
        // (los datos se conservan y se procesarán al reactivarlo).
        if (! $modulos->estaActivo('auditorias')) {
            return;
        }
        foreach ($acciones->vencidasNoMarcadas() as $accion) {
            $accion->update(['estado' => 'vencida']);
            event(new AccionCorrectivaVencida($accion));
        }
    }
}