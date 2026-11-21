{{-- Insignia de color por nivel/estado (critico, alto, abierto, cerrado…). Colores en config('sgsi.reportes.insignias'). --}}
@props(['valor', 'texto' => null])
@php
    $clave = strtolower((string) $valor);
    [$color, $fondo] = config('sgsi.reportes.insignias.' . $clave) ?? config('sgsi.reportes.insignias.neutro');
    $etiqueta = $texto ?? str_replace('_', ' ', $clave === 'critico' ? 'crítico' : $clave);
@endphp
<span class="insignia" style="color: {{ $color }}; background: {{ $fondo }}">{{ $etiqueta }}</span>
