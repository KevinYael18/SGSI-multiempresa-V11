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
                $registro->setAttribute('origen', self::origenActual());
            }
            if ($registro->getAttribute('contexto') === null && self::peticionHttp() !== null) {
                $peticion = self::peticionHttp();
                $registro->setAttribute('contexto', array_filter([
                    'metodo' => $peticion->method(),
                    'ruta' => $peticion->route()?->getName() ?? $peticion->route()?->uri(),
                ]));
            }
        });

        // Multiempresa F7 (P-4, diseño §25.1): la IP va en una tabla APARTE y purgable.
        // Solo en peticiones HTTP (web/api); en job, consola y scheduler queda sin IP.
        // Cualquier cambio registrado de una organización invalida AL MOMENTO sus
        // indicadores del dashboard (antes solo algunos eventos lo hacían y el resto
        // esperaba hasta 10 min). Accesos y consultas no cuentan como cambios.
        static::created(function (ActivityLog $registro) {
            $evento = is_array($registro->cambios) ? ($registro->cambios['evento'] ?? null) : null;
            if ($registro->organizacion_id !== null && $registro->ambito !== 'soporte'
                && !in_array($evento, ['login_exitoso', 'login_fallido', '2fa_fallido', 'login_fuera_de_portal', 'integridad_verificada'], true)) {
                \App\Support\CacheOrganizacion::invalidar('dashboard-kpis', (int) $registro->organizacion_id);
            }
        });

        static::created(function (ActivityLog $registro) {
            $peticion = self::peticionHttp();
            if ($peticion !== null && in_array($registro->origen, ['web', 'api'], true) && ($ip = $peticion->ip()) !== null) {
                \Illuminate\Support\Facades\DB::table('activity_log_red')->insert([
                    'activity_log_id' => $registro->id, 'ip' => $ip, 'created_at' => $registro->created_at ?? now(),
                ]);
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

    /** Petición HTTP en curso (null en consola, jobs y scheduler). */
    private static function peticionHttp(): ?\Illuminate\Http\Request
    {
        if (\App\Support\Aislamiento\ContextoEnCola::enJob() || (app()->runningInConsole() && !app()->runningUnitTests())) {
            return null;
        }
        $peticion = app()->bound('request') ? app('request') : null;

        return $peticion instanceof \Illuminate\Http\Request && $peticion->server('REQUEST_METHOD') !== null ? $peticion : null;
    }

    private static function origenActual(): string
    {
        if (\App\Support\Aislamiento\ContextoEnCola::enJob()) {
            return 'job';
        }
        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            return 'consola';
        }

        return self::peticionHttp()?->bearerToken() !== null ? 'api' : 'web';
    }

    /** IP de origen (solo para quien puede verla; tabla purgable). */
    public function red(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ActivityLogRed::class, 'activity_log_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}