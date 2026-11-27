<?php

declare(strict_types=1);

use App\Exceptions\ContextoOrganizacionalRequeridoException;
use App\Jobs\Concerns\ConContextoOrganizacional;
use App\Jobs\Middleware\RestablecerContextoOrganizacional;
use App\Models\Concerns\PerteneceAOrganizacion;
use App\Models\ModuloOrganizacion;
use App\Models\Organizacion;
use App\Rules\ExisteEnOrganizacion;
use App\Rules\MiembroDeOrganizacion;
use App\Rules\UnicoEnOrganizacion;
use App\Support\Aislamiento\DetectorConsultas;
use App\Support\Aislamiento\MapaOrganizacional;
use App\Support\CacheOrganizacion;
use App\Support\ContextoOrganizacion;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Multiempresa · F3: infraestructura de aislamiento (INACTIVA en los módulos).
 * Se prueba sobre un modelo de PRUEBA (tabla real organizacion_modulos, que ya
 * tiene organizacion_id), nunca sobre los modelos de dominio.
 */
class ModuloAisladoDePrueba extends ModuloOrganizacion
{
    use PerteneceAOrganizacion;

    protected $fillable = ['clave', 'activo'];
}

class JobDePruebaConContexto
{
    use ConContextoOrganizacional;

    public array $vistos = [];

    public function handle(): void
    {
        $this->vistos[] = app(ContextoOrganizacion::class)->id();
    }
}

beforeEach(function () {
    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $this->orgB = new Organizacion(['nombre' => 'Comercial Demo', 'nombre_sistema' => 'SGSI', 'nombre_corto' => 'B']);
    $this->orgB->forceFill(['uuid' => (string) Str::uuid(), 'slug' => 'comercial-demo'])->save();
    DB::table('organizacion_modulos')->insert([
        ['organizacion_id' => $this->orgA->id, 'clave' => 'riesgos', 'activo' => true, 'created_at' => now(), 'updated_at' => now()],
        ['organizacion_id' => $this->orgB->id, 'clave' => 'riesgos', 'activo' => false, 'created_at' => now(), 'updated_at' => now()],
    ]);
    $this->ctx = app(ContextoOrganizacion::class);
    $this->ctx->limpiar(); // estas pruebas parten SIN contexto (fail-closed)
});

afterEach(fn () => app(ContextoOrganizacion::class)->limpiar());

// ------------------------------------------------------------------ Trait / scope

it('sin contexto el scope falla (fail-closed): nunca devuelve «todas»', function () {
    expect(fn () => ModuloAisladoDePrueba::query()->count())->toThrow(ContextoOrganizacionalRequeridoException::class);
});

it('con contexto solo ve los registros de su organización y uno ajeno no existe (404)', function () {
    $this->ctx->establecer($this->orgA);
    expect(ModuloAisladoDePrueba::query()->pluck('organizacion_id')->unique()->all())->toBe([$this->orgA->id]);

    $idDeB = DB::table('organizacion_modulos')->where('organizacion_id', $this->orgB->id)->value('id');
    expect(ModuloAisladoDePrueba::query()->find($idDeB))->toBeNull()
        ->and(fn () => ModuloAisladoDePrueba::query()->findOrFail($idDeB))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('al crear asigna la organización activa e ignora la enviada por el cliente', function () {
    $this->ctx->establecer($this->orgA);
    $m = ModuloAisladoDePrueba::query()->create(['clave' => 'activos', 'activo' => true, 'organizacion_id' => $this->orgB->id]);
    expect($m->organizacion_id)->toBe($this->orgA->id);
});

it('crear un registro con otra organización explícita falla', function () {
    $this->ctx->establecer($this->orgA);
    $m = new ModuloAisladoDePrueba(['clave' => 'activos', 'activo' => true]);
    $m->forceFill(['organizacion_id' => $this->orgB->id]);
    expect(fn () => $m->save())->toThrow(LogicException::class);
});

it('organizacion_id es inmutable', function () {
    $this->ctx->establecer($this->orgA);
    $m = ModuloAisladoDePrueba::query()->firstOrFail();
    $m->forceFill(['organizacion_id' => $this->orgB->id]);
    expect(fn () => $m->save())->toThrow(LogicException::class);
});

it('el modo plataforma ve todo solo dentro de comoPlataforma() y luego vuelve a filtrar', function () {
    $total = $this->ctx->comoPlataforma(fn () => ModuloAisladoDePrueba::query()->count());
    expect($total)->toBe(2)->and($this->ctx->esPlataforma())->toBeFalse()
        ->and(fn () => ModuloAisladoDePrueba::query()->count())->toThrow(ContextoOrganizacionalRequeridoException::class);
});

it('en modo plataforma no se crea un registro organizacional sin organización explícita', function () {
    expect(fn () => $this->ctx->comoPlataforma(fn () => ModuloAisladoDePrueba::query()->create(['clave' => 'x', 'activo' => true])))
        ->toThrow(ContextoOrganizacionalRequeridoException::class);
});

// ------------------------------------------------------------------ Reglas

it('ExisteEnOrganizacion y UnicoEnOrganizacion se limitan a la organización activa', function () {
    $this->ctx->establecer($this->orgA);
    $idDeB = DB::table('organizacion_modulos')->where('organizacion_id', $this->orgB->id)->value('id');
    $idDeA = DB::table('organizacion_modulos')->where('organizacion_id', $this->orgA->id)->value('id');

    expect(Validator::make(['x' => $idDeA], ['x' => [new ExisteEnOrganizacion('organizacion_modulos')]])->passes())->toBeTrue()
        ->and(Validator::make(['x' => $idDeB], ['x' => [new ExisteEnOrganizacion('organizacion_modulos')]])->passes())->toBeFalse()
        ->and(Validator::make(['c' => 'riesgos'], ['c' => [new UnicoEnOrganizacion('organizacion_modulos', 'clave')]])->passes())->toBeFalse()
        ->and(Validator::make(['c' => 'activos'], ['c' => [new UnicoEnOrganizacion('organizacion_modulos', 'clave')]])->passes())->toBeTrue()
        ->and(Validator::make(['c' => 'riesgos'], ['c' => [new UnicoEnOrganizacion('organizacion_modulos', 'clave', $idDeA)]])->passes())->toBeTrue();
});

it('MiembroDeOrganizacion exige una membresía activa en la organización activa', function () {
    $rol = \App\Models\Rol::factory()->create(['nombre' => 'Consulta']);
    $miembro = \App\Models\Usuario::factory()->create(['rol_id' => $rol->id]);
    $ajeno = \App\Models\Usuario::factory()->create(['rol_id' => $rol->id]);
    \App\Models\Membresia::query()->where('usuario_id', $ajeno->id)->delete();

    $this->ctx->establecer($this->orgA);
    expect(Validator::make(['u' => $miembro->id], ['u' => [new MiembroDeOrganizacion()]])->passes())->toBeTrue()
        ->and(Validator::make(['u' => $ajeno->id], ['u' => [new MiembroDeOrganizacion()]])->passes())->toBeFalse();
});

// ------------------------------------------------------------------ Caché

it('CAC-02: la caché versionada es independiente por organización', function () {
    $this->ctx->establecer($this->orgA);
    $claveA = CacheOrganizacion::clave('dashboard', 'kpis');
    Cache::forever($claveA, 'cifras de A');
    $this->ctx->establecer($this->orgB);
    $claveB = CacheOrganizacion::clave('dashboard', 'kpis');
    CacheOrganizacion::invalidar('dashboard');

    expect($claveA)->not->toBe($claveB);
    $this->ctx->establecer($this->orgA);
    expect(CacheOrganizacion::clave('dashboard', 'kpis'))->toBe($claveA)->and(Cache::get($claveA))->toBe('cifras de A');
});

it('la caché por organización falla sin contexto (fail-closed)', function () {
    expect(fn () => CacheOrganizacion::clave('dashboard', 'kpis'))->toThrow(ContextoOrganizacionalRequeridoException::class);
});

// ------------------------------------------------------------------ Jobs

it('JOB-04: el contexto de un job no pasa al siguiente job del mismo worker', function () {
    $mw = new RestablecerContextoOrganizacional();
    $jobA = (new JobDePruebaConContexto())->enOrganizacion($this->orgA->id);
    $jobB = (new JobDePruebaConContexto())->enOrganizacion($this->orgB->id);
    $sinOrg = new JobDePruebaConContexto();

    $mw->handle($jobA, fn ($j) => $j->handle());
    expect($this->ctx->tieneContexto())->toBeFalse();
    $mw->handle($jobB, fn ($j) => $j->handle());
    $mw->handle($sinOrg, fn ($j) => $j->handle());

    expect($jobA->vistos)->toBe([$this->orgA->id])->and($jobB->vistos)->toBe([$this->orgB->id])
        ->and($sinOrg->vistos)->toBe([])->and($this->ctx->tieneContexto())->toBeFalse();
});

it('JOB-02: un job de una organización suspendida se descarta', function () {
    $this->orgB->forceFill(['estado' => 'suspendida'])->save();
    $job = (new JobDePruebaConContexto())->enOrganizacion($this->orgB->id);
    (new RestablecerContextoOrganizacional())->handle($job, fn ($j) => $j->handle());
    expect($job->vistos)->toBe([]);
});

it('capturarOrganizacion guarda la organización activa al despachar', function () {
    $this->ctx->establecer($this->orgB);
    $job = new JobDePruebaConContexto();
    $job->capturarOrganizacion();
    expect($job->organizacionId)->toBe($this->orgB->id);
});

// ------------------------------------------------------------------ Integridad (INT-01)

it('INT-01: sgsi:verificar-aislamiento no reporta violaciones con datos coherentes', function () {
    expect(Artisan::call('sgsi:verificar-aislamiento', ['--json' => true]))->toBe(0);
    $salida = json_decode(trim(Artisan::output()), true);
    expect($salida['violaciones'])->toBe(0);
});

it('INT-01: --exigir-columnas falla mientras haya tablas organizacionales sin columna', function () {
    $tablasSinColumna = collect([...MapaOrganizacional::ORGANIZACIONALES, ...MapaOrganizacional::MIXTAS])
        ->filter(fn ($t) => \Illuminate\Support\Facades\Schema::hasTable($t) && !\Illuminate\Support\Facades\Schema::hasColumn($t, 'organizacion_id'));
    $esperado = $tablasSinColumna->isEmpty() ? 0 : 1;
    expect(Artisan::call('sgsi:verificar-aislamiento', ['--exigir-columnas' => true]))->toBe($esperado);
});

// ------------------------------------------------------------------ Detector (INT-02)

it('INT-02: el detector señala consultas a tablas organizacionales sin organizacion_id', function () {
    $detector = new DetectorConsultas();
    $detector->revisar('select * from `organizacion_modulos` where `clave` = ?');
    $detector->revisar('select * from `organizacion_modulos` where `organizacion_id` = ? and `clave` = ?');
    $detector->revisar('select * from `permisos`');
    expect($detector->sospechosas())->toHaveCount(1);
});

it('INT-02: las consultas del modelo aislado siempre incluyen la organización', function () {
    $detector = (new DetectorConsultas())->iniciar();
    $this->ctx->establecer($this->orgA);
    ModuloAisladoDePrueba::query()->where('clave', 'riesgos')->get();
    ModuloAisladoDePrueba::query()->first()?->update(['activo' => false]);
    $detector->detener();
    expect($detector->sospechosas())->toBe([]);
});
