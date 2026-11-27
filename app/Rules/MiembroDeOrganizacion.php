<?php

declare(strict_types=1);

namespace App\Rules;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoUsuario;
use App\Support\ContextoOrganizacion;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * La persona asignada (responsable, auditor…) debe tener una membresía ACTIVA en
 * la organización activa y la cuenta activa (multiempresa F3, diseño §16).
 * `usuarios` es global: no hay FK compuesta, así que esta regla es la garantía.
 * `$columna`: 'id' (valor numérico) o 'uuid'.
 */
final class MiembroDeOrganizacion implements ValidationRule
{
    public function __construct(private readonly string $columna = 'id')
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $esMiembro = DB::table('organizacion_membresias as m')
            ->join('usuarios as u', 'u.id', '=', 'm.usuario_id')
            ->where('m.organizacion_id', app(ContextoOrganizacion::class)->exigir()->id)
            ->where('m.estado', EstadoMembresia::Activa->value)
            ->where('u.estado', EstadoUsuario::Activo->value)
            ->whereNull('u.deleted_at')
            ->where('u.' . $this->columna, $value)
            ->exists();
        if (!$esMiembro) {
            $fail('La persona seleccionada en :attribute no es miembro activo de esta organización.');
        }
    }
}
