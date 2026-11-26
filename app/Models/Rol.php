<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\ContextoOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rol de una organización (multiempresa F2, ADR-03). `organizacion_id` y
 * `clave_sistema` no son asignables desde una petición: los fija el servidor.
 * Las reglas de negocio usan `clave_sistema`, nunca el nombre visible.
 */
class Rol extends Model
{
    use HasFactory;

    protected $table = 'roles';
    protected $fillable = ['nombre', 'descripcion'];

    protected static function booted(): void
    {
        static::creating(function (Rol $rol) {
            // Organización: la del contexto de la petición; sin contexto (seeders,
            // consola), la de la instalación. Nunca la envía el cliente.
            $rol->organizacion_id ??= app(ContextoOrganizacion::class)->id()
                ?? Organizacion::query()->where('slug', 'principal')->value('id');
            // Instanciar una plantilla por su nombre le da su clave (las APIs
            // impiden crear roles personalizados con nombres reservados).
            if (!$rol->isDirty('clave_sistema')) {
                $rol->clave_sistema = PlantillasRoles::claveDeNombre($rol->nombre);
            }
        });

        static::updating(function (Rol $rol) {
            if ($rol->isDirty(['organizacion_id', 'clave_sistema'])) {
                throw new \LogicException('La organización y la clave de sistema de un rol son inmutables.');
            }
        });
    }

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class);
    }

    /** Compatibilidad: usuarios cuyo `rol_id` heredado apunta a este rol (espejo, ver Usuario). */
    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class, 'rol_id');
    }

    public function membresias(): HasMany
    {
        return $this->hasMany(Membresia::class, 'rol_id');
    }

    public function permisos(): BelongsToMany
    {
        return $this->belongsToMany(Permiso::class, 'role_permission', 'rol_id', 'permiso_id');
    }

    public function esAdministrador(): bool
    {
        return $this->clave_sistema === PlantillasRoles::ADMINISTRADOR;
    }

    public function esPlantilla(): bool
    {
        return $this->clave_sistema !== null;
    }

    public function scopeDeOrganizacion(Builder $query, int $organizacionId): Builder
    {
        return $query->where('organizacion_id', $organizacionId);
    }

    public function scopeConClave(Builder $query, string $clave): Builder
    {
        return $query->where('clave_sistema', $clave);
    }
}
