<?php

declare(strict_types=1);

use App\Enums\EstadoMembresia;
use App\Models\Invitacion;
use App\Models\Membresia;
use App\Models\Organizacion;
use App\Models\Usuario;
use App\Notifications\InvitacionOrganizacionNotification;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Multiempresa · F2 · MT-05: invitaciones (diseño §11.2, MEM-01). Escenario de fábrica. */
const MT2I_CLAVE = 'ClaveSegura2026';

beforeEach(function () {
    $this->seed(RolesPermisosSeeder::class);
    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $this->orgB = new Organizacion(['nombre' => 'Comercial Demo', 'nombre_sistema' => 'SGSI', 'nombre_corto' => 'CDemo']);
    $this->orgB->forceFill(['uuid' => (string) Str::uuid(), 'slug' => 'comercial-demo'])->save();
    $this->rolesA = app(InstaladorRolesOrganizacion::class)->instalar($this->orgA);
    $this->rolesB = app(InstaladorRolesOrganizacion::class)->instalar($this->orgB);

    $crear = fn (string $email, $rol) => Usuario::factory()->create(['email' => $email, 'rol_id' => $rol->id, 'password_hash' => Hash::make(MT2I_CLAVE)]);
    $this->carla = $crear('carla@demo.test', $this->rolesB[PlantillasRoles::ADMINISTRADOR]);
    $this->dina = $crear('dina@demo.test', $this->rolesB[PlantillasRoles::RESPONSABLE_SGSI]);
    $this->beto = $crear('beto@demo.test', $this->rolesA[PlantillasRoles::AUDITOR]); // solo en A
    Notification::fake();
});

function mt2iEn(Usuario $u, ?Organizacion $o): \Tests\TestCase
{
    app('session')->driver()->flush();

    return test()->actingAs(Usuario::query()->findOrFail($u->id))->withHeader('Referer', 'http://localhost')
        ->withSession($o ? [SelectorOrganizacion::CLAVE_SESION => $o->id] : []);
}

function mt2iInvitar(string $email, $rol): \Illuminate\Testing\TestResponse
{
    return mt2iEn(test()->carla, test()->orgB)->postJson('/api/v1/organizacion/invitaciones', ['email' => $email, 'rol_id' => $rol->id]);
}

/** Token del último correo de invitación enviado a ese correo. */
function mt2iToken(string $email): string
{
    $token = null;
    Notification::assertSentOnDemand(InvitacionOrganizacionNotification::class, function ($n, $canales, $destino) use ($email, &$token) {
        if (($destino->routes['mail'] ?? null) === $email && preg_match('/token=([a-f0-9]{80})/', $n->url(), $m)) {
            $token = $m[1];
        }

        return true;
    });

    return $token ?? throw new RuntimeException("Sin invitación para {$email}");
}

it('MEM-01: la respuesta al invitar es idéntica para un correo existente, uno inexistente y un miembro', function () {
    $consulta = $this->rolesB[PlantillasRoles::CONSULTA];
    $respuestas = [mt2iInvitar('beto@demo.test', $consulta), mt2iInvitar('nadie@demo.test', $consulta), mt2iInvitar('dina@demo.test', $consulta)];

    foreach ($respuestas as $r) {
        $r->assertStatus(202);
    }
    expect(collect($respuestas)->map(fn ($r) => $r->json())->unique()->count())->toBe(1);
    // A quien ya es miembro no se le crea invitación.
    expect(Invitacion::query()->where('email', 'dina@demo.test')->exists())->toBeFalse()
        ->and(Invitacion::query()->whereIn('email', ['beto@demo.test', 'nadie@demo.test'])->count())->toBe(2);
});

it('el token solo viaja en el correo: en la BD se guarda su SHA-256', function () {
    mt2iInvitar('nadie@demo.test', $this->rolesB[PlantillasRoles::CONSULTA])->assertStatus(202);
    $token = mt2iToken('nadie@demo.test');
    expect(Invitacion::query()->value('token_hash'))->toBe(hash('sha256', $token))->not->toBe($token);
});

it('una persona con cuenta acepta con su sesión y obtiene el rol invitado en B', function () {
    mt2iInvitar('beto@demo.test', $this->rolesB[PlantillasRoles::AUDITOR])->assertStatus(202);
    $token = mt2iToken('beto@demo.test');

    mt2iEn($this->beto, $this->orgA)->postJson('/api/v1/invitaciones/aceptar', ['token' => $token])->assertOk();

    $m = Membresia::query()->where('usuario_id', $this->beto->id)->where('organizacion_id', $this->orgB->id)->firstOrFail();
    expect($m->rol_id)->toBe($this->rolesB[PlantillasRoles::AUDITOR]->id)->and($m->estado)->toBe(EstadoMembresia::Activa);
    // Su rol en A no cambia, ni su espejo heredado.
    expect($this->beto->fresh()->rol_id)->toBe($this->rolesA[PlantillasRoles::AUDITOR]->id);
    // La invitación ya no sirve.
    mt2iEn($this->beto, $this->orgA)->postJson('/api/v1/invitaciones/aceptar', ['token' => $token])->assertStatus(422);
});

it('no se puede aceptar con una cuenta de otro correo', function () {
    mt2iInvitar('nadie@demo.test', $this->rolesB[PlantillasRoles::CONSULTA])->assertStatus(202);
    mt2iEn($this->beto, $this->orgA)->postJson('/api/v1/invitaciones/aceptar', ['token' => mt2iToken('nadie@demo.test')])->assertStatus(422);
    expect(Membresia::query()->where('usuario_id', $this->beto->id)->where('organizacion_id', $this->orgB->id)->exists())->toBeFalse();
});

it('sin cuenta: se crea con el correo invitado y queda como miembro de B solamente', function () {
    mt2iInvitar('nueva@demo.test', $this->rolesB[PlantillasRoles::CONSULTA])->assertStatus(202);
    $token = mt2iToken('nueva@demo.test');

    $this->postJson('/api/v1/invitaciones/consultar', ['token' => $token])->assertOk()->assertJsonPath('data.organizacion', 'Comercial Demo');
    $this->postJson('/api/v1/invitaciones/registrar', ['token' => $token, 'nombre' => 'Nueva', 'password' => 'ClaveSegura2026!'])->assertCreated();

    $nueva = Usuario::query()->where('email', 'nueva@demo.test')->firstOrFail();
    expect($nueva->membresias()->pluck('organizacion_id')->all())->toBe([$this->orgB->id]);
});

it('registrar con un correo que ya tiene cuenta EN USO exige iniciar sesión (no crea otra cuenta)', function () {
    $this->beto->forceFill(['ultimo_acceso' => now()])->save(); // ya inició sesión alguna vez
    mt2iInvitar('beto@demo.test', $this->rolesB[PlantillasRoles::CONSULTA])->assertStatus(202);
    $this->postJson('/api/v1/invitaciones/registrar', ['token' => mt2iToken('beto@demo.test'), 'nombre' => 'Otro', 'password' => 'ClaveSegura2026!'])
        ->assertStatus(422);
    expect(Usuario::query()->where('email', 'beto@demo.test')->count())->toBe(1);
});

it('volver a invitar a una persona revocada reactiva la MISMA membresía', function () {
    $m = Membresia::query()->create(['organizacion_id' => $this->orgB->id, 'usuario_id' => $this->beto->id,
        'rol_id' => $this->rolesB[PlantillasRoles::CONSULTA]->id, 'estado' => EstadoMembresia::Revocada]);

    mt2iInvitar('beto@demo.test', $this->rolesB[PlantillasRoles::DIRECTOR])->assertStatus(202);
    mt2iEn($this->beto, $this->orgA)->postJson('/api/v1/invitaciones/aceptar', ['token' => mt2iToken('beto@demo.test')])->assertOk();

    expect(Membresia::query()->where('usuario_id', $this->beto->id)->where('organizacion_id', $this->orgB->id)->count())->toBe(1)
        ->and($m->fresh())->estado->toBe(EstadoMembresia::Activa)->rol_id->toBe($this->rolesB[PlantillasRoles::DIRECTOR]->id);
});

it('una invitación revocada o vencida no se puede usar', function () {
    mt2iInvitar('nadie@demo.test', $this->rolesB[PlantillasRoles::CONSULTA])->assertStatus(202);
    $token = mt2iToken('nadie@demo.test');
    $uuid = Invitacion::query()->value('uuid');

    mt2iEn($this->carla, $this->orgB)->deleteJson("/api/v1/organizacion/invitaciones/{$uuid}")->assertOk();
    $this->postJson('/api/v1/invitaciones/consultar', ['token' => $token])->assertStatus(422);

    mt2iInvitar('otra@demo.test', $this->rolesB[PlantillasRoles::CONSULTA])->assertStatus(202);
    $this->travel(8)->days();
    $this->postJson('/api/v1/invitaciones/consultar', ['token' => mt2iToken('otra@demo.test')])->assertStatus(422);
});

it('no se puede invitar con un rol de otra organización ni, sin ser administrador, con el rol de administrador', function () {
    mt2iInvitar('nadie@demo.test', $this->rolesA[PlantillasRoles::CONSULTA])->assertErrorDeValidacion('rol_id');

    // dina recibe el permiso de crear usuarios, pero no es administradora.
    $this->rolesB[PlantillasRoles::RESPONSABLE_SGSI]->permisos()->syncWithoutDetaching([\App\Models\Permiso::query()->where('clave', 'usuarios.crear')->value('id')]);
    mt2iEn($this->dina, $this->orgB)->postJson('/api/v1/organizacion/invitaciones', ['email' => 'nadie@demo.test', 'rol_id' => $this->rolesB[PlantillasRoles::ADMINISTRADOR]->id])
        ->assertForbidden();
    expect(Invitacion::query()->count())->toBe(0);
});

it('quien no gestiona usuarios no puede invitar ni ver invitaciones; un admin no ve las de otra organización', function () {
    mt2iEn($this->dina, $this->orgB)->postJson('/api/v1/organizacion/invitaciones', ['email' => 'x@demo.test', 'rol_id' => $this->rolesB[PlantillasRoles::CONSULTA]->id])->assertForbidden();
    mt2iInvitar('nadie@demo.test', $this->rolesB[PlantillasRoles::CONSULTA])->assertStatus(202);
    $uuid = Invitacion::query()->value('uuid');

    $adminA = Usuario::factory()->create(['email' => 'adminA@demo.test', 'rol_id' => $this->rolesA[PlantillasRoles::ADMINISTRADOR]->id]);
    expect(mt2iEn($adminA, $this->orgA)->getJson('/api/v1/organizacion/invitaciones')->assertOk()->json('data'))->toBe([]);
    mt2iEn($adminA, $this->orgA)->deleteJson("/api/v1/organizacion/invitaciones/{$uuid}")->assertNotFound();
});

it('si la organización aún no está activa, el enlace dice por qué y funciona en cuanto se activa', function () {
    mt2iInvitar('pronto@demo.test', $this->rolesB[PlantillasRoles::CONSULTA])->assertStatus(202);
    $token = mt2iToken('pronto@demo.test');
    $this->orgB->forceFill(['estado' => \App\Enums\EstadoOrganizacion::EnConfiguracion])->save();

    $msg = $this->postJson('/api/v1/invitaciones/consultar', ['token' => $token])->assertStatus(422)->json('error.details.token.0');
    expect($msg)->toContain('aún no está activa')->toContain('Comercial Demo');
    $this->postJson('/api/v1/invitaciones/consultar', ['token' => str_repeat('a', 80)])->assertStatus(422)
        ->assertJsonPath('error.details.token.0', 'La invitación no es válida, ya se usó, se revocó o venció.');

    $this->orgB->forceFill(['estado' => \App\Enums\EstadoOrganizacion::Activa])->save();
    $this->postJson('/api/v1/invitaciones/consultar', ['token' => $token])->assertOk();
});
