<?php

declare(strict_types=1);

use App\Models\Activo;
use App\Models\Membresia;
use App\Models\OperadorPlataforma;
use App\Models\Organizacion;
use App\Models\Usuario;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\ContextoOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Multiempresa · F9a: panel de plataforma (PLT-01…03, SUS-01/02). */
const MT9_MARCA = 'SECRETO-B';

beforeEach(function () {
    $this->seed(RolesPermisosSeeder::class);
    $instalador = app(InstaladorRolesOrganizacion::class);
    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $this->orgC = new Organizacion(['nombre' => 'Clínica Demo', 'nombre_sistema' => 'SGSI', 'nombre_corto' => 'Clínica']);
    $this->orgC->forceFill(['uuid' => (string) Str::uuid(), 'slug' => 'clinica-demo'])->save();
    $instalador->instalar($this->orgA);
    $this->elena = Usuario::factory()->create(['rol_id' => $instalador->instalar($this->orgC)[PlantillasRoles::ADMINISTRADOR]->id]);
    app(ContextoOrganizacion::class)->ejecutarEn($this->orgC, fn () => Activo::factory()->create(['nombre' => MT9_MARCA . ' expediente']));

    $this->hugo = Usuario::factory()->create(['rol_id' => \App\Models\Rol::query()->where('organizacion_id', $this->orgA->id)->where('clave_sistema', PlantillasRoles::CONSULTA)->value('id')]);
    Membresia::query()->where('usuario_id', $this->hugo->id)->delete();
    $this->hugo->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmado_at' => now()])->save();
    OperadorPlataforma::query()->create(['usuario_id' => $this->hugo->id, 'activo' => true, 'permisos' => \App\Support\Plataforma\PermisosPlataforma::todos()]);
});

function mt9En(Usuario $u, ?Organizacion $o = null): \Tests\TestCase
{
    app('session')->driver()->flush();

    return test()->actingAs(Usuario::query()->findOrFail($u->id))
        ->withHeader('Referer', 'http://localhost')
        ->withSession($o ? [SelectorOrganizacion::CLAVE_SESION => $o->id] : []);
}

it('PLT-01: el operador crea la organización D, ve sus estadísticas, la activa y la suspende (auditado)', function () {
    $d = mt9En($this->hugo)->postJson('/api/v1/plataforma/organizaciones', ['nombre' => 'Despacho Delta'])->assertCreated()->json('data');
    expect($d['estado'])->toBe('en_configuracion')->and($d['estadisticas']['activos'])->toBe(0);
    $org = Organizacion::query()->where('uuid', $d['uuid'])->firstOrFail();
    expect(\App\Models\Rol::query()->where('organizacion_id', $org->id)->count())->toBe(count(\App\Support\Roles\PlantillasRoles::PLANTILLAS))
        ->and(app(ContextoOrganizacion::class)->ejecutarEn($org, fn () => \App\Models\MatrizRiesgo::query()->count()))->toBe(25);

    mt9En($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$d['uuid']}/activar", ['motivo' => 'Alta aprobada por contrato'])->assertOk()->assertJsonPath('data.estado', 'activa');
    mt9En($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$d['uuid']}/suspender", ['motivo' => 'Falta de pago del servicio'])->assertOk()->assertJsonPath('data.estado', 'suspendida');
    mt9En($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$d['uuid']}/suspender", ['motivo' => 'Segunda vez sin efecto'])->assertErrorDeValidacion('accion');

    $eventos = collect(mt9En($this->hugo)->getJson('/api/v1/plataforma/bitacora')->assertOk()->json('data'))->pluck('evento');
    expect($eventos)->toContain('organizacion_creada')->toContain('organizacion_activa')->toContain('organizacion_suspendida');
});

it('PLT-01: invita al PRIMER administrador; con uno activo ya no puede', function () {
    Notification::fake();
    $d = mt9En($this->hugo)->postJson('/api/v1/plataforma/organizaciones', ['nombre' => 'Despacho Delta'])->json('data');
    mt9En($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$d['uuid']}/administradores", ['email' => 'nuevo@delta.test'])->assertStatus(202);
    mt9En($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}/administradores", ['email' => 'otro@demo.test'])->assertErrorDeValidacion('email');
});

it('PLT-02: el operador no lee datos operativos (sin membresía → 403)', function () {
    expect(mt9En($this->hugo)->getJson('/api/v1/activos')->status())->toBe(403);
});

it('PLT-03: lo que ve el operador son metadatos y conteos, nunca registros', function () {
    $todo = (string) mt9En($this->hugo)->getJson('/api/v1/plataforma/organizaciones')->assertOk()->getContent()
        . mt9En($this->hugo)->getJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}")->assertOk()->getContent()
        . mt9En($this->hugo)->getJson('/api/v1/plataforma/bitacora')->assertOk()->getContent();
    expect($todo)->not->toContain(MT9_MARCA)
        ->and(mt9En($this->hugo)->getJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}")->json('data.estadisticas.activos'))->toBe(1);
});

it('solo un operador entra al panel; la organización de la instalación no se puede suspender', function () {
    mt9En($this->elena, $this->orgC)->getJson('/api/v1/plataforma/organizaciones')->assertForbidden();
    mt9En($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$this->orgA->uuid}/suspender", ['motivo' => 'Prueba de salvaguarda'])->assertErrorDeValidacion('accion');
});

it('SUS-01/02: suspender C corta a elena en la siguiente petición; reactivar lo restablece sin pérdida', function () {
    mt9En($this->elena, $this->orgC)->getJson('/api/v1/activos')->assertOk();
    mt9En($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}/suspender", ['motivo' => 'Revisión de cumplimiento'])->assertOk();
    expect(mt9En($this->elena, $this->orgC)->getJson('/api/v1/activos')->status())->toBe(403);

    mt9En($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}/activar", ['motivo' => 'Revisión concluida sin hallazgos'])->assertOk();
    expect((string) mt9En($this->elena, $this->orgC)->getJson('/api/v1/activos')->assertOk()->getContent())->toContain(MT9_MARCA);
});

it('una organización desactivada se puede reactivar sin perder datos; un motivo corto se rechaza con su razón', function () {
    mt9En($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}/suspender", ['motivo' => 'Revisión de cumplimiento'])->assertOk();
    mt9En($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}/desactivar", ['motivo' => 'Fin del contrato de servicio'])->assertOk()->assertJsonPath('data.estado', 'desactivada');
    mt9En($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}/activar", ['motivo' => 'corto'])->assertErrorDeValidacion('motivo');
    mt9En($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}/activar", ['motivo' => 'Contrato renovado por un año'])->assertOk()->assertJsonPath('data.estado', 'activa');
    expect((string) mt9En($this->elena, $this->orgC)->getJson('/api/v1/activos')->assertOk()->getContent())->toContain(MT9_MARCA);
});

it('el operador cambia la dirección de acceso de una organización (no la de la instalación) y se valida', function () {
    mt9En($this->hugo)->patchJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}/portal", ['portal' => 'clinica'])
        ->assertOk()->assertJsonPath('data.portal', '/acceso/clinica');
    $this->getJson('/api/v1/organizacion/publica?portal=clinica')->assertOk()->assertJsonPath('data.portal', 'clinica');
    $this->getJson('/api/v1/organizacion/publica?portal=clinica-demo')->assertNotFound();

    foreach (['Con Espacios', 'á', 'x', 'principal'] as $malo) {
        mt9En($this->hugo)->patchJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}/portal", ['portal' => $malo])->assertErrorDeValidacion('portal');
    }
    mt9En($this->hugo)->patchJson("/api/v1/plataforma/organizaciones/{$this->orgA->uuid}/portal", ['portal' => 'otra'])->assertErrorDeValidacion('portal');
    mt9En($this->elena, $this->orgC)->patchJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}/portal", ['portal' => 'mia'])->assertForbidden();
});
