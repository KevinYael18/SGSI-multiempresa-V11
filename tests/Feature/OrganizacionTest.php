<?php

declare(strict_types=1);

use App\Models\ActivityLog;
use App\Models\Organizacion;
use App\Models\Rol;
use App\Models\Usuario;

beforeEach(function () {
    $this->admin = Usuario::factory()->create(['rol_id' => Rol::factory()->create(['nombre' => 'Administrador'])->id]);
    $this->consulta = Usuario::factory()->create(['rol_id' => Rol::factory()->create(['nombre' => 'Consulta'])->id]);
});

it('la migración crea una organización con la identidad inicial de UPTex', function () {
    $org = Organizacion::query()->sole();

    expect($org->slug)->toBe('principal')
        ->and($org->nombre_corto)->toBe('SGSI UPTex')
        ->and($org->tipo)->toBe('educativa');
});

it('expone datos públicos mínimos sin sesión (para el login)', function () {
    $this->getJson('/api/v1/organizacion/publica')
        ->assertOk()
        ->assertJsonPath('data.nombre_corto', 'SGSI UPTex')
        ->assertJsonPath('data.logos', null)
        ->assertJsonPath('data.version', 'inicial')
        ->assertJsonMissingPath('data.correo')
        ->assertJsonMissingPath('data.telefono');
});

it('entrega el contexto (módulos activos y asistente) a cualquier usuario autenticado', function () {
    $this->actingAs($this->consulta)->getJson('/api/v1/organizacion/contexto')
        ->assertOk()
        ->assertJsonPath('data.asistente.puede_configurar', false)
        ->assertJsonPath('data.modulos_activos', fn ($m) => in_array('riesgos', $m, true) && in_array('dashboard', $m, true));
});

it('solo un administrador consulta y modifica la configuración completa', function () {
    $this->actingAs($this->consulta)->getJson('/api/v1/organizacion')->assertForbidden();
    $this->actingAs($this->consulta)->putJson('/api/v1/organizacion', ['nombre' => 'Intruso'])->assertForbidden();
    expect(Organizacion::query()->sole()->nombre)->not->toBe('Intruso');
});

it('actualiza la identidad institucional, la persiste y la registra en la bitácora', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/organizacion', [
        'nombre' => 'Comercializadora del Valle S.A. de C.V.',
        'nombre_corto' => 'SGSI Valle',
        'tipo' => 'empresa',
        'correo' => 'seguridad@valle.example',
        'sitio_web' => 'https://valle.example',
        'responsable_sgsi_id' => $this->admin->id,
        'preferencias' => ['reportes_marca_agua' => false, 'reportes_pie' => 'Uso interno de Valle.'],
    ])->assertOk()->assertJsonPath('data.preferencias.reportes_marca_agua', false);

    $org = Organizacion::query()->sole();
    expect($org->nombre_corto)->toBe('SGSI Valle')
        ->and($org->preferencias['reportes_pie'])->toBe('Uso interno de Valle.')
        ->and($org->preferencias)->not->toHaveKey('reportes_mostrar_contacto');   // se conserva el valor por defecto

    $log = ActivityLog::query()->where('entidad', 'organizaciones')->latest('id')->first();
    expect($log->usuario_id)->toBe($this->admin->id)
        ->and($log->cambios['evento'])->toBe('organizacion_actualizada')
        ->and($log->cambios['nombre_corto'])->toBe(['antes' => 'SGSI UPTex', 'despues' => 'SGSI Valle']);

    $this->getJson('/api/v1/organizacion/publica')->assertJsonPath('data.nombre_corto', 'SGSI Valle');
});

it('exige sesión para la configuración completa', function () {
    $this->getJson('/api/v1/organizacion')->assertUnauthorized();
    $this->putJson('/api/v1/organizacion', ['nombre' => 'X'])->assertUnauthorized();
});

it('valida los datos institucionales', function (array $datos, string $campo) {
    $this->actingAs($this->admin)->putJson('/api/v1/organizacion', $datos)->assertUnprocessable()->assertErrorDeValidacion($campo);
})->with([
    'sitio sin https' => [['sitio_web' => 'http://inseguro.example'], 'sitio_web'],
    'tipo desconocido' => [['tipo' => 'nave-espacial'], 'tipo'],
    'correo inválido' => [['correo' => 'no-es-correo'], 'correo'],
    'zona horaria inválida' => [['zona_horaria' => 'Marte/Olimpo'], 'zona_horaria'],
    'preferencia arbitraria' => [['preferencias' => ['ejecutar' => 'rm -rf']], 'preferencias'],
    'nombre vacío' => [['nombre' => ''], 'nombre'],
    'responsable inexistente' => [['responsable_sgsi_id' => 999999], 'responsable_sgsi_id'],
]);

it('el asistente inicial solo avanza y finaliza con un administrador', function () {
    Organizacion::query()->update(['configurada_en' => null, 'asistente_paso' => 1]);

    $this->actingAs($this->consulta)->patchJson('/api/v1/organizacion/asistente', ['paso' => 3])->assertForbidden();
    $this->actingAs($this->admin)->patchJson('/api/v1/organizacion/asistente', ['paso' => 3])->assertOk()->assertJsonPath('data.paso', 3);
    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/asistente/finalizar')->assertOk()->assertJsonPath('data.pendiente', false);

    expect(Organizacion::query()->sole()->configurada_en)->not->toBeNull();
    $this->actingAs($this->admin)->getJson('/api/v1/organizacion/contexto')->assertJsonPath('data.asistente.pendiente', false);
});
