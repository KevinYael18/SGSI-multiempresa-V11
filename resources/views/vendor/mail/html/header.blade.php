{{--
    Encabezado de las notificaciones del SGSI (plantilla Markdown de Laravel).
    Identidad: MarcaService::paraCorreo().
      - Identidad inicial (UPTex): logotipo tipográfico con los colores
        institucionales, ligero y visible en todo cliente (sin imágenes).
      - Marca propia: logo por URL pública HTTPS absoluta (las plantillas
        Markdown no tienen acceso al mensaje para incrustarlo como CID) y,
        si el cliente bloquea imágenes, el nombre de la organización como texto
        alternativo. Nunca se usa data: URI (Gmail recorta >102 KB y la bloquea).
--}}
@props(['url'])
@php($m = app(\App\Services\Marca\MarcaService::class)->paraCorreo())
<tr>
<td class="header" style="padding: 26px 0 18px; text-align: center;">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
@if ($m['personalizada'] && $m['logo_url'] && str_starts_with($m['logo_url'], 'https://'))
<img src="{{ $m['logo_url'] }}" width="200" alt="{{ $m['nombre'] }}" style="display: inline-block; width: 200px; max-width: 200px; height: auto; border: 0; outline: none; text-decoration: none; font-family: 'Segoe UI', Arial, Helvetica, sans-serif; font-size: 22px; font-weight: 800; color: {{ $m['primario'] }};">
@elseif ($m['personalizada'])
<span style="font-family: 'Segoe UI', Arial, Helvetica, sans-serif; font-size: 26px; line-height: 30px; font-weight: 800; letter-spacing: -0.5px; color: {{ $m['primario'] }};">{{ $m['nombre_corto'] }}</span>
@else
<span style="font-family: 'Segoe UI', Arial, Helvetica, sans-serif; font-size: 30px; line-height: 32px; font-weight: 800; letter-spacing: -1px;"><span style="color: #0A7A3D;">U</span><span style="color: #7AB51D;">P</span><span style="color: #C8102E;">T</span><span style="color: #8C959B;">ex</span></span>
@endif
<br>
<span style="display: inline-block; margin-top: 8px; font-family: 'Segoe UI', Arial, Helvetica, sans-serif; font-size: 11px; line-height: 14px; font-weight: 700; letter-spacing: 1.6px; text-transform: uppercase; color: {{ $m['primario'] }};">{{ $m['nombre_corto'] }} · {{ $m['nombre'] }}</span>
</a>
</td>
</tr>
