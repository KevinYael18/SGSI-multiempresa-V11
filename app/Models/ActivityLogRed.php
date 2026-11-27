<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * IP de origen de un evento de la bitácora (multiempresa F7, P-4, diseño §25.1).
 * Tabla aparte porque `activity_log` es inmutable y la IP es un dato personal
 * con retención limitada (PD-01: 12 meses, `sgsi:purgar-ip-bitacora`).
 */
class ActivityLogRed extends Model
{
    protected $table = 'activity_log_red';

    protected $primaryKey = 'activity_log_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $casts = ['created_at' => 'datetime'];
}
