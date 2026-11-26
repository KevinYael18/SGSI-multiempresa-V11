@props(['documento'])
@php
    $c = config('sgsi.reportes.colores');
    $clasificacion = config('sgsi.reportes.clasificaciones.' . $documento['clasificacion']);
    $esConfidencial = $documento['clasificacion'] === 'confidencial';
    // Identidad de la organización (MarcaService::paraDocumentos). Valores por
    // defecto = identidad inicial, por si una vista se renderiza sin ella.
    $marca = $documento['marca'] ?? [];
    $nombreCorto = $marca['nombre_corto'] ?? 'SGSI UPTex';
    $tercerColor = $marca['acento'] ?? $c['rojo'];
    $agua = $marca['marca_agua'] ?? ['activa' => true, 'opacidad' => 0.05, 'tamano' => 55];
    $aguaAncho = (int) round(360 * ((int) $agua['tamano']) / 55);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $documento['titulo'] }} — {{ $nombreCorto }}</title>
    <style>
        @page { margin: 118px 42px 74px 42px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5px; color: {{ $c['tinta'] }}; line-height: 1.4; }

        /* ---------- Encabezado (se repite en cada hoja) ---------- */
        .encabezado { position: fixed; top: -100px; left: 0; right: 0; height: 86px; }
        .encabezado table { width: 100%; border-collapse: collapse; }
        .encabezado td { vertical-align: middle; padding: 0; }
        .encabezado .logo { width: 104px; }
        .encabezado .logo img { width: 96px; }
        .encabezado .institucion { text-align: center; padding: 0 10px; }
        .encabezado .institucion .nombre { font-size: 13.5px; font-weight: bold; color: {{ $c['primario_fuerte'] }}; letter-spacing: .3px; }
        .encabezado .institucion .sistema { font-size: 9.5px; color: {{ $c['texto_suave'] }}; margin-top: 2px; }
        .encabezado .institucion .reporte { font-size: 10.5px; font-weight: bold; color: {{ $c['tinta'] }}; margin-top: 4px; text-transform: uppercase; letter-spacing: .6px; }
        .encabezado .franja { width: 36px; text-align: right; }
        .franja-barra { height: 64px; width: 8px; display: inline-block; margin-left: 2px; }
        .linea-marca { position: fixed; top: -10px; left: 0; right: 0; height: 3px; }
        .linea-marca table { width: 100%; border-collapse: collapse; }
        .linea-marca td { height: 3px; padding: 0; }

        /* ---------- Pie (se repite en cada hoja) ---------- */
        .pie { position: fixed; bottom: -58px; left: 0; right: 0; height: 46px; border-top: 1.5px solid {{ $c['primario'] }}; padding-top: 5px; font-size: 7.5px; color: {{ $c['texto_suave'] }}; }
        .pie table { width: 100%; border-collapse: collapse; }
        .pie td { padding: 0; vertical-align: top; }
        .pie .pagina { text-align: right; font-weight: bold; color: {{ $c['primario_fuerte'] }}; font-size: 8.5px; white-space: nowrap; width: 90px; }
        .pie .aviso { margin-top: 3px; font-style: italic; }

        /* ---------- Marca de agua ---------- */
        .marca-agua { position: fixed; top: 30%; left: 0; right: 0; text-align: center; opacity: {{ (float) $agua['opacidad'] }}; }
        .marca-agua img { width: {{ $aguaAncho }}px; }
        .marca-confidencial { position: fixed; top: 44%; left: 0; right: 0; text-align: center; font-size: 66px; font-weight: bold; color: {{ $c['rojo'] }}; opacity: .07; transform: rotate(-28deg); letter-spacing: 8px; }

        /* ---------- Bloque de control del documento ---------- */
        .control { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .control th { background: {{ $c['primario_suave'] }}; color: {{ $c['primario_fuerte'] }}; text-align: left; font-size: 7.5px; text-transform: uppercase; letter-spacing: .5px; padding: 5px 8px; border: 1px solid {{ $c['borde'] }}; width: 16%; font-weight: bold; }
        .control td { padding: 5px 8px; border: 1px solid {{ $c['borde'] }}; font-size: 9px; }
        .control .titulo-doc { font-size: 12px; font-weight: bold; color: {{ $c['primario_fuerte'] }}; }
        .clasificacion { padding: 2px 8px; border-radius: 3px; color: #fff; font-size: 8px; font-weight: bold; letter-spacing: .8px; }

        /* ---------- Títulos ---------- */
        h2 { font-size: 11px; color: {{ $c['primario_fuerte'] }}; margin: 16px 0 6px; padding: 0 0 3px 7px; border-bottom: 1px solid {{ $c['borde'] }}; border-left: 4px solid {{ $c['lima'] }}; text-transform: uppercase; letter-spacing: .5px; }
        .nota { font-size: 8px; color: {{ $c['texto_suave'] }}; margin: 4px 0 0; }

        /* ---------- Tablas de datos ---------- */
        table.datos { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.datos thead { display: table-header-group; } /* repite el encabezado en cada hoja */
        table.datos tr { page-break-inside: avoid; }
        table.datos th { background: {{ $c['primario'] }}; color: #fff; padding: 6px 7px; text-align: left; font-size: 8.5px; font-weight: bold; border: 1px solid {{ $c['primario_fuerte'] }}; }
        table.datos td { padding: 5px 7px; border: 1px solid {{ $c['borde'] }}; font-size: 8.8px; vertical-align: top; }
        table.datos tr.par td { background: {{ $c['zebra'] }}; }
        table.datos .centro { text-align: center; }
        table.datos .numero { text-align: right; white-space: nowrap; }
        table.datos .vacio { text-align: center; color: {{ $c['texto_suave'] }}; font-style: italic; padding: 14px; }

        /* ---------- Insignias ---------- */
        .insignia { padding: 1.5px 7px; border-radius: 8px; font-size: 7.5px; font-weight: bold; letter-spacing: .4px; text-transform: uppercase; white-space: nowrap; }

        /* ---------- Tarjetas de resumen ---------- */
        table.tarjetas { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin-bottom: 4px; }
        table.tarjetas td { border: 1px solid {{ $c['borde'] }}; padding: 8px 9px; vertical-align: top; background: #fff; }
        table.tarjetas .valor { font-size: 17px; font-weight: bold; line-height: 1.1; }
        table.tarjetas .etiqueta { font-size: 7.5px; color: {{ $c['texto_suave'] }}; text-transform: uppercase; letter-spacing: .4px; margin-top: 3px; }

        /* ---------- Firmas ---------- */
        table.firmas { width: 100%; border-collapse: separate; border-spacing: 18px 0; margin-top: 40px; page-break-inside: avoid; }
        table.firmas td { width: 33%; text-align: center; vertical-align: bottom; }
        table.firmas .rol { font-size: 7.5px; text-transform: uppercase; letter-spacing: .8px; color: {{ $c['primario_fuerte'] }}; font-weight: bold; padding-bottom: 34px; }
        table.firmas .linea { border-top: 1px solid {{ $c['tinta'] }}; padding-top: 4px; }
        table.firmas .nombre { font-size: 9px; font-weight: bold; }
        table.firmas .cargo { font-size: 7.5px; color: {{ $c['texto_suave'] }}; }
    </style>
</head>
<body>
    @if($agua['activa'] ?? true)
        <div class="marca-agua"><img src="{{ $documento['logo'] }}" alt=""></div>
    @endif
    @if($esConfidencial)
        <div class="marca-confidencial">CONFIDENCIAL</div>
    @endif

    <div class="encabezado">
        <table>
            <tr>
                <td class="logo"><img src="{{ $documento['logo'] }}" alt="{{ $marca['institucion'] ?? config('sgsi.reportes.institucion') }}"></td>
                <td class="institucion">
                    <div class="nombre">{{ config('sgsi.reportes.institucion') }}</div>
                    <div class="sistema">{{ config('sgsi.reportes.sistema') }}</div>
                    <div class="reporte">{{ $documento['titulo'] }}</div>
                </td>
                <td class="franja"><span class="franja-barra" style="background: {{ $c['primario'] }}"></span><span class="franja-barra" style="background: {{ $c['lima'] }}"></span><span class="franja-barra" style="background: {{ $tercerColor }}"></span></td>
            </tr>
        </table>
    </div>
    <div class="linea-marca">
        <table><tr>
            <td style="width: 50%; background: {{ $c['primario'] }}"></td>
            <td style="width: 30%; background: {{ $c['lima'] }}"></td>
            <td style="width: 20%; background: {{ $tercerColor }}"></td>
        </tr></table>
    </div>

    <div class="pie">
        <table>
            <tr>
                <td>
                    <strong>{{ $nombreCorto }}</strong> · Documento generado automáticamente — {{ config('sgsi.reportes.norma') }} · {{ $documento['codigo'] }} v{{ $documento['version'] }}
                    @if(!empty($marca['contacto']))<br>{{ $marca['contacto'] }}@endif
                    <div class="aviso">{{ $marca['pie'] ?? null ?: 'Información ' . ($esConfidencial ? 'confidencial' : 'de uso interno') . ' de ' . ($marca['institucion'] ?? 'la UPTex') . '. Prohibida su distribución o reproducción sin autorización del responsable del SGSI.' }}</div>
                </td>
                {{-- "Página X de Y" lo dibuja ReporteService al terminar de paginar. --}}
                <td class="pagina"></td>
            </tr>
        </table>
    </div>

    <table class="control">
        <tr>
            <th>Reporte</th>
            <td colspan="3" class="titulo-doc">{{ $documento['titulo'] }}</td>
        </tr>
        <tr>
            <th>Código</th>
            <td>{{ $documento['codigo'] }}</td>
            <th>Versión</th>
            <td>{{ $documento['version'] }}</td>
        </tr>
        <tr>
            <th>Generado</th>
            <td>{{ $documento['generado_el']->format(($marca['formato_fecha'] ?? 'd/m/Y') . ' H:i') }} h ({{ ($marca['zona_horaria'] ?? 'America/Mexico_City') === 'America/Mexico_City' ? 'hora del centro de México' : 'zona horaria ' . $marca['zona_horaria'] }})</td>
            <th>Clasificación</th>
            <td><span class="clasificacion" style="background: {{ $clasificacion['color'] }}">{{ $clasificacion['etiqueta'] }}</span></td>
        </tr>
        <tr>
            <th>Generado por</th>
            <td colspan="3">{{ $documento['generado_por']['nombre'] }} <span style="color: {{ $c['texto_suave'] }}">· {{ $documento['generado_por']['rol'] }}</span></td>
        </tr>
    </table>

    {{ $slot }}

    @if($documento['firmas'])
        <x-reportes.firmas :elaboro="$documento['generado_por']" />
    @endif
</body>
</html>
