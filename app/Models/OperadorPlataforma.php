<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Operador de plataforma (multiempresa F2, MT-02, ADR-04): atributo de la
 * identidad, NO un rol de organización. Sin membresías por serlo y sin acceso a
 * datos operativos (ADR-05). Exige 2FA confirmada (ADR-21).
 */
class OperadorPlataforma extends Model
{
    protected $table = 'operadores_plataforma';

    protected $fillable = ['usuario_id', 'activo', 'permisos', 'creado_por', 'desactivado_en', 'desactivado_por'];

    protected $casts = ['activo' => 'boolean', 'permisos' => 'array', 'desactivado_en' => 'datetime'];

    /** Permisos del Centro de Control (catálogo PermisosPlataforma). Sin lista = ninguno. */
    public function permisos(): array
    {
        return \App\Support\Plataforma\PermisosPlataforma::normalizar((array) ($this->permisos ?? []));
    }

    public function tienePermiso(string $permiso): bool
    {
        return $this->activo && in_array($permiso, $this->permisos(), true);
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creado_por');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public static function activos(): int
    {
        return self::query()->where('activo', true)->count();
    }
}
