<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Activo;
use App\Models\ExportacionLog;
use App\Models\Riesgo;
use App\Models\Usuario;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;

class ReporteService
{
    public function activosPdf(int $usuarioId, array $filtros = [], ?\App\Models\Usuario $usuario = null): string
    {
        $activos = Activo::query()->visiblePara($usuario)
            ->with(['departamento', 'responsable'])
            ->when($filtros['departamento_id'] ?? null, fn ($q, $v) => $q->where('departamento_id', $v))
            ->get();

        $this->registrarExportacion($usuarioId, 'activos', $filtros);

        return $this->renderizarPdf('reportes.activos', ['activos' => $activos], $usuario, [
            'titulo' => 'Reporte de Inventario de Activos',
            'codigo' => 'SGSI-RPT-ACTIVOS',
        ]);
    }

    public function riesgosPdf(int $usuarioId, array $filtros = [], ?Usuario $usuario = null): string
    {
        $riesgos = Riesgo::query()
            ->with(['activo', 'amenaza', 'vulnerabilidad'])
            ->when($filtros['nivel_calculado'] ?? null, fn ($q, $v) => $q->where('nivel_calculado', $v))
            ->get();

        $this->registrarExportacion($usuarioId, 'riesgos', $filtros);

        return $this->renderizarPdf('reportes.riesgos', ['riesgos' => $riesgos], $usuario, [
            'titulo' => 'Reporte de Riesgos',
            'codigo' => 'SGSI-RPT-RIESGOS',
            'clasificacion' => 'confidencial',
            'orientacion' => 'landscape',
        ]);
    }

    public function indicadoresPdf(int $usuarioId, array $indicadores, ?Usuario $usuario = null): string
    {
        $this->registrarExportacion($usuarioId, 'indicadores', []);

        return $this->renderizarPdf('reportes.indicadores', ['indicadores' => $indicadores], $usuario, [
            'titulo' => 'Reporte de Indicadores Ejecutivos',
            'codigo' => 'SGSI-RPT-INDICADORES',
        ]);
    }

    /**
     * Bitácora: la consulta y el permiso los resuelve BitacoraController.
     *
     * @param  iterable<\App\Models\Bitacora>  $registros
     */
    public function bitacoraPdf(iterable $registros, ?Usuario $usuario = null): string
    {
        return $this->renderizarPdf('reportes.bitacora', ['registros' => collect($registros)], $usuario, [
            'titulo' => 'Bitácora del Sistema',
            'codigo' => 'SGSI-RPT-BITACORA',
            'clasificacion' => 'confidencial',
            'orientacion' => 'landscape',
            'firmas' => false,
        ]);
    }

    /** Nombre de archivo de descarga: reporte-activos-2026-11-18.pdf */
    public static function nombreArchivo(string $modulo): string
    {
        return sprintf('reporte-%s-%s.pdf', $modulo, now(config('sgsi.reportes.zona_horaria'))->format('Y-m-d'));
    }

    /**
     * Formato institucional común a todos los PDF (encabezado UPTex, bloque de
     * control, pie con paginación, marca de agua y firmas).
     *
     * @param  array{titulo: string, codigo: string, clasificacion?: string, orientacion?: string, firmas?: bool}  $meta
     */
    private function renderizarPdf(string $vista, array $datos, ?Usuario $usuario, array $meta): string
    {
        // Identidad de la organización (MarcaService es la única fuente). Se
        // carga en config('sgsi.reportes.*'), que es lo que ya leen todas las
        // plantillas de reportes: sin marca propia los valores no cambian.
        $marca = app(\App\Services\Marca\MarcaService::class)->paraDocumentos();
        config([
            'sgsi.reportes.colores' => $marca['colores'],
            'sgsi.reportes.institucion' => $marca['institucion'],
            'sgsi.reportes.sistema' => $marca['sistema'],
            'sgsi.reportes.zona_horaria' => $marca['zona_horaria'],
        ]);

        $documento = [
            'titulo' => $meta['titulo'],
            'codigo' => $meta['codigo'],
            'version' => (string) config('sgsi.reportes.version'),
            'clasificacion' => $meta['clasificacion'] ?? 'interno',
            'firmas' => $meta['firmas'] ?? true,
            'generado_el' => now(config('sgsi.reportes.zona_horaria')),
            'generado_por' => [
                'nombre' => $usuario?->nombre ?? 'Sistema',
                'rol' => $usuario?->rolActivo()?->nombre ?? '—',
            ],
            'logo' => $this->logoDataUri($marca['logo']),
            'marca' => $marca,
        ];

        $pdf = Pdf::setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true, 'defaultFont' => 'DejaVu Sans'])
            ->setPaper('letter', $meta['orientacion'] ?? 'portrait')
            ->loadView($vista, [...$datos, 'documento' => $documento]);

        $pdf->render();
        $this->numerarPaginas($pdf->getDomPDF());

        return $pdf->output();
    }

    /** "Página X de Y" en el pie de cada hoja (CSS en dompdf no conoce el total). */
    private function numerarPaginas(\Dompdf\Dompdf $dompdf): void
    {
        $lienzo = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'bold');
        $tamano = 8.5;
        $texto = 'Página {PAGE_NUM} de {PAGE_COUNT}';
        $ancho = $dompdf->getFontMetrics()->getTextWidth('Página 00 de 00', $fuente, $tamano);
        $margenDerecho = 42;  // = @page margin derecho del layout
        $desdeAbajo = 50;     // alineado con la primera línea del pie (bajo la línea verde)

        [$r, $g, $b] = sscanf((string) config('sgsi.reportes.colores.primario_fuerte'), '#%02x%02x%02x');
        $lienzo->page_text(
            $lienzo->get_width() - $margenDerecho - $ancho,
            $lienzo->get_height() - $desdeAbajo,
            $texto,
            $fuente,
            $tamano,
            [$r / 255, $g / 255, $b / 255]
        );
    }

    /** El logo va embebido (data URI): dompdf nunca hace peticiones a internet. */
    private function logoDataUri(string $ruta): string
    {
        static $cache = [];
        if (isset($cache[$ruta])) {
            return $cache[$ruta];
        }
        $contenido = is_readable($ruta) ? file_get_contents($ruta) : false;

        // Sin logo: un pixel transparente; el reporte se genera igual.
        return $cache[$ruta] = $contenido === false
            ? 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw=='
            : 'data:image/png;base64,' . base64_encode($contenido);
    }

    public function registrarExportacion(int $usuarioId, string $modulo, array $filtros, string $formato = 'pdf'): void
    {
        DB::transaction(function () use ($usuarioId, $modulo, $filtros, $formato) {
            ExportacionLog::query()->create([
                'usuario_id' => $usuarioId,
                'modulo' => $modulo,
                'formato' => $formato,
                'filtros' => $filtros,
                'created_at' => now(),
            ]);
        });
    }
}