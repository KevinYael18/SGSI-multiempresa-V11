<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Estado de un módulo para la organización. Sin fila = activo (valor por defecto). */
class ModuloOrganizacion extends Model
{
    protected $table = 'organizacion_modulos';

    protected $fillable = ['organizacion_id', 'clave', 'activo', 'actualizado_por'];

    protected $casts = ['activo' => 'boolean'];
}
