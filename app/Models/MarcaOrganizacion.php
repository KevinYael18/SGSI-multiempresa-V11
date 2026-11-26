<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Versión de identidad visual (borrador | activa | archivada). Ver MarcaService. */
class MarcaOrganizacion extends Model
{
    public const BORRADOR = 'borrador';
    public const ACTIVA = 'activa';
    public const ARCHIVADA = 'archivada';

    protected $table = 'organizacion_marcas';

    protected $fillable = [
        'organizacion_id', 'version', 'estado', 'preset', 'colores', 'analisis', 'logos', 'marca_agua', 'creado_por', 'aplicada_en',
    ];

    protected $casts = [
        'colores' => 'array',
        'analisis' => 'array',
        'logos' => 'array',
        'marca_agua' => 'array',
        'aplicada_en' => 'datetime',
        'version' => 'integer',
    ];

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class);
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creado_por');
    }
}
