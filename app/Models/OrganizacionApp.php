<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;

/**
 * App móvil (APK) de una organización (multiempresa, MT-14). Aislada por el trait:
 * una organización nunca ve ni descarga la de otra. Solo la plataforma la publica.
 */
class OrganizacionApp extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'organizacion_apps';

    protected $fillable = ['plataforma', 'version', 'ruta', 'sha256', 'tamano_bytes', 'publicada_por', 'vigente'];

    protected $casts = ['vigente' => 'boolean', 'tamano_bytes' => 'integer'];

    /** @return array<string, mixed> */
    public function describir(): array
    {
        return [
            'disponible' => true, 'plataforma' => $this->plataforma, 'version' => $this->version,
            'tamano_bytes' => $this->tamano_bytes, 'sha256' => $this->sha256,
            'publicada_en' => $this->created_at?->toIso8601String(),
            'url_descarga' => '/api/v1/organizacion/app-android/descargar',
        ];
    }
}
