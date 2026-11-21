@php
    $c = config('sgsi.reportes.colores');
    $n = config('sgsi.reportes.colores_nivel');
    $maxMes = max(1, ...array_values($indicadores['incidentes_por_mes'] ?: [0]));
@endphp
<x-reportes.layouts.base :documento="$documento">
    <h2>Indicadores clave</h2>
    <x-reportes.tarjetas :tarjetas="[
        ['etiqueta' => 'Cumplimiento ISO/IEC 27001:2022', 'valor' => $indicadores['indice_cumplimiento'] . '%'],
        ['etiqueta' => 'Riesgos en nivel crítico', 'valor' => $indicadores['riesgos_criticos'], 'color' => $c['rojo']],
        ['etiqueta' => 'Incidentes abiertos', 'valor' => $indicadores['incidentes_abiertos'], 'color' => $n['alto']],
        ['etiqueta' => 'Controles del Anexo A implementados', 'valor' => $indicadores['controles_implementados'] . ' / ' . $indicadores['controles_totales'], 'color' => $c['lima']],
    ]" />

    <h2>Incidentes reportados por mes</h2>
    <table class="datos">
        <thead>
        <tr>
            <th style="width: 20%">Mes</th>
            <th style="width: 14%" class="numero">Incidentes</th>
            <th>Tendencia</th>
        </tr>
        </thead>
        <tbody>
        @foreach($indicadores['incidentes_por_mes'] as $mes => $total)
            <tr class="{{ $loop->even ? 'par' : '' }}">
                <td>{{ $mes }}</td>
                <td class="numero">{{ $total }}</td>
                <td>@if($total > 0)<div style="height: 8px; width: {{ round($total / $maxMes * 100) }}%; background: {{ $c['primario'] }}"></div>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <h2>Riesgos por nivel</h2>
    <table class="datos">
        <thead>
        <tr>
            <th style="width: 20%">Nivel de riesgo</th>
            <th style="width: 14%" class="numero">Cantidad</th>
            <th>Distribución</th>
        </tr>
        </thead>
        <tbody>
        @php $totalRiesgos = max(1, array_sum($indicadores['riesgos_por_nivel'])); @endphp
        @foreach($indicadores['riesgos_por_nivel'] as $nivel => $total)
            <tr class="{{ $loop->even ? 'par' : '' }}">
                <td><x-reportes.insignia :valor="$nivel" /></td>
                <td class="numero">{{ $total }}</td>
                <td>@if($total > 0)<div style="height: 8px; width: {{ round($total / $totalRiesgos * 100) }}%; background: {{ $n[$nivel] ?? $c['gris'] }}"></div>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</x-reportes.layouts.base>
