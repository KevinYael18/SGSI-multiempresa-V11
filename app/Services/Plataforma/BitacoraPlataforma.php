<?php

declare(strict_types=1);

namespace App\Services\Plataforma;

use App\Models\ActivityLog;
use App\Models\Organizacion;
use App\Support\ContextoOrganizacion;

/**
 * Bitácora de PLATAFORMA (organizacion_id NULL): solo metadatos del evento
 * (nunca correos ni datos de cuentas). La usan los servicios que, fuera del
 * Centro de Control, producen un hecho que la plataforma debe conocer.
 */
final class BitacoraPlataforma
{
    public function __construct(private readonly ContextoOrganizacion $contexto)
    {
    }

    public function organizacion(Organizacion $organizacion, ?int $usuarioId, string $evento): void
    {
        $this->contexto->comoPlataforma(fn () => ActivityLog::registrar([
            'entidad' => 'organizaciones', 'entidad_id' => $organizacion->id, 'usuario_id' => $usuarioId, 'accion' => 'update',
            'cambios' => ['evento' => $evento, 'organizacion' => $organizacion->uuid], 'created_at' => now(),
        ]));
    }
}
