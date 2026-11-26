<?php

declare(strict_types=1);

namespace App\Support\Marca;

use GdImage;

/**
 * Análisis real de los colores de un logotipo con GD (ya instalado en la
 * imagen; no requiere bibliotecas nuevas):
 *
 *  1. Reduce la imagen a ≤ 120 px por lado (rendimiento acotado).
 *  2. Detecta el fondo con el borde de la imagen: transparente, claro u oscuro.
 *  3. Descarta píxeles transparentes y los que coinciden con el fondo.
 *  4. Histograma cuantizado (4 bits por canal → ≤ 4096 cubetas).
 *  5. K-means ponderado (k ≤ 6, inicialización k-means++ determinista) en RGB.
 *  6. Fusiona grupos casi idénticos, descarta residuos de antialiasing (< 1,5 %)
 *     y ordena por proporción.
 *
 * El resultado es reproducible: la misma imagen produce siempre los mismos
 * colores (sin aleatoriedad).
 */
final class ExtractorColores
{
    private const LADO_MAXIMO = 120;
    private const K = 6;
    private const ITERACIONES = 12;

    /**
     * @return array{
     *   fondo: array{tipo: string, hex: ?string},
     *   colores: list<array{hex: string, proporcion: float, saturacion: float, luminosidad: float, cromatico: bool}>,
     *   pixeles_analizados: int,
     *   es_monocromatico: bool,
     *   logo_oscuro: bool
     * }
     */
    public function analizar(GdImage $imagen): array
    {
        $muestra = $this->reducir($imagen);
        $ancho = imagesx($muestra);
        $alto = imagesy($muestra);

        $fondo = $this->detectarFondo($muestra, $ancho, $alto);
        $histograma = [];
        $total = 0;
        for ($y = 0; $y < $alto; $y++) {
            for ($x = 0; $x < $ancho; $x++) {
                $c = imagecolorat($muestra, $x, $y);
                $alfa = ($c >> 24) & 0x7F;   // 0 opaco … 127 transparente
                // Solo píxeles casi opacos: los semitransparentes del borde (antialiasing)
                // mezclan el color con el fondo y producirían tonos que no están en el logo.
                if ($alfa > 40) {
                    continue;
                }
                $rgb = [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
                if ($fondo['rgb'] !== null && $this->distancia($rgb, $fondo['rgb']) < 28) {
                    continue;
                }
                $clave = (($rgb[0] >> 4) << 8) | (($rgb[1] >> 4) << 4) | ($rgb[2] >> 4);
                $histograma[$clave] ??= [0, 0, 0, 0];
                $histograma[$clave][0] += $rgb[0];
                $histograma[$clave][1] += $rgb[1];
                $histograma[$clave][2] += $rgb[2];
                $histograma[$clave][3]++;
                $total++;
            }
        }

        $puntos = [];
        foreach ($histograma as [$r, $g, $b, $n]) {
            $puntos[] = ['rgb' => [$r / $n, $g / $n, $b / $n], 'peso' => $n];
        }
        $grupos = $total > 0 ? $this->fusionar($this->kmeans($puntos)) : [];
        // Descarta grupos residuales (< 1,5 %): suelen ser mezclas de antialiasing en los bordes.
        $significativos = array_values(array_filter($grupos, static fn ($g) => $g['peso'] / $total >= 0.015));
        if ($significativos !== []) {
            $total = array_sum(array_column($significativos, 'peso'));
            $grupos = $significativos;
        }

        $colores = [];
        foreach ($grupos as $grupo) {
            $hex = Color::deRgb(...$grupo['rgb']);
            [, $s, $l] = Color::aHsl($hex);
            $colores[] = [
                'hex' => $hex,
                'proporcion' => round($grupo['peso'] / $total, 4),
                'saturacion' => round($s, 3),
                'luminosidad' => round($l, 3),
                'cromatico' => $s >= 0.22 && $l > 0.1 && $l < 0.92,
            ];
        }
        usort($colores, static fn ($a, $b) => $b['proporcion'] <=> $a['proporcion']);

        $luminanciaMedia = 0.0;
        foreach ($colores as $c) {
            $luminanciaMedia += Color::luminancia($c['hex']) * $c['proporcion'];
        }

        return [
            'fondo' => ['tipo' => $fondo['tipo'], 'hex' => $fondo['rgb'] ? Color::deRgb(...$fondo['rgb']) : null],
            'colores' => $colores,
            'pixeles_analizados' => $total,
            'es_monocromatico' => array_filter($colores, static fn ($c) => $c['cromatico'] && $c['proporcion'] >= 0.03) === [],
            // Logo predominantemente oscuro: en modo oscuro necesita una placa clara detrás.
            'logo_oscuro' => $total > 0 && $luminanciaMedia < 0.18,
        ];
    }

    private function reducir(GdImage $imagen): GdImage
    {
        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $factor = min(1, self::LADO_MAXIMO / max($ancho, $alto));
        $nuevoAncho = max(1, (int) round($ancho * $factor));
        $nuevoAlto = max(1, (int) round($alto * $factor));
        $muestra = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        imagealphablending($muestra, false);
        imagesavealpha($muestra, true);
        imagefill($muestra, 0, 0, imagecolorallocatealpha($muestra, 0, 0, 0, 127));
        imagecopyresampled($muestra, $imagen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

        return $muestra;
    }

    /** @return array{tipo: string, rgb: ?array{0:int,1:int,2:int}} */
    private function detectarFondo(GdImage $img, int $ancho, int $alto): array
    {
        $borde = [];
        $transparentes = 0;
        $leer = function (int $x, int $y) use ($img, &$borde, &$transparentes): void {
            $c = imagecolorat($img, $x, $y);
            if ((($c >> 24) & 0x7F) > 96) {
                $transparentes++;

                return;
            }
            $borde[] = [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
        };
        for ($x = 0; $x < $ancho; $x++) {
            $leer($x, 0);
            $leer($x, $alto - 1);
        }
        for ($y = 1; $y < $alto - 1; $y++) {
            $leer(0, $y);
            $leer($ancho - 1, $y);
        }
        $totalBorde = $transparentes + count($borde);
        if ($totalBorde === 0 || $transparentes / $totalBorde >= 0.6) {
            return ['tipo' => 'transparente', 'rgb' => null];
        }

        // Color más repetido del borde (cuantizado) y su proporción.
        $conteo = [];
        foreach ($borde as $rgb) {
            $clave = ($rgb[0] >> 3) . '-' . ($rgb[1] >> 3) . '-' . ($rgb[2] >> 3);
            $conteo[$clave] = ($conteo[$clave] ?? 0) + 1;
        }
        arsort($conteo);
        $dominante = array_key_first($conteo);
        if ($conteo[$dominante] / count($borde) < 0.5) {
            return ['tipo' => 'ninguno', 'rgb' => null];
        }
        $suma = [0, 0, 0];
        $n = 0;
        foreach ($borde as $rgb) {
            if (($rgb[0] >> 3) . '-' . ($rgb[1] >> 3) . '-' . ($rgb[2] >> 3) === $dominante) {
                $suma[0] += $rgb[0];
                $suma[1] += $rgb[1];
                $suma[2] += $rgb[2];
                $n++;
            }
        }
        $rgb = [(int) round($suma[0] / $n), (int) round($suma[1] / $n), (int) round($suma[2] / $n)];

        return ['tipo' => Color::luminancia(Color::deRgb(...$rgb)) > 0.5 ? 'claro' : 'oscuro', 'rgb' => $rgb];
    }

    /**
     * @param  list<array{rgb: array{0:float,1:float,2:float}, peso: int}>  $puntos
     * @return list<array{rgb: array{0:float,1:float,2:float}, peso: int}>
     */
    private function kmeans(array $puntos): array
    {
        usort($puntos, static fn ($a, $b) => $b['peso'] <=> $a['peso']);
        $k = min(self::K, count($puntos));

        // k-means++ determinista: el punto más pesado y luego el que maximiza peso × distancia².
        $centros = [$puntos[0]['rgb']];
        while (count($centros) < $k) {
            $mejor = null;
            $mejorValor = -1.0;
            foreach ($puntos as $i => $p) {
                $minimo = INF;
                foreach ($centros as $c) {
                    $minimo = min($minimo, $this->distancia($p['rgb'], $c) ** 2);
                }
                $valor = $p['peso'] * $minimo;
                if ($valor > $mejorValor) {
                    $mejorValor = $valor;
                    $mejor = $i;
                }
            }
            if ($mejorValor <= 0) {
                break;
            }
            $centros[] = $puntos[$mejor]['rgb'];
        }

        $asignacion = [];
        for ($iter = 0; $iter < self::ITERACIONES; $iter++) {
            $acumulado = array_fill(0, count($centros), [0.0, 0.0, 0.0, 0]);
            foreach ($puntos as $i => $p) {
                $mejor = 0;
                $mejorDist = INF;
                foreach ($centros as $j => $c) {
                    $d = $this->distancia($p['rgb'], $c);
                    if ($d < $mejorDist) {
                        $mejorDist = $d;
                        $mejor = $j;
                    }
                }
                $asignacion[$i] = $mejor;
                $acumulado[$mejor][0] += $p['rgb'][0] * $p['peso'];
                $acumulado[$mejor][1] += $p['rgb'][1] * $p['peso'];
                $acumulado[$mejor][2] += $p['rgb'][2] * $p['peso'];
                $acumulado[$mejor][3] += $p['peso'];
            }
            $cambio = 0.0;
            foreach ($acumulado as $j => [$r, $g, $b, $n]) {
                if ($n === 0) {
                    continue;
                }
                $nuevo = [$r / $n, $g / $n, $b / $n];
                $cambio += $this->distancia($nuevo, $centros[$j]);
                $centros[$j] = $nuevo;
            }
            if ($cambio < 0.5) {
                break;
            }
        }

        $grupos = [];
        foreach ($centros as $j => $c) {
            $peso = 0;
            foreach ($puntos as $i => $p) {
                if (($asignacion[$i] ?? -1) === $j) {
                    $peso += $p['peso'];
                }
            }
            if ($peso > 0) {
                $grupos[] = ['rgb' => $c, 'peso' => $peso];
            }
        }

        return $grupos;
    }

    /** Une grupos casi idénticos (distancia RGB < 24) para no repetir el mismo color. */
    private function fusionar(array $grupos): array
    {
        usort($grupos, static fn ($a, $b) => $b['peso'] <=> $a['peso']);
        $resultado = [];
        foreach ($grupos as $g) {
            foreach ($resultado as &$r) {
                if ($this->distancia($r['rgb'], $g['rgb']) < 24) {
                    $total = $r['peso'] + $g['peso'];
                    foreach ([0, 1, 2] as $i) {
                        $r['rgb'][$i] = ($r['rgb'][$i] * $r['peso'] + $g['rgb'][$i] * $g['peso']) / $total;
                    }
                    $r['peso'] = $total;
                    continue 2;
                }
            }
            unset($r);
            $resultado[] = $g;
        }

        return $resultado;
    }

    private function distancia(array $a, array $b): float
    {
        // Distancia euclídea con pesos perceptuales aproximados (luma 0.3/0.59/0.11).
        return sqrt(0.3 * ($a[0] - $b[0]) ** 2 + 0.59 * ($a[1] - $b[1]) ** 2 + 0.11 * ($a[2] - $b[2]) ** 2);
    }
}
