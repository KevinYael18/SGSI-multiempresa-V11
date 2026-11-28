<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\TieneUuidPublico;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Invitación a una organización (multiempresa F2, MT-05, diseño §11.2). El token solo viaja por correo. */
class Invitacion extends Model
{
    use TieneUuidPublico;

    public const DIAS_VIGENCIA = 7;

    protected $table = 'organizacion_invitaciones';

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected $casts = ['expira_en' => 'datetime', 'aceptada_en' => 'datetime', 'revocada_en' => 'datetime'];

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class);
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class);
    }

    public function vigente(): bool
    {
        return $this->aceptada_en === null && $this->revocada_en === null && $this->expira_en->isFuture();
    }

    /** Quién envió la invitación (para el Centro de Control). */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creada_por');
    }
}
