@php $c = config('sgsi.reportes.colores'); @endphp
<x-reportes.layouts.base :documento="$documento">
    <h2>Resumen</h2>
    <x-reportes.tarjetas :tarjetas="[
        ['etiqueta' => 'Eventos registrados', 'valor' => $registros->count()],
        ['etiqueta' => 'Usuarios distintos', 'valor' => $registros->pluck('usuario_id')->filter()->unique()->count(), 'color' => $c['lima']],
        ['etiqueta' => 'Entidades afectadas', 'valor' => $registros->pluck('entidad')->unique()->count(), 'color' => $c['gris']],
        ['etiqueta' => 'Periodo', 'valor' => $registros->isEmpty() ? '—' : $registros->min('created_at')->format('d/m/Y') . ' – ' . $registros->max('created_at')->format('d/m/Y'), 'color' => $c['rojo']],
    ]" />

    <h2>Registro de eventos</h2>
    <table class="datos">
        <thead>
        <tr>
            <th style="width: 15%">Fecha</th>
            <th style="width: 30%">Entidad</th>
            <th>Acción</th>
            <th style="width: 25%">Usuario</th>
        </tr>
        </thead>
        <tbody>
        @forelse($registros as $r)
            <tr class="{{ $loop->even ? 'par' : '' }}">
                <td class="numero" style="text-align: left">{{ $r->created_at->format('d/m/Y H:i') }}</td>
                <td>{{ $r->entidad }} <span style="color: {{ $c['texto_suave'] }}">#{{ $r->entidad_id }}</span></td>
                <td>{{ $r->accion }}</td>
                <td>{{ $r->usuario?->nombre ?? 'Sistema' }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="vacio">No hay eventos que coincidan con los filtros.</td></tr>
        @endforelse
        </tbody>
    </table>
</x-reportes.layouts.base>
