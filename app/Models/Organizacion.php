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
        // Multiempresa F1 (MT-01). No es fillable: solo cambia por procesos de plataforma.
        'estado' => \App\Enums\EstadoOrganizacion::class,
        'estado_cambiado_en' => 'datetime',
        'baja_programada_para' => 'date',
        'limites' => 'array',
    ];

    /** ¿Sus miembros pueden trabajar en ella? (diseño multiempresa §10.2). */
    public function esOperable(): bool
    {
        return ($this->estado ?? \App\Enums\EstadoOrganizacion::Activa)->operable();
    }

    public function membresias(): HasMany
    {
        return $this->hasMany(Membresia::class);
    }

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
