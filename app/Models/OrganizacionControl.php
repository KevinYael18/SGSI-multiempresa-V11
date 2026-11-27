<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Estado de implementación de un control ISO 27002 en UNA organización
 * (multiempresa F5, MT-09). El catálogo `controles_iso` es global; el estado es
 * de cada organización. Sin fila = «no_implementado».
 */
class OrganizacionControl extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'organizacion_controles';

    protected $fillable = ['control_id', 'estado_implementacion', 'justificacion', 'responsable_id', 'actualizado_por'];

    public function control(): BelongsTo
    {
        return $this->belongsTo(ControlIso::class, 'control_id');
    }
}
