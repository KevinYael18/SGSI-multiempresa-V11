<?php

declare(strict_types=1);

use App\Models\Membresia;
use App\Models\Organizacion;
use App\Models\Usuario;
use App\Notifications\RestablecerPasswordNotification;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Multiempresa: cada organización tiene su portal (/acceso/{slug}). Solo sus
 * miembros entran por él y la sesión queda fijada a ella.
 */
const MTP_CLAVE = 'ClaveSegura2026!';

beforeEach(function () {
    $this->seed(RolesPermisosSeeder::class);
    $instalador = app(InstaladorRolesOrganizacion::class);
    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $this->orgB = new Organizacion(['nombre' => 'Plantel Demo', 'nombre_sistema' => 'SGSI', 'nombre_corto' => 'PDemo']);
    $this->orgB->forceFill(['uuid' => (string) Str::uuid(), 'slug' => 'plantel-demo'])->save();
    $this->rolesA = $instalador->instalar($this->orgA);
    $this->rolesB = $instalador->instalar($this->orgB);
    // Cuentas sin 2FA (rol consulta) para probar el portal sin el segundo paso.
    $this->deA = Usuario::factory()->create(['email' => 'a@demo.test', 'password_hash' => Hash::make(MTP_CLAVE), 'rol_id' => $this->rolesA[PlantillasRoles::CONSULTA]->id]);
    $this->deB = Usuario::factory()->create(['email' => 'b@demo.test', 'password_hash' => Hash::make(MTP_CLAVE), 'rol_id' => $this->rolesB[PlantillasRoles::CONSULTA]->id]);
    $this->ambas = Usuario::factory()->create(['email' => 'ambas@demo.test', 'password_hash' => Hash::make(MTP_CLAVE), 'rol_id' => $this->rolesA[PlantillasRoles::CONSULTA]->id]);
    Membresia::query()->create(['organizacion_id' => $this->orgB->id, 'usuario_id' => $this->ambas->id, 'rol_id' => $this->rolesB[PlantillasRoles::CONSULTA]->id, 'estado' => 'activa']);
});

function mtpLogin(string $email, ?string $portal = null): \Illuminate\Testing\TestResponse
{
    app('session')->driver()->invalidate();
    app('auth')->forgetGuards();

    return test()->withHeader('Referer', 'http://localhost')
        ->postJson('/api/v1/login', array_filter(['email' => $email, 'password' => MTP_CLAVE, 'organizacion' => $portal]));
}

it('una cuenta de B no entra por el portal de UPTex (ni por /login sin portal)', function () {
    mtpLogin('b@demo.test')->assertStatus(401);
    mtpLogin('b@demo.test', 'principal')->assertStatus(401);
    mtpLogin('a@demo.test', 'plantel-demo')->assertStatus(401);
});

it('cada cuenta entra por el portal de su organización y queda en ella', function () {
    mtpLogin('b@demo.test', 'plantel-demo')->assertOk()->assertJsonPath('data.organizacion_activa.uuid', $this->orgB->uuid);
    mtpLogin('a@demo.test')->assertOk()->assertJsonPath('data.organizacion_activa.uuid', $this->orgA->uuid);
});

it('quien es miembro de ambas trabaja SOLO en la del portal por el que entró (sin selector ni cambio)', function () {
    $r = mtpLogin('ambas@demo.test', 'plantel-demo')->assertOk();
    expect($r->json('data.organizacion_activa.uuid'))->toBe($this->orgB->uuid)
        ->and(collect($r->json('data.organizaciones'))->pluck('uuid')->all())->toBe([$this->orgB->uuid])
        ->and($r->json('data.requiere_seleccion_organizacion'))->toBeFalse();
    test()->withHeader('Referer', 'http://localhost')->postJson('/api/v1/contexto/organizacion', ['organizacion' => $this->orgA->uuid])->assertForbidden();
    test()->withHeader('Referer', 'http://localhost')->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.organizacion_activa.uuid', $this->orgB->uuid);
});

it('la recuperación de contraseña sale con la organización del portal y vuelve a él; a otro portal no se envía', function () {
    Notification::fake();
    test()->postJson('/api/v1/olvide-password', ['email' => 'b@demo.test', 'organizacion' => 'principal'])->assertOk();
    Notification::assertNothingSent();

    test()->postJson('/api/v1/olvide-password', ['email' => 'b@demo.test', 'organizacion' => 'plantel-demo'])->assertOk();
    Notification::assertSentTo($this->deB, RestablecerPasswordNotification::class, function ($n, $canales, $notificable) {
        return str_contains($n->urlRestablecimiento($notificable), 'org=plantel-demo');
    });
});

it('la marca pública del portal es la de su organización', function () {
    $this->getJson('/api/v1/organizacion/publica?portal=plantel-demo')->assertOk()
        ->assertJsonPath('data.nombre_corto', 'PDemo')->assertJsonPath('data.portal', 'plantel-demo')->assertJsonPath('data.es_instalacion', false);
    $this->getJson('/api/v1/organizacion/publica?portal=no-existe')->assertNotFound();
});
