<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Departamento extends Model
{
    use HasFactory, PerteneceAOrganizacion;

    protected $table = 'departamentos';
    protected $fillable = ['clave', 'nombre', 'parent_id', 'tipo_unidad', 'descripcion', 'activo', 'orden'];

    protected $casts = ['activo' => 'boolean', 'orden' => 'integer'];

    /** Unidad superior en la estructura organizacional (null = unidad raíz). */
    public function padre(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function hijos(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function ubicaciones(): HasMany
    {
        return $this->hasMany(Ubicacion::class);
    }

    public function activos(): HasMany
    {
        return $this->hasMany(Activo::class);
    }

    public function usuariosConAlcance(): BelongsToMany
    {
        return $this->belongsToMany(Usuario::class, 'user_department_scope', 'departamento_id', 'usuario_id')->withPivotValue('organizacion_id', $this->organizacionDePivote());
    }
}