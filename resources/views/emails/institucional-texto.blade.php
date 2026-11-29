{{-- Versión de TEXTO PLANO del correo institucional. Se usa {!! !!} porque aquí no hay
     HTML: escapar convertiría el "&" de los enlaces en "&amp;" y los rompería. --}}
@php
    $sistema = $marca['nombre_corto'];
    $institucion = $marca['nombre'];
    $sitioWeb = (string) ($marca['sitio_web'] ?? '');
    $plano = fn (string $t) => str_replace('**', '', $t);
@endphp
{!! mb_strtoupper($institucion, 'UTF-8') !!}
{!! $sistema !!} · Sistema de Gestión de Seguridad de la Información
============================================================

@if ($categoria !== '')
{!! mb_strtoupper($categoria, 'UTF-8') !!}
@endif
{!! mb_strtoupper($titulo, 'UTF-8') !!}

@if ($saludo)
{!! $saludo !!}

@endif
@foreach ($parrafos as $p)
{!! $plano($p) !!}

@endforeach
@if ($boton)
{!! $boton['texto'] !!}:
{!! $boton['url'] !!}

@endif
@foreach ($datos as $etq => $valor)
- {!! $etq !!}: {!! $valor !!}
@endforeach
@if ($nota !== '')
{!! $nota !!}
@endif
@if ($aviso)

{!! mb_strtoupper($aviso['titulo'], 'UTF-8') !!}
@foreach ($aviso['lineas'] as $linea)
{!! $plano($linea) !!}
@endforeach
@endif
@foreach ($notasFinales as $n)

{!! $plano($n) !!}
@endforeach

------------------------------------------------------------
{!! $institucion !!}
{!! $sistema !!} · Sistema de Gestión de Seguridad de la Información · ISO/IEC 27001:2022
@if ($sitioWeb !== '')
{!! $sitioWeb !!}
@endif

Aviso de confidencialidad: {!! $confidencialidad !!}
Este es un mensaje automático del sistema; por favor, no respondas a este correo.
© {{ now()->year }} {!! $institucion !!}.
