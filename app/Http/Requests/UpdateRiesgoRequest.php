<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRiesgoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('riesgo'));
    }

    public function rules(): array
    {
        return [
            'activo_id' => ['sometimes', new \App\Rules\ExisteEnOrganizacion('activos')],
            'amenaza_id' => ['sometimes', new \App\Rules\ExisteEnOrganizacion('amenazas', 'id', true)],
            'vulnerabilidad_id' => ['sometimes', new \App\Rules\ExisteEnOrganizacion('vulnerabilidades', 'id', true)],
            'probabilidad' => ['sometimes', 'integer', 'between:1,5'],
            'impacto' => ['sometimes', 'integer', 'between:1,5'],
            'tipo_tratamiento' => ['sometimes', 'nullable', 'in:mitigar,transferir,evitar,aceptar'],
            'probabilidad_residual' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
            'impacto_residual' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
            'fecha_revision' => ['sometimes', 'nullable', 'date'],
        ];
    }
}