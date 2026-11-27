<?php

declare(strict_types=1);

namespace App\Jobs\Concerns;

use App\Jobs\Middleware\RestablecerContextoOrganizacional;
use App\Support\ContextoOrganizacion;

/**
 * Jobs que trabajan con datos de UNA organización (multiempresa F3, ADR-11).
 *
 * Al despachar se guarda la organización activa (o la indicada). Al ejecutar,
 * el job middleware la restablece, revalida que siga operable y la limpia al
 * terminar: sin contexto residual entre jobs del mismo worker (JOB-04).
 */
trait ConContextoOrganizacional
{
    public ?int $organizacionId = null;

    public function enOrganizacion(int $organizacionId): static
    {
        $this->organizacionId = $organizacionId;

        return $this;
    }

    public function capturarOrganizacion(): void
    {
        $this->organizacionId ??= app(ContextoOrganizacion::class)->id();
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new RestablecerContextoOrganizacional()];
    }
}
