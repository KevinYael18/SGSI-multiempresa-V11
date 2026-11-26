<?php

declare(strict_types=1);

namespace App\Support\Marca;

use InvalidArgumentException;

/**
 * Utilidades de color sin dependencias externas: conversión HEX/RGB/HSL,
 * luminancia relativa y relación de contraste (WCAG 2.x), mezclas y ajuste
 * de luminosidad hasta cumplir un contraste mínimo.
 *
 * Todas las funciones son puras y deterministas (las prueba
 * tests/Unit/ColorMarcaTest.php); el motor de marca las reutiliza para
 * frontend, PDF, correo y Excel, así las cuatro salidas coinciden.
 */
final class Color
{
    public const AA_TEXTO = 4.5;
    public const AA_GRANDE = 3.0;
    public const AAA_TEXTO = 7.0;

    public static function esHex(mixed $valor): bool
    {
        return is_string($valor) && preg_match('/^#[0-9a-fA-F]{6}$/', $valor) === 1;
    }

    public static function normalizar(string $hex): string
    {
        if (! self::esHex($hex)) {
            throw new InvalidArgumentException("Color no válido: {$hex}");
        }

        return strtoupper($hex);
    }

    /** @return array{0:int,1:int,2:int} */
    public static function aRgb(string $hex): array
    {
        $hex = ltrim(self::normalizar($hex), '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    public static function deRgb(int|float $r, int|float $g, int|float $b): string
    {
        $c = static fn ($v) => str_pad(dechex((int) max(0, min(255, round($v)))), 2, '0', STR_PAD_LEFT);

        return strtoupper('#' . $c($r) . $c($g) . $c($b));
    }

    /** @return array{0:float,1:float,2:float} matiz 0–360, saturación y luminosidad 0–1 */
    public static function aHsl(string $hex): array
    {
        [$r, $g, $b] = array_map(static fn ($v) => $v / 255, self::aRgb($hex));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        $d = $max - $min;
        if ($d == 0.0) {
            return [0.0, 0.0, $l];
        }
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match (true) {
            $max === $r => fmod(($g - $b) / $d + ($g < $b ? 6 : 0), 6),
            $max === $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [$h * 60, $s, $l];
    }

    public static function deHsl(float $h, float $s, float $l): string
    {
        $h = fmod(fmod($h, 360) + 360, 360) / 360;
        $s = max(0.0, min(1.0, $s));
        $l = max(0.0, min(1.0, $l));
        if ($s == 0.0) {
            return self::deRgb($l * 255, $l * 255, $l * 255);
        }
        $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
        $p = 2 * $l - $q;
        $canal = static function (float $t) use ($p, $q): float {
            $t = $t < 0 ? $t + 1 : ($t > 1 ? $t - 1 : $t);

            return match (true) {
                $t < 1 / 6 => $p + ($q - $p) * 6 * $t,
                $t < 1 / 2 => $q,
                $t < 2 / 3 => $p + ($q - $p) * (2 / 3 - $t) * 6,
                default => $p,
            };
        };

        return self::deRgb($canal($h + 1 / 3) * 255, $canal($h) * 255, $canal($h - 1 / 3) * 255);
    }

    /** Luminancia relativa WCAG 2.x (0 = negro, 1 = blanco). */
    public static function luminancia(string $hex): float
    {
        $lineal = static function (int $v): float {
            $c = $v / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = self::aRgb($hex);

        return 0.2126 * $lineal($r) + 0.7152 * $lineal($g) + 0.0722 * $lineal($b);
    }

    /** Relación de contraste WCAG entre dos colores (1–21). */
    public static function contraste(string $a, string $b): float
    {
        $la = self::luminancia($a);
        $lb = self::luminancia($b);

        return round((max($la, $lb) + 0.05) / (min($la, $lb) + 0.05), 2);
    }

    /** Mezcla lineal en RGB: $t = 0 devuelve $a, $t = 1 devuelve $b. */
    public static function mezclar(string $a, string $b, float $t): string
    {
        [$r1, $g1, $b1] = self::aRgb($a);
        [$r2, $g2, $b2] = self::aRgb($b);

        return self::deRgb($r1 + ($r2 - $r1) * $t, $g1 + ($g2 - $g1) * $t, $b1 + ($b2 - $b1) * $t);
    }

    /**
     * Oscurece o aclara (solo luminosidad HSL, conserva matiz y saturación)
     * hasta alcanzar $minimo contra $fondo. Si es imposible, devuelve el
     * extremo alcanzado: quien llama decide con contraste() si lo acepta.
     */
    public static function asegurarContraste(string $color, string $fondo, float $minimo = self::AA_TEXTO): string
    {
        if (self::contraste($color, $fondo) >= $minimo) {
            return self::normalizar($color);
        }
        [$h, $s, $l] = self::aHsl($color);
        $paso = self::luminancia($fondo) > 0.4 ? -0.01 : 0.01;
        $actual = self::normalizar($color);
        for ($i = 0; $i < 100; $i++) {
            $l += $paso;
            if ($l <= 0 || $l >= 1) {
                break;
            }
            $actual = self::deHsl($h, $s, $l);
            if (self::contraste($actual, $fondo) >= $minimo) {
                return $actual;
            }
        }

        return $actual;
    }

    /** Texto legible sobre un color de fondo: blanco o tinta oscura. */
    public static function textoSobre(string $fondo, string $claro = '#FFFFFF', string $oscuro = '#111827'): string
    {
        return self::contraste($claro, $fondo) >= self::contraste($oscuro, $fondo) ? $claro : $oscuro;
    }

    /** Distancia angular entre dos matices (0–180). */
    public static function distanciaMatiz(string $a, string $b): float
    {
        $d = abs(self::aHsl($a)[0] - self::aHsl($b)[0]);

        return min($d, 360 - $d);
    }

    /**
     * Escala 50–900 a partir de un color base (500): los tonos claros se
     * mezclan con blanco y los oscuros con negro en proporciones fijas.
     *
     * @return array<int, string>
     */
    public static function escala(string $base): array
    {
        $base = self::normalizar($base);
        $claros = [50 => 0.92, 100 => 0.82, 200 => 0.64, 300 => 0.44, 400 => 0.22];
        $oscuros = [600 => 0.16, 700 => 0.32, 800 => 0.48, 900 => 0.62];
        $escala = [];
        foreach ($claros as $tono => $t) {
            $escala[$tono] = self::mezclar($base, '#FFFFFF', $t);
        }
        $escala[500] = $base;
        foreach ($oscuros as $tono => $t) {
            $escala[$tono] = self::mezclar($base, '#000000', $t);
        }

        return $escala;
    }

    /** "R, G, B" para rgba() en CSS. */
    public static function canales(string $hex): string
    {
        return implode(', ', self::aRgb($hex));
    }
}
