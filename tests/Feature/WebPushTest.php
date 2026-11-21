<?php

declare(strict_types=1);

use App\Models\Incidente;
use App\Models\PushSuscripcion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Notifications\IncidenteReportadoNotification;
use App\Notifications\RiesgoCriticoNotification;
use App\Services\WebPush\EnviadorWebPush;
use App\Services\WebPush\ResultadoEnvioPush;
use Mockery\MockInterface;

/**
 * Notificaciones push (Web Push): el dispositivo se suscribe desde la SPA y
 * cada notificación del sistema se envía también como push cifrado.
 */
const ENDPOINT_FCM = 'https://fcm.googleapis.com/fcm/send/abc123';

beforeEach(function () {
    config([
        'sgsi.web_push.clave_publica' => 'BPublicaDePrueba_base64url',
        'sgsi.web_push.clave_privada' => 'PrivadaDePrueba_base64url',
    ]);
    $rol = Rol::factory()->create(['nombre' => 'Responsable SGSI']);
    $this->usuario = Usuario::factory()->create(['rol_id' => $rol->id]);
    $this->otro = Usuario::factory()->create(['rol_id' => $rol->id]);
});

function suscripcionValida(string $endpoint = ENDPOINT_FCM): array
{
    return [
        'endpoint' => $endpoint,
        'keys' => [
            'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM',
            'auth' => 'tBHItJI5svbpez7KI4CCXg',
        ],
    ];
}

function suscribir(Usuario $usuario, string $endpoint = ENDPOINT_FCM): PushSuscripcion
{
    return PushSuscripcion::query()->create([
        'usuario_id' => $usuario->id,
        'endpoint' => $endpoint,
        'endpoint_hash' => hash('sha256', $endpoint),
        'p256dh' => suscripcionValida()['keys']['p256dh'],
        'auth' => suscripcionValida()['keys']['auth'],
    ]);
}

// ---------------------------------------------------------------- Suscripción

it('entrega la clave pública VAPID a un usuario autenticado', function () {
    $this->actingAs($this->usuario)->getJson('/api/v1/push/clave-publica')
        ->assertOk()
        ->assertJsonPath('data.clave_publica', 'BPublicaDePrueba_base64url');
});

it('informa que push no está disponible si no hay claves VAPID configuradas', function () {
    config(['sgsi.web_push.clave_publica' => null]);

    $this->actingAs($this->usuario)->getJson('/api/v1/push/clave-publica')
        ->assertOk()
        ->assertJsonPath('data.clave_publica', null);
});

it('registra la suscripción del dispositivo para el usuario autenticado', function () {
    $this->actingAs($this->usuario)->postJson('/api/v1/push/suscripciones', suscripcionValida())
        ->assertCreated();

    expect(PushSuscripcion::query()->where('usuario_id', $this->usuario->id)->count())->toBe(1);
});

it('no duplica la suscripción si el mismo dispositivo se registra dos veces', function () {
    $this->actingAs($this->usuario)->postJson('/api/v1/push/suscripciones', suscripcionValida())->assertCreated();
    $this->postJson('/api/v1/push/suscripciones', suscripcionValida())->assertCreated();

    expect(PushSuscripcion::query()->count())->toBe(1);
});

it('si otro usuario inicia sesión en el mismo dispositivo, la suscripción pasa a él', function () {
    suscribir($this->otro);

    $this->actingAs($this->usuario)->postJson('/api/v1/push/suscripciones', suscripcionValida())->assertCreated();

    // El usuario anterior deja de recibir avisos en ese dispositivo.
    expect(PushSuscripcion::query()->sole()->usuario_id)->toBe($this->usuario->id);
});

it('rechaza endpoints que no son de un servicio push conocido (SSRF)', function (string $endpoint) {
    $this->actingAs($this->usuario)
        ->postJson('/api/v1/push/suscripciones', suscripcionValida($endpoint))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDACION_FALLIDA');

    expect(PushSuscripcion::query()->count())->toBe(0);
})->with([
    'http sin TLS' => 'http://fcm.googleapis.com/fcm/send/abc',
    'red interna' => 'https://mysql:3306/x',
    'IP privada' => 'https://192.168.1.10/push',
    'dominio parecido' => 'https://fcm.googleapis.com.atacante.com/x',
    'metadatos cloud' => 'https://169.254.169.254/latest',
]);

it('acepta endpoints de los servicios push de los navegadores principales', function (string $endpoint) {
    $this->actingAs($this->usuario)
        ->postJson('/api/v1/push/suscripciones', suscripcionValida($endpoint))
        ->assertCreated();
})->with([
    'Chrome/Android' => 'https://fcm.googleapis.com/fcm/send/xyz',
    'Firefox' => 'https://updates.push.services.mozilla.com/wpush/v2/xyz',
    'Safari/iOS' => 'https://web.push.apple.com/QABC',
    'Windows' => 'https://wns2-par02p.notify.windows.com/w/?token=xyz',
]);

it('elimina solo la suscripción propia al desactivar push en el dispositivo', function () {
    suscribir($this->usuario);
    suscribir($this->otro, 'https://fcm.googleapis.com/fcm/send/otro');

    $this->actingAs($this->usuario)
        ->deleteJson('/api/v1/push/suscripciones', ['endpoint' => ENDPOINT_FCM])
        ->assertNoContent();
    // Intentar borrar la de otro usuario no tiene efecto.
    $this->deleteJson('/api/v1/push/suscripciones', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/otro'])
        ->assertNoContent();

    expect(PushSuscripcion::query()->pluck('usuario_id')->all())->toBe([$this->otro->id]);
});

it('envía un push de prueba solo a los dispositivos del propio usuario', function () {
    suscribir($this->usuario);
    suscribir($this->otro, 'https://fcm.googleapis.com/fcm/send/otro');

    $this->mock(EnviadorWebPush::class, function (MockInterface $m) {
        $m->shouldReceive('enviar')->once()
            ->withArgs(fn (PushSuscripcion $s, array $c) => $s->endpoint === ENDPOINT_FCM && $c['url'] === '/notificaciones')
            ->andReturn(ResultadoEnvioPush::Entregado);
    });

    $this->actingAs($this->usuario)->postJson('/api/v1/push/prueba')
        ->assertOk()
        ->assertJsonPath('data.dispositivos', 1);
});

it('exige sesión para suscribirse', function () {
    $this->postJson('/api/v1/push/suscripciones', suscripcionValida())->assertUnauthorized();
});

// ---------------------------------------------------------------- Envío

it('envía un push urgente al responsable cuando se reporta un incidente', function () {
    suscribir($this->usuario);
    $incidente = Incidente::factory()->create(['titulo' => 'Ransomware en Lab 3']);

    $this->mock(EnviadorWebPush::class, function (MockInterface $m) use ($incidente) {
        $m->shouldReceive('enviar')->once()->withArgs(function (PushSuscripcion $s, array $carga) use ($incidente) {
            return $s->endpoint === ENDPOINT_FCM
                && $carga['titulo'] === 'Nuevo incidente reportado'
                && str_contains($carga['cuerpo'], 'Ransomware en Lab 3')
                && $carga['url'] === "/incidentes/{$incidente->uuid}"
                && $carga['urgente'] === true;
        })->andReturn(ResultadoEnvioPush::Entregado);
    });

    $this->usuario->notify(new IncidenteReportadoNotification($incidente));
});

it('envía el push a todos los dispositivos del usuario', function () {
    suscribir($this->usuario);
    suscribir($this->usuario, 'https://updates.push.services.mozilla.com/wpush/v2/pc');

    $this->mock(EnviadorWebPush::class, fn (MockInterface $m) => $m->shouldReceive('enviar')->twice()->andReturn(ResultadoEnvioPush::Entregado));

    $this->usuario->notify(new IncidenteReportadoNotification(Incidente::factory()->create()));
});

it('borra la suscripción cuando el servicio push responde que ya expiró', function () {
    suscribir($this->usuario);

    $this->mock(EnviadorWebPush::class, fn (MockInterface $m) => $m->shouldReceive('enviar')->once()->andReturn(ResultadoEnvioPush::Expirada));

    $this->usuario->notify(new IncidenteReportadoNotification(Incidente::factory()->create()));

    expect(PushSuscripcion::query()->count())->toBe(0);
});

it('conserva la suscripción ante un fallo temporal del servicio push', function () {
    suscribir($this->usuario);

    $this->mock(EnviadorWebPush::class, fn (MockInterface $m) => $m->shouldReceive('enviar')->once()->andReturn(ResultadoEnvioPush::Fallida));

    $this->usuario->notify(new IncidenteReportadoNotification(Incidente::factory()->create()));

    expect(PushSuscripcion::query()->count())->toBe(1);
});

it('no intenta enviar push si el usuario no tiene dispositivos suscritos', function () {
    $this->mock(EnviadorWebPush::class, fn (MockInterface $m) => $m->shouldNotReceive('enviar'));

    $this->usuario->notify(new IncidenteReportadoNotification(Incidente::factory()->create()));

    // La notificación interna se sigue guardando igual.
    expect($this->usuario->notificaciones()->count())->toBe(1);
});

it('no envía push si las claves VAPID no están configuradas', function () {
    config(['sgsi.web_push.clave_privada' => null]);
    suscribir($this->usuario);

    $this->mock(EnviadorWebPush::class, fn (MockInterface $m) => $m->shouldNotReceive('enviar'));

    $this->usuario->notify(new IncidenteReportadoNotification(Incidente::factory()->create()));
});

it('el push de riesgo crítico abre la lista de riesgos y es urgente', function () {
    suscribir($this->usuario);
    $riesgo = \App\Models\Riesgo::factory()->create();

    $this->mock(EnviadorWebPush::class, function (MockInterface $m) {
        $m->shouldReceive('enviar')->once()
            ->withArgs(fn ($s, array $c) => $c['url'] === '/riesgos' && $c['urgente'] === true && $c['titulo'] === 'Riesgo crítico detectado')
            ->andReturn(ResultadoEnvioPush::Entregado);
    });

    $this->usuario->notify(new RiesgoCriticoNotification($riesgo));
});
