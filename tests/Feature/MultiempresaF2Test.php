<?php

declare(strict_types=1);

use App\Enums\EstadoMembresia;
use App\Models\ActivityLog;
use App\Models\Membresia;
use App\Models\OperadorPlataforma;
use App\Models\Organizacion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\ContextoOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Multiempresa · Fase 2: roles y permisos por organización, membresías (P-1),
 * operador de plataforma (ADR-04) — docs/plataforma/plan-implementacion-multiempresa.md F2.
 *
 * Escenario de FÁBRICA del diseño §34 (nunca datos reales):
 *  A (principal) · B activa · C suspendida, cada una con SUS roles (plantillas).
 *  ana admin A · beto auditor A, consulta B, auditor C · carla admin B ·
 *  dina responsable SGSI B · fede sin membresías · gaby revocada en B ·
 *  hugo operador de plataforma (2FA, sin membresías).
 */
const MT2_CLAVE = 'ClaveSegura2026';

beforeEach(function () {
    $this->seed(RolesPermisosSeeder::class); // permisos + plantillas de A (organización principal)
    $instalador = app(InstaladorRolesOrganizacion::class);

    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $this->orgB = mt2Organizacion('Comercial Demo');
    $this->orgC = mt2Organizacion('Clínica Demo', 'suspendida');
    $this->rolesA = $instalador->instalar($this->orgA);
    $this->rolesB = $instalador->instalar($this->orgB);
    $this->rolesC = $instalador->instalar($this->orgC);

    $this->ana = mt2Usuario('ana@demo.test', $this->rolesA[PlantillasRoles::ADMINISTRADOR]);
    $this->beto = mt2Usuario('beto@demo.test', $this->rolesA[PlantillasRoles::AUDITOR]);
    mt2Miembro($this->beto, $this->orgB, $this->rolesB[PlantillasRoles::CONSULTA]);
    mt2Miembro($this->beto, $this->orgC, $this->rolesC[PlantillasRoles::AUDITOR]);
    $this->carla = mt2Usuario('carla@demo.test', $this->rolesB[PlantillasRoles::ADMINISTRADOR]);
    $this->dina = mt2Usuario('dina@demo.test', $this->rolesB[PlantillasRoles::RESPONSABLE_SGSI]);
    $this->fede = mt2Usuario('fede@demo.test', $this->rolesA[PlantillasRoles::CONSULTA]);
    Membresia::query()->where('usuario_id', $this->fede->id)->delete();
    $this->gaby = mt2Usuario('gaby@demo.test', $this->rolesB[PlantillasRoles::CONSULTA]);
    Membresia::query()->where('usuario_id', $this->gaby->id)->update(['estado' => EstadoMembresia::Revocada->value]);

    $this->hugo = mt2Usuario('hugo@demo.test', $this->rolesA[PlantillasRoles::CONSULTA]);
    Membresia::query()->where('usuario_id', $this->hugo->id)->delete(); // el operador no tiene membresías
    $this->hugo->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmado_at' => now()])->save();
    OperadorPlataforma::query()->create(['usuario_id' => $this->hugo->id, 'activo' => true, 'permisos' => \App\Support\Plataforma\PermisosPlataforma::todos()]);
});

function mt2Organizacion(string $nombre, string $estado = 'activa'): Organizacion
{
    $org = new Organizacion(['nombre' => $nombre, 'nombre_sistema' => 'SGSI', 'nombre_corto' => Str::limit($nombre, 20, '')]);
    $org->forceFill(['uuid' => (string) Str::uuid(), 'slug' => Str::slug($nombre), 'estado' => $estado])->save();

    return $org;
}

/** Usuario cuya PRIMERA membresía (fábrica) es la del rol indicado, en la organización de ese rol. */
function mt2Usuario(string $email, Rol $rol): Usuario
{
    return Usuario::factory()->create(['email' => $email, 'rol_id' => $rol->id, 'password_hash' => Hash::make(MT2_CLAVE)]);
}

function mt2Miembro(Usuario $u, Organizacion $o, Rol $rol, EstadoMembresia $estado = EstadoMembresia::Activa): Membresia
{
    return Membresia::query()->create(['organizacion_id' => $o->id, 'usuario_id' => $u->id, 'rol_id' => $rol->id, 'estado' => $estado]);
}

/** Petición de la SPA (sesión stateful) con la organización `$o` activa en la sesión. */
function mt2En(Usuario $u, ?Organizacion $o): \Tests\TestCase
{
    app('session')->driver()->flush();

    return test()->actingAs(Usuario::query()->findOrFail($u->id))
        ->withHeader('Referer', 'http://localhost')
        ->withSession($o ? [SelectorOrganizacion::CLAVE_SESION => $o->id] : []);
}

function mt2Membresia(Usuario $u, Organizacion $o): Membresia
{
    return Membresia::query()->where('usuario_id', $u->id)->where('organizacion_id', $o->id)->firstOrFail();
}

// ------------------------------------------------------------- Roles (ROL)

it('ROL-01: beto tiene permisos distintos según la organización activa (nunca sumados)', function () {
    $enA = mt2En($this->beto, $this->orgA)->getJson('/api/v1/me')->assertOk();
    $enB = mt2En($this->beto, $this->orgB)->getJson('/api/v1/me')->assertOk();

    expect($enA->json('data.rol_clave'))->toBe(PlantillasRoles::AUDITOR)
        ->and($enA->json('data.permisos'))->toContain('auditorias.crear')
        ->and($enB->json('data.rol_clave'))->toBe(PlantillasRoles::CONSULTA)
        ->and($enB->json('data.permisos'))->not->toContain('auditorias.crear');
});

it('ROL-02: un rol personalizado no puede usar el nombre de una plantilla', function () {
    mt2En($this->carla, $this->orgB)->postJson('/api/v1/roles', ['nombre' => 'Administrador'])
        ->assertErrorDeValidacion('nombre');
    expect(Rol::query()->deOrganizacion($this->orgB->id)->where('nombre', 'Administrador')->count())->toBe(1);
});

it('ROL-03: un rol personalizado de B solo existe en B y no altera los roles de A', function () {
    $antes = Rol::query()->deOrganizacion($this->orgA->id)->pluck('nombre')->sort()->values()->all();
    mt2En($this->carla, $this->orgB)->postJson('/api/v1/roles', ['nombre' => 'Analista de riesgos'])->assertCreated()
        ->assertJsonPath('data.nombre', 'Analista de riesgos');

    $nuevo = Rol::query()->where('nombre', 'Analista de riesgos')->firstOrFail();
    expect($nuevo->organizacion_id)->toBe($this->orgB->id)->and($nuevo->clave_sistema)->toBeNull();

    $listaA = mt2En($this->ana, $this->orgA)->getJson('/api/v1/roles')->assertOk()->json('data');
    expect(collect($listaA)->pluck('nombre')->sort()->values()->all())->toBe($antes)
        ->and(collect($listaA)->pluck('nombre'))->not->toContain('Analista de riesgos');
});

it('ROL-03: los roles y permisos de otra organización no se pueden leer, editar ni borrar (404)', function () {
    $rolDeA = $this->rolesA[PlantillasRoles::AUDITOR];
    $permisosAntes = $rolDeA->permisos()->pluck('clave')->sort()->values()->all();

    mt2En($this->carla, $this->orgB)->putJson("/api/v1/roles/{$rolDeA->id}", ['permisos' => []])->assertNotFound();
    mt2En($this->carla, $this->orgB)->deleteJson("/api/v1/roles/{$rolDeA->id}")->assertNotFound();
    $listaB = mt2En($this->carla, $this->orgB)->getJson('/api/v1/roles')->assertOk()->json('data');

    expect($rolDeA->permisos()->pluck('clave')->sort()->values()->all())->toBe($permisosAntes)
        ->and(collect($listaB)->pluck('id'))->not->toContain($rolDeA->id);
});

it('ROL-04: un administrador de organización no obtiene capacidades de plataforma', function () {
    mt2En($this->ana, $this->orgA)->getJson('/api/v1/me')->assertOk();
    app(ContextoOrganizacion::class)->establecer($this->orgA, mt2Membresia($this->ana, $this->orgA));
    expect(Gate::forUser($this->ana->fresh())->allows('plataforma.organizaciones.gestionar'))->toBeFalse()
        ->and(Gate::forUser($this->ana->fresh())->allows('gestionar-configuracion'))->toBeTrue();
    app(ContextoOrganizacion::class)->limpiar();

    mt2En($this->ana, $this->orgA)->postJson("/api/v1/plataforma/usuarios/{$this->beto->uuid}/suspender", ['motivo' => 'prueba de escalamiento'])
        ->assertForbidden();
    expect($this->beto->fresh()->estado->value)->toBe('activo');
});

it('sin organización activa no hay permisos (fail-closed)', function () {
    app(ContextoOrganizacion::class)->limpiar(); // F5: sin el contexto por defecto del código de prueba
    expect(app(ContextoOrganizacion::class)->tieneContexto())->toBeFalse()
        ->and($this->ana->fresh()->tienePermiso('usuarios.ver'))->toBeFalse()
        ->and($this->ana->fresh()->esAdministradorDeOrganizacion())->toBeFalse();
});

// ----------------------------------------------------------- Membresías (MEM)

it('MEM-03: la BD rechaza una membresía con un rol de otra organización (FK compuesta)', function () {
    expect(fn () => mt2Miembro($this->dina, $this->orgA, $this->rolesB[PlantillasRoles::CONSULTA]))->toThrow(QueryException::class);
    expect(fn () => mt2Membresia($this->dina, $this->orgB)->update(['rol_id' => $this->rolesA[PlantillasRoles::ADMINISTRADOR]->id]))
        ->toThrow(QueryException::class);
});

it('MEM-03: la API rechaza asignar un rol de otra organización (422) y no escala privilegios', function () {
    $rolAdminA = $this->rolesA[PlantillasRoles::ADMINISTRADOR];

    mt2En($this->carla, $this->orgB)->putJson("/api/v1/usuarios/{$this->dina->uuid}", ['rol_id' => $rolAdminA->id])
        ->assertErrorDeValidacion('rol_id');
    mt2En($this->carla, $this->orgB)->postJson('/api/v1/usuarios', [
        'nombre' => 'Intruso', 'email' => 'intruso@demo.test', 'password' => 'ClaveSegura2026!', 'rol_id' => $rolAdminA->id,
    ])->assertErrorDeValidacion('rol_id');

    expect(mt2Membresia($this->dina, $this->orgB)->rol_id)->toBe($this->rolesB[PlantillasRoles::RESPONSABLE_SGSI]->id)
        ->and(Usuario::query()->where('email', 'intruso@demo.test')->exists())->toBeFalse();
});

it('MEM-04: la revocación por el administrador corta el acceso en la siguiente petición', function () {
    mt2En($this->beto, $this->orgB)->getJson('/api/v1/organizacion/contexto')->assertOk();

    mt2En($this->carla, $this->orgB)->patchJson("/api/v1/usuarios/{$this->beto->uuid}/revocar", ['motivo' => 'Fin del proyecto'])->assertOk();

    mt2En($this->beto, $this->orgB)->getJson('/api/v1/organizacion/contexto')->assertForbidden();
    expect(mt2Membresia($this->beto, $this->orgB)->estado)->toBe(EstadoMembresia::Revocada);
    // Sigue siendo miembro de A.
    mt2En($this->beto, $this->orgA)->getJson('/api/v1/organizacion/contexto')->assertOk();
});

it('MEM-05: el último administrador no puede quitarse el rol, suspenderse ni ser revocado', function () {
    $consultaA = $this->rolesA[PlantillasRoles::CONSULTA];

    mt2En($this->ana, $this->orgA)->putJson("/api/v1/usuarios/{$this->ana->uuid}", ['rol_id' => $consultaA->id])->assertStatus(422);
    mt2En($this->ana, $this->orgA)->patchJson("/api/v1/usuarios/{$this->ana->uuid}/suspender")->assertStatus(422);

    expect(mt2Membresia($this->ana, $this->orgA))->rol_id->toBe($this->rolesA[PlantillasRoles::ADMINISTRADOR]->id)
        ->estado->toBe(EstadoMembresia::Activa);
});

it('MEM-08: la membresía usa una FK compuesta hacia roles(organizacion_id, id)', function () {
    $fk = DB::select("SELECT GROUP_CONCAT(column_name ORDER BY ordinal_position) AS columnas, MAX(referenced_table_name) AS tabla
        FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'organizacion_membresias'
        AND constraint_name = 'membresias_org_rol_foreign'");
    expect($fk[0]->columnas)->toBe('organizacion_id,rol_id')->and($fk[0]->tabla)->toBe('roles');
});

// ------------------------------------------------------------ Regresión (R-03)

it('R-03: el administrador de la organización conserva todas sus capacidades', function () {
    foreach (['/api/v1/usuarios', '/api/v1/roles', '/api/v1/permisos', '/api/v1/organizacion', '/api/v1/bitacora', '/api/v1/dashboard'] as $ruta) {
        mt2En($this->ana, $this->orgA)->getJson($ruta)->assertOk();
    }
    mt2En($this->ana, $this->orgA)->putJson('/api/v1/organizacion', ['nombre' => 'Universidad Demo'])->assertOk();
    expect($this->orgA->fresh()->nombre)->toBe('Universidad Demo');
});

it('PLT-02: el operador sin membresías no accede a datos operativos', function () {
    mt2En($this->hugo, null)->getJson('/api/v1/activos')->assertForbidden()->assertJsonPath('error.code', 'SIN_ORGANIZACIONES');
});

// ------------------------------------------------- Gestión de personas (seguridad)

it('el listado de personas solo contiene miembros de la organización activa', function () {
    $correos = collect(mt2En($this->carla, $this->orgB)->getJson('/api/v1/usuarios?por_pagina=50')->assertOk()->json('data'))->pluck('email');

    expect($correos)->toContain('beto@demo.test', 'carla@demo.test', 'dina@demo.test')
        ->not->toContain('ana@demo.test', 'fede@demo.test', 'hugo@demo.test');
});

it('una persona de otra organización no se puede editar, suspender ni revocar (404)', function () {
    mt2En($this->carla, $this->orgB)->putJson("/api/v1/usuarios/{$this->ana->uuid}", ['nombre' => 'Otra'])->assertNotFound();
    mt2En($this->carla, $this->orgB)->patchJson("/api/v1/usuarios/{$this->ana->uuid}/suspender")->assertNotFound();
    mt2En($this->carla, $this->orgB)->patchJson("/api/v1/usuarios/{$this->ana->uuid}/revocar")->assertNotFound();

    expect($this->ana->fresh()->nombre)->not->toBe('Otra')->and(mt2Membresia($this->ana, $this->orgA)->estado)->toBe(EstadoMembresia::Activa);
});

it('el administrador de B no puede cambiar el correo ni la contraseña de quien también es miembro de A', function () {
    $hashAntes = $this->beto->fresh()->password_hash;
    mt2En($this->carla, $this->orgB)->putJson("/api/v1/usuarios/{$this->beto->uuid}", ['email' => 'robado@demo.test'])->assertStatus(422);
    mt2En($this->carla, $this->orgB)->putJson("/api/v1/usuarios/{$this->beto->uuid}", ['password' => 'NuevaClave2026!x'])->assertStatus(422);

    expect($this->beto->fresh())->email->toBe('beto@demo.test')->password_hash->toBe($hashAntes);
    // Sí puede cambiar su rol EN B.
    mt2En($this->carla, $this->orgB)->putJson("/api/v1/usuarios/{$this->beto->uuid}", ['rol_id' => $this->rolesB[PlantillasRoles::DIRECTOR]->id])->assertOk();
    expect(mt2Membresia($this->beto, $this->orgB)->rol_id)->toBe($this->rolesB[PlantillasRoles::DIRECTOR]->id)
        ->and(mt2Membresia($this->beto, $this->orgA)->rol_id)->toBe($this->rolesA[PlantillasRoles::AUDITOR]->id);
});

it('alta de persona: crea la cuenta y su membresía en la organización activa, con un rol de esa organización', function () {
    mt2En($this->carla, $this->orgB)->postJson('/api/v1/usuarios', [
        'nombre' => 'Nueva Persona', 'email' => 'nueva@demo.test', 'password' => 'ClaveSegura2026!', 'rol_id' => $this->rolesB[PlantillasRoles::AUDITOR]->id,
    ])->assertCreated()->assertJsonPath('data.rol_clave', PlantillasRoles::AUDITOR);

    $nueva = Usuario::query()->where('email', 'nueva@demo.test')->firstOrFail();
    expect($nueva->membresias()->pluck('organizacion_id')->all())->toBe([$this->orgB->id]);
});

it('espejo heredado: usuarios.rol_id sigue al rol de la membresía de la organización principal, nunca al de otra', function () {
    mt2En($this->ana, $this->orgA)->putJson("/api/v1/usuarios/{$this->beto->uuid}", ['rol_id' => $this->rolesA[PlantillasRoles::DIRECTOR]->id])->assertOk();
    expect($this->beto->fresh()->rol_id)->toBe($this->rolesA[PlantillasRoles::DIRECTOR]->id);

    mt2En($this->carla, $this->orgB)->putJson("/api/v1/usuarios/{$this->beto->uuid}", ['rol_id' => $this->rolesB[PlantillasRoles::AUDITOR]->id])->assertOk();
    expect($this->beto->fresh()->rol_id)->toBe($this->rolesA[PlantillasRoles::DIRECTOR]->id);

    // Invariante: ningún miembro de la organización principal tiene un espejo distinto de su membresía.
    $desincronizadas = Membresia::query()->where('organizacion_id', $this->orgA->id)
        ->join('usuarios', 'usuarios.id', '=', 'organizacion_membresias.usuario_id')
        ->whereColumn('usuarios.rol_id', '<>', 'organizacion_membresias.rol_id')->count();
    expect($desincronizadas)->toBe(0);
});

it('un cambio de permisos del rol surte efecto en la siguiente petición', function () {
    mt2En($this->beto, $this->orgA)->postJson('/api/v1/auditorias', [])->assertStatus(422); // tiene el permiso: falla la validación

    $this->rolesA[PlantillasRoles::AUDITOR]->permisos()->detach(\App\Models\Permiso::query()->where('clave', 'auditorias.crear')->value('id'));

    mt2En($this->beto, $this->orgA)->postJson('/api/v1/auditorias', [])->assertForbidden();
});

// ----------------------------------------------- Suspensión de membresía (SUSM)

it('SUSM-01: carla suspende a beto en B; beto sigue operando en A y su cuenta global no cambia', function () {
    mt2En($this->carla, $this->orgB)->patchJson("/api/v1/usuarios/{$this->beto->uuid}/suspender", ['motivo' => 'Revisión interna'])->assertOk()
        ->assertJsonPath('data.estado', 'activo')->assertJsonPath('data.estado_membresia', 'suspendida');

    mt2En($this->beto, $this->orgB)->getJson('/api/v1/organizacion/contexto')->assertForbidden();
    mt2En($this->beto, $this->orgA)->getJson('/api/v1/organizacion/contexto')->assertOk();
    expect($this->beto->fresh()->estado->value)->toBe('activo')
        // F5: el evento es de la organización B; se comprueba con vista de plataforma.
        ->and(app(ContextoOrganizacion::class)->comoPlataforma(fn () => ActivityLog::query()->where('entidad_id', $this->beto->id)->where('cambios->evento', 'membresia_suspendida')
            ->where('cambios->organizacion_id', $this->orgB->id)->where('organizacion_id', $this->orgB->id)->exists()))->toBeTrue();
});

it('SUSM-02: el administrador de B no puede suspender a alguien en A ni suspender cuentas globales', function () {
    mt2En($this->carla, $this->orgB)->patchJson("/api/v1/usuarios/{$this->ana->uuid}/suspender")->assertNotFound();
    mt2En($this->carla, $this->orgB)->postJson("/api/v1/plataforma/usuarios/{$this->beto->uuid}/suspender", ['motivo' => 'intento global'])->assertForbidden();

    expect(mt2Membresia($this->ana, $this->orgA)->estado)->toBe(EstadoMembresia::Activa)
        ->and($this->beto->fresh()->estado->value)->toBe('activo');
});

it('SUSM-03: si B era su organización activa, tras la suspensión no se ejecuta nada en B', function () {
    mt2En($this->carla, $this->orgB)->patchJson("/api/v1/usuarios/{$this->beto->uuid}/suspender")->assertOk();

    mt2En($this->beto, $this->orgB)->getJson('/api/v1/organizacion/contexto')
        ->assertForbidden()->assertJsonPath('error.code', 'SELECCION_ORGANIZACION_REQUERIDA');
});

it('SUSM-04: al reactivar se restablece el acceso y se incrementa version_acceso', function () {
    mt2En($this->carla, $this->orgB)->patchJson("/api/v1/usuarios/{$this->beto->uuid}/suspender")->assertOk();
    $version = mt2Membresia($this->beto, $this->orgB)->version_acceso;

    mt2En($this->carla, $this->orgB)->patchJson("/api/v1/usuarios/{$this->beto->uuid}/suspender")->assertOk()
        ->assertJsonPath('data.estado_membresia', 'activa');

    expect(mt2Membresia($this->beto, $this->orgB)->version_acceso)->toBe($version + 1);
    mt2En($this->beto, $this->orgB)->getJson('/api/v1/organizacion/contexto')->assertOk();
});

it('nadie puede suspender ni revocar su propia membresía', function () {
    mt2Miembro($this->dina, $this->orgA, $this->rolesA[PlantillasRoles::ADMINISTRADOR]); // segundo admin en A
    mt2En($this->ana, $this->orgA)->patchJson("/api/v1/usuarios/{$this->ana->uuid}/suspender")->assertStatus(422);
    mt2En($this->ana, $this->orgA)->patchJson("/api/v1/usuarios/{$this->ana->uuid}/revocar")->assertStatus(422);
});

// ------------------------------------------------- Suspensión global (SUSG)

it('SUSG-01: el operador suspende la cuenta global: 403 en A y en B, membresías conservadas', function () {
    mt2En($this->hugo, null)->postJson("/api/v1/plataforma/usuarios/{$this->beto->uuid}/suspender", ['motivo' => 'Cuenta comprometida'])
        ->assertOk()->assertJsonPath('data.estado', 'suspendido');

    mt2En($this->beto, $this->orgA)->getJson('/api/v1/organizacion/contexto')->assertForbidden()->assertJsonPath('error.code', 'CUENTA_SUSPENDIDA');
    mt2En($this->beto, $this->orgB)->getJson('/api/v1/organizacion/contexto')->assertForbidden()->assertJsonPath('error.code', 'CUENTA_SUSPENDIDA');
    expect(mt2Membresia($this->beto, $this->orgA)->estado)->toBe(EstadoMembresia::Activa)
        ->and(mt2Membresia($this->beto, $this->orgB)->estado)->toBe(EstadoMembresia::Activa);
});

it('SUSG-02: un administrador de organización no puede hacer una suspensión global', function () {
    mt2En($this->ana, $this->orgA)->postJson("/api/v1/plataforma/usuarios/{$this->beto->uuid}/suspender", ['motivo' => 'no autorizado'])->assertForbidden();
    expect($this->beto->fresh()->estado->value)->toBe('activo');
});

it('SUSG-02: un operador sin 2FA confirmada no puede usar las funciones de plataforma', function () {
    $this->hugo->forceFill(['two_factor_secret' => null, 'two_factor_confirmado_at' => null])->save();
    mt2En($this->hugo, null)->postJson("/api/v1/plataforma/usuarios/{$this->beto->uuid}/suspender", ['motivo' => 'sin 2fa'])
        ->assertForbidden()->assertJsonPath('error.code', 'DOS_FACTORES_REQUERIDO');
});

it('SUSG-03: al reactivar la cuenta global cada membresía vuelve con su estado previo', function () {
    mt2En($this->carla, $this->orgB)->patchJson("/api/v1/usuarios/{$this->beto->uuid}/suspender")->assertOk(); // B suspendida
    mt2En($this->hugo, null)->postJson("/api/v1/plataforma/usuarios/{$this->beto->uuid}/suspender", ['motivo' => 'Cuenta comprometida'])->assertOk();
    mt2En($this->hugo, null)->postJson("/api/v1/plataforma/usuarios/{$this->beto->uuid}/reactivar")->assertOk()->assertJsonPath('data.estado', 'activo');

    expect(mt2Membresia($this->beto, $this->orgA)->estado)->toBe(EstadoMembresia::Activa)
        ->and(mt2Membresia($this->beto, $this->orgB)->estado)->toBe(EstadoMembresia::Suspendida);
    mt2En($this->beto, $this->orgA)->getJson('/api/v1/organizacion/contexto')->assertOk();
});

// --------------------------------------------- Varias organizaciones (MULTI)

it('MULTI-01: cada portal da la organización y los permisos de ESA membresía; C (suspendida) no admite', function () {
    $a = $this->postJson('/api/v1/login', ['email' => 'beto@demo.test', 'password' => MT2_CLAVE])->assertOk();
    expect(collect($a->json('data.organizaciones'))->pluck('uuid')->all())->toBe([$this->orgA->uuid])
        ->and($a->json('data.rol_clave'))->toBe(PlantillasRoles::AUDITOR);
    app('session')->driver()->invalidate();
    $b = $this->postJson('/api/v1/login', ['email' => 'beto@demo.test', 'password' => MT2_CLAVE, 'organizacion' => $this->orgB->slug])->assertOk();
    expect($b->json('data.organizacion_activa.uuid'))->toBe($this->orgB->uuid)->and($b->json('data.rol_clave'))->toBe(PlantillasRoles::CONSULTA);
    app('session')->driver()->invalidate();
    $this->postJson('/api/v1/login', ['email' => 'beto@demo.test', 'password' => MT2_CLAVE, 'organizacion' => $this->orgC->slug])->assertStatus(401);
});

it('MULTI-02: en B (consulta) beto no puede hacer una acción de auditor de A', function () {
    mt2En($this->beto, $this->orgA)->postJson('/api/v1/auditorias', [])->assertStatus(422);
    mt2En($this->beto, $this->orgB)->postJson('/api/v1/auditorias', [])->assertForbidden();
});

it('MULTI-03: A → B → A con sesión regenerada y permisos correctos en cada paso', function () {
    $paso1 = mt2En($this->beto, $this->orgA)->postJson('/api/v1/contexto/organizacion', ['organizacion' => $this->orgB->uuid])->assertOk();
    expect($paso1->json('data.rol_clave'))->toBe(PlantillasRoles::CONSULTA)->and($paso1->json('data.permisos'))->not->toContain('auditorias.crear');

    $paso2 = mt2En($this->beto, $this->orgB)->postJson('/api/v1/contexto/organizacion', ['organizacion' => $this->orgA->uuid])->assertOk();
    expect($paso2->json('data.rol_clave'))->toBe(PlantillasRoles::AUDITOR)->and($paso2->json('data.permisos'))->toContain('auditorias.crear');
});

// ---------------------------------------------------- Operador (consola, PD-02)

it('sgsi:crear-operador exige 2FA confirmada y avisa si hay menos de 2 operadores', function () {
    expect(Artisan::call('sgsi:crear-operador', ['email' => 'dina@demo.test']))->toBe(1);
    expect(OperadorPlataforma::query()->where('usuario_id', $this->dina->id)->exists())->toBeFalse();

    $this->dina->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmado_at' => now()])->save();
    expect(Artisan::call('sgsi:crear-operador', ['email' => 'dina@demo.test']))->toBe(0);
    expect(OperadorPlataforma::activos())->toBe(2);

    OperadorPlataforma::query()->where('usuario_id', $this->hugo->id)->update(['activo' => false]);
    Artisan::call('sgsi:crear-operador', ['email' => 'dina@demo.test']);
    expect(Artisan::output())->toContain('PD-02');
});

it('sgsi:recuperar-2fa-operador solo aplica a operadores, exige motivo y queda en la bitácora', function () {
    expect(Artisan::call('sgsi:recuperar-2fa-operador', ['email' => 'ana@demo.test', '--motivo' => str_repeat('x', 25), '--force' => true]))->toBe(1);
    expect(Artisan::call('sgsi:recuperar-2fa-operador', ['email' => 'hugo@demo.test', '--motivo' => 'corto', '--force' => true]))->toBe(1);
    expect($this->hugo->fresh()->tieneDosFactores())->toBeTrue();

    expect(Artisan::call('sgsi:recuperar-2fa-operador', ['email' => 'hugo@demo.test', '--motivo' => 'Perdió el teléfono y los códigos de recuperación', '--force' => true]))->toBe(0);
    expect($this->hugo->fresh()->tieneDosFactores())->toBeFalse()
        ->and(ActivityLog::query()->where('entidad_id', $this->hugo->id)->where('cambios->evento', '2fa_operador_recuperada_por_consola')->exists())->toBeTrue();
});
