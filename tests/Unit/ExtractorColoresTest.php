<?php

declare(strict_types=1);

use App\Support\Marca\Color;
use App\Support\Marca\ExtractorColores;
use App\Support\Marca\GeneradorPaleta;

/** Mismo color a la vista: diferencia de luminancia despreciable y matiz casi igual. */
function cercano(string $a, string $b): bool
{
    return Color::contraste($a, $b) < 1.06 && (Color::aHsl($a)[1] < 0.1 || Color::distanciaMatiz($a, $b) < 6);
}

/** Imagen GD de prueba: fondo opcional y bandas de color con su proporción del ancho. */
function logoDePrueba(array $bandas, ?string $fondo = null, int $ancho = 400, int $alto = 200): GdImage
{
    $img = imagecreatetruecolor($ancho, $alto);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, $fondo
        ? imagecolorallocate($img, ...Color::aRgb($fondo))
        : imagecolorallocatealpha($img, 0, 0, 0, 127));
    // El contenido ocupa el centro (deja un margen de fondo de 20 px).
    $x = 20;
    $util = $ancho - 40;
    foreach ($bandas as [$hex, $proporcion]) {
        $w = (int) round($util * $proporcion);
        imagefilledrectangle($img, $x, 20, $x + $w - 1, $alto - 21, imagecolorallocate($img, ...Color::aRgb($hex)));
        $x += $w;
    }

    return $img;
}

it('detecta los colores reales de un logo multicolor con fondo transparente', function () {
    $analisis = (new ExtractorColores())->analizar(logoDePrueba([['#1D4ED8', 0.6], ['#F59E0B', 0.4]]));

    expect($analisis['fondo']['tipo'])->toBe('transparente')
        ->and($analisis['colores'])->toHaveCount(2)
        ->and(cercano($analisis['colores'][0]['hex'], '#1D4ED8'))->toBeTrue()
        ->and($analisis['colores'][0]['proporcion'])->toEqualWithDelta(0.6, 0.02)
        ->and(cercano($analisis['colores'][1]['hex'], '#F59E0B'))->toBeTrue()
        ->and($analisis['es_monocromatico'])->toBeFalse();
});

it('ignora el fondo blanco y el fondo oscuro del logo', function (string $fondo, string $tipo) {
    $analisis = (new ExtractorColores())->analizar(logoDePrueba([['#C8102E', 1.0]], $fondo));

    expect($analisis['fondo']['tipo'])->toBe($tipo)
        ->and($analisis['fondo']['hex'])->toBe($fondo)
        ->and($analisis['colores'])->toHaveCount(1)
        ->and(cercano($analisis['colores'][0]['hex'], '#C8102E'))->toBeTrue();
})->with([['#FFFFFF', 'claro'], ['#101418', 'oscuro']]);

it('es determinista: la misma imagen produce siempre el mismo resultado', function () {
    $img = logoDePrueba([['#0A7A3D', 0.5], ['#7AB51D', 0.3], ['#C8102E', 0.2]]);
    $extractor = new ExtractorColores();

    expect($extractor->analizar($img))->toBe($extractor->analizar($img));
});

it('propone primario, secundario y acento a partir de los colores del logo', function () {
    $analisis = (new ExtractorColores())->analizar(logoDePrueba([['#0A7A3D', 0.5], ['#7AB51D', 0.3], ['#C8102E', 0.2]]));
    $propuesta = (new GeneradorPaleta())->proponer($analisis);

    expect(cercano($propuesta['primario'], '#0A7A3D'))->toBeTrue()
        ->and(cercano($propuesta['secundario'], '#7AB51D'))->toBeTrue()
        ->and(cercano($propuesta['acento'], '#C8102E'))->toBeTrue();
});

it('con un logo de un solo color deriva el secundario con una regla documentada (análogo +30°)', function () {
    $analisis = (new ExtractorColores())->analizar(logoDePrueba([['#1D4ED8', 1.0]]));
    $propuesta = (new GeneradorPaleta())->proponer($analisis);

    expect(cercano($propuesta['primario'], '#1D4ED8'))->toBeTrue()
        ->and(Color::distanciaMatiz($propuesta['secundario'], $propuesta['primario']))->toEqualWithDelta(30, 1.5)
        ->and(implode(' ', $propuesta['reglas']))->toContain('análogo');
});

it('trata un logo negro como monocromo y marca que necesita fondo claro en modo oscuro', function () {
    $analisis = (new ExtractorColores())->analizar(logoDePrueba([['#111111', 1.0]]));
    $propuesta = (new GeneradorPaleta())->proponer($analisis);

    expect($analisis['es_monocromatico'])->toBeTrue()
        ->and($analisis['logo_oscuro'])->toBeTrue()
        ->and(cercano($propuesta['primario'], '#111111'))->toBeTrue();
});
