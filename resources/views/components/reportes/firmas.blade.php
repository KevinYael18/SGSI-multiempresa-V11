{{-- Bloque de firmas Elaboró / Revisó / Aprobó. "Elaboró" es quien generó el reporte. --}}
@props(['elaboro'])
<table class="firmas">
    <tr>
        <td>
            <div class="rol">Elaboró</div>
            <div class="linea">
                <div class="nombre">{{ $elaboro['nombre'] }}</div>
                <div class="cargo">{{ $elaboro['rol'] }}</div>
            </div>
        </td>
        <td>
            <div class="rol">Revisó</div>
            <div class="linea">
                <div class="nombre">&nbsp;</div>
                <div class="cargo">Responsable de Seguridad de la Información</div>
            </div>
        </td>
        <td>
            <div class="rol">Aprobó</div>
            <div class="linea">
                <div class="nombre">&nbsp;</div>
                <div class="cargo">Comité del SGSI / Dirección</div>
            </div>
        </td>
    </tr>
</table>
