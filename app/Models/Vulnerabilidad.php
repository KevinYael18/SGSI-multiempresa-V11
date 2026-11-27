<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;

class Vulnerabilidad extends Model
{
    use HasFactory, PerteneceAOrganizacion;

    /** Mixto: NULL = catálogo global de solo lectura (multiempresa F5). */
    public bool $organizacionMixta = true;

    protected $table = 'vulnerabilidades';
    protected $fillable = ['nombre', 'categoria'];
}