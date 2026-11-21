@php
    $c = config('sgsi.reportes.colores');
    $n = config('sgsi.reportes.colores_nivel');
    $porNivel = $riesgos->groupBy(fn ($r) => $r->nivel_calculado?->value ?? 'sin_nivel')->map->count();
@endphp
<x-reportes.layouts.base :documento="$documento">
    <h2>Resumen</h2>
    <x-reportes.tarjetas :tarjetas="[
        ['etiqueta' => 'Riesgos evaluados', 'valor' => $riesgos->count()],
        ['etiqueta' => 'Nivel crítico', 'valor' => $porNivel['critico'] ?? 0, 'color' => $n['critico']],
        ['etiqueta' => 'Nivel alto', 'valor' => $porNivel['alto'] ?? 0, 'color' => $n['alto']],
        ['etiqueta' => 'Nivel medio', 'valor' => $porNivel['medio'] ?? 0, 'color' => $n['medio']],
        ['etiqueta' => 'Nivel bajo', 'valor' => $porNivel['bajo'] ?? 0, 'color' => $n['bajo']],
        ['etiqueta' => 'Sin tratamiento definido', 'valor' => $riesgos->whereNull('tipo_tratamiento')->count(), 'color' => $c['gris']],
    ]" />

    <h2>Matriz de riesgos</h2>
    <table class="datos">
        <thead>
        <tr>
            <th style="width: 4%">#</th>
            <th style="width: 22%">Activo</th>
            <th>Amenaza</th>
            <th>Vulnerabilidad</th>
            <th style="width: 10%" class="centro">Nivel</th>
            <th style="width: 13%">Tratamiento</th>
        </tr>
        </thead>
        <tbody>
        @forelse($riesgos as $riesgo)
            <tr class="{{ $loop->even ? 'par' : '' }}">
                <td class="numero">{{ $loop->iteration }}</td>
                <td><strong>{{ $riesgo->activo?->nombre ?? '—' }}</strong></td>
                <td>{{ $riesgo->amenaza?->nombre ?? '—' }}</td>
                <td>{{ $riesgo->vulnerabilidad?->nombre ?? '—' }}</td>
                <td class="centro"><x-reportes.insignia :valor="$riesgo->nivel_calculado?->value ?? 'neutro'" :texto="$riesgo->nivel_calculado ? null : 'sin nivel'" /></td>
                <td>{{ $riesgo->tipo_tratamiento ? ucfirst($riesgo->tipo_tratamiento->value) : 'Sin definir' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="vacio">No hay riesgos que coincidan con los filtros.</td></tr>
        @endforelse
        </tbody>
    </table>
</x-reportes.layouts.base>
