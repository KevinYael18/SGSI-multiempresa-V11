<?php

declare(strict_types=1);

use App\Jobs\NotificarAccionesVencidasJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
 * Reemplaza el routes/console.php del esqueleto de Laravel (ver Dockerfile).
 *
 * El proceso `schedule:work` ya corre dentro del contenedor `app` (supervisord),
 * pero sin este archivo no había ninguna tarea programada: las acciones
 * correctivas fuera de plazo nunca se marcaban como vencidas ni se notificaban.
 */

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Marca como vencidas las acciones correctivas fuera de plazo y dispara el
// evento AccionCorrectivaVencida (notificación en el sistema + correo).
// Idempotente: solo toma las que aún no están cerradas ni vencidas.
Schedule::job(new NotificarAccionesVencidasJob())
    ->dailyAt('07:00')
    ->timezone('America/Mexico_City')
    ->name('sgsi:acciones-correctivas-vencidas')
    ->withoutOverlapping();

// Multiempresa F7 (P-4, PD-01): la IP de origen de la bitácora se conserva 12 meses.
Schedule::command('sgsi:purgar-ip-bitacora')
    ->dailyAt('03:30')
    ->timezone('America/Mexico_City')
    ->name('sgsi:purgar-ip-bitacora')
    ->withoutOverlapping();

// Multiempresa F9b: estados de los accesos de soporte (caducidad de 24 h y expiración; la
// expiración de 2 h la aplica además cada petición, sin depender de esta tarea).
Schedule::command('sgsi:accesos-soporte')
    ->everyFiveMinutes()
    ->name('sgsi:accesos-soporte')
    ->withoutOverlapping();
