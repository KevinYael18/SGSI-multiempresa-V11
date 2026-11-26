<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardService $service,
        private readonly \App\Services\Organizacion\ModuloService $modulos,
    ) {
    }

    #[OA\Get(
        path: '/api/v1/dashboard',
        tags: ['Dashboard'],
        summary: 'KPIs ejecutivos adaptados al rol del usuario autenticado'
    )]
    public function index(Request $request): JsonResponse
    {
        $this->authorize('ver-dashboard');

        // Sin indicadores de módulos desactivados (no se muestran ni se calculan en la vista).
        return response()->json([
            'data' => $this->modulos->filtrarIndicadores($this->service->paraUsuario($request->user())),
            'modulos_activos' => $this->modulos->activos(),
        ]);
    }

    #[OA\Get(path: '/api/v1/dashboard/matriz-riesgo', tags: ['Dashboard'], summary: 'Datos para la matriz de riesgo 5x5 visual (heatmap)')]
    public function matrizRiesgo(Request $request): JsonResponse
    {
        $this->authorize('ver-dashboard');

        return response()->json(['data' => $this->service->matrizRiesgoVisual()]);
    }

    #[OA\Get(
        path: '/api/v1/dashboard/graficas',
        tags: ['Dashboard'],
        summary: 'Datos agregados para las gráficas de barras y listas de recientes (Dashboard, Riesgos, Auditorías)'
    )]
    public function graficas(Request $request): JsonResponse
    {
        $this->authorize('ver-dashboard');

        // Cada serie se calcula solo si su módulo está activo; si no, llega vacía
        // (mismas claves de siempre: el frontend no cambia de contrato).
        $series = [
            'incidentes_por_estado' => fn () => $this->service->incidentesPorEstado(),
            'ultimos_incidentes' => fn () => $this->service->ultimosIncidentes(),
            'documentos_recientes' => fn () => $this->service->documentosRecientes(),
            'proximas_auditorias' => fn () => $this->service->proximasAuditorias(),
            'riesgos_por_nivel' => fn () => $this->service->riesgosPorNivel(),
            'auditorias_por_estado' => fn () => $this->service->auditoriasPorEstado(),
            'computadoras_por_laboratorio' => fn () => $request->user()->can('inventario.ver') ? $this->service->computadorasPorLaboratorio() : [],
            // La bitácora solo la ve el Administrador (misma regla que el módulo Bitácora).
            'actividad_reciente' => fn () => $request->user()->rol?->nombre === 'Administrador' ? $this->service->actividadReciente() : [],
        ];
        $disponibles = $this->modulos->filtrarIndicadores($series);
        $datos = [];
        foreach ($series as $clave => $calcular) {
            $datos[$clave] = isset($disponibles[$clave]) ? $calcular() : [];
        }

        return response()->json(['data' => $datos]);
    }
}