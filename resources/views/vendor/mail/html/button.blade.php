{{--
    Botón de las notificaciones. «primary» usa el color de la organización
    (MarcaService) con estilos EN LÍNEA (Gmail y Outlook ignoran <style>);
    «success» y «error» conservan su color semántico del tema de Laravel.
--}}
@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
@php
    $m = app(\App\Services\Marca\MarcaService::class)->paraCorreo();
    $estilo = $color === 'primary'
        ? "background-color: {$m['primario']}; border-bottom: 8px solid {$m['primario']}; border-left: 18px solid {$m['primario']}; border-right: 18px solid {$m['primario']}; border-top: 8px solid {$m['primario']}; color: {$m['texto_boton']};"
        : '';
@endphp
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td @if($estilo) bgcolor="{{ $m['primario'] }}" @endif>
<a href="{{ $url }}" class="button button-{{ $color }}" target="_blank" rel="noopener" @if($estilo) style="{{ $estilo }}" @endif>{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
