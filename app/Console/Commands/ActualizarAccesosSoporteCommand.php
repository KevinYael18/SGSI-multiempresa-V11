<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Plataforma\AccesoSoporteService;
use Illuminate\Console\Command;

/**
 * Multiempresa F9b: caduca aprobaciones no usadas en 24 h (PD-04) y marca
 * expirados los accesos vencidos, notificando a la organización. La expiración
 * NO depende de esta tarea: cada petición la aplica (diseño §30.1).
 */
class ActualizarAccesosSoporteCommand extends Command
{
    protected $signature = 'sgsi:accesos-soporte';

    protected $description = 'Actualiza el estado de los accesos de soporte (caducados y expirados).';

    public function handle(AccesoSoporteService $servicio): int
    {
        $r = $servicio->actualizarEstados();
        $this->info("Caducados: {$r['caducados']} · expirados: {$r['expirados']}");

        return self::SUCCESS;
    }
}
