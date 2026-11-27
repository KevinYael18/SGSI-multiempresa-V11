<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Aislamiento\MapaOrganizacional as Mapa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Comprobación de integridad del aislamiento (multiempresa F3, INT-01, diseño §16).
 * SOLO LECTURA: nunca modifica datos.
 *
 * Detecta:
 *  - tablas organizacionales sin la columna (pendientes de la F4);
 *  - filas sin organización (o con una organización inexistente);
 *  - relaciones cruzadas (hijo de A apuntando a un padre de B);
 *  - polimórficas cuyo dueño es de otra organización;
 *  - (con --rutas) archivos fuera del prefijo `orgs/{uuid}/` de su organización.
 *
 * Código de salida 1 si hay violaciones (para la CI y el despliegue).
 * Con --exigir-columnas, una tabla sin columna también es violación (tras la F4).
 */
class VerificarAislamientoCommand extends Command
{
    protected $signature = 'sgsi:verificar-aislamiento {--exigir-columnas} {--rutas} {--json}';

    protected $description = 'Verifica (solo lectura) que ningún dato cruce organizaciones.';

    /** @var list<array{control: string, tabla: string, cantidad: int, violacion: bool}> */
    private array $resultados = [];

    public function handle(): int
    {
        foreach ([...Mapa::ORGANIZACIONALES, ...Mapa::MIXTAS] as $tabla) {
            if (!Schema::hasTable($tabla)) {
                continue;
            }
            if (!Schema::hasColumn($tabla, 'organizacion_id')) {
                $this->anotar('sin_columna', $tabla, 1, (bool) $this->option('exigir-columnas'));

                continue;
            }
            if (!in_array($tabla, Mapa::MIXTAS, true)) {
                $this->anotar('sin_organizacion', $tabla, DB::table($tabla)->whereNull('organizacion_id')->count());
            }
            $this->anotar('organizacion_inexistente', $tabla, DB::table("{$tabla} as t")
                ->whereNotNull('t.organizacion_id')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('organizaciones as o')->whereColumn('o.id', 't.organizacion_id'))
                ->count());
        }

        foreach ([...Mapa::RELACIONES, ...Mapa::RELACIONES_A_MIXTAS] as [$hija, $columna, $padre]) {
            if (!$this->tieneOrganizacion($hija) || !$this->tieneOrganizacion($padre)) {
                continue;
            }
            $mixta = in_array([$hija, $columna, $padre], Mapa::RELACIONES_A_MIXTAS, true);
            $cruces = DB::table("{$hija} as h")->join("{$padre} as p", 'p.id', '=', "h.{$columna}")
                ->whereColumn('p.organizacion_id', '<>', 'h.organizacion_id')
                ->when($mixta, fn ($q) => $q->whereNotNull('p.organizacion_id'))
                ->count();
            $this->anotar('relacion_cruzada', "{$hija}.{$columna} → {$padre}", $cruces);
        }

        foreach (Mapa::POLIMORFICAS as [$tabla, $colTipo, $colId, $tipos]) {
            if (!$this->tieneOrganizacion($tabla)) {
                continue;
            }
            foreach ($tipos as $tipo => $duena) {
                if (!$this->tieneOrganizacion($duena)) {
                    continue;
                }
                $cruces = DB::table("{$tabla} as t")->join("{$duena} as d", 'd.id', '=', "t.{$colId}")
                    ->where("t.{$colTipo}", $tipo)->whereColumn('d.organizacion_id', '<>', 't.organizacion_id')->count();
                $this->anotar('polimorfica_cruzada', "{$tabla} ({$duena})", $cruces);
            }
        }

        if ($this->option('rutas')) {
            foreach (Mapa::RUTAS_DE_ARCHIVO as [$tabla, $columna]) {
                if (!$this->tieneOrganizacion($tabla)) {
                    continue;
                }
                $fuera = DB::table("{$tabla} as t")->join('organizaciones as o', 'o.id', '=', 't.organizacion_id')
                    ->whereNotNull("t.{$columna}")
                    ->whereRaw("t.{$columna} NOT LIKE CONCAT('orgs/', o.uuid, '/%')")->count();
                $this->anotar('ruta_fuera_de_prefijo', "{$tabla}.{$columna}", $fuera);
            }
        }

        $violaciones = array_values(array_filter($this->resultados, fn ($r) => $r['violacion'] && $r['cantidad'] > 0));
        if ($this->option('json')) {
            $this->line(json_encode(['violaciones' => count($violaciones), 'resultados' => $this->resultados], JSON_UNESCAPED_UNICODE));
        } else {
            $this->table(['Control', 'Tabla', 'Cantidad', '¿Violación?'], array_map(
                fn ($r) => [$r['control'], $r['tabla'], $r['cantidad'], $r['violacion'] && $r['cantidad'] > 0 ? 'SÍ' : 'no'],
                $this->resultados
            ));
            $this->line($violaciones === [] ? 'Sin violaciones de aislamiento.' : count($violaciones) . ' control(es) con violaciones.');
        }

        return $violaciones === [] ? self::SUCCESS : self::FAILURE;
    }

    private function tieneOrganizacion(string $tabla): bool
    {
        return Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'organizacion_id');
    }

    private function anotar(string $control, string $tabla, int $cantidad, bool $violacion = true): void
    {
        $this->resultados[] = ['control' => $control, 'tabla' => $tabla, 'cantidad' => $cantidad, 'violacion' => $violacion];
    }
}
