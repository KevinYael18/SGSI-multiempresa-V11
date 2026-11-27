<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Exceptions\ContextoOrganizacionalRequeridoException;
use App\Models\Organizacion;
use App\Models\Scopes\OrganizacionScope;
use App\Support\ContextoOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pertenencia de un modelo a una organización (multiempresa F3, diseño §14.1).
 *
 * - Scope global fail-closed (OrganizacionScope).
 * - `creating`: `organizacion_id` = organización activa. Si llega otro valor,
 *   EXCEPCIÓN (no se sobrescribe en silencio).
 * - `updating`: `organizacion_id` es INMUTABLE.
 * - Modelos mixtos: un registro global (`organizacion_id NULL`) no se puede
 *   modificar ni eliminar desde una organización.
 * - `organizacion_id` nunca debe estar en `$fillable`.
 *
 * Saltar el scope (`withoutGlobalScope(OrganizacionScope::class)`) solo se
 * permite en `App\Plataforma\*`, en el comando de integridad y en migraciones
 * (prueba de arquitectura).
 */
trait PerteneceAOrganizacion
{
    public static function bootPerteneceAOrganizacion(): void
    {
        static::addGlobalScope(new OrganizacionScope());

        static::creating(function (Model $modelo) {
            $ctx = app(ContextoOrganizacion::class);
            if ($ctx->esPlataforma()) {
                // Plataforma/consola: la organización debe venir EXPLÍCITA, salvo un
                // registro global de un modelo mixto (organizacion_id NULL).
                $mixto = property_exists($modelo, 'organizacionMixta') && $modelo->organizacionMixta === true;
                if ($modelo->getAttribute('organizacion_id') === null && !$mixto) {
                    throw new ContextoOrganizacionalRequeridoException('Alta de ' . $modelo->getTable() . ' en modo plataforma sin organización explícita.');
                }

                return;
            }
            $contexto = $ctx->id();
            if ($contexto === null) {
                // Sin contexto (jobs, consola): solo con la organización EXPLÍCITA; nunca se adivina.
                if ($modelo->getAttribute('organizacion_id') === null) {
                    throw new ContextoOrganizacionalRequeridoException('Alta de ' . $modelo->getTable() . ' sin organización activa.');
                }

                return;
            }
            $actual = $modelo->getAttribute('organizacion_id');
            if ($actual !== null && (int) $actual !== $contexto) {
                throw new \LogicException('Intento de crear un registro de ' . $modelo->getTable() . ' en otra organización.');
            }
            $modelo->setAttribute('organizacion_id', $contexto);
        });

        static::updating(function (Model $modelo) {
            if ($modelo->isDirty('organizacion_id')) {
                throw new \LogicException('organizacion_id es inmutable (' . $modelo->getTable() . ').');
            }
            self::exigirNoGlobal($modelo);
        });

        static::deleting(fn (Model $modelo) => self::exigirNoGlobal($modelo));
    }

    /** Un registro global de un modelo mixto es de solo lectura para las organizaciones. */
    private static function exigirNoGlobal(Model $modelo): void
    {
        if (app(ContextoOrganizacion::class)->esPlataforma()) {
            return; // la plataforma administra los catálogos globales
        }
        if (property_exists($modelo, 'organizacionMixta') && $modelo->organizacionMixta === true
            && $modelo->getOriginal('organizacion_id') === null) {
            throw new \LogicException('Los registros globales de ' . $modelo->getTable() . ' son de solo lectura.');
        }
    }

    /**
     * Defensa en profundidad: todo UPDATE o DELETE de una instancia incluye
     * también `organizacion_id = <original>` (Eloquent no aplica los scopes
     * globales al guardar por clave primaria).
     */
    protected function setKeysForSaveQuery($query)
    {
        parent::setKeysForSaveQuery($query);
        $original = $this->getOriginal('organizacion_id');
        if ($original !== null) {
            $query->where($this->getTable() . '.organizacion_id', '=', $original);
        }

        return $query;
    }

    /** refresh()/fresh() usan una consulta SIN scopes: se añade la organización del registro. */
    protected function setKeysForSelectQuery($query)
    {
        parent::setKeysForSelectQuery($query);
        $original = $this->getOriginal('organizacion_id');
        if ($original !== null) {
            $query->where($this->getTable() . '.organizacion_id', '=', $original);
        }

        return $query;
    }

    /**
     * Restauración de modelos serializados en un job (SerializesModels): Laravel la
     * hace SIN scopes. Se limita a la organización activa del job; sin ella, falla
     * (fail-closed: un job sin organización no lee datos organizacionales).
     */
    public function newQueryForRestoration($ids)
    {
        $ctx = app(ContextoOrganizacion::class);
        $query = parent::newQueryForRestoration($ids);
        if ($ctx->esPlataforma()) {
            return $query;
        }
        $id = $ctx->id() ?? throw new ContextoOrganizacionalRequeridoException('Restauración de ' . $this->getTable() . ' sin organización activa.');
        $mixto = property_exists($this, 'organizacionMixta') && $this->organizacionMixta === true;
        $columna = $this->qualifyColumn('organizacion_id');

        return $mixto ? $query->where(fn ($q) => $q->where($columna, $id)->orWhereNull($columna)) : $query->where($columna, $id);
    }

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class);
    }

    /**
     * Organización que se escribe y filtra en las tablas pivote (`withPivotValue`).
     * La del propio registro o, en una instancia vacía (carga ansiosa), la activa.
     */
    protected function organizacionDePivote(): ?int
    {
        $propia = $this->getAttribute('organizacion_id');

        return $propia !== null ? (int) $propia : app(ContextoOrganizacion::class)->id();
    }

    public function esGlobal(): bool
    {
        return $this->getAttribute('organizacion_id') === null;
    }
}
