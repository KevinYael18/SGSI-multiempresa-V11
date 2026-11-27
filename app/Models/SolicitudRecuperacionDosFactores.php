<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\TieneUuidPublico;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recuperación ASISTIDA de la 2FA de una identidad (multiempresa F2, P-7 /
 * ADR-21, diseño §30.2). Los tokens de los enlaces solo viajan por correo;
 * aquí se guarda su SHA-256.
 */
class SolicitudRecuperacionDosFactores extends Model
{
    use TieneUuidPublico;

    public const PENDIENTE_CONFIRMACION = 'pendiente_confirmacion';
    public const CONFIRMADA = 'confirmada';
    public const EJECUTADA = 'ejecutada';
    public const CANCELADA = 'cancelada';

    protected $table = 'solicitudes_recuperacion_2fa';

    protected $guarded = ['id'];

    protected $hidden = ['token_confirmacion_hash', 'token_cancelacion_hash'];

    protected $casts = [
        'confirmada_en' => 'datetime', 'atestada_en' => 'datetime', 'ejecutable_desde' => 'datetime',
        'ejecutada_en' => 'datetime', 'cancelada_en' => 'datetime', 'expira_en' => 'datetime',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function vigente(): bool
    {
        return in_array($this->estado, [self::PENDIENTE_CONFIRMACION, self::CONFIRMADA], true) && $this->expira_en->isFuture();
    }

    public function atestada(): bool
    {
        return $this->atestada_por !== null;
    }
}
