<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ModuloDesactivadoException;
use App\Services\Organizacion\ModuloService;
use App\Support\Modulos\CatalogoModulos;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protección en el BACKEND de los módulos desactivados (ocultar el menú no basta).
 *
 *   ->middleware(AsegurarModuloActivo::class . ':riesgos')            un módulo
 *   ->middleware(AsegurarModuloActivo::class . ':reportes,activos')   todos deben estar activos
 *   ->middleware(AsegurarModuloActivo::class)                         rutas /{tipo}/… y /evidencias/{evidencia}/…:
 *                                                                     el módulo sale del parámetro de la ruta
 */
class AsegurarModuloActivo
{
    public function __construct(private readonly ModuloService $modulos)
    {
    }

    public function handle(Request $request, Closure $next, string ...$claves): Response
    {
        if ($claves === []) {
            $tipo = (string) $request->route('tipo');
            $claves = isset(CatalogoModulos::POR_TIPO_ENTIDAD[$tipo]) ? [CatalogoModulos::POR_TIPO_ENTIDAD[$tipo]] : [];
            // Evidencias: el módulo es el de su dueño (incidente o auditoría).
            $evidencia = $request->route('evidencia');
            if ($evidencia instanceof \App\Models\Evidencia && isset(CatalogoModulos::POR_MODELO[$evidencia->evidenciable_type])) {
                $claves[] = CatalogoModulos::POR_MODELO[$evidencia->evidenciable_type];
            }
        }
        foreach ($claves as $clave) {
            if (! $this->modulos->estaActivo($clave)) {
                throw new ModuloDesactivadoException($clave);
            }
        }

        return $next($request);
    }
}
