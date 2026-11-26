<?php

declare(strict_types=1);

use App\Support\Marca\Color;
use App\Support\Marca\GeneradorPaleta;

it('calcula la relación de contraste WCAG con valores conocidos', function () {
    expect(Color::contraste('#000000', '#FFFFFF'))->toBe(21.0)
        ->and(Color::contraste('#FFFFFF', '#FFFFFF'))->toBe(1.0)
        // Verde UPTex sobre blanco: ya cumple AA (no se altera la identidad inicial).
        ->and(Color::contraste('#0A7A3D', '#FFFFFF'))->toBeGreaterThan(4.5);
});

it('convierte entre HEX, RGB y HSL sin perder el color', function (string $hex) {
    [$h, $s, $l] = Color::aHsl($hex);
    expect(Color::deHsl($h, $s, $l))->toBe($hex)
        ->and(Color::deRgb(...Color::aRgb($hex)))->toBe($hex);
})->with(['#0A7A3D', '#C8102E', '#1D4ED8', '#7AB51D', '#FFFFFF', '#000000', '#808080']);

it('oscurece o aclara un color hasta cumplir el contraste mínimo', function () {
    $amarillo = '#FFD400';   // ilegible sobre blanco
    $ajustado = Color::asegurarContraste($amarillo, '#FFFFFF', 4.5);

    expect(Color::contraste($amarillo, '#FFFFFF'))->toBeLessThan(4.5)
        ->and(Color::contraste($ajustado, '#FFFFFF'))->toBeGreaterThanOrEqual(4.5)
        ->and(round(Color::aHsl($ajustado)[0]))->toBe(round(Color::aHsl($amarillo)[0]));   // mismo matiz
});

it('elige el texto legible sobre un fondo', function () {
    expect(Color::textoSobre('#0A7A3D'))->toBe('#FFFFFF')
        ->and(Color::textoSobre('#FFE066'))->toBe('#111827');
});

it('genera una escala 50–900 ordenada de claro a oscuro con el base en 500', function () {
    $escala = Color::escala('#0A7A3D');
    $luminancias = array_map([Color::class, 'luminancia'], array_values($escala));

    expect(array_keys($escala))->toBe([50, 100, 200, 300, 400, 500, 600, 700, 800, 900])
        ->and($escala[500])->toBe('#0A7A3D')
        ->and($luminancias)->toBe(collect($luminancias)->sortDesc()->values()->all());
});

it('rechaza colores con formato inválido', function () {
    Color::normalizar('rojo');
})->throws(InvalidArgumentException::class);

it('los tokens de la identidad inicial reproducen el verde UPTex y cumplen AA en claro y oscuro', function () {
    $tokens = (new GeneradorPaleta())->tokens(GeneradorPaleta::COLORES_INICIALES);

    expect($tokens['claro']['--c-primary'])->toBe('#0A7A3D')
        ->and($tokens['claro']['--on-primary'])->toBe('#FFFFFF')
        ->and(collect($tokens['contraste'])->where('minimo', 4.5)->every(fn ($p) => $p['cumple']))->toBeTrue();
});

it('mantiene fijos los colores de estado aunque el logo sea rojo', function () {
    $tokens = (new GeneradorPaleta())->tokens(['primario' => '#D00000', 'secundario' => '#900000', 'acento' => '#FF5555']);

    // La marca no redefine los tokens de éxito ni de peligro (--c-success / --c-risk).
    expect($tokens['claro'])->not->toHaveKey('--c-success')
        ->and($tokens['claro'])->not->toHaveKey('--c-risk')
        ->and(GeneradorPaleta::ESTADOS['exito'])->toBe('#15803D');
});

it('cada preset tiene un efecto real y verificable', function () {
    $g = new GeneradorPaleta();
    $base = GeneradorPaleta::COLORES_INICIALES;

    expect($g->tokens($base, 'corporativa')['comunes']['--radius-md'])->toBe('8px')
        ->and($g->tokens($base, 'moderna')['comunes']['--radius-md'])->toBe('16px')
        ->and($g->tokens($base, 'minimalista')['comunes']['--brand-stripe'])->toBe('none')
        ->and($g->tokens($base, 'elegante')['comunes']['--font-display'])->toContain('Georgia')
        ->and(collect($g->tokens($base, 'alto_contraste')['contraste'])->firstWhere('par', 'Enlace sobre tarjeta (claro)')['relacion'])->toBeGreaterThanOrEqual(7.0);
});
