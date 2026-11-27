<?php

declare(strict_types=1);

namespace App\Services\Organizacion;

use App\Exceptions\ModuloDependenciaException;
use App\Models\ModuloOrganizacion;
use App\Models\Usuario;
use App\Support\Bitacora;
use App\Support\CacheVersionado;
use App\Support\Modulos\CatalogoModulos;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Activación y desactivación de módulos.
 *
 * Desactivar NO borra datos, tablas, rutas ni registros: solo hace que el
 * backend rechace sus endpoints (middleware AsegurarModuloActivo) y que la
 * interfaz deje de mostrarlos. Reactivar devuelve todo tal como estaba.
 */
class ModuloService
{
    public function __construct(private readonly OrganizacionService $organizaciones)
    {
    }

    /** @return array<string, bool> clave => activo (incluye todos los del catálogo) */
    public function estados(): array
    {
        $orgId = $this->organizaciones->actual()->id;
        $guardados = Cache::remember(CacheVersionado::clave('modulos', "org-{$orgId}"), now()->addHour(), fn () => ModuloOrganizacion::query()
            ->where('organizacion_id', $orgId)->pluck('activo', 'clave')->map(fn ($v) => (bool) $v)->all());

        $estados = [];
        foreach (CatalogoModulos::MODULOS as $clave => $def) {
            $estados[$clave] = $def['esencial'] ? true : ($guardados[$clave] ?? true);
        }

        return $estados;
    }

    public function estaActivo(string $clave): bool
    {
        if (! CatalogoModulos::existe($clave)) {
            throw new InvalidArgumentException("Módulo desconocido: {$clave}");
        }

        return $this->estados()[$clave];
    }

    /** @return list<string> */
    public function activos(): array
    {
        return array_keys(array_filter($this->estados()));
    }

    /** Catálogo con estado, dependencias y dependientes, para la interfaz. */
    public function listado(): array
    {
        $estados = $this->estados();

        return array_map(function (string $clave) use ($estados) {
            $def = CatalogoModulos::MODULOS[$clave];

            return [
                'clave' => $clave,
                'nombre' => $def['nombre'],
                'descripcion' => $def['descripcion'],
                'grupo' => $def['grupo'],
                'esencial' => $def['esencial'],
                'activo' => $estados[$clave],
                'requiere' => $def['requiere'],
                'dependientes' => CatalogoModulos::dependientesDe($clave),
                'funciones' => $def['funciones'],
            ];
        }, CatalogoModulos::claves());
    }

    /** Qué pasaría al cambiar el estado: dependencias, funciones afectadas y datos que se conservan. */
    public function impacto(string $clave, bool $activar): array
    {
        $this->validarClave($clave);
        $estados = $this->estados();
        $def = CatalogoModulos::MODULOS[$clave];

        // Multiempresa (INT-02): solo los registros de ESTA organización (antes contaba los de todas).
        $orgId = $this->organizaciones->actual()->id;
        $registros = [];
        foreach ($def['datos'] as $tabla) {
            if (Schema::hasTable($tabla)) {
                $registros[$tabla] = Schema::hasColumn($tabla, 'organizacion_id')
                    ? DB::table($tabla)->where('organizacion_id', $orgId)->count()
                    : 0;
            }
        }

        return [
            'clave' => $clave,
            'activar' => $activar,
            'esencial' => $def['esencial'],
            // Al desactivar: módulos activos que dependen de este (también se desactivarían).
            'dependientes_activos' => $activar ? [] : $this->cierre($clave, $estados, desactivar: true),
            // Al activar: módulos requeridos que hoy están inactivos (también se activarían).
            'requeridos_inactivos' => $activar ? $this->cierre($clave, $estados, desactivar: false) : [],
            'funciones_afectadas' => $def['funciones'],
            'datos_conservados' => $registros,
        ];
    }

    /**
     * @param  bool  $cascada  si es true, desactiva también los dependientes (o activa los requeridos)
     * @return array<string, bool> estados resultantes
     */
    public function cambiar(string $clave, bool $activar, Usuario $actor, bool $cascada = false): array
    {
        $this->validarClave($clave);
        if (CatalogoModulos::MODULOS[$clave]['esencial'] && ! $activar) {
            throw ModuloDependenciaException::esencial($clave);
        }

        return DB::transaction(function () use ($clave, $activar, $actor, $cascada) {
            $orgId = $this->organizaciones->actual()->id;
            // Serializa cambios concurrentes de módulos de la misma organización.
            DB::table('organizaciones')->where('id', $orgId)->lockForUpdate()->first();
            CacheVersionado::invalidar('modulos');
            $estados = $this->estados();

            $afectados = $this->cierre($clave, $estados, desactivar: ! $activar);
            if ($afectados !== [] && ! $cascada) {
                throw $activar ? ModuloDependenciaException::requiere($clave, $afectados) : ModuloDependenciaException::dependientes($clave, $afectados);
            }

            $cambios = [];
            foreach ([$clave, ...$afectados] as $c) {
                if ($estados[$c] === $activar) {
                    continue;
                }
                ModuloOrganizacion::query()->updateOrCreate(
                    ['organizacion_id' => $orgId, 'clave' => $c],
                    ['activo' => $activar, 'actualizado_por' => $actor->id]
                );
                $cambios[$c] = ['antes' => $estados[$c], 'despues' => $activar];
            }
            if ($cambios !== []) {
                Bitacora::registrar('organizacion_modulos', $orgId, $actor->id, 'update', [
                    'evento' => $activar ? 'modulo_activado' : 'modulo_desactivado', 'modulo' => $clave, 'cascada' => $cascada,
                ] + $cambios);
            }
            CacheVersionado::invalidar('modulos');
            CacheVersionado::invalidar('dashboard-kpis');

            return $this->estados();
        });
    }

    /** Filtra un arreglo de indicadores quitando los de módulos inactivos. */
    public function filtrarIndicadores(array $datos): array
    {
        $estados = $this->estados();

        return array_filter($datos, static function ($valor, $clave) use ($estados) {
            $modulo = CatalogoModulos::POR_INDICADOR[$clave] ?? null;

            return $modulo === null || $estados[$modulo];
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Módulos (sin incluir $clave) que también cambiarían: al desactivar, todos
     * los activos que dependen de él (transitivo); al activar, todos los
     * requeridos inactivos (transitivo).
     */
    private function cierre(string $clave, array $estados, bool $desactivar): array
    {
        $resultado = [];
        $pendientes = [$clave];
        while ($pendientes !== []) {
            $actual = array_shift($pendientes);
            $vecinos = $desactivar ? CatalogoModulos::dependientesDe($actual) : CatalogoModulos::MODULOS[$actual]['requiere'];
            foreach ($vecinos as $v) {
                $cambiaria = $desactivar ? $estados[$v] : ! $estados[$v];
                if ($cambiaria && ! in_array($v, $resultado, true) && $v !== $clave) {
                    $resultado[] = $v;
                    $pendientes[] = $v;
                }
            }
        }

        return $resultado;
    }

    private function validarClave(string $clave): void
    {
        if (! CatalogoModulos::existe($clave)) {
            throw new InvalidArgumentException("Módulo desconocido: {$clave}");
        }
    }
}
