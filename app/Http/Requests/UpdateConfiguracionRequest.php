<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateConfiguracionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('gestionar-configuracion');
    }

    public function rules(): array
    {
        $reglas = [
            'valores' => ['required', 'array'],
            'valores.*' => ['required', 'string', 'max:2000'],
        ];
        // Parámetros que el sistema usa: entero dentro de sus límites. Los de
        // seguridad no pueden bajar del valor original (se endurecen, no se debilitan).
        foreach (\App\Support\ParametrosSistema::LIMITES as $clave => $l) {
            $reglas["valores.{$clave}"] = ['sometimes', 'required', 'integer', "between:{$l['min']},{$l['max']}"];
        }

        return $reglas;
    }

    public function messages(): array
    {
        return [
            'valores.dias_bloqueo_login_fallido.between' => 'El bloqueo tras intentos fallidos debe durar entre 15 y 1440 minutos (no se permite debilitar esta protección).',
        ];
    }
}