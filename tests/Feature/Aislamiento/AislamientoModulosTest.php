<?php

declare(strict_types=1);

use App\Models\Activo;
use App\Models\ActivityLog;
use App\Models\Amenaza;
use App\Models\Auditoria;
use App\Models\Computadora;
use App\Models\Concerns\PerteneceAOrganizacion;
use App\Models\ControlIso;
use App\Models\Departamento;
use App\Models\Documento;
use App\Models\Edificio;
use App\Models\Evidencia;
use App\Models\Incidente;
use App\Models\Laboratorio;
use App\Models\Organizacion;
use App\Models\Riesgo;
use App\Models\Software;
use App\Models\Usuario;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\ContextoOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Multiempresa · F5: aislamiento ACTIVO en los módulos (diseño §14, §34;
 * pruebas ACT, RIE, INC, AUD, CTL, DOC, UNI, REP y API-01).
 *
 * A = principal (ana, administradora) · B = Comercial Demo (carla, administradora).
 * Los datos de B llevan la marca «SECRETO-B»: nunca deben aparecer para A.
 */
const MT5_MARCA = 'SECRETO-B';

class Mt5JobQueVeContexto implements \Illuminate\Contracts\Queue\ShouldQueue
{
    use \Illuminate\Foundation\Bus\Dispatchable, \Illuminate\Bus\Queueable;

    public function handle(): void
    {
        $GLOBALS['mt5_job_org'] = app(ContextoOrganizacion::class)->id();
    }
}

beforeEach(function () {
    $this->seed(RolesPermisosSeeder::class);
    $instalador = app(InstaladorRolesOrganizacion::class);
    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $this->orgB = new Organizacion(['nombre' => 'Comercial Demo', 'nombre_sistema' => 'SGSI', 'nombre_corto' => 'Comercial']);
    $this->orgB->forceFill(['uuid' => (string) Str::uuid(), 'slug' => 'comercial-demo'])->save();
    $rolesA = $instalador->instalar($this->orgA);
    $rolesB = $instalador->instalar($this->orgB);
    $this->ana = Usuario::factory()->create(['rol_id' => $rolesA[PlantillasRoles::ADMINISTRADOR]->id]);
    $this->carla = Usuario::factory()->create(['rol_id' => $rolesB[PlantillasRoles::ADMINISTRADOR]->id]);

    // Datos de A (contexto por defecto del código de prueba = A).
    $this->activoA = Activo::factory()->create(['nombre' => 'Servidor de A']);

    // Datos de B, creados DENTRO de B.
    $this->b = app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, function () {
        $dep = Departamento::factory()->create(['nombre' => MT5_MARCA . ' unidad']);
        $activo = Activo::factory()->create(['nombre' => MT5_MARCA . ' activo', 'departamento_id' => $dep->id]);
        $edificio = Edificio::query()->create(['nombre' => MT5_MARCA . ' edificio']);
        $laboratorio = Laboratorio::query()->create(['nombre' => MT5_MARCA . ' laboratorio', 'edificio_id' => $edificio->id, 'departamento_id' => $dep->id]);
        $equipo = Activo::factory()->create(['nombre' => MT5_MARCA . ' equipo', 'tipo' => 'hardware', 'departamento_id' => $dep->id]);
        $computadora = Computadora::query()->create(['activo_id' => $equipo->id, 'nombre_equipo' => MT5_MARCA . '-PC']);
        $software = Software::query()->create(['nombre' => MT5_MARCA . ' software', 'fabricante' => 'X', 'categoria' => 'otro', 'tipo_licencia' => 'libre', 'estado_autorizacion' => 'autorizado']);
        $incidente = Incidente::factory()->create(['titulo' => MT5_MARCA . ' incidente', 'activo_id' => $activo->id, 'reportado_por' => $this->carla->id]);
        $evidencia = Evidencia::query()->create([
            'evidenciable_type' => Incidente::class, 'evidenciable_id' => $incidente->id, 'subido_por' => $this->carla->id,
            'path_storage' => 'evidencias/b.txt', 'mime_type' => 'text/plain', 'hash_sha256' => str_repeat('a', 64),
        ]);

        $auditoria = Auditoria::factory()->create(['alcance' => MT5_MARCA . ' auditoría', 'auditor_id' => $this->carla->id]);
        $hallazgo = \App\Models\Hallazgo::query()->create(['auditoria_id' => $auditoria->id, 'severidad' => 'mayor', 'descripcion' => MT5_MARCA . ' hallazgo']);
        $nc = \App\Models\NoConformidad::query()->create(['hallazgo_id' => $hallazgo->id, 'estado' => 'abierta']);
        $accion = \App\Models\AccionCorrectiva::query()->create(['no_conformidad_id' => $nc->id, 'responsable_id' => $this->carla->id, 'fecha_compromiso' => now()->addWeek()->toDateString(), 'estado' => 'abierta']);
        $ubicacion = \App\Models\Ubicacion::query()->create(['departamento_id' => $dep->id, 'nombre' => MT5_MARCA . ' ubicación']);
        $comentario = \App\Models\Comentario::query()->create(['comentable_type' => Incidente::class, 'comentable_id' => $incidente->id, 'usuario_id' => $this->carla->id, 'contenido' => MT5_MARCA . ' comentario']);
        $notificacion = \App\Models\Notificacion::query()->create(['usuario_id' => $this->ana->id, 'tipo' => 'prueba', 'datos' => ['texto' => MT5_MARCA], 'leida' => false]);

        return [
            'auditoria' => $auditoria, 'hallazgo' => $hallazgo, 'no_conformidad' => $nc, 'accion' => $accion,
            'ubicacion' => $ubicacion, 'comentario' => $comentario, 'notificacion' => $notificacion,
            'departamento' => $dep, 'activo' => $activo, 'edificio' => $edificio, 'laboratorio' => $laboratorio,
            'computadora' => $computadora, 'software' => $software, 'incidente' => $incidente, 'evidencia' => $evidencia,
            'riesgo' => Riesgo::factory()->create(['activo_id' => $activo->id, 'amenaza_id' => Amenaza::factory()->create(['nombre' => MT5_MARCA . ' amenaza'])->id]),
            'documento' => Documento::factory()->create(['titulo' => MT5_MARCA . ' documento']),
        ];
    });
});

function mt5En(Usuario $u, Organizacion $o): \Tests\TestCase
{
    app('session')->driver()->flush();

    return test()->actingAs(Usuario::query()->findOrFail($u->id))
        ->withHeader('Referer', 'http://localhost')
        ->withSession([SelectorOrganizacion::CLAVE_SESION => $o->id]);
}

/** Rutas de la API con al menos un parámetro enlazado a un modelo AISLADO: [método, uri, [param => clase]]. */
function mt5RutasConModelos(): array
{
    $rutas = [];
    foreach (Route::getRoutes() as $ruta) {
        if (!str_starts_with($ruta->uri(), 'api/v1/') || str_starts_with($ruta->uri(), 'api/v1/plataforma')) {
            continue;
        }
        $modelos = [];
        foreach ($ruta->signatureParameters(['subClass' => Model::class]) as $p) {
            $clase = $p->getType()?->getName();
            if ($clase !== null && in_array(PerteneceAOrganizacion::class, class_uses_recursive($clase), true)) {
                $modelos[$p->getName()] = $clase;
            }
        }
        if ($modelos !== []) {
            foreach (array_diff($ruta->methods(), ['HEAD']) as $metodo) {
                $rutas[] = [$metodo, $ruta->uri(), $modelos];
            }
        }
    }

    return $rutas;
}

it('API-01: TODA ruta con un registro de otra organización responde 404/403 y no lo modifica', function () {
    $porClase = collect($this->b)->mapWithKeys(fn (Model $m) => [$m::class => $m]);
    $rutas = mt5RutasConModelos();
    expect(count($rutas))->toBeGreaterThan(20);

    $sinCaso = [];
    $fugas = [];
    foreach ($rutas as [$metodo, $uri, $modelos]) {
        $url = '/' . $uri;
        foreach ($modelos as $param => $clase) {
            $registro = $porClase->get($clase);
            if ($registro === null) {
                $sinCaso[] = "{$clase} ({$metodo} {$uri})";

                continue 2;
            }
            $url = preg_replace('/\{' . preg_quote($param, '/') . '\??\}/', (string) $registro->getRouteKey(), $url);
        }
        if (preg_match('/\{[^}]+\}/', $url)) {
            continue; // otros parámetros no enlazados (p. ej. {tipo}): se prueban aparte
        }
        $estado = mt5En($this->ana, $this->orgA)->json($metodo, $url, [])->status();
        if (!in_array($estado, [403, 404], true)) {
            $fugas[] = "{$metodo} {$url} → {$estado}";
        }
    }

    expect($sinCaso)->toBe([])->and($fugas)->toBe([]);
    app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, function () {
        expect(Activo::query()->find($this->b['activo']->id)?->nombre)->toBe(MT5_MARCA . ' activo')
            ->and(Riesgo::query()->find($this->b['riesgo']->id))->not->toBeNull()
            ->and(Documento::query()->find($this->b['documento']->id))->not->toBeNull();
    });
});

it('API-01: ninguna ruta GET de listado, búsqueda, dashboard o catálogo de A muestra datos de B', function () {
    $fugas = [];
    $revisadas = 0;
    foreach (Route::getRoutes() as $ruta) {
        $uri = $ruta->uri();
        if (!in_array('GET', $ruta->methods(), true) || !str_starts_with($uri, 'api/v1/') || str_contains($uri, '{')
            || str_starts_with($uri, 'api/v1/plataforma')) {
            continue;
        }
        $revisadas++;
        $cuerpo = (string) mt5En($this->ana, $this->orgA)->getJson('/' . $uri . '?q=' . MT5_MARCA . '&buscar=' . MT5_MARCA . '&busqueda=' . MT5_MARCA)->getContent();
        if (str_contains($cuerpo, MT5_MARCA)) {
            $fugas[] = $uri;
        }
    }
    expect($revisadas)->toBeGreaterThan(20)->and($fugas)->toBe([]);

    // Control positivo: la administradora de B sí ve sus propios datos.
    expect((string) mt5En($this->carla, $this->orgB)->getJson('/api/v1/activos')->assertOk()->getContent())->toContain(MT5_MARCA);
});

it('ACT/RIE/INC/AUD/DOC: cada organización lista solo lo suyo', function () {
    foreach (['activos', 'riesgos', 'incidentes', 'auditorias', 'documentos'] as $modulo) {
        $deA = (string) mt5En($this->ana, $this->orgA)->getJson("/api/v1/{$modulo}")->assertOk()->getContent();
        $deB = (string) mt5En($this->carla, $this->orgB)->getJson("/api/v1/{$modulo}")->assertOk()->getContent();
        expect($deA)->not->toContain(MT5_MARCA)->and($deB)->toContain(MT5_MARCA);
    }
    expect((string) mt5En($this->carla, $this->orgB)->getJson('/api/v1/activos')->getContent())->not->toContain('Servidor de A');
});

it('timeline y comentarios con un identificador de otra organización no existen', function () {
    foreach (["/api/v1/activos/{$this->b['activo']->uuid}/timeline", "/api/v1/activos/{$this->b['activo']->uuid}/comentarios",
        "/api/v1/incidentes/{$this->b['incidente']->uuid}/comentarios"] as $url) {
        expect(mt5En($this->ana, $this->orgA)->getJson($url)->status())->toBeIn([403, 404]);
    }
});

it('no se puede relacionar un registro con un padre de otra organización (422)', function () {
    mt5En($this->ana, $this->orgA)->postJson('/api/v1/riesgos', [
        'activo_id' => $this->b['activo']->id, 'amenaza_id' => Amenaza::factory()->create()->id,
        'vulnerabilidad_id' => \App\Models\Vulnerabilidad::factory()->create()->id, 'probabilidad' => 3, 'impacto' => 3,
    ])->assertErrorDeValidacion('activo_id');
    mt5En($this->ana, $this->orgA)->postJson('/api/v1/activos', [
        'nombre' => 'X', 'tipo' => 'hardware', 'confidencialidad' => 3, 'integridad' => 3, 'disponibilidad' => 3,
        'departamento_id' => $this->b['departamento']->id,
    ])->assertErrorDeValidacion('departamento_id');
});

it('L3: la base de datos rechaza un hijo de A con un padre de B (FK compuesta)', function () {
    expect(fn () => Riesgo::factory()->create(['activo_id' => $this->b['activo']->id]))
        ->toThrow(\Illuminate\Database\QueryException::class);
});

it('L4: Gate niega un registro de otra organización aunque el rol tenga el permiso', function () {
    app(ContextoOrganizacion::class)->establecer($this->orgA, \App\Models\Membresia::query()
        ->where('usuario_id', $this->ana->id)->where('organizacion_id', $this->orgA->id)->firstOrFail());
    expect(Gate::forUser($this->ana)->allows('update', $this->activoA))->toBeTrue()
        ->and(Gate::forUser($this->ana)->allows('update', $this->b['activo']))->toBeFalse()
        ->and(Gate::forUser($this->ana)->allows('delete', $this->b['documento']))->toBeFalse();
});

it('CTL: el estado de un control ISO es de cada organización', function () {
    $control = ControlIso::query()->create(['codigo' => 'A.5.1', 'nombre' => 'Políticas', 'categoria' => 'organizacional']);
    mt5En($this->ana, $this->orgA)->patchJson("/api/v1/controles-iso/{$control->id}/estado", ['estado_implementacion' => 'implementado'])
        ->assertOk()->assertJsonPath('data.estado_implementacion', 'implementado');

    mt5En($this->carla, $this->orgB)->getJson('/api/v1/controles-iso')->assertOk()
        ->assertJsonPath('data.0.estado_implementacion', 'no_implementado');
    expect(app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => ControlIso::query()->find($control->id)->estado_implementacion->value))
        ->toBe('no_implementado')
        ->and(ControlIso::query()->find($control->id)->estado_implementacion->value)->toBe('implementado')
        ->and(ControlIso::query()->enEstado('implementado')->count())->toBe(1)
        ->and(app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => ControlIso::query()->enEstado('implementado')->count()))->toBe(0);
});

it('catálogos mixtos: lo global es de solo lectura y lo propio de una organización no lo ve otra', function () {
    $global = app(ContextoOrganizacion::class)->comoPlataforma(fn () => Amenaza::query()->create(['nombre' => 'Global', 'categoria' => 'tecnica']));
    $propiaDeA = Amenaza::query()->create(['nombre' => 'Propia de A', 'categoria' => 'tecnica']);

    expect($global->organizacion_id)->toBeNull()
        ->and(fn () => Amenaza::query()->findOrFail($global->id)->update(['nombre' => 'X']))->toThrow(LogicException::class)
        ->and(app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => Amenaza::query()->pluck('id')->all()))
        ->toContain($global->id)->not->toContain($propiaDeA->id);
});

it('UNI: el catálogo de personas y las unidades solo muestran miembros y unidades propias', function () {
    $cuerpo = (string) mt5En($this->ana, $this->orgA)->getJson('/api/v1/catalogos/usuarios')->assertOk()->getContent();
    expect($cuerpo)->not->toContain($this->carla->email);
    expect((string) mt5En($this->ana, $this->orgA)->getJson('/api/v1/unidades')->getContent())->not->toContain(MT5_MARCA);
});

it('la bitácora de una organización no muestra eventos de otra', function () {
    mt5En($this->carla, $this->orgB)->putJson("/api/v1/activos/{$this->b['activo']->uuid}", ['nombre' => MT5_MARCA . ' renombrado'])->assertOk();
    expect((string) mt5En($this->ana, $this->orgA)->getJson('/api/v1/bitacora')->assertOk()->getContent())->not->toContain(MT5_MARCA)
        ->and(app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => ActivityLog::query()->where('entidad', 'activos')->count()))->toBeGreaterThan(0);
});

it('JOB: un trabajo en cola corre en la organización que lo despachó y no altera la del despachador', function () {
    $GLOBALS['mt5_job_org'] = null;
    app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, static function () {
        app(\Illuminate\Contracts\Bus\Dispatcher::class)->dispatch(new Mt5JobQueVeContexto()); // inmediato (no PendingDispatch)
    });
    expect($GLOBALS['mt5_job_org'])->toBe($this->orgB->id)
        ->and(app(ContextoOrganizacion::class)->id())->toBe($this->orgA->id);
});

it('INT-01: tras operar en dos organizaciones no hay violaciones de aislamiento', function () {
    $control = ControlIso::query()->create(['codigo' => 'A.8.7', 'nombre' => 'Malware', 'categoria' => 'tecnologico']);
    $this->activoA->controlesIso()->attach($control->id);
    app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => Activo::query()->findOrFail($this->b['activo']->id)->controlesIso()->attach($control->id));

    expect(Artisan::call('sgsi:verificar-aislamiento', ['--exigir-columnas' => true, '--json' => true]))->toBe(0)
        ->and(\Illuminate\Support\Facades\DB::table('activo_control')->where('activo_id', $this->b['activo']->id)->value('organizacion_id'))->toBe($this->orgB->id);
});

it('INT-02 (regresión): el impacto de desactivar un módulo cuenta solo los registros propios', function () {
    $impacto = app(\App\Services\Organizacion\ModuloService::class)->impacto('activos', false);
    $propios = \App\Models\Activo::query()->count();
    expect($impacto['datos_conservados']['activos'] ?? null)->toBe($propios);
});
