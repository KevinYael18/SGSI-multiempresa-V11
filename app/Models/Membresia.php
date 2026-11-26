<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoMembresia;
use App\Models\Concerns\TieneUuidPublico;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pertenencia de una identidad global (`usuarios`) a una organización, con su
 * rol y su estado (diseño multiempresa §11.1, ADR-02).
 *
 * F1 (ADR-24): `rol_id` es una FK simple y la autorización sigue usando
 * `usuarios.rol_id`; esta tabla se mantiene sincronizada desde App\Models\Usuario.
 * `organizacion_id` y `usuario_id` son inmutables una vez creada la fila.
 */
class Membresia extends Model
{
    use TieneUuidPublico;

    protected $table = 'organizacion_membresias';

    protected $fillable = [
        'organizacion_id', 'usuario_id', 'rol_id', 'estado',
        'activada_en', 'suspendida_en', 'suspendida_por', 'revocada_en', 'revocada_por', 'motivo',
    ];

    protected $casts = [
        'estado' => EstadoMembresia::class,
        'invitada_en' => 'datetime',
        'activada_en' => 'datetime',
        'suspendida_en' => 'datetime',
        'revocada_en' => 'datetime',
        'ultimo_acceso_en' => 'datetime',
        'version_acceso' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(function (Membresia $membresia) {
            if ($membresia->isDirty(['organizacion_id', 'usuario_id'])) {
                throw new \LogicException('La organización y el usuario de una membresía son inmutables.');
            }
            if ($membresia->isDirty(['rol_id', 'estado'])) {
                $membresia->version_acceso = (int) $membresia->getOriginal('version_acceso') + 1;
            }
        });
    }

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class)->withTrashed();
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class);
    }

    public function estaActiva(): bool
    {
        return $this->estado === EstadoMembresia::Activa;
    }
}
