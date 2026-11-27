<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\OrganizacionScope;
use App\Support\ContextoOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $table = 'activity_log';
    public $timestamps = false;
    protected $fillable = ['entidad', 'entidad_id', 'usuario_id', 'accion', 'cambios', 'created_at'];

    protected $casts = ['cambios' => 'array', 'contexto' => 'array', 'created_at' => 'datetime'];

    /**
     * La bitácora es de solo inserción (trazabilidad ISO 27001 8.15): ningún
     * registro puede modificarse ni eliminarse desde la aplicación.
     */
    protected static function booted(): void
    {
        // Multiempresa F5: una organización solo lee SU bitácora (los eventos de
        // plataforma, organizacion_id NULL, no son visibles para ella). Fail-closed.
        static::addGlobalScope(new OrganizacionScope());

        // Al escribir: la organización activa (servidor), nunca un dato del cliente.
        // Sin organización activa (p. ej. login fallido, consola) = evento de plataforma.
        static::creating(function (ActivityLog $registro) {
            $ctx = app(ContextoOrganizacion::class);
            if ($registro->getAttribute('organizacion_id') === null && !$ctx->esPlataforma()) {
                $registro->setAttribute('organizacion_id', $ctx->id());
            }
            if ($registro->getAttribute('ambito') === null) {
                $registro->setAttribute('ambito', $registro->getAttribute('organizacion_id') === null ? 'plataforma' : 'organizacion');
            }
            if ($registro->getAttribute('origen') === null) {
                $registro->setAttribute('origen', app()->runningInConsole() && !app()->runningUnitTests() ? 'consola' : 'web');
            }
        });
        static::updating(function () {
            throw new \LogicException('Los registros de la bitácora no pueden modificarse.');
        });
        static::deleting(function () {
            throw new \LogicException('Los registros de la bitácora no pueden eliminarse.');
        });
    }

    /**
     * Punto único de escritura (multiempresa F5, diseño §25).
     *
     * Un evento de CUENTA (`entidad = usuarios`) sin organización activa —login,
     * 2FA, suspensión global por el operador— se registra en CADA organización
     * donde la persona es miembro (activa o suspendida), para que sus
     * administradores lo vean; sin membresías queda como evento de plataforma.
     * Cualquier otro evento usa la organización activa (o plataforma).
     */
    public static function registrar(array $datos): self
    {
        $ctx = app(ContextoOrganizacion::class);
        if ($ctx->tieneContexto() || $ctx->esPlataforma() || ($datos['entidad'] ?? null) !== 'usuarios') {
            return static::query()->create($datos);
        }
        $organizaciones = Membresia::query()->where('usuario_id', (int) ($datos['entidad_id'] ?? 0))
            ->whereIn('estado', [\App\Enums\EstadoMembresia::Activa->value, \App\Enums\EstadoMembresia::Suspendida->value])
            ->orderBy('organizacion_id')->pluck('organizacion_id');
        if ($organizaciones->isEmpty()) {
            return static::query()->create($datos);
        }
        $primero = null;
        foreach ($organizaciones as $organizacionId) {
            $registro = new static($datos);
            $registro->forceFill(['organizacion_id' => (int) $organizacionId, 'ambito' => 'organizacion', 'contexto' => ['evento_de_cuenta' => true]]);
            $registro->save();
            $primero ??= $registro;
        }

        return $primero;
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}