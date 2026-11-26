<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\Marca\GeneradorPaleta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Ajustes de color, preset y marca de agua (borrador o vista previa). */
class EditarMarcaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('gestionar-configuracion');
    }

    public function rules(): array
    {
        $hex = ['regex:/^#[0-9a-fA-F]{6}$/'];

        return [
            'colores' => ['sometimes', 'array:primario,secundario,acento'],
            'colores.primario' => ['sometimes', 'required', 'string', ...$hex],
            'colores.secundario' => ['sometimes', 'required', 'string', ...$hex],
            'colores.acento' => ['sometimes', 'required', 'string', ...$hex],
            'preset' => ['sometimes', 'required', Rule::in(array_keys(GeneradorPaleta::PRESETS))],
            'marca_agua' => ['sometimes', 'array:opacidad,tamano'],
            'marca_agua.opacidad' => ['sometimes', 'numeric', 'between:0.02,0.2'],
            'marca_agua.tamano' => ['sometimes', 'integer', 'between:20,80'],
        ];
    }

    public function messages(): array
    {
        return ['colores.*.regex' => 'Usa un color hexadecimal de 6 dígitos, por ejemplo #0A7A3D.'];
    }
}
