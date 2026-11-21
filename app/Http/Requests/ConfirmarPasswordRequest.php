<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Validator;

/**
 * Re-autenticación con la contraseña actual antes de una acción sensible de
 * la propia cuenta (activar/desactivar 2FA, regenerar códigos de recuperación):
 * una sesión robada o un equipo desbloqueado no bastan para cambiarlas.
 */
class ConfirmarPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['password' => ['required', 'string', 'max:255']];
    }

    /** Se verifica contra `password_hash` (la regla `current_password` busca una columna `password`). */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $password = (string) $this->input('password', '');
                if ($password !== '' && !Hash::check($password, $this->user()->getAuthPassword())) {
                    $validator->errors()->add('password', 'La contraseña no es correcta.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return ['password.required' => 'Escribe tu contraseña actual para continuar.'];
    }
}
