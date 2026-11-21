@php
    $c = config('sgsi.reportes.colores');
    // Criticidad = máximo de C/I/D (escala 1–5).
    $nivelCriticidad = fn (?int $v) => match (true) {
        $v === null => 'neutro', $v >= 5 => 'critico', $v === 4 => 'alto', $v === 3 => 'medio', default => 'bajo',
    };
    $altos = $activos->filter(fn ($a) => ($a->criticidad_calculada ?? 0) >= 4)->count();
@endphp
<x-reportes.layouts.base :documento="$documento">
    <h2>Resumen</h2>
    <x-reportes.tarjetas :tarjetas="[
        ['etiqueta' => 'Activos registrados', 'valor' => $activos->count()],
        ['etiqueta' => 'Departamentos', 'valor' => $activos->pluck('departamento_id')->unique()->count(), 'color' => $c['lima']],
        ['etiqueta' => 'Criticidad alta o crítica', 'valor' => $altos, 'color' => $c['rojo']],
        ['etiqueta' => 'Sin responsable asignado', 'valor' => $activos->whereNull('responsable_id')->count(), 'color' => $c['gris']],
    ]" />

    <h2>Inventario de activos</h2>
    <table class="datos">
        <thead>
        <tr>
            <th style="width: 4%">#</th>
            <th>Nombre</th>
            <th style="width: 14%">Tipo</th>
            <th style="width: 20%">Departamento</th>
            <th style="width: 13%" class="centro">Criticidad</th>
            <th style="width: 20%">Responsable</th>
        </tr>
        </thead>
        <tbody>
        @forelse($activos as $activo)
            <tr class="{{ $loop->even ? 'par' : '' }}">
                <td class="numero">{{ $loop->iteration }}</td>
                <td><strong>{{ $activo->nombre }}</strong></td>
                <td>{{ $activo->tipo->value }}</td>
                <td>{{ $activo->departamento?->nombre ?? '—' }}</td>
                <td class="centro"><x-reportes.insignia :valor="$nivelCriticidad($activo->criticidad_calculada)" :texto="$activo->criticidad_calculada ?? '—'" /></td>
                <td>{{ $activo->responsable->nombre ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="vacio">No hay activos que coincidan con los filtros.</td></tr>
        @endforelse
        </tbody>
    </table>
    <p class="nota">Criticidad (escala 1–5) = valor más alto de Confidencialidad, Integridad y Disponibilidad.</p>
</x-reportes.layouts.base>
