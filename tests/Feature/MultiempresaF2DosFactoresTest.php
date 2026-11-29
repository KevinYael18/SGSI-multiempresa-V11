<?php

declare(strict_types=1);

use App\Http\Middleware\ExigirDosFactores;
use App\Models\ActivityLog;
use App\Models\Membresia;
use App\Models\OperadorPlataforma;
use App\Models\Organizacion;
use App\Models\SolicitudRecuperacionDosFactores;
use App\Models\Usuario;
use App\Notifications\RecuperacionDosFactoresNotification;
use App\Services\DosFactoresService;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Multiempresa · Fase 2 · P-7 / ADR-21: 2FA obligatoria sin bloqueo (2FA-0x) y
 * recuperación asistida (R2FA-0x). Escenario de fábrica, nunca datos reales.
 */
const MT2F_CLAVE = 'ClaveSegura2026';

beforeEach(function () {
    $this->seed(RolesPermisosSeeder::class);
    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $this->rolesA = app(InstaladorRolesOrganizacion::class)->instalar($this->orgA);
    $this->orgB = new Organizacion(['nombre' => 'Comercial Demo', 'nombre_sistema' => 'SGSI', 'nombre_corto' => 'CDemo']);
    $this->orgB->forceFill(['uuid' => (string) Str::uuid(), 'slug' => 'comercial-demo'])->save();
    $this->rolesB = app(InstaladorRolesOrganizacion::class)->instalar($this->orgB);

    $crear = fn (string $email, $rol) => Usuario::factory()->create(['email' => $email, 'rol_id' => $rol->id, 'password_hash' => Hash::make(MT2F_CLAVE)]);
    $this->ana = $crear('ana@demo.test', $this->rolesA[PlantillasRoles::ADMINISTRADOR]);      // admin A con 2FA (fábrica)
    $this->eva = $crear('eva@demo.test', $this->rolesA[PlantillasRoles::ADMINISTRADOR]);      // admin A SIN 2FA
    $this->eva->forceFill(['two_factor_secret' => null, 'two_factor_confirmado_at' => null])->save();
    $this->beto = $crear('beto@demo.test', $this->rolesA[PlantillasRoles::AUDITOR]);
    $this->carla = $crear('carla@demo.test', $this->rolesB[PlantillasRoles::ADMINISTRADOR]); // admin B con 2FA
    $this->hugo = $crear('hugo@demo.test', $this->rolesA[PlantillasRoles::CONSULTA]);
    Membresia::query()->where('usuario_id', $this->hugo->id)->delete();
    $this->hugo->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmado_at' => now()])->save();
    OperadorPlataforma::query()->create(['usuario_id' => $this->hugo->id, 'activo' => true, 'permisos' => \App\Support\Plataforma\PermisosPlataforma::todos()]);
});

function mt2fEn(Usuario $u, ?Organizacion $o, array $sesion = []): \Tests\TestCase
{
    app('session')->driver()->flush();

    return test()->actingAs(Usuario::query()->findOrFail($u->id))->withHeader('Referer', 'http://localhost')
        ->withSession(($o ? [SelectorOrganizacion::CLAVE_SESION => $o->id] : []) + $sesion);
}

/** Activa la 2FA real (TOTP) y devuelve los códigos de recuperación en claro. */
function mt2fActivar(Usuario $u): array
{
    $u->forceFill(['two_factor_secret' => null, 'two_factor_confirmado_at' => null])->save();
    $servicio = app(DosFactoresService::class);
    $datos = $servicio->iniciarActivacion($u->fresh());

    return $servicio->confirmarActivacion($u->fresh(), (new Google2FA())->getCurrentOtp($datos['secreto']));
}

/** Token de un enlace del último correo de recuperación enviado a la persona. */
function mt2fToken(Usuario $u, string $ruta): string
{
    $token = null;
    Notification::assertSentTo($u, RecuperacionDosFactoresNotification::class, function ($n) use ($u, $ruta, &$token) {
        $correo = $n->toMail($u);
        $texto = implode(' ', array_merge([$correo->actionUrl ?? ''], $correo->introLines, $correo->outroLines))
            . ' ' . json_encode($correo->viewData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); // formato institucional
        if (preg_match('#recuperar-2fa/' . $ruta . '\?token=([a-f0-9]{64})#', $texto, $m)) {
            $token = $m[1];
        }

        return true;
    });

    return $token ?? throw new RuntimeException("No hay enlace «{$ruta}» en los correos.");
}

function mt2fEventos(Usuario $u, string $prefijo): array
{
    return ActivityLog::query()->where('entidad', 'usuarios')->where('entidad_id', $u->id)->orderBy('id')->get()
        ->map(fn ($e) => $e->cambios['evento'] ?? '')->filter(fn ($e) => str_starts_with($e, $prefijo))->values()->all();
}

// ------------------------------------------------------------- 2FA obligatoria

it('2FA-01: un administrador sin 2FA solo puede enrolarse; su cuenta no se bloquea', function () {
    $login = $this->postJson('/api/v1/login', ['email' => 'eva@demo.test', 'password' => MT2F_CLAVE])->assertOk();
    expect($login->json('data.dos_factores_requerido'))->toBeTrue();

    mt2fEn($this->eva, $this->orgA)->getJson('/api/v1/activos')->assertForbidden()->assertJsonPath('error.code', 'DOS_FACTORES_REQUERIDO');
    mt2fEn($this->eva, $this->orgA)->getJson('/api/v1/usuarios')->assertForbidden()->assertJsonPath('error.code', 'DOS_FACTORES_REQUERIDO');
    mt2fEn($this->eva, $this->orgA)->getJson('/api/v1/perfil')->assertOk();
    mt2fEn($this->eva, $this->orgA)->getJson('/api/v1/organizacion/contexto')->assertOk();
    mt2fEn($this->eva, $this->orgA)->postJson('/api/v1/perfil/2fa', ['password' => MT2F_CLAVE])->assertOk();
    mt2fEn($this->eva, $this->orgA)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.dos_factores_requerido', true);

    expect($this->eva->fresh()->estado->value)->toBe('activo');
});

it('2FA-01: tras confirmar la 2FA el administrador opera con normalidad', function () {
    mt2fActivar($this->eva);
    mt2fEn($this->eva, $this->orgA)->getJson('/api/v1/usuarios')->assertOk();
    mt2fEn($this->eva, $this->orgA)->getJson('/api/v1/me')->assertJsonPath('data.dos_factores_requerido', false);
});

it('2FA-02: un administrador con 2FA confirmada tiene acceso normal', function () {
    mt2fEn($this->ana, $this->orgA)->getJson('/api/v1/usuarios')->assertOk();
});

it('2FA-03: varios administradores sin 2FA (como los 4 de UPTex) pueden enrolarse y ninguno pierde la cuenta', function () {
    $admins = collect(range(1, 4))->map(function ($i) {
        $u = Usuario::factory()->create(['email' => "admin{$i}@demo.test", 'rol_id' => $this->rolesA[PlantillasRoles::ADMINISTRADOR]->id, 'password_hash' => Hash::make(MT2F_CLAVE)]);
        $u->forceFill(['two_factor_secret' => null, 'two_factor_confirmado_at' => null])->save();

        return $u;
    });
    foreach ($admins as $u) {
        mt2fEn($u, $this->orgA)->getJson('/api/v1/dashboard')->assertForbidden()->assertJsonPath('error.code', 'DOS_FACTORES_REQUERIDO');
        mt2fEn($u, $this->orgA)->postJson('/api/v1/perfil/2fa', ['password' => MT2F_CLAVE])->assertOk();
        mt2fActivar($u);
        mt2fEn($u, $this->orgA)->getJson('/api/v1/dashboard')->assertOk();
        expect($u->fresh()->estado->value)->toBe('activo');
    }
});

it('2FA-03: quien no es administrador no está obligado (política por defecto)', function () {
    $this->beto->forceFill(['two_factor_secret' => null, 'two_factor_confirmado_at' => null])->save();
    mt2fEn($this->beto, $this->orgA)->getJson('/api/v1/auditorias')->assertOk();
});

it('2FA-04: un operador sin 2FA no puede darse de alta ni usar la plataforma', function () {
    expect(\Illuminate\Support\Facades\Artisan::call('sgsi:crear-operador', ['email' => 'eva@demo.test']))->toBe(1);
    $this->hugo->forceFill(['two_factor_secret' => null, 'two_factor_confirmado_at' => null])->save();
    mt2fEn($this->hugo, null)->getJson('/api/v1/plataforma/recuperaciones-2fa')->assertForbidden()->assertJsonPath('error.code', 'DOS_FACTORES_REQUERIDO');
});

it('2FA-05: con politica_2fa = todos, un no administrador sin 2FA entra en enrolamiento', function () {
    $this->beto->forceFill(['two_factor_secret' => null, 'two_factor_confirmado_at' => null])->save();
    $this->orgA->forceFill(['politica_2fa' => 'todos'])->save();
    mt2fEn($this->beto, $this->orgA)->getJson('/api/v1/auditorias')->assertForbidden()->assertJsonPath('error.code', 'DOS_FACTORES_REQUERIDO');
});

it('quien está obligado a tener 2FA no puede desactivarla', function () {
    mt2fActivar($this->ana);
    mt2fEn($this->ana, $this->orgA)->postJson('/api/v1/perfil/2fa/desactivar', ['password' => MT2F_CLAVE])->assertStatus(422);
    expect($this->ana->fresh()->tieneDosFactores())->toBeTrue();
});

// -------------------------------------------------------------- Recuperación

it('R2FA-01: entrar con un código de recuperación obliga a regenerar los códigos antes de continuar', function () {
    $codigos = mt2fActivar($this->beto);
    $primer = $this->postJson('/api/v1/login', ['email' => 'beto@demo.test', 'password' => MT2F_CLAVE])->assertOk();
    $cookie = $primer->getCookie(config('session.cookie'), false)?->getValue();
    app('auth')->forgetGuards();
    $this->withUnencryptedCookie(config('session.cookie'), (string) $cookie)
        ->postJson('/api/v1/login/2fa', ['codigo_recuperacion' => $codigos[0]])->assertOk()
        ->assertSessionHas(ExigirDosFactores::SESION_REGENERAR_CODIGOS, true);
    expect(mt2fEventos($this->beto, '2fa_codigo_recuperacion_usado'))->toHaveCount(1);

    $restringida = [ExigirDosFactores::SESION_REGENERAR_CODIGOS => true];
    mt2fEn($this->beto, $this->orgA, $restringida)->getJson('/api/v1/auditorias')->assertForbidden()->assertJsonPath('error.code', 'DOS_FACTORES_REQUERIDO');
    mt2fEn($this->beto, $this->orgA, $restringida)->postJson('/api/v1/perfil/2fa/codigos-recuperacion', ['password' => MT2F_CLAVE])->assertOk()
        ->assertSessionMissing(ExigirDosFactores::SESION_REGENERAR_CODIGOS);
    mt2fEn($this->beto, $this->orgA)->getJson('/api/v1/auditorias')->assertOk();
});

it('R2FA-02: recuperación asistida completa (correo + atestación + 24 h + operador) con rastro en la bitácora', function () {
    Notification::fake();
    mt2fActivar($this->beto);

    $this->postJson('/api/v1/recuperacion-2fa', ['email' => 'beto@demo.test', 'password' => MT2F_CLAVE])->assertOk();
    $this->postJson('/api/v1/recuperacion-2fa/confirmar', ['token' => mt2fToken($this->beto, 'confirmar')])->assertOk();
    $solicitud = SolicitudRecuperacionDosFactores::query()->where('usuario_id', $this->beto->id)->firstOrFail();

    $pendientes = mt2fEn($this->ana, $this->orgA)->getJson('/api/v1/organizacion/recuperaciones-2fa')->assertOk()->json('data');
    expect(collect($pendientes)->pluck('uuid'))->toContain($solicitud->uuid);
    mt2fEn($this->ana, $this->orgA)->postJson("/api/v1/organizacion/recuperaciones-2fa/{$solicitud->uuid}/atestiguar")->assertOk();

    $this->travel(24)->hours();
    $this->travel(1)->seconds();
    mt2fEn($this->hugo, null)->postJson("/api/v1/plataforma/recuperaciones-2fa/{$solicitud->uuid}/ejecutar")->assertOk();

    expect($this->beto->fresh()->tieneDosFactores())->toBeFalse()
        ->and($solicitud->fresh()->estado)->toBe(SolicitudRecuperacionDosFactores::EJECUTADA)
        ->and(mt2fEventos($this->beto, 'recuperacion_2fa_'))->toBe([
            'recuperacion_2fa_solicitada', 'recuperacion_2fa_confirmada', 'recuperacion_2fa_aviso_enviado',
            'recuperacion_2fa_atestada', 'recuperacion_2fa_ejecutada',
        ]);
    Notification::assertSentToTimes($this->beto, RecuperacionDosFactoresNotification::class, 3);
});

it('R2FA-03: no se ejecuta antes de 24 h, sin atestación, cancelada, ni por la propia persona', function () {
    Notification::fake();
    mt2fActivar($this->beto);
    $this->postJson('/api/v1/recuperacion-2fa', ['email' => 'beto@demo.test', 'password' => MT2F_CLAVE])->assertOk();
    $this->postJson('/api/v1/recuperacion-2fa/confirmar', ['token' => mt2fToken($this->beto, 'confirmar')])->assertOk();
    $solicitud = SolicitudRecuperacionDosFactores::query()->where('usuario_id', $this->beto->id)->firstOrFail();

    // Sin atestación (aunque pasen las 24 h).
    $this->travel(25)->hours();
    mt2fEn($this->hugo, null)->postJson("/api/v1/plataforma/recuperaciones-2fa/{$solicitud->uuid}/ejecutar")->assertStatus(422);
    $this->travelBack();

    // Con atestación pero antes de 24 h.
    mt2fEn($this->ana, $this->orgA)->postJson("/api/v1/organizacion/recuperaciones-2fa/{$solicitud->uuid}/atestiguar")->assertOk();
    mt2fEn($this->hugo, null)->postJson("/api/v1/plataforma/recuperaciones-2fa/{$solicitud->uuid}/ejecutar")->assertStatus(422);

    // Cancelada por la persona: ya no se puede ejecutar.
    Notification::assertSentTo($this->beto, RecuperacionDosFactoresNotification::class);
    $this->postJson('/api/v1/recuperacion-2fa/cancelar', ['token' => mt2fToken($this->beto, 'cancelar')])->assertOk();
    $this->travel(25)->hours();
    mt2fEn($this->hugo, null)->postJson("/api/v1/plataforma/recuperaciones-2fa/{$solicitud->uuid}/ejecutar")->assertStatus(422);

    expect($this->beto->fresh()->tieneDosFactores())->toBeTrue();
});

it('R2FA-03: nadie atestigua su propia solicitud y un admin de otra organización no la ve', function () {
    Notification::fake();
    mt2fActivar($this->ana);
    $this->postJson('/api/v1/recuperacion-2fa', ['email' => 'ana@demo.test', 'password' => MT2F_CLAVE])->assertOk();
    $this->postJson('/api/v1/recuperacion-2fa/confirmar', ['token' => mt2fToken($this->ana, 'confirmar')])->assertOk();
    $solicitud = SolicitudRecuperacionDosFactores::query()->where('usuario_id', $this->ana->id)->firstOrFail();

    mt2fEn($this->ana, $this->orgA)->postJson("/api/v1/organizacion/recuperaciones-2fa/{$solicitud->uuid}/atestiguar")->assertStatus(422);
    $listaB = mt2fEn($this->carla, $this->orgB)->getJson('/api/v1/organizacion/recuperaciones-2fa')->assertOk()->json('data');
    expect($listaB)->toBe([]);
    mt2fEn($this->carla, $this->orgB)->postJson("/api/v1/organizacion/recuperaciones-2fa/{$solicitud->uuid}/atestiguar")->assertNotFound();
    // Un no administrador no puede atestiguar.
    mt2fEn($this->beto, $this->orgA)->postJson("/api/v1/organizacion/recuperaciones-2fa/{$solicitud->uuid}/atestiguar")->assertForbidden();

    expect($solicitud->fresh()->atestada_por)->toBeNull();
});

it('R2FA-03: el CHECK de la BD impide atestiguar la propia solicitud aunque falle el servicio', function () {
    $solicitud = SolicitudRecuperacionDosFactores::query()->create([
        'usuario_id' => $this->beto->id, 'estado' => 'confirmada', 'token_confirmacion_hash' => hash('sha256', 'a'),
        'token_cancelacion_hash' => hash('sha256', 'b'), 'expira_en' => now()->addDay(),
    ]);
    expect(fn () => $solicitud->forceFill(['atestada_por' => $this->beto->id])->save())->toThrow(\Illuminate\Database\QueryException::class);
});

it('R2FA-05: la solicitud responde igual exista o no la cuenta y no envía correos si no procede', function () {
    Notification::fake();
    mt2fActivar($this->beto);
    $this->beto->refresh();

    $respuestas = [
        $this->postJson('/api/v1/recuperacion-2fa', ['email' => 'nadie@demo.test', 'password' => MT2F_CLAVE]),
        $this->postJson('/api/v1/recuperacion-2fa', ['email' => 'beto@demo.test', 'password' => 'Incorrecta2026!']),
        $this->postJson('/api/v1/recuperacion-2fa', ['email' => 'eva@demo.test', 'password' => MT2F_CLAVE]), // sin 2FA
    ];
    foreach ($respuestas as $r) {
        $r->assertOk();
    }
    expect(collect($respuestas)->map(fn ($r) => $r->json())->unique()->count())->toBe(1);
    Notification::assertNothingSent();
    expect(SolicitudRecuperacionDosFactores::query()->count())->toBe(0);
});

it('R2FA-05: un token de confirmación inválido o reutilizado no avanza la solicitud', function () {
    Notification::fake();
    mt2fActivar($this->beto);
    $this->postJson('/api/v1/recuperacion-2fa', ['email' => 'beto@demo.test', 'password' => MT2F_CLAVE])->assertOk();
    $token = mt2fToken($this->beto, 'confirmar');

    $this->postJson('/api/v1/recuperacion-2fa/confirmar', ['token' => str_repeat('0', 64)])->assertStatus(422);
    $this->postJson('/api/v1/recuperacion-2fa/confirmar', ['token' => $token])->assertOk();
    $this->postJson('/api/v1/recuperacion-2fa/confirmar', ['token' => $token])->assertStatus(422);
});
