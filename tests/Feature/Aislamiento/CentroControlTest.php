<?php

declare(strict_types=1);

use App\Models\Invitacion;
use App\Models\Membresia;
use App\Models\OperadorPlataforma;
use App\Models\Organizacion;
use App\Models\Usuario;
use App\Notifications\InvitacionOrganizacionNotification;
use App\Notifications\RestablecerPasswordNotification;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\Plataforma\PermisosPlataforma as P;
use App\Support\Roles\PlantillasRoles;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Centro de Control: permisos de operador, operadores, invitaciones, resumen, bitácora y sesión por portal. */
beforeEach(function () {
    $this->seed(RolesPermisosSeeder::class);
    $instalador = app(InstaladorRolesOrganizacion::class);
    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $instalador->instalar($this->orgA);
    $this->orgC = new Organizacion(['nombre' => 'Clínica Demo', 'nombre_sistema' => 'SGSI', 'nombre_corto' => 'Clínica']);
    $this->orgC->forceFill(['uuid' => (string) Str::uuid(), 'slug' => 'clinica-demo'])->save();
    $this->elena = Usuario::factory()->create(['rol_id' => $instalador->instalar($this->orgC)[PlantillasRoles::ADMINISTRADOR]->id]);
    $this->elena->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmado_at' => now()])->save();

    $crear = function (array $permisos) {
        $u = Usuario::factory()->create(['rol_id' => \App\Models\Rol::query()->where('organizacion_id', $this->orgA->id)->where('clave_sistema', PlantillasRoles::CONSULTA)->value('id')]);
        Membresia::query()->where('usuario_id', $u->id)->delete();
        $u->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmado_at' => now()])->save();
        OperadorPlataforma::query()->create(['usuario_id' => $u->id, 'activo' => true, 'permisos' => $permisos]);

        return $u;
    };
    $this->hugo = $crear(P::todos());                 // todo el Centro de Control
    $this->ines = $crear([P::BITACORA]);              // solo consulta + bitácora
    Notification::fake();
});

function cc(Usuario $u, ?Organizacion $o = null): \Tests\TestCase
{
    app('session')->driver()->flush();

    return test()->actingAs(Usuario::query()->findOrFail($u->id))->withHeader('Referer', 'http://localhost')
        ->withSession($o ? [SelectorOrganizacion::CLAVE_SESION => $o->id] : []);
}

it('el operador ve el resumen global con datos reales; un administrador de organización no entra', function () {
    $r = cc($this->hugo)->getJson('/api/v1/plataforma/resumen')->assertOk()->json('data');
    expect($r['organizaciones']['total'])->toBe(Organizacion::query()->count())
        ->and($r['operadores']['activos'])->toBe(2)
        ->and($r['invitaciones']['pendientes'])->toBe(0);

    foreach (['/api/v1/plataforma/resumen', '/api/v1/plataforma/organizaciones', '/api/v1/plataforma/operadores', '/api/v1/plataforma/invitaciones'] as $url) {
        expect(cc($this->elena, $this->orgC)->getJson($url)->status())->toBe(403);
    }
});

it('cada acción exige su permiso explícito: sin «crear organizaciones» no crea; con él sí', function () {
    cc($this->ines)->getJson('/api/v1/plataforma/organizaciones')->assertOk();
    cc($this->ines)->postJson('/api/v1/plataforma/organizaciones', ['nombre' => 'Despacho Delta'])->assertForbidden();
    cc($this->ines)->postJson("/api/v1/plataforma/organizaciones/{$this->orgC->uuid}/suspender", ['motivo' => 'Prueba de permisos'])->assertForbidden();
    cc($this->ines)->getJson('/api/v1/plataforma/operadores')->assertForbidden();
    cc($this->ines)->getJson('/api/v1/plataforma/bitacora')->assertOk();

    cc($this->hugo)->postJson('/api/v1/plataforma/organizaciones', ['nombre' => 'Despacho Delta'])->assertCreated();
    expect(cc($this->ines)->getJson('/api/v1/me')->json('data.permisos_plataforma'))->toBe([P::BITACORA]);
});

it('un operador con permiso crea otro operador (cuenta nueva con enlace para crear su contraseña y sin membresías)', function () {
    $d = cc($this->hugo)->postJson('/api/v1/plataforma/operadores', ['nombre' => 'Jazmín Ruiz', 'email' => 'Jazmin@JKJ.test', 'permisos' => [P::SOPORTE, P::BITACORA]])
        ->assertCreated()->json();
    expect($d['cuenta_nueva'])->toBeTrue()->and($d['data']['permisos'])->toBe([P::SOPORTE, P::BITACORA])->and($d['data']['dos_factores'])->toBeFalse();

    $jazmin = Usuario::query()->where('email', 'jazmin@jkj.test')->firstOrFail();
    Notification::assertSentTo($jazmin, \App\Notifications\AccesoOperadorNotification::class);
    expect(Membresia::query()->where('usuario_id', $jazmin->id)->exists())->toBeFalse();
    // Sin 2FA aún no usa el Centro de Control.
    expect(cc($jazmin)->getJson('/api/v1/plataforma/resumen')->json('error.code'))->toBe('DOS_FACTORES_REQUERIDO');

    cc($this->hugo)->postJson('/api/v1/plataforma/operadores', ['nombre' => 'Otra vez', 'email' => 'jazmin@jkj.test', 'permisos' => [P::BITACORA]])->assertErrorDeValidacion('email');
    cc($this->hugo)->postJson('/api/v1/plataforma/operadores', ['nombre' => 'Sin permisos', 'email' => 'x@jkj.test', 'permisos' => ['inventado']])->assertErrorDeValidacion('permisos.0');
    cc($this->ines)->postJson('/api/v1/plataforma/operadores', ['nombre' => 'Intruso', 'email' => 'y@jkj.test', 'permisos' => [P::OPERADORES]])->assertForbidden();
    cc($this->elena, $this->orgC)->postJson('/api/v1/plataforma/operadores', ['nombre' => 'Intruso', 'email' => 'z@jkj.test', 'permisos' => [P::OPERADORES]])->assertForbidden();
    expect(Usuario::query()->whereIn('email', ['y@jkj.test', 'z@jkj.test'])->exists())->toBeFalse();
});

it('los permisos se cambian, el operador se deshabilita (pierde el acceso) y se rehabilita; con salvaguardas', function () {
    cc($this->hugo)->putJson("/api/v1/plataforma/operadores/{$this->ines->uuid}/permisos", ['permisos' => [P::CREAR_ORGANIZACIONES]])->assertOk();
    cc($this->ines)->postJson('/api/v1/plataforma/organizaciones', ['nombre' => 'Despacho Épsilon'])->assertCreated();

    cc($this->hugo)->postJson("/api/v1/plataforma/operadores/{$this->ines->uuid}/deshabilitar")->assertOk()->assertJsonPath('data.activo', false);
    expect(cc($this->ines)->getJson('/api/v1/plataforma/resumen')->status())->toBe(403);
    cc($this->hugo)->postJson("/api/v1/plataforma/operadores/{$this->ines->uuid}/habilitar")->assertOk()->assertJsonPath('data.activo', true);
    cc($this->ines)->getJson('/api/v1/plataforma/resumen')->assertOk();

    // No puede deshabilitarse a sí mismo ni quitarse el último permiso de administrar operadores.
    cc($this->hugo)->postJson("/api/v1/plataforma/operadores/{$this->hugo->uuid}/deshabilitar")->assertErrorDeValidacion('operador');
    cc($this->hugo)->putJson("/api/v1/plataforma/operadores/{$this->hugo->uuid}/permisos", ['permisos' => [P::BITACORA]])->assertErrorDeValidacion('operador');

    $eventos = collect(cc($this->hugo)->getJson('/api/v1/plataforma/bitacora')->json('data'))->pluck('evento');
    expect($eventos)->toContain('operador_permisos_cambiados')->toContain('operador_deshabilitado')->toContain('operador_habilitado');
    $filtrados = collect(cc($this->hugo)->getJson('/api/v1/plataforma/bitacora?evento=operador_deshabilitado')->json('data'))->pluck('evento')->unique()->values()->all();
    expect($filtrados)->toBe(['operador_deshabilitado']);
});

it('invitaciones de incorporación: se listan, se reenvían (nuevo enlace) y se cancelan', function () {
    $d = cc($this->hugo)->postJson('/api/v1/plataforma/organizaciones', ['nombre' => 'Despacho Delta'])->json('data');
    cc($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$d['uuid']}/administradores", ['email' => 'admin@delta.test'])->assertStatus(202);

    $lista = cc($this->ines)->getJson('/api/v1/plataforma/invitaciones?estado=pendiente')->assertOk()->json('data');
    expect($lista)->toHaveCount(1)->and($lista[0]['email'])->toBe('admin@delta.test')->and($lista[0]['organizacion']['nombre'])->toBe('Despacho Delta');
    cc($this->ines)->postJson("/api/v1/plataforma/invitaciones/{$lista[0]['uuid']}/cancelar")->assertForbidden();

    cc($this->hugo)->postJson("/api/v1/plataforma/invitaciones/{$lista[0]['uuid']}/reenviar")->assertStatus(202);
    Notification::assertSentOnDemandTimes(InvitacionOrganizacionNotification::class, 2);
    $pendientes = cc($this->hugo)->getJson('/api/v1/plataforma/invitaciones?estado=pendiente')->json('data');
    expect($pendientes)->toHaveCount(1)->and($pendientes[0]['uuid'])->not->toBe($lista[0]['uuid']);

    cc($this->hugo)->postJson("/api/v1/plataforma/invitaciones/{$pendientes[0]['uuid']}/cancelar")->assertOk();
    expect(Invitacion::query()->whereNull('revocada_en')->whereNull('aceptada_en')->count())->toBe(0)
        ->and(cc($this->hugo)->getJson('/api/v1/plataforma/resumen')->json('data.invitaciones.pendientes'))->toBe(0);
    expect(collect(cc($this->hugo)->getJson('/api/v1/plataforma/bitacora')->json('data'))->pluck('evento'))->toContain('invitacion_cancelada');
});

it('cada portal usa su propia cookie de sesión y XSRF (dos organizaciones abiertas en el mismo navegador)', function () {
    $base = (string) config('session.cookie');
    $nombres = collect($this->withHeader('X-SGSI-Portal', 'clinica-demo')->get('/sanctum/csrf-cookie')->headers->getCookies())->map->getName()->all();
    expect($nombres)->toContain("{$base}-clinica-demo")->toContain('XSRF-TOKEN-clinica-demo')->not->toContain($base);
});

it('el portal de la instalación conserva las cookies de siempre (sesiones vigentes)', function () {
    $base = (string) config('session.cookie');
    $nombres = collect($this->withHeader('X-SGSI-Portal', 'principal')->get('/sanctum/csrf-cookie')->headers->getCookies())->map->getName()->all();
    expect($nombres)->toContain($base)->toContain('XSRF-TOKEN');
});

it('un portal manipulado no inventa nombres de cookie: se usa la de siempre', function () {
    $base = (string) config('session.cookie');
    $nombres = collect($this->withHeader('X-SGSI-Portal', '../x;y')->get('/sanctum/csrf-cookie')->headers->getCookies())->map->getName()->all();
    expect($nombres)->toContain($base)->toContain('XSRF-TOKEN');
});

it('un operador nuevo (sin organización) activa su verificación en dos pasos y entonces usa el Centro de Control', function () {
    cc($this->hugo)->postJson('/api/v1/plataforma/operadores', ['nombre' => 'Jazmín Ruiz', 'email' => 'jazmin@jkj.test', 'permisos' => [P::BITACORA]])->assertCreated();
    $jazmin = Usuario::query()->where('email', 'jazmin@jkj.test')->firstOrFail();

    $jazmin->forceFill(['password_hash' => \Illuminate\Support\Facades\Hash::make('ClaveSegura2026!')])->save(); // la creó con su enlace
    $alta = cc($jazmin)->postJson('/api/v1/perfil/2fa', ['password' => 'ClaveSegura2026!'])->assertOk()->json('data');
    $codigo = (new \PragmaRX\Google2FA\Google2FA())->getCurrentOtp($alta['secreto']);
    cc($jazmin)->postJson('/api/v1/perfil/2fa/confirmar', ['codigo' => $codigo])->assertOk();
    cc($jazmin)->getJson('/api/v1/plataforma/resumen')->assertOk();
});

it('la aceptación de la invitación del primer administrador consta en la bitácora de plataforma (sin el correo)', function () {
    $d = cc($this->hugo)->postJson('/api/v1/plataforma/organizaciones', ['nombre' => 'Despacho Delta'])->json('data');
    cc($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$d['uuid']}/activar", ['motivo' => 'Alta aprobada por contrato'])->assertOk();
    cc($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$d['uuid']}/administradores", ['email' => 'admin@delta.test'])->assertStatus(202);
    $token = null;
    Notification::assertSentOnDemand(InvitacionOrganizacionNotification::class, function ($n) use (&$token) {
        $token = \Illuminate\Support\Str::after($n->url(), 'token=');

        return true;
    });
    app('session')->driver()->flush();
    $this->postJson('/api/v1/invitaciones/registrar', ['token' => urldecode($token), 'nombre' => 'Admin Delta', 'password' => 'ClaveSegura2026!'])->assertCreated();

    $log = (string) cc($this->hugo)->getJson('/api/v1/plataforma/bitacora?evento=invitacion_aceptada')->assertOk()->getContent();
    expect($log)->toContain('invitacion_aceptada')->toContain('Despacho Delta')->not->toContain('admin@delta.test');
    expect(cc($this->hugo)->getJson('/api/v1/plataforma/resumen')->json('data.invitaciones.aceptadas'))->toBe(1);
});


/** Token del último correo de invitación enviado a ese correo. */
function ccToken(string $email): string
{
    $token = null;
    Notification::assertSentOnDemand(InvitacionOrganizacionNotification::class, function ($n, $canales, $destino) use ($email, &$token) {
        if (($destino->routes['mail'] ?? null) === $email) {
            $token = urldecode(Str::after($n->url(), 'token='));
        }

        return true;
    });

    return (string) $token;
}

function ccOrgActiva(\Tests\TestCase $t): array
{
    $d = cc($t->hugo)->postJson('/api/v1/plataforma/organizaciones', ['nombre' => 'Despacho Delta'])->json('data');
    cc($t->hugo)->postJson("/api/v1/plataforma/organizaciones/{$d['uuid']}/activar", ['motivo' => 'Alta aprobada por contrato'])->assertOk();

    return $d;
}

it('una cuenta creada como operador (nunca usada) acepta la invitación creando su contraseña', function () {
    cc($this->hugo)->postJson('/api/v1/plataforma/operadores', ['nombre' => 'Jazmín Ruiz', 'email' => 'jazmin@jkj.test', 'permisos' => [P::BITACORA]])->assertCreated();
    $d = ccOrgActiva($this);
    cc($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$d['uuid']}/administradores", ['email' => 'jazmin@jkj.test'])->assertStatus(202);
    app('session')->driver()->flush();

    $this->postJson('/api/v1/invitaciones/registrar', ['token' => ccToken('jazmin@jkj.test'), 'nombre' => 'Jazmín Ruiz', 'password' => 'ClaveSegura2026!'])->assertCreated();
    $jazmin = Usuario::query()->where('email', 'jazmin@jkj.test')->firstOrFail();
    expect(Usuario::query()->where('email', 'jazmin@jkj.test')->count())->toBe(1)
        ->and(\Illuminate\Support\Facades\Hash::check('ClaveSegura2026!', $jazmin->password_hash))->toBeTrue()
        ->and(Membresia::query()->where('usuario_id', $jazmin->id)->whereHas('organizacion', fn ($q) => $q->where('uuid', $d['uuid']))->exists())->toBeTrue();
    // Ya aceptada: el mismo enlace lo dice con claridad.
    expect($this->postJson('/api/v1/invitaciones/consultar', ['token' => ccToken('jazmin@jkj.test')])->assertStatus(422)->json('error.details.token.0'))->toContain('ya se aceptó');
});

it('una cuenta EN USO no se toma por invitación: debe iniciar sesión por el portal de la organización invitada y aceptar', function () {
    $d = ccOrgActiva($this);
    $this->elena->forceFill(['password_hash' => \Illuminate\Support\Facades\Hash::make('ClaveSegura2026!'), 'ultimo_acceso' => now(), 'two_factor_secret' => null, 'two_factor_confirmado_at' => null])->save();
    cc($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$d['uuid']}/administradores", ['email' => $this->elena->email])->assertStatus(202);
    $token = ccToken($this->elena->email);
    app('session')->driver()->flush();

    expect($this->postJson('/api/v1/invitaciones/registrar', ['token' => $token, 'nombre' => 'Otra', 'password' => 'OtraClave2026!x'])->assertStatus(422)->json('error.details.token.0'))->toContain('inicia sesión');
    expect(\Illuminate\Support\Facades\Hash::check('ClaveSegura2026!', $this->elena->fresh()->password_hash))->toBeTrue();

    // Invitada (aún sin membresía): el portal de la organización la admite para aceptar.
    $portal = Organizacion::query()->where('uuid', $d['uuid'])->value('slug');
    app('auth')->forgetGuards(); app('auth')->shouldUse('web'); // sin el actingAs de los pasos anteriores: inicio de sesión real
    $this->withHeader('Referer', 'http://localhost')->postJson('/api/v1/login', ['email' => $this->elena->email, 'password' => 'ClaveSegura2026!', 'organizacion' => $portal])->assertOk();
    $this->withHeader('Referer', 'http://localhost')->postJson('/api/v1/invitaciones/aceptar', ['token' => $token])->assertOk();
    expect(Membresia::query()->where('usuario_id', $this->elena->id)->where('organizacion_id', Organizacion::query()->where('uuid', $d['uuid'])->value('id'))->exists())->toBeTrue();
});

it('sin invitación, el portal de otra organización sigue sin admitirla', function () {
    $d = ccOrgActiva($this);
    $this->elena->forceFill(['password_hash' => \Illuminate\Support\Facades\Hash::make('ClaveSegura2026!'), 'two_factor_secret' => null, 'two_factor_confirmado_at' => null])->save();
    $portal = Organizacion::query()->where('uuid', $d['uuid'])->value('slug');
    $this->withHeader('Referer', 'http://localhost')->postJson('/api/v1/login', ['email' => $this->elena->email, 'password' => 'ClaveSegura2026!', 'organizacion' => $portal])->assertUnauthorized();
});

it('un enlace reemplazado por un reenvío explica que hay uno más reciente', function () {
    $d = ccOrgActiva($this);
    cc($this->hugo)->postJson("/api/v1/plataforma/organizaciones/{$d['uuid']}/administradores", ['email' => 'nuevo@delta.test'])->assertStatus(202);
    $viejo = ccToken('nuevo@delta.test');
    $uuid = cc($this->hugo)->getJson('/api/v1/plataforma/invitaciones?estado=pendiente')->json('data.0.uuid');
    cc($this->hugo)->postJson("/api/v1/plataforma/invitaciones/{$uuid}/reenviar")->assertStatus(202);
    expect($this->postJson('/api/v1/invitaciones/consultar', ['token' => $viejo])->assertStatus(422)->json('error.details.token.0'))->toContain('más reciente');
});

it('un correo pegado con caracteres invisibles (iPhone) se reconoce igual', function () {
    $sucio = "\u{202A}\u{2068}jazmin@jkj.test\u{2069}\u{202C} ";
    cc($this->hugo)->postJson('/api/v1/plataforma/operadores', ['nombre' => 'Jazmín Ruiz', 'email' => $sucio, 'permisos' => [P::BITACORA]])->assertCreated();
    expect(Usuario::query()->where('email', 'jazmin@jkj.test')->exists())->toBeTrue();
});

it('las peticiones normales no agotan el límite del inicio de sesión ni el de las acciones (contadores separados)', function () {
    for ($i = 0; $i < 25; $i++) {
        $this->getJson('/api/v1/organizacion/publica')->assertOk();
    }
    expect($this->withHeader('Referer', 'http://localhost')->postJson('/api/v1/login', ['email' => 'nadie@demo.test', 'password' => 'Incorrecta123456'])->status())->not->toBe(429);

    for ($i = 0; $i < 15; $i++) {
        cc($this->hugo)->getJson('/api/v1/plataforma/resumen')->assertOk();
    }
    cc($this->hugo)->postJson('/api/v1/plataforma/operadores', ['nombre' => 'Jazmín Ruiz', 'email' => 'jazmin@jkj.test', 'permisos' => [P::BITACORA]])->assertCreated();
});

it('se reenvía el acceso a un operador que aún no entra; a uno que ya entró, no', function () {
    cc($this->hugo)->postJson('/api/v1/plataforma/operadores', ['nombre' => 'Jazmín Ruiz', 'email' => 'jazmin@jkj.test', 'permisos' => [P::BITACORA]])->assertCreated();
    $jazmin = Usuario::query()->where('email', 'jazmin@jkj.test')->firstOrFail();
    cc($this->hugo)->postJson("/api/v1/plataforma/operadores/{$jazmin->uuid}/reenviar-acceso")->assertStatus(202);
    Notification::assertSentToTimes($jazmin, \App\Notifications\AccesoOperadorNotification::class, 2);
    $jazmin->forceFill(['ultimo_acceso' => now()])->save();
    cc($this->hugo)->postJson("/api/v1/plataforma/operadores/{$jazmin->uuid}/reenviar-acceso")->assertErrorDeValidacion('operador');
});
