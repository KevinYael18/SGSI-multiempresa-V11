<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\ContextoOrganizacion;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * `unique:` acotado a la organización activa (multiempresa F3, ADR-08): dos
 * organizaciones pueden usar la misma clave y un duplicado ajeno no se revela.
 */
final class UnicoEnOrganizacion implements ValidationRule
{
    public function __construct(
        private readonly string $tabla,
        private readonly string $columna,
        private readonly mixed $ignorarId = null,
        private readonly string $columnaId = 'id',
    ) {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $consulta = DB::table($this->tabla)->where('organizacion_id', app(ContextoOrganizacion::class)->exigir()->id)
            ->where($this->columna, $value);
        if ($this->ignorarId !== null) {
            $consulta->where($this->columnaId, '<>', $this->ignorarId);
        }
        if ($consulta->exists()) {
            $fail('El valor de :attribute ya está en uso en esta organización.');
        }
    }
}
