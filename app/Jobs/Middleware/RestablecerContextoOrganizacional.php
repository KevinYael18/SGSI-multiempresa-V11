<?php

declare(strict_types=1);

namespace App\Jobs\Middleware;

use App\Models\Organizacion;
use App\Support\ContextoOrganizacion;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * Job middleware (multiempresa F3, diseño §13.4, §24):
 * - sin organización guardada → el job se descarta con registro (fail-closed);
 * - organización inexistente o no operable (suspendida…) → se descarta (JOB-02);
 * - si no, se ejecuta DENTRO de su organización y el contexto se restaura en
 *   `finally` (JOB-04: el siguiente job del worker no ve el contexto anterior).
 */
final class RestablecerContextoOrganizacional
{
    public function handle(object $job, Closure $next): mixed
    {
        $id = $job->organizacionId ?? null;
        $organizacion = $id !== null ? Organizacion::query()->find($id) : null;

        if ($organizacion === null || !$organizacion->esOperable()) {
            Log::warning('Job descartado: organización ausente o no operable.', [
                'job' => $job::class, 'organizacion_id' => $id, 'estado' => $organizacion?->estado?->value,
            ]);
            if (method_exists($job, 'delete')) {
                $job->delete();
            }

            return null;
        }

        return app(ContextoOrganizacion::class)->ejecutarEn($organizacion, fn () => $next($job));
    }
}
