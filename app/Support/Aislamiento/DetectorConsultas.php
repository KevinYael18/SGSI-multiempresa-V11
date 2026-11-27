<?php

declare(strict_types=1);

namespace App\Support\Aislamiento;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Capa 5 del aislamiento (multiempresa F3, diseño §14.3): en PRUEBAS registra
 * cada SELECT, UPDATE o DELETE sobre una tabla organizacional cuyo SQL no
 * menciona `organizacion_id`. La suite de aislamiento falla si aparece alguna
 * fuera de la lista blanca justificada.
 */
final class DetectorConsultas
{
    /** @var list<string> */
    private array $sospechosas = [];

    private bool $activo = false;

    /** @param list<string> $listaBlanca fragmentos de SQL permitidos (justificados) */
    public function __construct(private readonly array $listaBlanca = [])
    {
    }

    public function iniciar(): self
    {
        $this->activo = true;
        DB::listen(function (QueryExecuted $consulta) {
            if ($this->activo) {
                $this->revisar($consulta->sql);
            }
        });

        return $this;
    }

    public function detener(): self
    {
        $this->activo = false;

        return $this;
    }

    public function revisar(string $sql): void
    {
        $normalizado = strtolower(preg_replace('/\s+/', ' ', $sql) ?? $sql);
        if (!preg_match('/^(select|update|delete)\b/', $normalizado)) {
            return;
        }
        if (!preg_match_all('/(?:from|join|update)\s+`?([a-z_]+)`?/', $normalizado, $m)) {
            return;
        }
        foreach (array_unique($m[1]) as $tabla) {
            if (!MapaOrganizacional::esOrganizacional($tabla) || !Schema::hasColumn($tabla, 'organizacion_id')) {
                continue;
            }
            if (str_contains($normalizado, 'organizacion_id')) {
                continue;
            }
            foreach ($this->listaBlanca as $permitido) {
                if (str_contains($normalizado, strtolower($permitido))) {
                    continue 2;
                }
            }
            $this->sospechosas[] = $sql;
        }
    }

    /** @return list<string> */
    public function sospechosas(): array
    {
        return array_values(array_unique($this->sospechosas));
    }
}
