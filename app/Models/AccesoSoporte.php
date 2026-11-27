<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\TieneUuidPublico;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Acceso de soporte EXCEPCIONAL del operador a UNA organización (multiempresa
 * F9b, diseño §30.1). Lo aprueba un administrador de esa organización; es de
 * solo lectura, por módulos y como máximo 2 h. Ningún campo es asignable en masa:
 * solo AccesoSoporteService lo modifica.
 */
class AccesoSoporte extends Model
{
    use TieneUuidPublico;

    public const MAX_MINUTOS = 120;

    public const HORAS_CADUCIDAD_APROBACION = 24; // PD-04

    /** Estados en los que el acceso aún puede usarse o iniciarse. */
    public const VIGENTES = ['solicitado', 'aprobado', 'activo'];

    protected $table = 'accesos_soporte';

    protected $guarded = ['*'];

    protected $casts = [
        'modulos' => 'array', 'incluye_descargas' => 'boolean',
        'solicitado_en' => 'datetime', 'aprobado_en' => 'datetime', 'iniciado_en' => 'datetime',
        'expira_en' => 'datetime', 'finalizado_en' => 'datetime', 'revocado_en' => 'datetime',
    ];

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class);
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'solicitado_por')->withTrashed();
    }

    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'aprobado_por')->withTrashed();
    }

    public function incluyeModulo(string $modulo): bool
    {
        return in_array($modulo, (array) $this->modulos, true);
    }
}
