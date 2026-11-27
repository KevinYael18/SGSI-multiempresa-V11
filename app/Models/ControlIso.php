<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CategoriaControlIso;
use App\Enums\EstadoControlIso;
use App\Exceptions\ContextoOrganizacionalRequeridoException;
use App\Models\Scopes\EstadoControlDeOrganizacion;
use App\Support\ContextoOrganizacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Control del catálogo ISO 27002 (GLOBAL). Su estado de implementación es de
 * cada organización (multiempresa F5): `estado_implementacion` se lee de
 * `organizacion_controles` para la organización ACTIVA. La columna homónima de
 * `controles_iso` queda como legado de la instalación monoempresa y no se usa.
 */
class ControlIso extends Model
{
    use HasFactory;
    protected $table = 'controles_iso';
    protected $fillable = ['codigo', 'categoria', 'clausula_id', 'nombre'];

    protected $casts = [
        'categoria' => CategoriaControlIso::class,
    ];

    protected $appends = ['estado_implementacion'];

    protected $hidden = [EstadoControlDeOrganizacion::COLUMNA];

    protected static function booted(): void
    {
        static::addGlobalScope(new EstadoControlDeOrganizacion());
    }

    /** Estado en la organización activa (sin fila = no implementado). */
    protected function estadoImplementacion(): Attribute
    {
        return Attribute::get(fn () => EstadoControlIso::from(
            (string) ($this->attributes[EstadoControlDeOrganizacion::COLUMNA] ?? EstadoControlIso::NoImplementado->value)
        ))->withoutObjectCaching(); // el enum no se cachea: establecerEstado() lo cambia
    }

    /** Fija el estado en la organización activa (fail-closed sin contexto). */
    public function establecerEstado(EstadoControlIso|string $estado, ?int $usuarioId = null): void
    {
        app(ContextoOrganizacion::class)->id() ?? throw new ContextoOrganizacionalRequeridoException();
        $valor = $estado instanceof EstadoControlIso ? $estado->value : EstadoControlIso::from($estado)->value;
        OrganizacionControl::query()->updateOrCreate(
            ['control_id' => $this->getKey()],
            ['estado_implementacion' => $valor, 'actualizado_por' => $usuarioId],
        );
        $this->attributes[EstadoControlDeOrganizacion::COLUMNA] = $valor;
    }

    /** Filtra por estado en la organización activa (sin fila cuenta como no_implementado). */
    public function scopeEnEstado(Builder $query, EstadoControlIso|string|array $estados): Builder
    {
        $id = app(ContextoOrganizacion::class)->id() ?? throw new ContextoOrganizacionalRequeridoException();
        $valores = array_map(fn ($e) => $e instanceof EstadoControlIso ? $e->value : (string) $e, is_array($estados) ? $estados : [$estados]);
        $sub = EstadoControlDeOrganizacion::subconsulta($id, $this->qualifyColumn('id'));
        $marcadores = implode(',', array_fill(0, count($valores), '?'));

        return $query->whereRaw(
            "COALESCE(({$sub->toSql()}), ?) IN ({$marcadores})",
            [...$sub->getBindings(), EstadoControlIso::NoImplementado->value, ...$valores],
        );
    }

    /** Conteo por estado en la organización activa: [estado => total], incluye todos los estados. */
    public static function conteoPorEstado(): array
    {
        $guardados = OrganizacionControl::query()
            ->selectRaw('estado_implementacion, count(*) as total')->groupBy('estado_implementacion')
            ->pluck('total', 'estado_implementacion')->map(fn ($n) => (int) $n)->all();
        $total = static::query()->count();
        $conteo = [];
        foreach (EstadoControlIso::cases() as $estado) {
            $conteo[$estado->value] = $guardados[$estado->value] ?? 0;
        }
        $conteo[EstadoControlIso::NoImplementado->value] += $total - array_sum($guardados);

        return $conteo;
    }

    public function clausula(): BelongsTo
    {
        return $this->belongsTo(ClausulaIso::class, 'clausula_id');
    }

    public function activos(): BelongsToMany
    {
        return $this->belongsToMany(Activo::class, 'activo_control', 'control_id', 'activo_id')->withPivotValue('organizacion_id', app(\App\Support\ContextoOrganizacion::class)->id());
    }

    public function riesgos(): BelongsToMany
    {
        return $this->belongsToMany(Riesgo::class, 'riesgo_control', 'control_id', 'riesgo_id')->withPivotValue('organizacion_id', app(\App\Support\ContextoOrganizacion::class)->id());
    }
}