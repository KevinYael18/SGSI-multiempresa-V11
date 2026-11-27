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
 * F2 (ADR-24): `rol_id` es FK COMPUESTA con la organización (MT-03B) y la
 * autorización usa el rol de la membresía activa. Rol y estado solo cambian
 * con App\Services\Organizacion\MembresiaService.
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

    /** @var list<string>|null */
    private ?array $clavesPermisosCache = null;

    /**
     * Claves de permiso del rol de esta membresía. Se memorizan en la INSTANCIA:
     * la membresía se carga de nuevo en cada petición (ResolverOrganizacionActiva),
     * así que un cambio de permisos del rol surte efecto en la siguiente.
     *
     * @return list<string>
     */
    public function clavesPermisos(): array
    {
        if ($this->clavesPermisosCache !== null) {
            return $this->clavesPermisosCache;
        }
        $rol = $this->rol;

        return $this->clavesPermisosCache = $rol === null ? [] : ($rol->relationLoaded('permisos')
            ? $rol->permisos->pluck('clave')->values()->all()
            : $rol->permisos()->pluck('clave')->all());
    }
}
