<?php

declare(strict_types=1);

use App\Models\ActivityLog;
use App\Models\Activo;
use App\Models\Departamento;
use App\Models\Incidente;
use App\Models\ModuloOrganizacion;
use App\Models\Rol;
use App\Models\Usuario;

beforeEach(function () {
    $this->admin = Usuario::factory()->create(['rol_id' => Rol::factory()->create(['nombre' => 'Administrador'])->id]);
    $rolConsulta = Rol::factory()->create(['nombre' => 'Consulta']);
    $this->consulta = Usuario::factory()->create(['rol_id' => $rolConsulta->id]);
    // Multiempresa: los módulos los decide el operador de la plataforma (no la organización).
    $this->operador = Usuario::factory()->create(['rol_id' => $rolConsulta->id]);
    \App\Models\Membresia::query()->where('usuario_id', $this->operador->id)->delete();
    $this->operador->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmado_at' => now()])->save();
    \App\Models\OperadorPlataforma::query()->create(['usuario_id' => $this->operador->id, 'activo' => true, 'permisos' => \App\Support\Plataforma\PermisosPlataforma::todos()]);
    $this->uuidOrg = \App\Models\Organizacion::query()->where('slug', 'principal')->value('uuid');
});

function cambiarModulo($test, string $clave, bool $activo, bool $cascada = false)
{
    return $test->actingAs($test->operador)->patchJson("/api/v1/plataforma/organizaciones/{$test->uuidOrg}/modulos/{$clave}", ['activo' => $activo, 'cascada' => $cascada]);
}

it('la organización consulta sus módulos pero NO puede activarlos ni desactivarlos', function () {
    $this->actingAs($this->admin)->getJson('/api/v1/organizacion/modulos')->assertOk();
    $this->actingAs($this->admin)->patchJson('/api/v1/organizacion/modulos/incidentes', ['activo' => false])
        ->assertForbidden()->assertJsonPath('error.code', 'MODULOS_DE_PLATAFORMA');
    $this->actingAs($this->admin)->patchJson("/api/v1/plataforma/organizaciones/{$this->uuidOrg}/modulos/incidentes", ['activo' => false])->assertForbidden();
    expect(ModuloOrganizacion::query()->where('clave', 'incidentes')->where('activo', false)->exists())->toBeFalse();
});

it('lista el inventario real de módulos con dependencias y todos activos por defecto', function () {
    $modulos = collect($this->actingAs($this->admin)->getJson('/api/v1/organizacion/modulos')->assertOk()->json('data'))->keyBy('clave');

    expect($modulos->keys()->all())->toContain('activos', 'riesgos', 'incidentes', 'auditorias', 'documentos', 'cumplimiento', 'inventario', 'reportes', 'asistente_ia')
        ->and($modulos->every(fn ($m) => $m['activo']))->toBeTrue()
        ->and($modulos['riesgos']['requiere'])->toBe(['activos'])
        ->and($modulos['activos']['dependientes'])->toContain('riesgos', 'inventario')
        ->and($modulos['dashboard']['esencial'])->toBeTrue();
});

it('desactivar un módulo bloquea su API en el backend sin borrar datos, y reactivarlo la restablece', function () {
    $incidente = Incidente::factory()->create();
    $this->actingAs($this->admin)->getJson('/api/v1/incidentes')->assertOk();

    cambiarModulo($this, 'incidentes', false)->assertOk()->assertJsonPath('modulos_activos', fn ($a) => ! in_array('incidentes', $a, true));

    $this->actingAs($this->admin)->getJson('/api/v1/incidentes')->assertForbidden()->assertJsonPath('error.code', 'MODULO_DESACTIVADO');
    $this->actingAs($this->admin)->getJson("/api/v1/incidentes/{$incidente->uuid}")->assertForbidden();
    $this->actingAs($this->admin)->postJson('/api/v1/incidentes', [])->assertForbidden();   // ni siquiera llega a validar
    // Rutas polimórficas (/{tipo}/…) también se bloquean.
    $this->actingAs($this->admin)->getJson("/api/v1/incidentes/{$incidente->uuid}/timeline")->assertForbidden();
    $this->actingAs($this->admin)->getJson("/api/v1/incidentes/{$incidente->uuid}/comentarios")->assertForbidden();

    expect(Incidente::query()->whereKey($incidente->id)->exists())->toBeTrue();   // los datos se conservan

    cambiarModulo($this, 'incidentes', true)->assertOk();
    $this->actingAs($this->admin)->getJson("/api/v1/incidentes/{$incidente->uuid}")->assertOk();
});

it('no permite desactivar módulos esenciales', function (string $clave) {
    cambiarModulo($this, $clave, false)->assertUnprocessable()->assertJsonPath('error.code', 'MODULO_ESENCIAL');
})->with(['dashboard', 'usuarios', 'configuracion', 'bitacora', 'notificaciones']);

it('respeta dependencias: avisa, y en cascada desactiva o activa lo necesario', function () {
    $impacto = $this->actingAs($this->operador)->getJson("/api/v1/plataforma/organizaciones/{$this->uuidOrg}/modulos/activos/impacto?activar=0")->assertOk()->json('data');
    expect($impacto['dependientes_activos'])->toContain('riesgos', 'inventario')
        ->and($impacto['datos_conservados'])->toHaveKey('activos');

    cambiarModulo($this, 'activos', false)->assertUnprocessable()->assertJsonPath('error.code', 'MODULO_DEPENDENCIA')
        ->assertJsonPath('error.details.dependientes_activos', fn ($d) => in_array('riesgos', $d, true));

    cambiarModulo($this, 'activos', false, cascada: true)->assertOk();
    $estados = ModuloOrganizacion::query()->pluck('activo', 'clave');
    expect($estados['activos'])->toBeFalse()->and($estados['riesgos'])->toBeFalse()->and($estados['inventario'])->toBeFalse();

    cambiarModulo($this, 'riesgos', true)->assertUnprocessable()->assertJsonPath('error.details.requeridos_inactivos', ['activos']);
    cambiarModulo($this, 'riesgos', true, cascada: true)->assertOk();
    expect(ModuloOrganizacion::query()->pluck('activo', 'clave')->only(['activos', 'riesgos'])->all())->toBe(['activos' => true, 'riesgos' => true]);
});

it('bloquea reportes de un módulo desactivado aunque el módulo de reportes siga activo', function () {
    cambiarModulo($this, 'riesgos', false)->assertOk();

    $this->actingAs($this->admin)->get('/api/v1/reportes/riesgos.pdf')->assertForbidden();
    $this->actingAs($this->admin)->get('/api/v1/reportes/activos.pdf')->assertOk();
    $this->actingAs($this->admin)->getJson('/api/v1/dashboard/matriz-riesgo')->assertForbidden();
});

it('el dashboard deja de calcular y mostrar los indicadores de módulos desactivados', function () {
    expect($this->actingAs($this->admin)->getJson('/api/v1/dashboard')->json('data'))->toHaveKey('riesgos_criticos');

    cambiarModulo($this, 'riesgos', false)->assertOk();
    cambiarModulo($this, 'incidentes', false)->assertOk();

    $r = $this->actingAs($this->admin)->getJson('/api/v1/dashboard')->assertOk();
    expect($r->json('data'))->not->toHaveKeys(['riesgos_criticos', 'riesgos_sin_tratamiento', 'incidentes_abiertos'])
        ->and($r->json('data'))->toHaveKey('cumplimiento_iso')
        ->and($r->json('modulos_activos'))->not->toContain('riesgos');

    $graficas = $this->actingAs($this->admin)->getJson('/api/v1/dashboard/graficas')->assertOk()->json('data');
    expect($graficas['riesgos_por_nivel'])->toBe([])->and($graficas['ultimos_incidentes'])->toBe([])
        ->and($graficas)->toHaveKey('proximas_auditorias');
});

it('la búsqueda global no devuelve resultados de módulos desactivados', function () {
    Activo::factory()->create(['nombre' => 'Servidor de correo', 'departamento_id' => Departamento::factory()]);
    expect($this->actingAs($this->admin)->getJson('/api/v1/busqueda?q=Servidor')->json('data'))->not->toBeEmpty();

    cambiarModulo($this, 'activos', false, cascada: true)->assertOk();
    expect(collect($this->actingAs($this->admin)->getJson('/api/v1/busqueda?q=Servidor')->json('data'))->where('modulo', 'activo'))->toBeEmpty();
});

it('solo el administrador consulta, solo la plataforma cambia, y cada cambio queda en la bitácora de la organización', function () {
    $this->actingAs($this->consulta)->getJson('/api/v1/organizacion/modulos')->assertForbidden();
    $this->actingAs($this->consulta)->patchJson('/api/v1/organizacion/modulos/riesgos', ['activo' => false])->assertForbidden();
    expect(ModuloOrganizacion::query()->count())->toBe(0);

    cambiarModulo($this, 'documentos', false)->assertOk();
    $log = ActivityLog::query()->where('entidad', 'organizacion_modulos')->latest('id')->first();
    expect($log->usuario_id)->toBe($this->operador->id)
        ->and($log->cambios['evento'])->toBe('modulo_desactivado')
        ->and($log->cambios['documentos'])->toBe(['antes' => true, 'despues' => false]);
});

it('rechaza módulos inexistentes y valores inválidos', function () {
    $this->actingAs($this->operador)->patchJson("/api/v1/plataforma/organizaciones/{$this->uuidOrg}/modulos/no-existe", ['activo' => false])->assertNotFound();
    $this->actingAs($this->operador)->patchJson("/api/v1/plataforma/organizaciones/{$this->uuidOrg}/modulos/riesgos", ['activo' => 'tal vez'])->assertUnprocessable();
});

it('la tarea programada no marca acciones vencidas con el módulo de auditorías desactivado', function () {
    cambiarModulo($this, 'auditorias', false)->assertOk();
    $accion = \App\Models\Auditoria::factory()->create()
        ->hallazgos()->create(['severidad' => 'mayor', 'descripcion' => 'x'])
        ->noConformidades()->create(['estado' => 'abierta'])
        ->accionesCorrectivas()->create(['responsable_id' => $this->admin->id, 'fecha_compromiso' => now()->subDay()->toDateString(), 'estado' => 'abierta']);

    app()->call([new \App\Jobs\NotificarAccionesVencidasJob(), 'handle']);

    expect($accion->fresh()->estado->value)->toBe('abierta');
});
