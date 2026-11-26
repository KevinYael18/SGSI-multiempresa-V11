<?php

declare(strict_types=1);

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;

beforeEach(function () {
    $this->admin = Usuario::factory()->create(['rol_id' => Rol::factory()->create(['nombre' => 'Administrador'])->id]);
    $this->consulta = Usuario::factory()->create(['rol_id' => Rol::factory()->create(['nombre' => 'Consulta'])->id]);
    $this->verRiesgos = Permiso::query()->create(['clave' => 'riesgos.ver', 'modulo' => 'riesgos']);
});

it('crea un rol adicional con permisos mínimos que el backend respeta', function () {
    $rol = $this->actingAs($this->admin)->postJson('/api/v1/roles', [
        'nombre' => 'Responsable de riesgos', 'permisos' => [$this->verRiesgos->id],
    ])->assertCreated()->assertJsonPath('data.permisos', ['riesgos.ver'])->json('data');

    $usuario = Usuario::factory()->create(['rol_id' => $rol['id']]);
    $this->actingAs($usuario)->getJson('/api/v1/riesgos')->assertOk();
    $this->actingAs($usuario)->getJson('/api/v1/usuarios')->assertForbidden();
    $this->actingAs($usuario)->getJson('/api/v1/organizacion')->assertForbidden();
});

it('impide escalar privilegios creando un rol con nombre de sistema', function (string $nombre) {
    $this->actingAs($this->admin)->postJson('/api/v1/roles', ['nombre' => $nombre])->assertErrorDeValidacion('nombre');
})->with(['Administrador', 'administrador', 'ADMINISTRADOR ', 'Auditor']);

it('solo elimina roles adicionales sin usuarios', function () {
    $rol = Rol::query()->create(['nombre' => 'Temporal']);
    Usuario::factory()->create(['rol_id' => $rol->id]);
    $this->actingAs($this->admin)->deleteJson("/api/v1/roles/{$rol->id}")->assertUnprocessable();

    $libre = Rol::query()->create(['nombre' => 'Sin usuarios']);
    $this->actingAs($this->admin)->deleteJson("/api/v1/roles/{$libre->id}")->assertOk();
    $base = Rol::query()->where('nombre', 'Consulta')->first();
    $this->actingAs($this->admin)->deleteJson("/api/v1/roles/{$base->id}")->assertUnprocessable();
});

it('un usuario sin permisos no crea ni elimina roles', function () {
    $this->actingAs($this->consulta)->postJson('/api/v1/roles', ['nombre' => 'Mío'])->assertForbidden();
    expect(Rol::query()->where('nombre', 'Mío')->exists())->toBeFalse();
});
