<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Organización que usa la plataforma. Hoy existe una sola fila (slug
 * «principal»); las tablas dependientes ya llevan organizacion_id para una
 * futura evolución multi-organización. Acceso: OrganizacionService::actual().
 */
class Organizacion extends Model
{
    protected $table = 'organizaciones';

    protected $fillable = [
        'nombre', 'nombre_comercial', 'nombre_sistema', 'nombre_corto', 'descripcion', 'tipo', 'sector',
        'correo', 'telefono', 'direccion', 'sitio_web', 'responsable_seguridad_id', 'responsable_sgsi_id',
        'zona_horaria', 'formato_fecha', 'preferencias', 'configurada_en', 'asistente_paso',
    ];

    protected $casts = [
        'preferencias' => 'array',
        'configurada_en' => 'datetime',
        'asistente_paso' => 'integer',
    ];

    public function marcas(): HasMany
    {
        return $this->hasMany(MarcaOrganizacion::class);
    }

    public function modulos(): HasMany
    {
        return $this->hasMany(ModuloOrganizacion::class);
    }

    public function responsableSeguridad(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsable_seguridad_id');
    }

    public function responsableSgsi(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsable_sgsi_id');
    }
}
