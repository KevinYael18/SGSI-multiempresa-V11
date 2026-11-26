<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Organizacion\OrganizacionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Datos institucionales: solo administradores; solo campos conocidos (sin claves arbitrarias). */
class ActualizarOrganizacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('gestionar-configuracion');
    }

    public function rules(): array
    {
        $prefs = [];
        foreach (OrganizacionService::PREFERENCIAS as $clave => $def) {
            $prefs["preferencias.{$clave}"] = $def['tipo'] === 'booleano'
                ? ['sometimes', 'boolean']
                : ['sometimes', 'nullable', 'string', 'max:' . $def['max']];
        }

        return [
            'nombre' => ['sometimes', 'required', 'string', 'max:160'],
            'nombre_comercial' => ['sometimes', 'nullable', 'string', 'max:160'],
            'nombre_sistema' => ['sometimes', 'required', 'string', 'max:120'],
            'nombre_corto' => ['sometimes', 'required', 'string', 'max:40'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'tipo' => ['sometimes', 'required', Rule::in(array_keys(OrganizacionService::TIPOS))],
            'sector' => ['sometimes', 'nullable', 'string', 'max:80'],
            'correo' => ['sometimes', 'nullable', 'email:rfc', 'max:160'],
            'telefono' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[0-9+()\-\s.ext]{6,40}$/i'],
            'direccion' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sitio_web' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'responsable_seguridad_id' => ['sometimes', 'nullable', 'integer', Rule::exists('usuarios', 'id')->where('estado', 'activo')],
            'responsable_sgsi_id' => ['sometimes', 'nullable', 'integer', Rule::exists('usuarios', 'id')->where('estado', 'activo')],
            'zona_horaria' => ['sometimes', 'required', 'timezone:all'],
            'formato_fecha' => ['sometimes', 'required', Rule::in(array_keys(OrganizacionService::FORMATOS_FECHA))],
            'preferencias' => ['sometimes', 'array:' . implode(',', array_keys(OrganizacionService::PREFERENCIAS))],
            ...$prefs,
        ];
    }

    public function messages(): array
    {
        return ['sitio_web.url' => 'El sitio web debe ser una dirección https:// válida.', 'preferencias.array' => 'Hay preferencias no reconocidas.'];
    }
}
