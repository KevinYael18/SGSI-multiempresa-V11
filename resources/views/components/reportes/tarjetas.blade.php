{{-- Fila de indicadores clave. $tarjetas = [['etiqueta' => '', 'valor' => '', 'color' => '#hex' (opcional)], …] --}}
@props(['tarjetas'])
@php $primario = config('sgsi.reportes.colores.primario'); @endphp
<table class="tarjetas">
    <tr>
        @foreach($tarjetas as $tarjeta)
            <td style="border-top: 3px solid {{ $tarjeta['color'] ?? $primario }}">
                <div class="valor" style="color: {{ $tarjeta['color'] ?? config('sgsi.reportes.colores.tinta') }}">{{ $tarjeta['valor'] }}</div>
                <div class="etiqueta">{{ $tarjeta['etiqueta'] }}</div>
            </td>
        @endforeach
    </tr>
</table>
