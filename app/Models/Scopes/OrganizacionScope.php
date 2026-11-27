<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Exceptions\ContextoOrganizacionalRequeridoException;
use App\Support\ContextoOrganizacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Scope global de aislamiento (multiempresa F3, diseño §14.1, capa L2).
 *
 * - Con contexto: `WHERE tabla.organizacion_id = :ctx`. Un registro de otra
 *   organización no existe para la consulta (route model binding → 404).
 * - Sin contexto: EXCEPCIÓN (fail-closed). Nunca devuelve «todas».
 * - Modelos mixtos (`$organizacionMixta = true`): además, los registros globales
 *   (`organizacion_id IS NULL`), que son de solo lectura.
 */
final class OrganizacionScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $contexto = app(ContextoOrganizacion::class);
        if ($contexto->esPlataforma()) {
            return; // modo plataforma explícito (comoPlataforma): sin filtro
        }
        $id = $contexto->id();
        if ($id === null) {
            throw new ContextoOrganizacionalRequeridoException(
                'Consulta de ' . $model->getTable() . ' sin organización activa (fail-closed).'
            );
        }

        $columna = $model->qualifyColumn('organizacion_id');
        if (property_exists($model, 'organizacionMixta') && $model->organizacionMixta === true) {
            $builder->where(fn (Builder $q) => $q->where($columna, $id)->orWhereNull($columna));

            return;
        }
        $builder->where($columna, $id);
    }
}
