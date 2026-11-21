<?php

declare(strict_types=1);

use App\Events\Contracts\GeneraNotificacion;
use App\Events\Contracts\RegistraBitacora;
use App\Events\IntentoFallidoLogin;
use App\Events\UsuarioAutenticado;
use Illuminate\Support\Facades\Event;

/**
 * Cada listener se registra UNA sola vez (EventServiceProvider::$listen).
 * Antes, el autodescubrimiento de Laravel 12 los registraba por segunda vez:
 * cada login quedaba dos veces en la bitácora, cada intento fallido contaba
 * doble para el bloqueo y cada notificación se enviaba dos veces.
 */
it('registra una sola vez cada listener de los eventos de dominio', function (string $evento) {
    expect(Event::getRawListeners()[$evento] ?? [])->toHaveCount(1);
})->with([
    'login exitoso' => UsuarioAutenticado::class,
    'intento fallido' => IntentoFallidoLogin::class,
    'bitácora genérica' => RegistraBitacora::class,
    'notificaciones' => GeneraNotificacion::class,
]);
