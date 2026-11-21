<?php

declare(strict_types=1);

use App\Models\ActivityLog;
use App\Models\Activo;
use App\Models\Departamento;
use App\Models\Riesgo;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\ReporteService;
use Illuminate\Support\Carbon;

/*
 * Reportes PDF con formato institucional UPTex: todos los endpoints responden
 * un PDF válido con nombre de archivo, y el layout escapa los datos del usuario.
 */

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', 'America/Mexico_City'));
    $rol = Rol::query()->firstOrCreate(['nombre' => 'Administrador']);
    $this->admin = Usuario::factory()->create(['rol_id' => $rol->id, 'nombre' => 'Ana Admin']);
});

afterEach(fn () => Carbon::setTestNow());

dataset('reportes_pdf', [
    'activos' => ['/api/v1/reportes/activos.pdf', 'reporte-activos-2026-11-18.pdf'],
    'riesgos' => ['/api/v1/reportes/riesgos.pdf', 'reporte-riesgos-2026-11-18.pdf'],
    'indicadores' => ['/api/v1/reportes/indicadores.pdf', 'reporte-indicadores-2026-11-18.pdf'],
    'bitácora' => ['/api/v1/bitacora.pdf', 'reporte-bitacora-2026-11-18.pdf'],
]);

it('descarga el PDF institucional con tipo y nombre de archivo correctos', function (string $url, string $archivo) {
    Activo::factory()->create(['departamento_id' => Departamento::factory()]);
    Riesgo::factory()->create();

    $respuesta = $this->actingAs($this->admin)->get($url);

    $respuesta->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename="' . $archivo . '"');
    expect($respuesta->getContent())->toStartWith('%PDF-');
})->with('reportes_pdf');

it('genera el PDF también cuando no hay datos', function (string $url) {
    $this->actingAs($this->admin)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
})->with('reportes_pdf');

it('el layout muestra identidad UPTex, bloque de control, clasificación y firmas', function () {
    $html = view('reportes.riesgos', [
        'riesgos' => collect(),
        'documento' => documentoDePrueba(['clasificacion' => 'confidencial']),
    ])->render();

    expect($html)
        ->toContain('Universidad Politécnica de Texcoco')
        ->toContain('SGSI-RPT-PRUEBA')
        ->toContain('18/11/2026 10:00')
        ->toContain('Ana Admin')
        ->toContain('CONFIDENCIAL')
        ->toContain('Elaboró')
        ->toContain('data:image/png;base64,')
        ->toContain(config('sgsi.reportes.colores.primario'));
});

it('escapa el texto capturado por usuarios dentro del PDF', function () {
    $activo = Activo::factory()->create([
        'departamento_id' => Departamento::factory(),
        'nombre' => '<img src="http://malicioso.example/x.png">',
    ])->load(['departamento', 'responsable']);

    $html = view('reportes.activos', ['activos' => collect([$activo]), 'documento' => documentoDePrueba()])->render();

    expect($html)->not->toContain('<img src="http://malicioso.example')
        ->and($html)->toContain('&lt;img src=&quot;http://malicioso.example');
});

it('no carga recursos remotos: el logo va embebido', function () {
    $html = view('reportes.indicadores', [
        'indicadores' => ['indice_cumplimiento' => 50, 'riesgos_criticos' => 0, 'incidentes_abiertos' => 0,
            'controles_implementados' => 0, 'controles_totales' => 0, 'incidentes_por_mes' => [], 'riesgos_por_nivel' => []],
        'documento' => documentoDePrueba(),
    ])->render();

    expect($html)->not->toMatch('/(src|href)="https?:/');
});

it('arma el nombre de archivo con la fecha de México', function () {
    expect(ReporteService::nombreArchivo('activos'))->toBe('reporte-activos-2026-11-18.pdf');
});

it('la bitácora omite el bloque de firmas', function () {
    ActivityLog::query()->create(['entidad' => 'usuarios', 'entidad_id' => 1, 'usuario_id' => $this->admin->id, 'accion' => 'update', 'created_at' => now()]);

    $registros = ActivityLog::query()->with('usuario')->get();

    $html = view('reportes.bitacora', ['registros' => $registros, 'documento' => documentoDePrueba(['firmas' => false])])->render();

    expect($html)->not->toContain('Elaboró')->toContain('Ana Admin')
        ->and(app(ReporteService::class)->bitacoraPdf($registros, $this->admin))->toStartWith('%PDF-');
});

function documentoDePrueba(array $cambios = []): array
{
    return [
        'titulo' => 'Reporte de prueba',
        'codigo' => 'SGSI-RPT-PRUEBA',
        'version' => '1.0',
        'clasificacion' => 'interno',
        'firmas' => true,
        'generado_el' => now('America/Mexico_City'),
        'generado_por' => ['nombre' => 'Ana Admin', 'rol' => 'Administrador'],
        'logo' => 'data:image/png;base64,iVBORw0KGgo=',
        ...$cambios,
    ];
}
