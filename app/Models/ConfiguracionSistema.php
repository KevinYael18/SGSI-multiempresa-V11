<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;

class ConfiguracionSistema extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'configuracion_sistema';
    protected $fillable = ['clave', 'valor', 'tipo', 'descripcion'];
}