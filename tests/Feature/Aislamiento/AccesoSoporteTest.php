<?php

declare(strict_types=1);

use App\Models\AccesoSoporte;
use App\Models\Activo;
use App\Models\ActivityLog;
use App\Models\Evidencia;
use App\Models\Incidente;
use App\Models\Membresia;
use App\Models\OperadorPlataforma;
use App\Models\Organizacion;
use App\Models\Riesgo;
use App\Models\Usuario;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Services\Plataforma\AccesoSoporteService;
use App\Support\ContextoOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Multiempresa · F9b: acceso de soporte excepcional (diseño §30.1; SOP-01…14, PD-06).
 * B = Comercial Demo (carla y dina, administradoras con 2FA) · hugo = operador.
 */
const MT9B_MARCA = 'SECRETO-B';

beforeEach(function () {
    $this->seed(RolesPermisosSeeder::class);
    $instalador = app(InstaladorRolesOrganizacion::class);
    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $this->orgB = new Organizacion(['nombre' => 'Comercial Demo', 'nombre_sistema' => 'SGSI', 'nombre_corto' => 'Comercial']);
    $this->orgB->forceFill(['uuid' => (string) Str::uuid(), 'slug' => 'comercial-demo'])->save();
    $this->rolesA = $instalador->instalar($this->orgA);
    $this->rolesB = $instalador->instalar($this->orgB);
    $this->ana = Usuario::factory()->create(['rol_id' => $this->rolesA[PlantillasRoles::ADMINISTRADOR]->id]);
    $this->carla = Usuario::factory()->create(['rol_id' => $this->rolesB[PlantillasRoles::ADMINISTRADOR]->id]);
    $this->dina = Usuario::factory()->create(['rol_id' => $this->rolesB[PlantillasRoles::ADMINISTRADOR]->id]);

    $this->hugo = Usuario::factory()->create(['rol_id' => $this->rolesA[PlantillasRoles::CONSULTA]->id]);
    Membresia::query()->where('usuario_id', $this->hugo->id)->delete();
    $this->hugo->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmado_at' => now()])->save();
    OperadorPlataforma::query()->create(['usuario_id' => $this->hugo->id, 'activo' => true, 'permisos' => \App\Support\Plataforma\PermisosPlataforma::todos()]);

    $this->b = app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, function () {
        $activo = Activo::factory()->create(['nombre' => MT9B_MARCA . ' servidor']);

        return ['activo' => $activo, 'riesgo' => Riesgo::factory()->create(['activo_id' => $activo->id]),
            'incidente' => Incidente::factory()->create(['titulo' => MT9B_MARCA . ' incidente', 'activo_id' => $activo->id, 'reportado_por' => $this->carla->id])];
    });
});

function mt9bEn(Usuario $u, ?Organizacion $o = null, array $sesion = []): \Tests\TestCase
{
    app('session')->driver()->invalidate(); // nada de la sesión anterior (p. ej. la de soporte) pasa a la siguiente

    return test()->actingAs(Usuario::query()->findOrFail($u->id))
        ->withHeader('Referer', 'http://localhost')
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
        ->withSession(($o ? [SelectorOrganizacion::CLAVE_SESION => $o->id] : []) + $sesion);
}

/** Solicitud del operador por la API. */
function mt9bSolicitar(array $modulos = ['riesgos'], bool $descargas = false): AccesoSoporte
{
    $uuid = mt9bEn(test()->hugo)->postJson('/api/v1/plataforma/accesos-soporte', [
        'organizacion' => test()->orgB->uuid, 'motivo' => 'Revisión de un error reportado por la organización en riesgos',
        'modulos' => $modulos, 'incluye_descargas' => $descargas,
    ])->assertCreated()->json('data.uuid');

    return AccesoSoporte::query()->where('uuid', $uuid)->firstOrFail();
}

function mt9bAprobado(array $modulos = ['riesgos'], bool $descargas = false): AccesoSoporte
{
    $acceso = mt9bSolicitar($modulos, $descargas);
    mt9bEn(test()->carla, test()->orgB)->postJson("/api/v1/organizacion/accesos-soporte/{$acceso->uuid}/aprobar")->assertOk();

    return $acceso->fresh();
}

function mt9bActivo(array $modulos = ['riesgos'], bool $descargas = false): AccesoSoporte
{
    $acceso = mt9bAprobado($modulos, $descargas);
    mt9bEn(test()->hugo)->postJson("/api/v1/plataforma/accesos-soporte/{$acceso->uuid}/iniciar")->assertOk();

    return $acceso->fresh();
}

/** Petición del operador DENTRO del acceso (sesión de soporte). */
function mt9bSoporte(AccesoSoporte $a): \Tests\TestCase
{
    return mt9bEn(test()->hugo, null, [AccesoSoporteService::SESION => $a->id]);
}

it('SOP-01: con la aprobación de carla, hugo consulta riesgos (solo lectura) y queda en ambas bitácoras con IP', function () {
    $acceso = mt9bActivo();
    expect($acceso->estado)->toBe('activo')->and($acceso->expira_en->diffInMinutes($acceso->iniciado_en, true))->toEqual(120.0);

    $r = mt9bSoporte($acceso)->getJson('/api/v1/riesgos')->assertOk();
    expect($r->json('data.0.id'))->toBe($this->b['riesgo']->id);
    mt9bSoporte($acceso)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.soporte.uuid', $acceso->uuid)->assertJsonPath('data.rol_clave', 'soporte');

    $enB = app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => ActivityLog::query()->with('red')
        ->where('ambito', 'soporte')->where('acceso_soporte_id', $acceso->id)->where('cambios->evento', 'soporte_consulta')->latest('id')->first());
    expect($enB)->not->toBeNull()->and($enB->red?->ip)->toBe('198.51.100.20')
        ->and(app(ContextoOrganizacion::class)->comoPlataforma(fn () => ActivityLog::query()->whereNull('organizacion_id')
            ->where('acceso_soporte_id', $acceso->id)->pluck('cambios')->pluck('evento')->all()))->toContain('soporte_solicitado', 'soporte_aprobado', 'soporte_iniciado');
});

it('SOP-02: sin aprobación no se inicia y nadie se aprueba a sí mismo (aunque sea admin de B)', function () {
    $acceso = mt9bSolicitar();
    mt9bEn($this->hugo)->postJson("/api/v1/plataforma/accesos-soporte/{$acceso->uuid}/iniciar")->assertForbidden();

    Membresia::query()->create(['organizacion_id' => $this->orgB->id, 'usuario_id' => $this->hugo->id, 'rol_id' => $this->rolesB[PlantillasRoles::ADMINISTRADOR]->id, 'estado' => 'activa']);
    mt9bEn($this->hugo, $this->orgB)->postJson("/api/v1/organizacion/accesos-soporte/{$acceso->uuid}/aprobar")->assertForbidden();
    expect($acceso->fresh()->estado)->toBe('solicitado');
});

it('SOP-03: un módulo no incluido responde 403', function () {
    $acceso = mt9bActivo(['riesgos']);
    mt9bSoporte($acceso)->getJson('/api/v1/activos')->assertForbidden()->assertJsonPath('error.code', 'SOPORTE_NO_PERMITIDO');
    mt9bSoporte($acceso)->getJson('/api/v1/incidentes')->assertForbidden();
});

it('SOP-04: el administrador de A no ve ni aprueba un acceso a B', function () {
    $acceso = mt9bSolicitar();
    mt9bEn($this->ana, $this->orgA)->postJson("/api/v1/organizacion/accesos-soporte/{$acceso->uuid}/aprobar")->assertNotFound();
    expect((string) mt9bEn($this->ana, $this->orgA)->getJson('/api/v1/organizacion/accesos-soporte')->assertOk()->getContent())->not->toContain($acceso->uuid);
});

it('SOP-05: a las 2 h + 1 s, con la sesión abierta, la siguiente petición responde SOPORTE_FINALIZADO', function () {
    $acceso = mt9bActivo();
    $this->travel(2 * 3600 + 1)->seconds();
    mt9bSoporte($acceso)->getJson('/api/v1/riesgos')->assertForbidden()->assertJsonPath('error.code', 'SOPORTE_FINALIZADO');
    expect($acceso->fresh()->estado)->toBe('expirado')
        ->and(app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => ActivityLog::query()->where('cambios->evento', 'soporte_expirado')->exists()))->toBeTrue();
});

it('SOP-06: una aprobación no usada en 24 h caduca y no puede iniciarse', function () {
    $acceso = mt9bAprobado();
    $this->travel(24)->hours();
    Artisan::call('sgsi:accesos-soporte');
    expect($acceso->fresh()->estado)->toBe('caducado');
    mt9bEn($this->hugo)->postJson("/api/v1/plataforma/accesos-soporte/{$acceso->uuid}/iniciar")->assertForbidden();
});

it('SOP-07: la revocación de carla surte efecto en la siguiente petición', function () {
    $acceso = mt9bActivo();
    mt9bSoporte($acceso)->getJson('/api/v1/riesgos')->assertOk();
    mt9bEn($this->carla, $this->orgB)->postJson("/api/v1/organizacion/accesos-soporte/{$acceso->uuid}/revocar", ['motivo' => 'Ya no es necesario'])->assertOk();
    mt9bSoporte($acceso)->getJson('/api/v1/riesgos')->assertForbidden()->assertJsonPath('error.code', 'SOPORTE_FINALIZADO');
    expect($acceso->fresh()->estado)->toBe('revocado');
});

it('SOP-08: en soporte TODAS las rutas no-GET y las GET denegadas dan 403 y la BD no cambia', function () {
    $acceso = mt9bActivo(['riesgos', 'activos', 'incidentes', 'auditorias', 'documentos', 'inventario', 'cumplimiento']);
    $tablas = collect(DB::select('SHOW TABLES'))->map(fn ($t) => array_values((array) $t)[0])->reject(fn ($t) => in_array($t, ['sessions', 'cache', 'cache_locks'], true));
    $huella = fn () => $tablas->mapWithKeys(fn ($t) => [$t => DB::selectOne("CHECKSUM TABLE `{$t}`")->Checksum])->all();
    $antes = $huella();

    $fallos = [];
    $probadas = 0;
    foreach (Route::getRoutes() as $ruta) {
        $uri = $ruta->uri();
        if (!str_starts_with($uri, 'api/v1/') || str_starts_with($uri, 'api/v1/plataforma') || $uri === 'api/v1/logout'
            || !in_array(\App\Http\Middleware\ResolverOrganizacionActiva::class, array_map(fn ($m) => is_string($m) ? explode(':', $m)[0] : '', $ruta->gatherMiddleware()), true)) {
            continue;
        }
        // Cada parámetro con un valor que CUMPLA la restricción de la ruta (si no, 404/405 del router).
        $url = '/' . preg_replace_callback('/\{([^}?]+)\??\}/', function ($m) use ($ruta) {
            $patron = $ruta->wheres[$m[1]] ?? null;
            if ($patron !== null && preg_match('/^\(?([a-z_\-]+)(\||\)|$)/', $patron, $alt)) {
                return $alt[1];
            }

            return $patron !== null && str_contains($patron, '0-9') && !str_contains($patron, 'a-f') ? '1' : (string) Str::uuid();
        }, $uri);
        foreach (array_diff($ruta->methods(), ['HEAD', 'OPTIONS']) as $metodo) {
            $esGetDenegado = $metodo === 'GET' && preg_match('#^api/v1/(ia/|activos/[^/]+/qr|usuarios|roles|bitacora|configuracion|perfil|organizacion/(?!contexto$|publica$))#', $uri);
            if ($metodo === 'GET' && !$esGetDenegado) {
                continue;
            }
            $probadas++;
            \Illuminate\Support\Facades\Cache::flush(); // los limitadores no deben ocultar la respuesta real
            $estado = mt9bSoporte($acceso)->json($metodo, $url, [])->status();
            if ($estado !== 403) {
                $fallos[] = "{$metodo} {$uri} → {$estado}";
            }
        }
    }
    expect($probadas)->toBeGreaterThan(50)->and($fallos)->toBe([])->and($huella())->toBe($antes);
});

it('SOP-09: la descarga de evidencia exige incluye_descargas', function () {
    Storage::fake('local');
    config(['filesystems.default' => 'local']);
    $evidencia = app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, function () {
        $ruta = \App\Support\Archivos\RutasOrganizacion::carpeta('evidencias') . '/b.png';
        Storage::disk('local')->put($ruta, 'PNG');

        return Evidencia::query()->create(['evidenciable_type' => Incidente::class, 'evidenciable_id' => $this->b['incidente']->id,
            'path_storage' => $ruta, 'mime_type' => 'image/png', 'hash_sha256' => hash('sha256', 'PNG')]);
    });

    $sin = mt9bActivo(['incidentes'], false);
    mt9bSoporte($sin)->get("/api/v1/evidencias/{$evidencia->uuid}/descargar")->assertForbidden();
    mt9bEn($this->hugo)->postJson("/api/v1/plataforma/accesos-soporte/{$sin->uuid}/finalizar")->assertOk();

    $con = mt9bActivo(['incidentes'], true);
    mt9bSoporte($con)->get("/api/v1/evidencias/{$evidencia->uuid}/descargar")->assertOk();
    expect(app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => ActivityLog::query()->where('acceso_soporte_id', $con->id)->where('cambios->evento', 'soporte_descarga')->exists()))->toBeTrue();
});

it('SOP-10: no hay dos accesos activos simultáneos del mismo operador', function () {
    mt9bActivo();
    $segundo = mt9bAprobado();
    mt9bEn($this->hugo)->postJson("/api/v1/plataforma/accesos-soporte/{$segundo->uuid}/iniciar")->assertForbidden();
});

it('SOP-11: no existe ninguna operación para extender un acceso', function () {
    $rutas = collect(Route::getRoutes())->map(fn ($r) => implode('|', $r->methods()) . ' ' . $r->uri())->filter(fn ($r) => str_contains($r, 'accesos-soporte'));
    expect($rutas->filter(fn ($r) => str_contains($r, 'extender') || str_starts_with($r, 'PUT') || str_starts_with($r, 'PATCH'))->all())->toBe([]);
});

it('SOP-12: borrar físicamente a un usuario referenciado falla por RESTRICT (1451)', function () {
    $acceso = mt9bAprobado();
    expect(fn () => DB::table('usuarios')->where('id', $this->carla->id)->delete())->toThrow(QueryException::class)
        ->and($acceso->fresh()->aprobado_por)->toBe($this->carla->id);
});

it('SOP-13: si se revoca la membresía de la aprobadora, sus accesos aprobado y activo pasan a revocado', function () {
    $activo = mt9bActivo();
    $aprobado = mt9bAprobado();
    $membresia = Membresia::query()->where('usuario_id', $this->carla->id)->where('organizacion_id', $this->orgB->id)->firstOrFail();
    app(\App\Services\Organizacion\MembresiaService::class)->revocar($membresia, $this->dina, 'Deja la organización');

    expect($activo->fresh()->estado)->toBe('revocado')->and($activo->fresh()->motivo_revocacion)->toBe('aprobador_no_vigente')
        ->and($aprobado->fresh()->estado)->toBe('revocado');
    mt9bSoporte($activo)->getJson('/api/v1/riesgos')->assertForbidden();
});

it('SOP-14: un INSERT directo con aprobado_por = solicitado_por viola el CHECK', function () {
    expect(fn () => DB::table('accesos_soporte')->insert([
        'uuid' => (string) Str::uuid(), 'organizacion_id' => $this->orgB->id, 'solicitado_por' => $this->hugo->id, 'aprobado_por' => $this->hugo->id,
        'motivo' => 'Intento de autoaprobación directa en la base', 'modulos' => '["riesgos"]', 'estado' => 'aprobado',
        'created_at' => now(), 'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('fuera del soporte el operador sigue sin leer datos, y el contenido de B no llega a la plataforma', function () {
    mt9bEn($this->hugo)->getJson('/api/v1/riesgos')->assertForbidden();
    $acceso = mt9bActivo();
    expect((string) mt9bEn($this->hugo)->getJson('/api/v1/plataforma/accesos-soporte')->assertOk()->getContent())->toContain($acceso->uuid)->not->toContain(MT9B_MARCA);
});

it('PD-06: la seudonimización conserva el id y la evidencia y suprime nombre, correo y acceso', function () {
    $acceso = mt9bAprobado();
    expect(Artisan::call('sgsi:seudonimizar-usuario', ['uuid' => $this->dina->uuid, '--operador' => $this->hugo->uuid, '--motivo' => 'Solicitud de supresión ARCO', '--confirmar' => true]))->toBe(0);
    $dina = Usuario::query()->withTrashed()->findOrFail($this->dina->id);
    expect($dina->nombre)->toStartWith('Persona seudonimizada')->and($dina->email)->toEndWith('@invalid.invalid')
        ->and($dina->estado->value)->toBe('suspendido')->and(Membresia::query()->where('usuario_id', $dina->id)->exists())->toBeTrue()
        ->and($acceso->fresh()->estado)->toBe('aprobado'); // dina no era parte del acceso
    expect(Artisan::call('sgsi:seudonimizar-usuario', ['uuid' => $this->carla->uuid, '--operador' => $this->ana->uuid, '--motivo' => 'Sin operador válido', '--confirmar' => true]))->toBe(1);
});
