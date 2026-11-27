<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Support\ContextoOrganizacion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Multiempresa F7 (P-4, PD-01): elimina la IP de origen de los eventos con más
 * de `sgsi.retencion_ip_meses` meses (12). Solo toca `activity_log_red`;
 * `activity_log` es inmutable y queda intacto (IP-03).
 */
class PurgarIpBitacoraCommand extends Command
{
    protected $signature = 'sgsi:purgar-ip-bitacora {--simular}';

    protected $description = 'Purga la IP de origen de la bitácora vencida su retención (12 meses).';

    public function handle(ContextoOrganizacion $contexto): int
    {
        $meses = max(1, (int) config('sgsi.retencion_ip_meses', 12));
        $limite = now()->subMonthsNoOverflow($meses);
        $consulta = DB::table('activity_log_red')->where('created_at', '<', $limite);
        $total = (clone $consulta)->count();

        if (!$this->option('simular') && $total > 0) {
            $consulta->delete();
            $contexto->comoPlataforma(fn () => ActivityLog::registrar([
                'entidad' => 'activity_log_red', 'entidad_id' => 0, 'usuario_id' => null, 'accion' => 'delete',
                'cambios' => ['evento' => 'ip_bitacora_purgada', 'filas' => $total, 'anteriores_a' => $limite->toIso8601String(), 'retencion_meses' => $meses],
                'created_at' => now(),
            ]));
        }
        $this->info(($this->option('simular') ? '[simulación] ' : '') . "IP purgadas: {$total} (anteriores a {$limite->toDateString()}, retención {$meses} meses).");

        return self::SUCCESS;
    }
}
