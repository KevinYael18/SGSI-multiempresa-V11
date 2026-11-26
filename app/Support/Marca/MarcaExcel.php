<?php

declare(strict_types=1);

namespace App\Support\Marca;

use App\Services\Marca\MarcaService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\HeaderFooter;
use PhpOffice\PhpSpreadsheet\Worksheet\HeaderFooterDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Identidad de la organización en las exportaciones Excel (PhpSpreadsheet).
 *
 * No se mueve ningún dato: la fila 1 sigue siendo el encabezado y los datos
 * empiezan en la fila 2, así que las importaciones, filtros y fórmulas que
 * dependen de esa estructura siguen funcionando.
 *
 * Excel no tiene una «marca de agua» fiable en celdas; la alternativa nativa
 * es una imagen en el ENCABEZADO DE PÁGINA (&G), visible en «Diseño de página»
 * y al imprimir o exportar a PDF. Es lo que se usa aquí, junto con:
 *  - fila de encabezado con el color primario y texto de contraste;
 *  - propiedades del documento (autor, empresa, título);
 *  - pie de página con organización, fecha y «Página X de Y».
 */
final class MarcaExcel
{
    public static function aplicar(Spreadsheet $libro, string $titulo): void
    {
        $marca = app(MarcaService::class)->paraDocumentos();
        $primario = $marca['colores']['primario'];
        $texto = Color::textoSobre($primario);
        $fecha = now($marca['zona_horaria'])->format($marca['formato_fecha'] . ' H:i');

        $libro->getProperties()
            ->setCreator($marca['nombre_corto'])
            ->setLastModifiedBy($marca['nombre_corto'])
            ->setCompany($marca['institucion'])
            ->setTitle($titulo)
            ->setSubject($marca['sistema'])
            ->setDescription("{$titulo} — {$marca['institucion']} · generado el {$fecha}");

        foreach ($libro->getAllSheets() as $hoja) {
            self::encabezadoDeTabla($hoja, $primario, $texto);
            self::impresion($hoja, $marca, $titulo, $fecha);
        }
    }

    private static function encabezadoDeTabla(Worksheet $hoja, string $fondo, string $texto): void
    {
        $ultima = $hoja->getHighestDataColumn(1);
        if ($hoja->getCell('A1')->getValue() === null) {
            return;
        }
        $rango = "A1:{$ultima}1";
        $hoja->getStyle($rango)->getFont()->setBold(true)->getColor()->setARGB('FF' . ltrim($texto, '#'));
        $hoja->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF' . ltrim($fondo, '#'));
    }

    private static function impresion(Worksheet $hoja, array $marca, string $titulo, string $fecha): void
    {
        $limpiar = static fn (string $t) => str_replace('&', '&&', $t);   // & es código de control en encabezados
        $encabezado = $hoja->getHeaderFooter();
        $logo = $marca['logo'] ?? null;
        $conLogo = is_string($logo) && is_readable($logo);
        if ($conLogo) {
            $dibujo = new HeaderFooterDrawing();
            $dibujo->setName('Logo')->setPath($logo)->setHeight(36);
            $encabezado->addImage($dibujo, HeaderFooter::IMAGE_HEADER_LEFT);
        }
        $encabezado->setOddHeader(($conLogo ? '&L&G' : '') . '&R&"-,Bold"' . $limpiar($marca['institucion']) . '&"-,Regular"&10' . "\n" . $limpiar($titulo));
        $encabezado->setOddFooter('&L&8' . $limpiar($marca['nombre_corto']) . ' · ' . $fecha . '&R&8Página &P de &N');
        $hoja->getPageSetup()->setFitToWidth(1)->setFitToHeight(0)->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $hoja->getPageMargins()->setTop(0.9)->setHeader(0.3);
    }
}
