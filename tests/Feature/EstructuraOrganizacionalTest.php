<?php

declare(strict_types=1);

use App\Models\Activo;
use App\Models\Departamento;
use App\Models\Rol;
use App\Models\Usuario;

beforeEach(function () {
    $this->admin = Usuario::factory()->create(['rol_id' => Rol::factory()->create(['nombre' => 'Administrador'])->id]);
    $this->consulta = Usuario::factory()->create(['rol_id' => Rol::factory()->create(['nombre' => 'Consulta'])->id]);
});

it('crea una estructura jerárquica flexible (empresa con sucursales y áreas)', function () {
    $sucursal = $this->actingAs($this->admin)->postJson('/api/v1/organizacion/unidades', [
        'clave' => 'suc-norte', 'nombre' => 'Sucursal Norte', 'tipo_unidad' => 'sucursal',
    ])->assertCreated()->assertJsonPath('data.clave', 'SUC-NORTE')->json('data');

    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/unidades', [
        'clave' => 'SUC-NORTE-TI', 'nombre' => 'TI Norte', 'tipo_unidad' => 'area', 'parent_id' => $sucursal['id'],
    ])->assertCreated()->assertJsonPath('data.parent_id', $sucursal['id']);

    $lista = collect($this->actingAs($this->admin)->getJson('/api/v1/organizacion/unidades')->assertOk()->json('data'))->keyBy('clave');
    expect($lista['SUC-NORTE']['uso']['subunidades'])->toBe(1)
        ->and(Departamento::query()->where('clave', 'SUC-NORTE-TI')->first()->padre->nombre)->toBe('Sucursal Norte');
});

it('valida clave única, formato, tipo de unidad y ciclos', function () {
    $raiz = Departamento::factory()->create(['clave' => 'DIR']);
    $hija = Departamento::factory()->create(['clave' => 'DIR-A', 'parent_id' => $raiz->id]);

    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/unidades', ['clave' => 'DIR', 'nombre' => 'Repetida'])->assertErrorDeValidacion('clave');
    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/unidades', ['clave' => 'con espacios', 'nombre' => 'X'])->assertErrorDeValidacion('clave');
    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/unidades', ['clave' => 'OK', 'nombre' => 'X', 'tipo_unidad' => 'galaxia'])->assertErrorDeValidacion('tipo_unidad');
    // La raíz no puede colgar de su propia hija.
    $this->actingAs($this->admin)->putJson("/api/v1/organizacion/unidades/{$raiz->id}", ['parent_id' => $hija->id])->assertErrorDeValidacion('parent_id');
    $this->actingAs($this->admin)->putJson("/api/v1/organizacion/unidades/{$raiz->id}", ['parent_id' => $raiz->id])->assertErrorDeValidacion('parent_id');
});

it('no elimina unidades con registros asociados (integridad); permite desactivarlas', function () {
    $unidad = Departamento::factory()->create();
    Activo::factory()->create(['departamento_id' => $unidad->id]);

    $this->actingAs($this->admin)->deleteJson("/api/v1/organizacion/unidades/{$unidad->id}")
        ->assertStatus(409)->assertJsonPath('error.code', 'UNIDAD_EN_USO')->assertJsonPath('error.details.activos', 1);
    expect(Departamento::query()->whereKey($unidad->id)->exists())->toBeTrue();

    $this->actingAs($this->admin)->putJson("/api/v1/organizacion/unidades/{$unidad->id}", ['activo' => false])->assertOk()->assertJsonPath('data.activo', false);

    $libre = Departamento::factory()->create();
    $this->actingAs($this->admin)->deleteJson("/api/v1/organizacion/unidades/{$libre->id}")->assertOk();
    expect(Departamento::query()->whereKey($libre->id)->exists())->toBeFalse();
});

it('las unidades existentes siguen funcionando con activos tras la migración', function () {
    $unidad = Departamento::factory()->create();
    expect($unidad->fresh()->activo)->toBeTrue()->and($unidad->fresh()->parent_id)->toBeNull();
    $this->actingAs($this->admin)->getJson('/api/v1/catalogos/departamentos')->assertOk()->assertJsonFragment(['id' => $unidad->id]);
});

it('solo un administrador administra la estructura', function () {
    $this->actingAs($this->consulta)->getJson('/api/v1/organizacion/unidades')->assertForbidden();
    $this->actingAs($this->consulta)->postJson('/api/v1/organizacion/unidades', ['clave' => 'X', 'nombre' => 'X'])->assertForbidden();
    expect(Departamento::query()->where('clave', 'X')->exists())->toBeFalse();
});
