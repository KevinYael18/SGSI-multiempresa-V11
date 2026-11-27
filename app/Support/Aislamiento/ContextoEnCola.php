<?php

declare(strict_types=1);

namespace App\Support\Aislamiento;

use App\Models\Organizacion;
use App\Support\ContextoOrganizacion;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/**
 * Propaga la organización activa a TODO trabajo en cola (listeners ShouldQueue,
 * notificaciones, jobs) — multiempresa F5, diseño §13.4, §24.
 *
 * - Al despachar: el payload guarda `sgsi_organizacion_id` (el del servidor).
 * - Al procesar: se fija esa organización si existe y es operable; si no, el job
 *   corre SIN contexto y cualquier acceso a datos organizacionales falla
 *   (fail-closed: nunca se adivina ni se usa otra organización).
 * - Al terminar (bien o mal) se restaura el contexto anterior (pila), de modo
 *   que la cola `sync` no altera la petición que la despachó y el siguiente job
 *   de un worker no hereda el contexto (JOB-04).
 */
final class ContextoEnCola
{
    public const CLAVE = 'sgsi_organizacion_id';

    /** Contexto previo de cada job en curso, por instancia (un fallo dispara 2 eventos). @var array<int, array{0: ?Organizacion, 1: mixed}> */
    private static array $previos = [];

    /** ¿Se está ejecutando un trabajo en cola? (origen `job` de la bitácora, F7). */
    public static function enJob(): bool
    {
        return self::$previos !== [];
    }

    public static function registrar(): void
    {
        Queue::createPayloadUsing(function () {
            $id = app(ContextoOrganizacion::class)->id();

            return $id !== null ? [self::CLAVE => $id] : [];
        });

        Event::listen(JobProcessing::class, function (JobProcessing $e) {
            $ctx = app(ContextoOrganizacion::class);
            self::$previos[spl_object_id($e->job)] = [$ctx->organizacion(), $ctx->membresia()];
            $ctx->limpiar();
            $id = $e->job->payload()[self::CLAVE] ?? null;
            if ($id === null) {
                return;
            }
            $organizacion = Organizacion::query()->find($id);
            if ($organizacion === null || !$organizacion->esOperable()) {
                Log::warning('Job sin contexto: organización ausente o no operable.', ['job' => $e->job->resolveName(), 'organizacion_id' => $id]);

                return;
            }
            $ctx->establecer($organizacion);
        });

        $restaurar = function (JobProcessed|JobFailed|JobExceptionOccurred $e) {
            $clave = spl_object_id($e->job);
            if (!array_key_exists($clave, self::$previos)) {
                return; // ya restaurado (excepción + fallo del mismo job)
            }
            [$organizacion, $membresia] = self::$previos[$clave];
            unset(self::$previos[$clave]);
            $ctx = app(ContextoOrganizacion::class);
            $ctx->limpiar();
            if ($organizacion !== null) {
                $ctx->establecer($organizacion, $membresia);
            }
        };
        Event::listen(JobProcessed::class, $restaurar);
        Event::listen(JobFailed::class, $restaurar);
        Event::listen(JobExceptionOccurred::class, $restaurar);
    }
}
