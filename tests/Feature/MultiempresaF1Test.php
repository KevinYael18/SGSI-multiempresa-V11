<?php

declare(strict_types=1);

use App\Enums\EstadoMembresia;
use App\Http\Middleware\ResolverOrganizacionActiva;
use App\Models\ActivityLog;
use App\Models\Membresia;
use App\Models\Organizacion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Organizacion\OrganizacionService;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\ContextoOrganizacion;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Multiempresa · Fase 1: organizaciones, membresías y contexto
 * (docs/plataforma/plan-implementacion-multiempresa.md, F1; diseño §11, §13, §34).
 *
 * Escenario de FÁBRICA (nunca datos reales): A = organización principal de la
 * instalación de pruebas, B activa, C suspendida. En la F1 la autorización no
 * cambia (usuarios.rol_id) y la relación membresía–rol es simple (ADR-24).
 */
const MT_CLAVE = 'ClaveSegura2026';
const MT_REFERER_SPA = 'http://localhost'; // dominio stateful de Sanctum en pruebas (valor por defecto)

beforeEach(function () {
    $this->rolAdmin = Rol::factory()->create(['nombre' => 'Administrador']);
    $this->rolAuditor = Rol::factory()->create(['nombre' => 'Auditor']);
    $this->rolConsulta = Rol::factory()->create(['nombre' => 'Consulta']);

    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $this->orgA->forceFill(['nombre' => 'Universidad Demo'])->save();
    $this->orgB = mtOrganizacion('Comercial Demo');
    $this->orgC = mtOrganizacion('Clínica Demo', 'suspendida');

    // La sincronización de la F1 da a cada usuario nuevo su membresía en A.
    $this->ana = mtUsuario('ana@demo.test', $this->rolAdmin);
    // F2 (P-7): sin 2FA, el login de ana es de un solo paso (entra en enrolamiento).
    $this->ana->forceFill(['two_factor_secret' => null, 'two_factor_confirmado_at' => null])->save();
    $this->beto = mtUsuario('beto@demo.test', $this->rolAuditor);
    mtMembresia($this->beto, $this->orgB, $this->rolConsulta);
    mtMembresia($this->beto, $this->orgC, $this->rolAuditor);

    $this->carla = mtUsuario('carla@demo.test', $this->rolAdmin);
    mtMembresia($this->carla, $this->orgB, $this->rolAdmin);

    $this->fede = mtUsuario('fede@demo.test', $this->rolConsulta);
    Membresia::query()->where('usuario_id', $this->fede->id)->delete(); // sin membresías

    $this->gaby = mtUsuario('gaby@demo.test', $this->rolConsulta);
    Membresia::query()->where('usuario_id', $this->gaby->id)->delete();
    mtMembresia($this->gaby, $this->orgB, $this->rolConsulta, EstadoMembresia::Revocada);
});

function mtOrganizacion(string $nombre, string $estado = 'activa'): Organizacion
{
    $org = new Organizacion(['nombre' => $nombre, 'nombre_sistema' => 'SGSI', 'nombre_corto' => Str::limit($nombre, 20, '')]);
    $org->forceFill(['uuid' => (string) Str::uuid(), 'slug' => Str::slug($nombre), 'estado' => $estado])->save();

    return $org;
}

function mtUsuario(string $email, Rol $rol): Usuario
{
    return Usuario::factory()->create(['email' => $email, 'rol_id' => $rol->id, 'password_hash' => Hash::make(MT_CLAVE)]);
}

function mtMembresia(Usuario $u, Organizacion $o, Rol $rol, EstadoMembresia $estado = EstadoMembresia::Activa): Membresia
{
    // F2 (MT-03B, ADR-24): el rol de una membresía debe ser de SU organización.
    // Se usa el rol homónimo de esa organización (se crea si no existe).
    if ((int) $rol->organizacion_id !== (int) $o->id) {
        $rol = Rol::query()->where('organizacion_id', $o->id)->where('nombre', $rol->nombre)->first()
            ?? tap(new Rol(['nombre' => $rol->nombre]), fn (Rol $r) => $r->forceFill(['organizacion_id' => $o->id])->save());
    }

    return Membresia::query()->create(['organizacion_id' => $o->id, 'usuario_id' => $u->id, 'rol_id' => $rol->id, 'estado' => $estado]);
}

/**
 * Petición desde la SPA (sesión stateful de Sanctum) con la organización `$o`
 * ya activa en la sesión, o sin organización elegida si es null.
 * La sesión de pruebas persiste entre peticiones de una misma prueba: se vacía
 * antes. No se usa forgetGuards(): rompe el guard de Sanctum en modo stateful.
 */
function mtComoSpaEn(Usuario $u, ?Organizacion $o): \Tests\TestCase
{
    app('session')->driver()->flush();

    return test()->actingAs(Usuario::query()->findOrFail($u->id))
        ->withHeader('Referer', MT_REFERER_SPA)
        ->withSession($o ? [SelectorOrganizacion::CLAVE_SESION => $o->id] : []);
}

/** Login por un portal (multiempresa: cada organización tiene el suyo; sin portal = el de la instalación). */
function mtIniciarSesion(string $email, ?string $portal = null): \Illuminate\Testing\TestResponse
{
    app('session')->driver()->invalidate();

    return test()->postJson('/api/v1/login', array_filter(['email' => $email, 'password' => MT_CLAVE, 'organizacion' => $portal]));
}

// ---------------------------------------------------------------- Acceso (ACC)

it('ACC-01: con una sola membresía la organización se activa sola al iniciar sesión', function () {
    mtIniciarSesion('ana@demo.test')->assertOk()
        ->assertJsonPath('data.organizacion_activa.uuid', $this->orgA->uuid)
        ->assertJsonPath('data.requiere_seleccion_organizacion', false)
        ->assertJsonPath('data.sin_organizaciones', false)
        // los campos de siempre siguen ahí (compatibilidad con la SPA actual)
        ->assertJsonPath('data.email', 'ana@demo.test')
        ->assertJsonPath('data.rol', 'Administrador')
        ->assertSessionHas(SelectorOrganizacion::CLAVE_SESION, $this->orgA->id);
});

it('ACC-02: con varias membresías entra en la organización del PORTAL (sin selector) y la suspendida no admite', function () {
    // Cambio pedido por el usuario: cada organización es independiente; se entra por su portal.
    $r = mtIniciarSesion('beto@demo.test')->assertOk()
        ->assertJsonPath('data.organizacion_activa.uuid', $this->orgA->uuid)
        ->assertJsonPath('data.requiere_seleccion_organizacion', false);
    expect(collect($r->json('data.organizaciones'))->pluck('uuid')->all())->toBe([$this->orgA->uuid]);
    mtIniciarSesion('beto@demo.test', $this->orgB->slug)->assertOk()->assertJsonPath('data.organizacion_activa.uuid', $this->orgB->uuid);
    mtIniciarSesion('beto@demo.test', $this->orgC->slug)->assertStatus(401);

    // Sin elegir, ninguna ruta de negocio responde con datos.
    mtComoSpaEn($this->beto, null)->getJson('/api/v1/organizacion/contexto')
        ->assertStatus(403)->assertJsonPath('error.code', 'SELECCION_ORGANIZACION_REQUERIDA');
    // /me sí responde (modo opcional): la SPA puede mostrar el selector.
    mtComoSpaEn($this->beto, null)->getJson('/api/v1/me')->assertOk()
        ->assertJsonPath('data.requiere_seleccion_organizacion', true);
});

it('ACC-03: sin membresías no entra por ningún portal y la API no entrega datos', function () {
    mtIniciarSesion('fede@demo.test')->assertStatus(401);

    mtComoSpaEn($this->fede, null)->getJson('/api/v1/activos')
        ->assertStatus(403)->assertJsonPath('error.code', 'SIN_ORGANIZACIONES');
    mtComoSpaEn($this->fede, null)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.organizaciones', []);
    mtComoSpaEn($this->fede, null)->postJson('/api/v1/logout')->assertOk();
});

it('ACC-04: una membresía revocada no da acceso ni aparece en la lista', function () {
    mtIniciarSesion('gaby@demo.test', $this->orgB->slug)->assertStatus(401);
    mtIniciarSesion('gaby@demo.test')->assertStatus(401);

    mtComoSpaEn($this->gaby, null)->postJson('/api/v1/contexto/organizacion', ['organizacion' => $this->orgB->uuid])
        ->assertStatus(403)->assertJsonPath('error.code', 'ORGANIZACION_NO_DISPONIBLE');
    mtComoSpaEn($this->gaby, $this->orgB)->getJson('/api/v1/organizacion/contexto')->assertStatus(403);
});

// ------------------------------------------------------------- Contexto (CTX)

it('CTX-01: un organizacion_id enviado por el cliente se ignora; manda la sesión validada', function () {
    mtComoSpaEn($this->beto, $this->orgA)
        ->getJson('/api/v1/organizacion/contexto?organizacion_id='.$this->orgB->id.'&organizacion='.$this->orgB->uuid)
        ->assertOk()->assertJsonPath('data.organizacion.nombre', 'Universidad Demo');

    mtComoSpaEn($this->beto, $this->orgA)->getJson('/api/v1/me')
        ->assertJsonPath('data.organizacion_activa.uuid', $this->orgA->uuid);
});

it('CTX-01: una organización de la sesión sin membresía no se acepta (sesión manipulada)', function () {
    // ana solo es miembro de A: la B de la sesión se descarta y no se cambia sola a A.
    mtComoSpaEn($this->ana, $this->orgB)->getJson('/api/v1/organizacion/contexto')
        ->assertStatus(403)->assertJsonPath('error.code', 'SELECCION_ORGANIZACION_REQUERIDA')
        ->assertSessionMissing(SelectorOrganizacion::CLAVE_SESION);
});

it('CTX-02: activar una organización suspendida responde 403 y queda en la bitácora', function () {
    mtComoSpaEn($this->beto, $this->orgA)->postJson('/api/v1/contexto/organizacion', ['organizacion' => $this->orgC->uuid])
        ->assertStatus(403)->assertJsonPath('error.code', 'ORGANIZACION_NO_DISPONIBLE');

    expect(ActivityLog::query()->where('entidad', 'usuarios')->where('entidad_id', $this->beto->id)
        ->where('cambios->evento', 'cambio_organizacion_denegado')->exists())->toBeTrue();
});

it('CTX-03: activar una organización sin membresía responde 403 sin revelar si existe', function () {
    $sinMembresia = mtComoSpaEn($this->fede, null)->postJson('/api/v1/contexto/organizacion', ['organizacion' => $this->orgA->uuid]);
    $inexistente = mtComoSpaEn($this->fede, null)->postJson('/api/v1/contexto/organizacion', ['organizacion' => (string) Str::uuid()]);

    $sinMembresia->assertStatus(403);
    expect($inexistente->status())->toBe(403)
        ->and($inexistente->json('error'))->toEqual($sinMembresia->json('error'));
    // F5: eventos de la organización de la membresía (o plataforma): vista de plataforma.
    expect(app(ContextoOrganizacion::class)->comoPlataforma(fn () => ActivityLog::query()->where('entidad_id', $this->fede->id)->where('cambios->evento', 'cambio_organizacion_denegado')->count()))->toBe(2);
});

it('CTX-03: el cambio a una organización válida activa la nueva y deja rastro', function () {
    mtComoSpaEn($this->beto, $this->orgA)->postJson('/api/v1/contexto/organizacion', ['organizacion' => $this->orgB->uuid])
        ->assertOk()
        ->assertJsonPath('data.organizacion_activa.uuid', $this->orgB->uuid)
        ->assertSessionHas(SelectorOrganizacion::CLAVE_SESION, $this->orgB->id);

    expect(ActivityLog::query()->where('entidad', 'organizaciones')->where('entidad_id', $this->orgB->id)
        ->where('cambios->evento', 'organizacion_cambiada')->exists())->toBeTrue();
});

it('CTX-04: una pestaña que espera otra organización recibe 409 y no se escribe nada', function () {
    // carla administra A y B; la sesión ya está en B, pero la pestaña 1 sigue en A.
    mtComoSpaEn($this->carla, $this->orgB)
        ->withHeader(ResolverOrganizacionActiva::CABECERA_ESPERADA, $this->orgA->uuid)
        ->putJson('/api/v1/organizacion', ['nombre' => 'Nombre que no debe guardarse'])
        ->assertStatus(409)->assertJsonPath('error.code', 'CONTEXTO_CAMBIADO');

    expect($this->orgA->fresh()->nombre)->toBe('Universidad Demo')
        ->and($this->orgB->fresh()->nombre)->toBe('Comercial Demo');

    // Con la cabecera correcta la operación se aplica a la organización ACTIVA (B), no a A.
    mtComoSpaEn($this->carla, $this->orgB)
        ->withHeader(ResolverOrganizacionActiva::CABECERA_ESPERADA, $this->orgB->uuid)
        ->putJson('/api/v1/organizacion', ['nombre' => 'Comercial Demo SA'])
        ->assertOk();
    expect($this->orgB->fresh()->nombre)->toBe('Comercial Demo SA')
        ->and($this->orgA->fresh()->nombre)->toBe('Universidad Demo');
});

it('CTX-05: cambiar de organización regenera el id de sesión y el token CSRF', function () {
    $request = Request::create('/api/v1/contexto/organizacion', 'POST');
    $sesion = app('session')->driver();
    $sesion->start();
    $sesion->put(SelectorOrganizacion::CLAVE_SESION, $this->orgA->id);
    $request->setLaravelSession($sesion);
    [$id, $token] = [$sesion->getId(), $sesion->token()];

    app(SelectorOrganizacion::class)->cambiar($request, $this->beto, $this->orgB->uuid);

    expect($sesion->getId())->not->toBe($id)
        ->and($sesion->token())->not->toBe($token)
        ->and($sesion->get(SelectorOrganizacion::CLAVE_SESION))->toBe($this->orgB->id);
});

// ----------------------------------------------------------- Membresías (MEM)

it('MEM-02: no puede haber dos membresías de la misma persona en la misma organización', function () {
    expect(fn () => mtMembresia($this->ana, $this->orgA, $this->rolAdmin))->toThrow(QueryException::class);
});

it('MEM-04: si la membresía activa se revoca durante la sesión, la siguiente petición responde 403', function () {
    mtComoSpaEn($this->beto, $this->orgA)->getJson('/api/v1/organizacion/contexto')->assertOk();

    Membresia::query()->where('usuario_id', $this->beto->id)->where('organizacion_id', $this->orgA->id)
        ->firstOrFail()->update(['estado' => EstadoMembresia::Revocada]);

    // Le queda B, pero la petición pensada para A NO se ejecuta en B: debe elegir de nuevo.
    mtComoSpaEn($this->beto, $this->orgA)->getJson('/api/v1/organizacion/contexto')
        ->assertStatus(403)->assertJsonPath('error.code', 'SELECCION_ORGANIZACION_REQUERIDA');
});

it('MEM-04: si se suspende la organización activa, la siguiente petición responde 403', function () {
    mtComoSpaEn($this->carla, $this->orgB)->getJson('/api/v1/organizacion/contexto')->assertOk();
    $this->orgB->forceFill(['estado' => 'suspendida'])->save();

    mtComoSpaEn($this->carla, $this->orgB)->getJson('/api/v1/organizacion/contexto')->assertStatus(403);
});

it('MEM-06: una membresía con un rol inexistente viola la FK simple a roles', function () {
    $otra = mtOrganizacion('Otra Demo');
    expect(fn () => Membresia::query()->create([
        'organizacion_id' => $otra->id, 'usuario_id' => $this->ana->id, 'rol_id' => 999999, 'estado' => EstadoMembresia::Activa,
    ]))->toThrow(QueryException::class);
});

it('MEM-07: alta, cambio de rol, suspensión y reactivación mantienen la membresía sincronizada', function () {
    // F2 (P-7): un administrador que gestiona cuentas debe tener la 2FA confirmada.
    $this->ana->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmado_at' => now()])->save();
    // La gestión de cuentas exige permisos reales del rol (no solo el nombre «Administrador»).
    foreach (['usuarios.ver', 'usuarios.crear', 'usuarios.editar', 'usuarios.suspender'] as $clave) {
        $this->rolAdmin->permisos()->syncWithoutDetaching([
            \App\Models\Permiso::query()->firstOrCreate(['clave' => $clave], ['modulo' => 'usuarios'])->id,
        ]);
    }

    $membresiaDe = fn (string $email) => Membresia::query()->where('organizacion_id', $this->orgA->id)
        ->where('usuario_id', Usuario::query()->where('email', $email)->value('id'))->first();

    mtComoSpaEn($this->ana, $this->orgA)->postJson('/api/v1/usuarios', [
        'nombre' => 'Nuevo Usuario', 'email' => 'nuevo@demo.test', 'password' => 'ClaveSegura2026!', 'password_confirmation' => 'ClaveSegura2026!',
        'rol_id' => $this->rolAuditor->id,
    ])->assertCreated();
    $nuevo = Usuario::query()->where('email', 'nuevo@demo.test')->firstOrFail();
    expect($membresiaDe('nuevo@demo.test'))->not->toBeNull()
        ->rol_id->toBe($this->rolAuditor->id)
        ->estado->toBe(EstadoMembresia::Activa);

    mtComoSpaEn($this->ana, $this->orgA)->putJson("/api/v1/usuarios/{$nuevo->uuid}", ['rol_id' => $this->rolConsulta->id])->assertOk();
    $m = $membresiaDe('nuevo@demo.test');
    expect($m->rol_id)->toBe($this->rolConsulta->id)->and($m->version_acceso)->toBe(2);

    mtComoSpaEn($this->ana, $this->orgA)->patchJson("/api/v1/usuarios/{$nuevo->uuid}/suspender", ['motivo' => 'Baja temporal'])->assertOk();
    expect($membresiaDe('nuevo@demo.test'))->estado->toBe(EstadoMembresia::Suspendida)->motivo->toBe('Baja temporal');

    mtComoSpaEn($this->ana, $this->orgA)->patchJson("/api/v1/usuarios/{$nuevo->uuid}/suspender")->assertOk();
    expect($membresiaDe('nuevo@demo.test'))->estado->toBe(EstadoMembresia::Activa)->motivo->toBeNull();

    // Invariante de la F1: una membresía por usuario en A, con el mismo rol.
    $desincronizadas = Usuario::query()->get()->filter(function (Usuario $u) {
        $m = Membresia::query()->where('organizacion_id', $this->orgA->id)->where('usuario_id', $u->id)->first();

        return $m !== null && $m->rol_id !== $u->rol_id;
    });
    expect($desincronizadas)->toHaveCount(0);
});

it('MEM-07: una membresía revocada no se reactiva por un cambio en la cuenta', function () {
    $m = Membresia::query()->where('usuario_id', $this->beto->id)->where('organizacion_id', $this->orgA->id)->firstOrFail();
    $m->update(['estado' => EstadoMembresia::Revocada]);

    $beto = Usuario::query()->findOrFail($this->beto->id);
    $beto->rol_id = $this->rolConsulta->id;
    $beto->save();

    // F2: la membresía es la fuente de verdad; un cambio en la cuenta (incluido el
    // espejo heredado usuarios.rol_id) no la modifica ni la reactiva.
    expect($m->fresh())->estado->toBe(EstadoMembresia::Revocada)->rol_id->toBe($this->rolAuditor->id);
});

it('la organización y el usuario de una membresía son inmutables', function () {
    $m = Membresia::query()->where('usuario_id', $this->ana->id)->firstOrFail();
    expect(fn () => $m->update(['organizacion_id' => $this->orgB->id]))->toThrow(LogicException::class);
});

// ------------------------------------------------------- Contexto (unidades)

it('ContextoOrganizacion::exigir() falla sin contexto (fail-closed) y ejecutarEn() restaura el anterior', function () {
    $ctx = app(ContextoOrganizacion::class);
    $ctx->limpiar(); // F5: el código de prueba tiene un contexto por defecto
    expect(fn () => $ctx->exigir())->toThrow(\App\Exceptions\ContextoOrganizacionalRequeridoException::class);

    $ctx->establecer($this->orgA);
    $dentro = $ctx->ejecutarEn($this->orgB, fn () => $ctx->id());
    expect($dentro)->toBe($this->orgB->id)->and($ctx->id())->toBe($this->orgA->id);

    try {
        $ctx->ejecutarEn($this->orgB, fn () => throw new RuntimeException('falla'));
    } catch (RuntimeException) {
    }
    expect($ctx->id())->toBe($this->orgA->id);
    $ctx->limpiar();
    expect($ctx->tieneContexto())->toBeFalse();
});

it('OrganizacionService::actual() usa el contexto y, sin él, conserva la organización de la instalación', function () {
    app(ContextoOrganizacion::class)->limpiar();
    $servicio = app(OrganizacionService::class);
    expect($servicio->actual()->id)->toBe($this->orgA->id);

    app(ContextoOrganizacion::class)->establecer($this->orgB);
    expect($servicio->actual()->id)->toBe($this->orgB->id);
    app(ContextoOrganizacion::class)->limpiar();
});

it('el contexto no se filtra a la petición siguiente', function () {
    app(ContextoOrganizacion::class)->limpiar(); // F5: sin el contexto por defecto del código de prueba
    mtComoSpaEn($this->carla, $this->orgB)->getJson('/api/v1/organizacion/contexto')->assertOk();
    expect(app(ContextoOrganizacion::class)->tieneContexto())->toBeFalse();
});
