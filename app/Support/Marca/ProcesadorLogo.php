<?php

declare(strict_types=1);

namespace App\Support\Marca;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Validación y procesamiento seguro de logotipos.
 *
 * Seguridad:
 *  - Formatos: PNG, JPEG y WebP, verificados por CONTENIDO (finfo + getimagesize),
 *    no por la extensión ni por el Content-Type que envía el navegador.
 *  - SVG NO se admite: puede contener scripts y referencias externas, y
 *    sanearlo de forma fiable exigiría una biblioteca nueva. Decisión
 *    documentada en docs/plataforma/marca-dinamica.md.
 *  - Límite de píxeles antes de decodificar (evita «bombas» de descompresión).
 *  - Todo lo que se sirve se RECODIFICA con GD a PNG: se descartan metadatos,
 *    perfiles y cualquier contenido incrustado. El original se guarda en el
 *    disco privado y nunca se sirve.
 *
 * Variantes (sin deformar: siempre se conserva la proporción):
 *  principal ≤ 1200×600 · compacto (márgenes recortados) ≤ 512×160 ·
 *  documento ≤ 600×300 (PDF, marca de agua, encabezado de Excel) ·
 *  correo ≤ 300×100 · favicon 64×64 (centrado sobre fondo transparente).
 */
final class ProcesadorLogo
{
    public const MIMES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    public const MAX_BYTES = 2 * 1024 * 1024;
    public const LADO_MINIMO = 64;
    public const LADO_MAXIMO = 4000;
    public const VARIANTES = ['principal', 'compacto', 'documento', 'correo', 'favicon'];

    private const LIMITES = [
        'principal' => [1200, 600],
        'compacto' => [512, 160],
        'documento' => [600, 300],
        'correo' => [300, 100],
    ];

    /**
     * @return array{imagen: GdImage, mime: string, extension: string, ancho: int, alto: int, binario: string}
     */
    public function validar(UploadedFile $archivo): array
    {
        $error = static fn (string $m) => ValidationException::withMessages(['logo' => $m]);

        if (! $archivo->isValid() || $archivo->getSize() > self::MAX_BYTES) {
            throw $error('El logotipo debe pesar como máximo 2 MB.');
        }
        $ruta = $archivo->getRealPath();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($ruta) ?: '';
        if (! isset(self::MIMES[$mime])) {
            throw $error('Formato no admitido. Usa PNG, JPG o WebP (SVG no se admite por seguridad).');
        }
        $info = @getimagesize($ruta);
        if ($info === false || ($info['mime'] ?? '') !== $mime) {
            throw $error('El archivo no es una imagen válida.');
        }
        [$ancho, $alto] = $info;
        if ($ancho < self::LADO_MINIMO || $alto < self::LADO_MINIMO / 2) {
            throw $error('El logotipo es demasiado pequeño: mínimo 64 px de ancho y 32 px de alto.');
        }
        if ($ancho > self::LADO_MAXIMO || $alto > self::LADO_MAXIMO) {
            throw $error('El logotipo es demasiado grande: máximo 4000 × 4000 px.');
        }
        $binario = (string) file_get_contents($ruta);
        $imagen = @imagecreatefromstring($binario);
        if (! $imagen instanceof GdImage) {
            throw $error('No se pudo leer la imagen. Exporta el logotipo de nuevo e inténtalo otra vez.');
        }
        if (! imageistruecolor($imagen)) {
            imagepalettetotruecolor($imagen);
        }
        imagealphablending($imagen, false);
        imagesavealpha($imagen, true);

        return ['imagen' => $imagen, 'mime' => $mime, 'extension' => self::MIMES[$mime], 'ancho' => $ancho, 'alto' => $alto, 'binario' => $binario];
    }

    /** @return array<string, string> variante => binario PNG */
    public function generarVariantes(GdImage $imagen): array
    {
        $recortada = $this->recortarMargenes($imagen);
        $variantes = [];
        foreach (self::LIMITES as $nombre => [$anchoMax, $altoMax]) {
            $base = $nombre === 'principal' ? $imagen : $recortada;
            $variantes[$nombre] = $this->png($this->ajustar($base, $anchoMax, $altoMax));
        }
        $variantes['favicon'] = $this->png($this->lienzoCuadrado($recortada, 64));

        return $variantes;
    }

    /** Escala para caber en el rectángulo sin agrandar ni deformar. */
    private function ajustar(GdImage $img, int $anchoMax, int $altoMax): GdImage
    {
        $ancho = imagesx($img);
        $alto = imagesy($img);
        $factor = min(1, $anchoMax / $ancho, $altoMax / $alto);
        $nuevoAncho = max(1, (int) round($ancho * $factor));
        $nuevoAlto = max(1, (int) round($alto * $factor));
        $destino = $this->lienzo($nuevoAncho, $nuevoAlto);
        imagecopyresampled($destino, $img, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

        return $destino;
    }

    /**
     * Icono cuadrado (PWA y app Android) a partir del logo: fondo blanco opaco y
     * margen de seguridad para los iconos «maskable» (el logo ocupa el 70 %).
     */
    public function icono(GdImage $logo, int $lado): string
    {
        $interior = (int) round($lado * 0.7);
        $logoCuadrado = $this->lienzoCuadrado($this->recortarMargenes($logo), $interior);
        $destino = imagecreatetruecolor($lado, $lado);
        imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));
        imagecopy($destino, $logoCuadrado, intdiv($lado - $interior, 2), intdiv($lado - $interior, 2), 0, 0, $interior, $interior);

        return $this->png($destino);
    }

    private function lienzoCuadrado(GdImage $img, int $lado): GdImage
    {
        $ajustada = $this->ajustar($img, $lado, $lado);
        $destino = $this->lienzo($lado, $lado);
        $x = intdiv($lado - imagesx($ajustada), 2);
        $y = intdiv($lado - imagesy($ajustada), 2);
        imagecopy($destino, $ajustada, $x, $y, 0, 0, imagesx($ajustada), imagesy($ajustada));

        return $destino;
    }

    /**
     * Quita bordes transparentes o del mismo color que la esquina superior
     * izquierda (fondo liso). Si el recorte dejaría la imagen vacía, devuelve
     * la original.
     */
    private function recortarMargenes(GdImage $img): GdImage
    {
        $ancho = imagesx($img);
        $alto = imagesy($img);
        $esquina = imagecolorat($img, 0, 0);
        $esFondo = static function (int $c) use ($esquina): bool {
            if ((($c >> 24) & 0x7F) > 110) {
                return true;
            }
            foreach ([16, 8, 0] as $desp) {
                if (abs((($c >> $desp) & 0xFF) - (($esquina >> $desp) & 0xFF)) > 18) {
                    return false;
                }
            }

            return (($esquina >> 24) & 0x7F) < 20 || (($c >> 24) & 0x7F) > 110;
        };

        $paso = max(1, intdiv(max($ancho, $alto), 400));
        [$minX, $minY, $maxX, $maxY] = [$ancho, $alto, -1, -1];
        for ($y = 0; $y < $alto; $y += $paso) {
            for ($x = 0; $x < $ancho; $x += $paso) {
                if (! $esFondo(imagecolorat($img, $x, $y))) {
                    $minX = min($minX, $x);
                    $minY = min($minY, $y);
                    $maxX = max($maxX, $x);
                    $maxY = max($maxY, $y);
                }
            }
        }
        if ($maxX < 0) {
            return $img;
        }
        $margen = $paso * 2;
        $minX = max(0, $minX - $margen);
        $minY = max(0, $minY - $margen);
        $maxX = min($ancho - 1, $maxX + $margen);
        $maxY = min($alto - 1, $maxY + $margen);
        $recorte = imagecrop($img, ['x' => $minX, 'y' => $minY, 'width' => $maxX - $minX + 1, 'height' => $maxY - $minY + 1]);
        if (! $recorte instanceof GdImage) {
            return $img;
        }
        imagealphablending($recorte, false);
        imagesavealpha($recorte, true);

        return $recorte;
    }

    private function lienzo(int $ancho, int $alto): GdImage
    {
        $img = imagecreatetruecolor($ancho, $alto);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));

        return $img;
    }

    private function png(GdImage $img): string
    {
        ob_start();
        imagepng($img, null, 9);

        return (string) ob_get_clean();
    }
}
