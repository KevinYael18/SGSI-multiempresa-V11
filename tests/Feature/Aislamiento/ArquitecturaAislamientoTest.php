<?php

declare(strict_types=1);

use App\Support\Aislamiento\MapaOrganizacional;
use Symfony\Component\Finder\Finder;

/**
 * Reglas de arquitectura del aislamiento (multiempresa F3, diseño §14.1, capa L5).
 * Se verifican sobre el código fuente de app/.
 */
function mtArchivosApp(): array
{
    $archivos = [];
    foreach ((new Finder())->files()->in(base_path('app'))->name('*.php') as $f) {
        $archivos[str_replace(base_path() . '/', '', $f->getRealPath())] = $f->getContents();
    }

    return $archivos;
}

function mtPermitido(string $ruta, array $prefijos): bool
{
    foreach ($prefijos as $p) {
        if (str_starts_with($ruta, $p)) {
            return true;
        }
    }

    return false;
}

it('withoutGlobalScope solo se usa en App\Plataforma y en el comando de integridad', function () {
    $permitidos = ['app/Plataforma/', 'app/Console/Commands/VerificarAislamientoCommand.php'];
    $infractores = collect(mtArchivosApp())
        ->filter(fn ($codigo, $ruta) => preg_match('/->withoutGlobalScopes?\(/', $codigo) && !mtPermitido($ruta, $permitidos))
        ->keys()->all();
    expect($infractores)->toBe([]);
});

it('el modo plataforma (comoPlataforma) solo se usa en plataforma, consola, jobs de plataforma y el propio contexto', function () {
    // ParametrosSistema: el máximo (más estricto) de un parámetro de seguridad sin organización activa.
    $permitidos = ['app/Plataforma/', 'app/Console/', 'app/Support/ContextoOrganizacion.php', 'app/Support/ParametrosSistema.php',
        // AIUsageTracker: total de tokens de la plataforma (solo una suma, F8).
        'app/Services/AI/AIUsageTracker.php', 'app/Http/Controllers/Api/V1/Plataforma/', 'app/Services/Plataforma/'];
    $infractores = collect(mtArchivosApp())
        ->filter(fn ($codigo, $ruta) => str_contains($codigo, '->comoPlataforma(') && !mtPermitido($ruta, $permitidos))
        ->keys()->all();
    expect($infractores)->toBe([]);
});

/** Deuda conocida al cerrar la F3: se elimina al aislar el módulo en la F5. La lista solo puede DISMINUIR. */
const MT_DEUDA_DB_TABLE = []; // F5: deuda saldada (UnidadOrganizacionalController usa el modelo aislado)

it('DB::table() sobre tablas organizacionales solo en las piezas de aislamiento (más la deuda conocida de la F5)', function () {
    $permitidos = ['app/Rules/', 'app/Support/Aislamiento/', 'app/Models/Scopes/', 'app/Console/Commands/VerificarAislamientoCommand.php', 'app/Plataforma/'];
    $actual = [];
    foreach (mtArchivosApp() as $ruta => $codigo) {
        if (mtPermitido($ruta, $permitidos)) {
            continue;
        }
        preg_match_all("/DB::table\\('([a-z_]+)'/", $codigo, $m);
        foreach ($m[1] as $tabla) {
            if (MapaOrganizacional::esOrganizacional($tabla)) {
                $actual[] = "{$ruta}:{$tabla}";
            }
        }
    }
    expect(array_values(array_diff(array_unique($actual), MT_DEUDA_DB_TABLE)))->toBe([]);
});

it('organizacion_id nunca es asignable en masa en los modelos', function () {
    $infractores = collect(mtArchivosApp())
        ->filter(fn ($codigo, $ruta) => str_starts_with($ruta, 'app/Models/') && preg_match('/\$fillable\s*=\s*\[[^\]]*[\'"]organizacion_id[\'"]/s', $codigo))
        ->keys()->all();
    // Modelos de la plataforma configurable y de multiempresa F1/F2 que la reciben del servidor:
    $permitidos = ['app/Models/ModuloOrganizacion.php', 'app/Models/Membresia.php', 'app/Models/MarcaOrganizacion.php'];
    expect(array_values(array_diff($infractores, $permitidos)))->toBe([]);
});
