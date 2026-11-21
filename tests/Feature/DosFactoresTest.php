<?php

declare(strict_types=1);

use App\Models\ActivityLog;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\DosFactoresService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

/**
 * Verificación en dos pasos (TOTP, RFC 6238) para el inicio de sesión.
 * El segundo factor se exige en el backend: con 2FA activo, la contraseña
 * correcta sola NO abre sesión.
 */
const CLAVE_2FA = 'ClaveSegura2026';

beforeEach(function () {
    $this->rolAdmin = Rol::factory()->create(['nombre' => 'Administrador']);
    $this->rolAuditor = Rol::factory()->create(['nombre' => 'Auditor']);
    $this->admin = Usuario::factory()->create(['rol_id' => $this->rolAdmin->id, 'password_hash' => Hash::make(CLAVE_2FA)]);
    $this->usuario = Usuario::factory()->create([
        'rol_id' => $this->rolAuditor->id,
        'email' => 'auditor@uptex.edu.mx',
        'password_hash' => Hash::make(CLAVE_2FA),
    ]);
});

/** Activa el 2FA del usuario directamente (sin pasar por HTTP) y devuelve sus códigos de recuperación. */
function activarDosFactores(Usuario $usuario): array
{
    $servicio = app(DosFactoresService::class);
    $datos = $servicio->iniciarActivacion($usuario);

    return $servicio->confirmarActivacion($usuario->fresh(), (new Google2FA())->getCurrentOtp($datos['secreto']));
}

/**
 * Código TOTP del usuario desplazado N segundos. La activación consume el paso
 * actual, así que para iniciar sesión se usa el siguiente (+30 s, dentro de la
 * ventana de tolerancia de ±1 paso).
 */
function codigoActual(Usuario $usuario, int $desplazamientoSegundos = 0): string
{
    $g = new Google2FA();
    $paso = intdiv(time() + $desplazamientoSegundos, $g->getKeyRegeneration());

    return $g->oathTotp($usuario->fresh()->two_factor_secret, $paso);
}

/** Primer paso del login; devuelve la respuesta y la cookie de sesión para encadenar el segundo paso. */
function loginPrimerPaso(string $email = 'auditor@uptex.edu.mx'): array
{
    $respuesta = test()->postJson('/api/v1/login', ['email' => $email, 'password' => CLAVE_2FA]);

    return [$respuesta, $respuesta->getCookie(config('session.cookie'), false)?->getValue()];
}

function segundoPaso(?string $cookie, array $datos): \Illuminate\Testing\TestResponse
{
    app('auth')->forgetGuards();

    return test()->withUnencryptedCookie(config('session.cookie'), (string) $cookie)->postJson('/api/v1/login/2fa', $datos);
}

function eventoEnBitacora(Usuario $usuario, string $evento): int
{
    return ActivityLog::query()->where('entidad_id', $usuario->id)->where('cambios->evento', $evento)->count();
}

// ---------------------------------------------------------------- Activación

it('inicia la activación con la contraseña actual y entrega el secreto y el QR', function () {
    $this->actingAs($this->usuario)
        ->postJson('/api/v1/perfil/2fa', ['password' => CLAVE_2FA])
        ->assertOk()
        ->assertJsonStructure(['data' => ['secreto', 'otpauth_url', 'qr']])
        ->assertJsonPath('data.qr', fn (string $qr) => str_starts_with($qr, 'data:image/svg+xml;base64,'));

    // Aún no está activo: falta confirmar con un código de la app.
    expect($this->usuario->fresh()->tieneDosFactores())->toBeFalse();
});

it('rechaza iniciar la activación con una contraseña incorrecta', function () {
    $this->actingAs($this->usuario)
        ->postJson('/api/v1/perfil/2fa', ['password' => 'Incorrecta123'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDACION_FALLIDA')
        ->assertJsonPath('error.details.password.0', 'La contraseña no es correcta.');

    expect($this->usuario->fresh()->two_factor_secret)->toBeNull();
});

it('confirma la activación con un código válido y devuelve 8 códigos de recuperación', function () {
    $this->actingAs($this->usuario)->postJson('/api/v1/perfil/2fa', ['password' => CLAVE_2FA])->assertOk();

    $respuesta = $this->postJson('/api/v1/perfil/2fa/confirmar', ['codigo' => codigoActual($this->usuario)])
        ->assertOk();

    expect($respuesta->json('data.codigos_recuperacion'))->toHaveCount(8)
        ->and($this->usuario->fresh()->tieneDosFactores())->toBeTrue()
        ->and(eventoEnBitacora($this->usuario, '2fa_activado'))->toBe(1);
    $this->getJson('/api/v1/me')->assertJsonPath('data.dos_factores', true);
});

it('no activa el 2FA si el código de confirmación es incorrecto', function () {
    $this->actingAs($this->usuario)->postJson('/api/v1/perfil/2fa', ['password' => CLAVE_2FA])->assertOk();

    $this->postJson('/api/v1/perfil/2fa/confirmar', ['codigo' => '000000'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'CODIGO_2FA_INVALIDO');

    expect($this->usuario->fresh()->tieneDosFactores())->toBeFalse();
});

it('no permite reiniciar la activación cuando el 2FA ya está activo', function () {
    activarDosFactores($this->usuario);

    $this->actingAs($this->usuario->fresh())
        ->postJson('/api/v1/perfil/2fa', ['password' => CLAVE_2FA])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'DOS_FACTORES_YA_ACTIVO');
});

it('guarda el secreto cifrado y los códigos de recuperación solo como hash', function () {
    $codigos = activarDosFactores($this->usuario);
    $fila = DB::table('usuarios')->where('id', $this->usuario->id)->first();

    expect($fila->two_factor_secret)->not->toBe($this->usuario->fresh()->two_factor_secret)
        ->and($fila->two_factor_recovery_codes)->not->toContain($codigos[0]);
});

// ---------------------------------------------------------------- Inicio de sesión

it('sin 2FA el inicio de sesión sigue siendo de un solo paso', function () {
    [$respuesta] = loginPrimerPaso();

    $respuesta->assertOk()->assertJsonPath('data.email', 'auditor@uptex.edu.mx');
});

it('con 2FA la contraseña correcta no abre sesión: pide el segundo factor', function () {
    activarDosFactores($this->usuario);

    [$respuesta] = loginPrimerPaso();

    $respuesta->assertOk()->assertExactJson(['data' => ['requiere_2fa' => true]]);
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/me')->assertUnauthorized();
    // La bitácora no registra «login exitoso» hasta superar el segundo factor.
    expect(eventoEnBitacora($this->usuario, 'login_exitoso'))->toBe(0);
});

it('abre la sesión con un código TOTP válido', function () {
    activarDosFactores($this->usuario);
    [, $cookie] = loginPrimerPaso();

    segundoPaso($cookie, ['codigo' => codigoActual($this->usuario, 30)])
        ->assertOk()
        ->assertJsonPath('data.email', 'auditor@uptex.edu.mx');

    $this->getJson('/api/v1/me')->assertOk();
    expect(eventoEnBitacora($this->usuario, 'login_exitoso'))->toBe(1);
});

it('rechaza un código incorrecto y tras 5 fallos obliga a reiniciar el inicio de sesión', function () {
    activarDosFactores($this->usuario);
    [, $cookie] = loginPrimerPaso();

    foreach (range(1, 4) as $intento) {
        segundoPaso($cookie, ['codigo' => '000000'])->assertUnprocessable()->assertJsonPath('error.code', 'CODIGO_2FA_INVALIDO');
    }
    segundoPaso($cookie, ['codigo' => '000000'])->assertUnauthorized()->assertJsonPath('error.code', 'VERIFICACION_2FA_EXPIRADA');

    // Ni siquiera un código válido sirve ya: hay que volver a poner la contraseña.
    segundoPaso($cookie, ['codigo' => codigoActual($this->usuario, 30)])->assertUnauthorized();
    expect(eventoEnBitacora($this->usuario, '2fa_fallido'))->toBe(5);
});

it('no acepta dos veces el mismo código TOTP (protección contra repetición)', function () {
    activarDosFactores($this->usuario);
    $codigo = codigoActual($this->usuario, 30);

    [, $cookie] = loginPrimerPaso();
    segundoPaso($cookie, ['codigo' => $codigo])->assertOk();

    $this->postJson('/api/v1/logout');
    app('auth')->forgetGuards();
    [, $cookie2] = loginPrimerPaso();
    segundoPaso($cookie2, ['codigo' => $codigo])->assertUnprocessable();
});

it('acepta un código de recuperación una sola vez', function () {
    $codigos = activarDosFactores($this->usuario);

    [, $cookie] = loginPrimerPaso();
    segundoPaso($cookie, ['codigo_recuperacion' => strtolower($codigos[0])])->assertOk();

    $this->postJson('/api/v1/logout');
    app('auth')->forgetGuards();
    [, $cookie2] = loginPrimerPaso();
    segundoPaso($cookie2, ['codigo_recuperacion' => $codigos[0]])->assertUnprocessable();
    expect($this->usuario->fresh()->two_factor_recovery_codes)->toHaveCount(7);
});

it('rechaza el segundo paso si no hubo primer paso', function () {
    $this->postJson('/api/v1/login/2fa', ['codigo' => '123456'])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'VERIFICACION_2FA_EXPIRADA');
});

it('el primer paso caduca a los 5 minutos', function () {
    activarDosFactores($this->usuario);
    [, $cookie] = loginPrimerPaso();

    $this->travel(6)->minutes();

    segundoPaso($cookie, ['codigo' => codigoActual($this->usuario)])->assertUnauthorized();
});

it('no abre sesión si la cuenta se suspendió entre el primer y el segundo paso', function () {
    activarDosFactores($this->usuario);
    [, $cookie] = loginPrimerPaso();
    $this->usuario->forceFill(['estado' => 'suspendido'])->save();

    segundoPaso($cookie, ['codigo' => codigoActual($this->usuario, 30)])->assertForbidden();
});

// ---------------------------------------------------------------- Desactivar / regenerar

it('desactiva el 2FA con la contraseña actual', function () {
    activarDosFactores($this->usuario);

    $this->actingAs($this->usuario->fresh())
        ->postJson('/api/v1/perfil/2fa/desactivar', ['password' => CLAVE_2FA])
        ->assertOk();

    expect($this->usuario->fresh()->tieneDosFactores())->toBeFalse()
        ->and($this->usuario->fresh()->two_factor_secret)->toBeNull()
        ->and(eventoEnBitacora($this->usuario, '2fa_desactivado'))->toBe(1);
});

it('no desactiva el 2FA con una contraseña incorrecta', function () {
    activarDosFactores($this->usuario);

    $this->actingAs($this->usuario->fresh())
        ->postJson('/api/v1/perfil/2fa/desactivar', ['password' => 'Incorrecta123'])
        ->assertUnprocessable();

    expect($this->usuario->fresh()->tieneDosFactores())->toBeTrue();
});

it('regenera los códigos de recuperación e invalida los anteriores', function () {
    $anteriores = activarDosFactores($this->usuario);

    $nuevos = $this->actingAs($this->usuario->fresh())
        ->postJson('/api/v1/perfil/2fa/codigos-recuperacion', ['password' => CLAVE_2FA])
        ->assertOk()
        ->json('data.codigos_recuperacion');

    expect($nuevos)->toHaveCount(8)->and(array_intersect($nuevos, $anteriores))->toBeEmpty();
});

// ---------------------------------------------------------------- Restablecimiento por administrador

it('un administrador puede restablecer el 2FA de otro usuario (p. ej. celular perdido)', function () {
    activarDosFactores($this->usuario);

    $this->actingAs($this->admin)
        ->patchJson("/api/v1/usuarios/{$this->usuario->uuid}/2fa/restablecer")
        ->assertOk()
        ->assertJsonPath('data.dos_factores', false);

    expect($this->usuario->fresh()->tieneDosFactores())->toBeFalse()
        ->and(eventoEnBitacora($this->usuario, '2fa_restablecido_por_administrador'))->toBe(1);
});

it('un usuario sin permiso no puede restablecer el 2FA de otro', function () {
    activarDosFactores($this->admin);

    $this->actingAs($this->usuario)
        ->patchJson("/api/v1/usuarios/{$this->admin->uuid}/2fa/restablecer")
        ->assertForbidden();

    expect($this->admin->fresh()->tieneDosFactores())->toBeTrue();
});

it('un administrador no puede quitarse su propio 2FA sin contraseña por la ruta de administración', function () {
    activarDosFactores($this->admin);

    $this->actingAs($this->admin->fresh())
        ->patchJson("/api/v1/usuarios/{$this->admin->uuid}/2fa/restablecer")
        ->assertForbidden();

    expect($this->admin->fresh()->tieneDosFactores())->toBeTrue();
});
