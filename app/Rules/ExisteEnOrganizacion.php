<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\ContextoOrganizacion;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * `exists:` acotado a la organización activa (multiempresa F3, diseño §12).
 * Un id de otra organización no existe (mismo mensaje que un id inexistente).
 * `$permitirGlobales`: para tablas mixtas, acepta también los registros globales.
 */
final class ExisteEnOrganizacion implements ValidationRule
{
    public function __construct(private readonly string $tabla, private readonly string $columna = 'id', private readonly bool $permitirGlobales = false)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $organizacionId = app(ContextoOrganizacion::class)->exigir()->id;
        $existe = DB::table($this->tabla)->where($this->columna, $value)
            ->where(fn ($q) => $this->permitirGlobales
                ? $q->where('organizacion_id', $organizacionId)->orWhereNull('organizacion_id')
                : $q->where('organizacion_id', $organizacionId))
            ->exists();
        if (!$existe) {
            $fail('El valor seleccionado en :attribute no es válido.');
        }
    }
}
