<?php

declare(strict_types=1);

use App\Models\ConfiguracionSistema;
use App\Models\Rol;
use App\Models\Usuario;
use App\Repositories\Eloquent\UsuarioRepository;

beforeEach(function () {
    $this->admin = Usuario::factory()->create(['rol_id' => Rol::factory()->create(['nombre' => 'Administrador'])->id]);
    ConfiguracionSistema::query()->create(['clave' => 'dias_bloqueo_login_fallido', 'valor' => '15', 'tipo' => 'numero', 'descripcion' => 'Minutos de bloqueo']);
    ConfiguracionSistema::query()->create(['clave' => 'dias_alerta_documentos_por_vencer', 'valor' => '30', 'tipo' => 'numero', 'descripcion' => 'Días de aviso']);
});

it('el bloqueo tras 5 intentos fallidos usa los minutos configurados', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/configuracion', ['valores' => ['dias_bloqueo_login_fallido' => '45']])->assertOk();
    $usuario = Usuario::factory()->create(['intentos_fallidos' => 4]);

    app(UsuarioRepository::class)->registrarIntentoFallido($usuario);

    expect($usuario->fresh()->bloqueado_hasta->diffInMinutes(now(), true))->toEqualWithDelta(45, 1);
});

it('no permite debilitar el bloqueo por debajo de 15 minutos ni usar valores no numéricos', function (string $valor) {
    $this->actingAs($this->admin)->putJson('/api/v1/configuracion', ['valores' => ['dias_bloqueo_login_fallido' => $valor]])
        ->assertErrorDeValidacion('valores.dias_bloqueo_login_fallido');

    expect(ConfiguracionSistema::query()->where('clave', 'dias_bloqueo_login_fallido')->value('valor'))->toBe('15');
})->with(['5', '0', '-10', 'mucho', '99999']);

it('sin configuración el bloqueo conserva los 15 minutos originales', function () {
    ConfiguracionSistema::query()->where('clave', 'dias_bloqueo_login_fallido')->delete();
    $usuario = Usuario::factory()->create(['intentos_fallidos' => 4]);

    app(UsuarioRepository::class)->registrarIntentoFallido($usuario);

    expect($usuario->fresh()->bloqueado_hasta->diffInMinutes(now(), true))->toEqualWithDelta(15, 1);
});
