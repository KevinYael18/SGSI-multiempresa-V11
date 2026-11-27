<?php

declare(strict_types=1);

use App\Events\RiesgoCriticoDetectado;
use App\Jobs\NotificarAccionesVencidasJob;
use App\Models\AccionCorrectiva;
use App\Models\Activo;
use App\Models\ActivityLog;
use App\Models\Auditoria;
use App\Models\Hallazgo;
use App\Models\Membresia;
use App\Models\NoConformidad;
use App\Models\Notificacion;
use App\Models\Organizacion;
use App\Models\Riesgo;
use App\Models\Usuario;
use App\Notifications\AccionCorrectivaVencidaNotification;
use App\Notifications\RiesgoCriticoNotification;
use App\Services\DashboardService;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\ContextoOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Multiempresa · F7: caché, jobs, notificaciones, bitácora con IP y proxies de
 * confianza (CAC-01, JOB-01…03, NOT-01/02, REP-02, IP-01…04, PRX-01/03/04).
 */
const MT7_MARCA = 'SECRETO-B';

class Mt7JobQueRegistra implements \Illuminate\Contracts\Queue\ShouldQueue
{
    use \Illuminate\Foundation\Bus\Dispatchable, \Illuminate\Bus\Queueable;

    public function handle(): void
    {
        $GLOBALS['mt7_job_org'] = app(ContextoOrganizacion::class)->id();
        if ($GLOBALS['mt7_job_org'] !== null) {
            \App\Support\Bitacora::registrar('activos', 0, null, 'update', ['evento' => 'desde_job']);
        }
    }
}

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
});

afterEach(fn () => TrustProxies::at([]));

function mt7En(Usuario $u, Organizacion $o, array $servidor = []): \Tests\TestCase
{
    app('session')->driver()->flush();

    return test()->actingAs(Usuario::query()->findOrFail($u->id))
        ->withHeader('Referer', 'http://localhost')
        ->withServerVariables($servidor)
        ->withSession([SelectorOrganizacion::CLAVE_SESION => $o->id]);
}

function mt7AccionVencida(Usuario $responsable): AccionCorrectiva
{
    $auditoria = Auditoria::factory()->create(['auditor_id' => $responsable->id]);
    $hallazgo = Hallazgo::query()->create(['auditoria_id' => $auditoria->id, 'severidad' => 'mayor', 'descripcion' => 'H']);
    $nc = NoConformidad::query()->create(['hallazgo_id' => $hallazgo->id, 'estado' => 'abierta']);

    return AccionCorrectiva::query()->create(['no_conformidad_id' => $nc->id, 'responsable_id' => $responsable->id,
        'fecha_compromiso' => now()->subDays(3)->toDateString(), 'estado' => 'abierta']);
}

// ------------------------------------------------------------------ Caché

it('CAC-01: el dashboard de A y luego el de B dan cifras propias (caché por organización)', function () {
    Activo::factory()->create();
    app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => Activo::factory()->count(3)->create());
    $ctx = app(ContextoOrganizacion::class);
    $kpi = fn () => app(DashboardService::class)->kpisGenerales()['activos_totales'];

    expect($kpi())->toBe(1)
        ->and($ctx->ejecutarEn($this->orgB, $kpi))->toBe(3)
        ->and($kpi())->toBe(1);
});

it('regla arch: ninguna clave de caché de dominio sin organización', function () {
    // Permitidas: claves que ya llevan el id de la organización o son de plataforma.
    $permitidos = ['app/Services/Organizacion/OrganizacionService.php', 'app/Services/Organizacion/ModuloService.php',
        'app/Services/Marca/MarcaService.php', 'app/Services/AI/GeminiService.php', 'app/Support/ParametrosSistema.php'];
    $infractores = [];
    foreach ((new \Symfony\Component\Finder\Finder())->files()->in(base_path('app'))->name('*.php') as $f) {
        $ruta = str_replace(base_path() . '/', '', $f->getRealPath());
        if (in_array($ruta, $permitidos, true) || str_starts_with($ruta, 'app/Support/Cache')) {
            continue;
        }
        foreach (preg_split('/\R/', $f->getContents()) as $n => $linea) {
            if (preg_match('/Cache::(remember|rememberForever|put|forever|add)\(/', $linea) && !str_contains($linea, 'CacheOrganizacion::clave')) {
                $siguiente = preg_split('/\R/', $f->getContents())[$n + 1] ?? '';
                if (!str_contains($siguiente, 'CacheOrganizacion::clave')) {
                    $infractores[] = "{$ruta}:" . ($n + 1);
                }
            }
        }
    }
    expect($infractores)->toBe([]);
});

// ------------------------------------------------------------------ Jobs

it('JOB-01: el scheduler marca vencidas en cada organización y notifica solo a sus responsables', function () {
    Notification::fake();
    $accionA = mt7AccionVencida($this->ana);
    $accionB = app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => mt7AccionVencida($this->carla));

    app(ContextoOrganizacion::class)->limpiar(); // como el Scheduler: sin organización
    app(NotificarAccionesVencidasJob::class)->handle(app(\App\Repositories\Contracts\AccionCorrectivaRepositoryInterface::class), app(\App\Services\Organizacion\ModuloService::class));
    app(ContextoOrganizacion::class)->establecer($this->orgA);

    Notification::assertSentToTimes($this->ana, AccionCorrectivaVencidaNotification::class, 1);
    Notification::assertSentToTimes($this->carla, AccionCorrectivaVencidaNotification::class, 1);
    expect($accionA->fresh()->estado->value)->toBe('vencida')
        ->and(app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => $accionB->fresh()->estado->value))->toBe('vencida');
});

it('JOB-02: un trabajo de una organización suspendida corre sin contexto y no toca datos', function () {
    $this->orgB->forceFill(['estado' => 'suspendida'])->save();
    $GLOBALS['mt7_job_org'] = 'sin ejecutar';
    app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, static function () {
        app(\Illuminate\Contracts\Bus\Dispatcher::class)->dispatch(new Mt7JobQueRegistra());
    });
    expect($GLOBALS['mt7_job_org'])->toBeNull()
        ->and(app(ContextoOrganizacion::class)->comoPlataforma(fn () => ActivityLog::query()->where('cambios->evento', 'desde_job')->count()))->toBe(0);
});

it('JOB-03: el payload guardado en la cola (y en failed_jobs al reintentar) conserva la organización', function () {
    app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => \Illuminate\Support\Facades\Queue::connection('database')->push(new Mt7JobQueRegistra()));
    $payload = json_decode((string) DB::table('jobs')->latest('id')->value('payload'), true);
    expect($payload[\App\Support\Aislamiento\ContextoEnCola::CLAVE] ?? null)->toBe($this->orgB->id);
});

// ------------------------------------------------------------------ Notificaciones

it('NOT-01: un riesgo crítico de B notifica solo a la responsable SGSI de B', function () {
    Notification::fake();
    $dina = Usuario::factory()->create(['rol_id' => $this->rolesB[PlantillasRoles::RESPONSABLE_SGSI]->id]);
    $responsableA = Usuario::factory()->create(['rol_id' => $this->rolesA[PlantillasRoles::RESPONSABLE_SGSI]->id]);
    app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => event(new RiesgoCriticoDetectado(Riesgo::factory()->create())));

    Notification::assertSentTo($dina, RiesgoCriticoNotification::class);
    Notification::assertNotSentTo($responsableA, RiesgoCriticoNotification::class);
});

it('NOT-02: la campana en A muestra los avisos de A y de B solo el número', function () {
    $beto = Usuario::factory()->create(['rol_id' => $this->rolesA[PlantillasRoles::AUDITOR]->id]);
    Membresia::query()->create(['organizacion_id' => $this->orgB->id, 'usuario_id' => $beto->id, 'rol_id' => $this->rolesB[PlantillasRoles::CONSULTA]->id, 'estado' => 'activa']);
    Notificacion::query()->create(['usuario_id' => $beto->id, 'tipo' => 'prueba', 'datos' => ['texto' => 'aviso de A'], 'leida' => false]);
    app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => Notificacion::query()->create(['usuario_id' => $beto->id, 'tipo' => 'prueba', 'datos' => ['texto' => MT7_MARCA], 'leida' => false]));

    expect((string) mt7En($beto, $this->orgA)->getJson('/api/v1/notificaciones')->assertOk()->getContent())->not->toContain(MT7_MARCA);
    $resumen = collect(mt7En($beto, $this->orgA)->getJson('/api/v1/notificaciones/no-leidas/por-organizacion')->assertOk()->json('data'))->keyBy('organizacion');
    expect($resumen[$this->orgB->uuid]['no_leidas'])->toBe(1)->and($resumen[$this->orgA->uuid]['no_leidas'])->toBe(1)
        ->and(json_encode($resumen))->not->toContain(MT7_MARCA);
});

// ------------------------------------------------------------------ Bitácora con IP

it('IP-01: una acción web detrás del proxy de confianza registra la IP real del cliente', function () {
    TrustProxies::at(['172.19.0.0/16']);
    $activo = Activo::factory()->create();
    mt7En($this->ana, $this->orgA, ['REMOTE_ADDR' => '172.19.0.5', 'HTTP_X_FORWARDED_FOR' => '203.0.113.10'])
        ->putJson("/api/v1/activos/{$activo->uuid}", ['nombre' => 'Renombrado'])->assertOk();

    $registro = ActivityLog::query()->where('entidad', 'activos')->where('entidad_id', $activo->id)->latest('id')->firstOrFail();
    expect($registro->red?->ip)->toBe('203.0.113.10')
        ->and($registro->origen)->toBe('web')->and($registro->ambito)->toBe('organizacion')
        ->and($registro->organizacion_id)->toBe($this->orgA->id)->and($registro->usuario_id)->toBe($this->ana->id)
        ->and($registro->contexto['metodo'] ?? null)->toBe('PUT');
});

it('PRX-01: sin proxy de confianza, X-Forwarded-For del cliente se ignora', function () {
    $activo = Activo::factory()->create();
    mt7En($this->ana, $this->orgA, ['REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4'])
        ->putJson("/api/v1/activos/{$activo->uuid}", ['nombre' => 'Otro'])->assertOk();
    expect(ActivityLog::query()->where('entidad_id', $activo->id)->latest('id')->firstOrFail()->red?->ip)->toBe('198.51.100.7');
});

it('IP-02: una acción desde un job queda sin IP y con origen job', function () {
    $GLOBALS['mt7_job_org'] = null;
    app(\Illuminate\Contracts\Bus\Dispatcher::class)->dispatch(new Mt7JobQueRegistra());
    $registro = ActivityLog::query()->where('cambios->evento', 'desde_job')->firstOrFail();
    expect($registro->origen)->toBe('job')->and($registro->red)->toBeNull();
});

it('IP-03: la purga elimina la IP vencida (12 meses) y deja intacta la bitácora', function () {
    $viejo = ActivityLog::registrar(['entidad' => 'x', 'entidad_id' => 1, 'usuario_id' => null, 'accion' => 'update', 'cambios' => [], 'created_at' => now()->subMonths(13)]);
    $nuevo = ActivityLog::registrar(['entidad' => 'x', 'entidad_id' => 2, 'usuario_id' => null, 'accion' => 'update', 'cambios' => [], 'created_at' => now()]);
    DB::table('activity_log_red')->where('activity_log_id', $viejo->id)->update(['created_at' => now()->subMonths(13)]);
    $antes = app(ContextoOrganizacion::class)->comoPlataforma(fn () => ActivityLog::query()->where('entidad', 'x')->count());

    expect(Artisan::call('sgsi:purgar-ip-bitacora'))->toBe(0)
        ->and(DB::table('activity_log_red')->where('activity_log_id', $viejo->id)->exists())->toBeFalse()
        ->and(DB::table('activity_log_red')->where('activity_log_id', $nuevo->id)->exists())->toBeTrue()
        ->and(app(ContextoOrganizacion::class)->comoPlataforma(fn () => ActivityLog::query()->where('entidad', 'x')->count()))->toBe($antes);
});

it('IP-04 / REP-02: la bitácora y su exportación de A solo muestran eventos e IP de A', function () {
    TrustProxies::at(['172.19.0.0/16']);
    $activoB = app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => Activo::factory()->create(['nombre' => MT7_MARCA]));
    mt7En($this->carla, $this->orgB, ['REMOTE_ADDR' => '172.19.0.5', 'HTTP_X_FORWARDED_FOR' => '198.18.0.99'])
        ->putJson("/api/v1/activos/{$activoB->uuid}", ['nombre' => MT7_MARCA . ' 2'])->assertOk();
    $activoA = Activo::factory()->create();
    mt7En($this->ana, $this->orgA, ['REMOTE_ADDR' => '172.19.0.5', 'HTTP_X_FORWARDED_FOR' => '203.0.113.10'])
        ->putJson("/api/v1/activos/{$activoA->uuid}", ['nombre' => 'De A'])->assertOk();

    $bitacora = (string) mt7En($this->ana, $this->orgA)->getJson('/api/v1/bitacora')->assertOk()->getContent();
    expect($bitacora)->toContain('203.0.113.10')->not->toContain('198.18.0.99')->not->toContain(MT7_MARCA);

    $xlsx = mt7En($this->ana, $this->orgA)->get('/api/v1/bitacora.xlsx')->assertOk()->getContent();
    $tmp = tempnam(sys_get_temp_dir(), 'mt7');
    file_put_contents($tmp, $xlsx);
    $filas = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmp)->getActiveSheet()->toArray();
    unlink($tmp);
    $texto = json_encode($filas, JSON_UNESCAPED_UNICODE);
    expect($texto)->toContain('203.0.113.10')->not->toContain('198.18.0.99');
});

it('la IP no se muestra a quien no tiene bitacora.exportar_red', function () {
    $consulta = Usuario::factory()->create(['rol_id' => $this->rolesA[PlantillasRoles::CONSULTA]->id]);
    $this->actingAs($consulta);
    app(ContextoOrganizacion::class)->establecer($this->orgA, Membresia::query()->where('usuario_id', $consulta->id)->firstOrFail());
    expect(\Illuminate\Support\Facades\Gate::forUser($consulta)->allows('bitacora.exportar_red'))->toBeFalse();
});

// ------------------------------------------------------------------ Proxies

it('PRX-03: la configuración nunca confía en «*»', function () {
    config(['sgsi.proxies_confianza' => '*, 10.0.0.0/8']);
    (new \App\Providers\RepositoryServiceProvider(app()))->boot();
    $propiedad = new ReflectionProperty(TrustProxies::class, 'alwaysTrustProxies');
    expect($propiedad->getValue())->toBe(['10.0.0.0/8']);
    // El esqueleto generado por el Dockerfile ya no confía en ningún proxy por defecto.
    expect(file_get_contents(base_path('bootstrap/app.php')))->toContain('trustProxies(at: [])')->not->toContain("trustProxies(at: '*')");
});

it('PRX-04: X-Forwarded-Proto solo se respeta desde un proxy de confianza', function () {
    TrustProxies::at(['172.19.0.0/16']);
    $comprobar = function (string $remoto): bool {
        $peticion = \Illuminate\Http\Request::create('http://sgsi.test/x', 'GET', [], [], [], ['REMOTE_ADDR' => $remoto, 'HTTP_X_FORWARDED_PROTO' => 'https']);

        return app(TrustProxies::class)->handle($peticion, fn ($r) => $r)->isSecure();
    };
    expect($comprobar('172.19.0.5'))->toBeTrue()->and($comprobar('198.51.100.7'))->toBeFalse();
});

it('el dashboard refleja AL MOMENTO un riesgo o incidente nuevo (la caché se invalida con el cambio)', function () {
    mt7En($this->ana, $this->orgA)->getJson('/api/v1/dashboard')->assertOk(); // llena la caché
    $antes = app(DashboardService::class)->kpisGenerales()['incidentes_abiertos'] ?? 0;
    $activo = Activo::factory()->create();
    mt7En($this->ana, $this->orgA)->postJson('/api/v1/incidentes', ['titulo' => 'Caída de correo', 'descripcion' => 'El servidor de correo no responde.',
        'activo_id' => $activo->id, 'severidad' => 'alta', 'fecha_deteccion' => now()->subHour()->toIso8601String()])->assertCreated();
    expect(app(DashboardService::class)->kpisGenerales()['incidentes_abiertos'] ?? 0)->toBe($antes + 1);
});
