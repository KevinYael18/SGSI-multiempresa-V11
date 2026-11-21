<?php

declare(strict_types=1);

use App\Events\AccionCorrectivaVencida;
use App\Jobs\NotificarAccionesVencidasJob;
use App\Models\Auditoria;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;

/*
 * Regresión: schedule:work corría en el contenedor pero routes/console.php no
 * programaba nada, así que las acciones correctivas nunca se marcaban vencidas.
 */
it('programa diariamente la revisión de acciones correctivas vencidas', function () {
    $eventos = collect(app(Schedule::class)->events())
        ->filter(fn ($evento) => $evento->description === 'sgsi:acciones-correctivas-vencidas');

    expect($eventos)->toHaveCount(1)
        ->and($eventos->first()->expression)->toBe('0 7 * * *');
});

it('marca vencidas solo las acciones fuera de plazo que siguen abiertas', function () {
    Event::fake([AccionCorrectivaVencida::class]);

    $rol = Rol::factory()->create(['nombre' => 'Administrador']);
    $responsable = Usuario::factory()->create(['rol_id' => $rol->id]);
    $noConformidad = Auditoria::factory()->create()
        ->hallazgos()->create(['severidad' => 'mayor', 'descripcion' => 'x'])
        ->noConformidades()->create(['estado' => 'abierta']);

    $crear = fn (string $fecha, string $estado) => $noConformidad->accionesCorrectivas()->create([
        'responsable_id' => $responsable->id,
        'fecha_compromiso' => $fecha,
        'estado' => $estado,
    ]);

    $fueraDePlazo = $crear(now()->subDays(3)->toDateString(), 'abierta');
    $enPlazo = $crear(now()->addDays(3)->toDateString(), 'abierta');
    $cerrada = $crear(now()->subDays(3)->toDateString(), 'cerrada');

    app()->call([new NotificarAccionesVencidasJob(), 'handle']);

    $estado = fn ($accion) => $accion->fresh()->estado->value;

    expect($estado($fueraDePlazo))->toBe('vencida')
        ->and($estado($enPlazo))->toBe('abierta')
        ->and($estado($cerrada))->toBe('cerrada');
    Event::assertDispatchedTimes(AccionCorrectivaVencida::class, 1);

    // Idempotente: una segunda ejecución no vuelve a notificar.
    app()->call([new NotificarAccionesVencidasJob(), 'handle']);
    Event::assertDispatchedTimes(AccionCorrectivaVencida::class, 1);
});
