<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Support\ContextoOrganizacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\DB;

/**
 * Añade a cada control ISO (catálogo global) el estado de implementación de la
 * organización ACTIVA (multiempresa F5). Sin organización activa no se añade
 * nada y el estado se lee como «no_implementado»: nunca el de otra organización.
 */
final class EstadoControlDeOrganizacion implements Scope
{
    public const COLUMNA = 'estado_implementacion_org';

    public function apply(Builder $builder, Model $model): void
    {
        $id = app(ContextoOrganizacion::class)->id();
        if ($id === null) {
            return;
        }
        $base = $builder->getQuery();
        if ($base->columns === null) {
            $builder->select($model->qualifyColumn('*'));
        }
        $builder->selectSub(self::subconsulta($id, $model->qualifyColumn('id')), self::COLUMNA);
    }

    public static function subconsulta(int $organizacionId, string $columnaControl): \Illuminate\Database\Query\Builder
    {
        return DB::table('organizacion_controles')->select('estado_implementacion')
            ->whereColumn('organizacion_controles.control_id', $columnaControl)
            ->where('organizacion_controles.organizacion_id', $organizacionId)->limit(1);
    }
}
