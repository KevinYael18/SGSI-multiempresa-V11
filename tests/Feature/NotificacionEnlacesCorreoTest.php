<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Riesgo;
use App\Models\Rol;
use App\Models\Usuario;
use App\Notifications\AccionCorrectivaVencidaNotification;
use App\Notifications\RiesgoCriticoNotification;

/*
 * Regresión: los correos enlazaban a /riesgos/{id} y /acciones-correctivas/{id},
 * rutas que no existen en la SPA (frontend/src/router/index.js), así que el
 * botón del correo abría la página «no encontrada».
 */
beforeEach(function () {
    $this->usuario = Usuario::factory()->create(['rol_id' => Rol::factory()->create()->id]);
});

it('el correo de riesgo crítico enlaza al listado de riesgos', function () {
    $correo = (new RiesgoCriticoNotification(Riesgo::factory()->create()))->toMail($this->usuario);

    // Entra por el portal de su organización (si la hay) y abre el listado de riesgos.
    expect($correo->actionUrl)->toStartWith(rtrim((string) config('app.url'), '/'))
        ->and(urldecode($correo->actionUrl))->toEndWith('/riesgos');
});

it('el correo de acción vencida enlaza al listado de acciones correctivas', function () {
    $accion = Auditoria::factory()->create()
        ->hallazgos()->create(['severidad' => 'mayor', 'descripcion' => 'x'])
        ->noConformidades()->create(['estado' => 'abierta'])
        ->accionesCorrectivas()->create([
            'responsable_id' => $this->usuario->id,
            'fecha_compromiso' => now()->subDay()->toDateString(),
            'estado' => 'abierta',
        ]);

    $correo = (new AccionCorrectivaVencidaNotification($accion))->toMail($this->usuario);

    expect($correo->actionUrl)->toStartWith(rtrim((string) config('app.url'), '/'))
        ->and(urldecode($correo->actionUrl))->toEndWith('/acciones-correctivas');
});
