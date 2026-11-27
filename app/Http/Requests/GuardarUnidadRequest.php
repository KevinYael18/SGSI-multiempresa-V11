<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Departamento;
use App\Services\Organizacion\OrganizacionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Alta o edición de una unidad de la estructura organizacional (tabla departamentos). */
class GuardarUnidadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('gestionar-configuracion');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('clave'))) {
            $this->merge(['clave' => strtoupper(trim($this->input('clave')))]);
        }
    }

    public function rules(): array
    {
        /** @var Departamento|null $unidad */
        $unidad = $this->route('departamento');
        $requerido = $unidad ? 'sometimes' : 'required';

        return [
            'clave' => [$requerido, 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/', Rule::unique('departamentos', 'clave')->where('organizacion_id', app(\App\Support\ContextoOrganizacion::class)->id())->ignore($unidad?->id)],
            'nombre' => [$requerido, 'string', 'max:120'],
            'tipo_unidad' => ['sometimes', 'nullable', Rule::in(array_keys(OrganizacionService::TIPOS_UNIDAD))],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:255'],
            'parent_id' => ['sometimes', 'nullable', 'integer', new \App\Rules\ExisteEnOrganizacion('departamentos')],
            'activo' => ['sometimes', 'boolean'],
            'orden' => ['sometimes', 'integer', 'between:0,9999'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $unidad = $this->route('departamento');
            $padre = $this->input('parent_id');
            if ($unidad === null || $padre === null) {
                return;
            }
            // Evita ciclos: la unidad no puede depender de sí misma ni de una subunidad suya.
            $actual = (int) $padre;
            for ($i = 0; $i < 50 && $actual; $i++) {
                if ($actual === $unidad->id) {
                    $v->errors()->add('parent_id', 'Una unidad no puede depender de sí misma ni de una de sus subunidades.');

                    return;
                }
                $actual = (int) Departamento::query()->whereKey($actual)->value('parent_id');
            }
        }];
    }

    public function messages(): array
    {
        return ['clave.regex' => 'La clave solo admite letras, números, guion y guion bajo (p. ej. TI, DIR-ACAD).'];
    }
}
