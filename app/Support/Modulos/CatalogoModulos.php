<?php

declare(strict_types=1);

namespace App\Support\Modulos;

/**
 * Inventario de los módulos REALES del SGSI (no se declaran módulos que no
 * existan en el código). Fuente única para backend y frontend:
 *
 *  - esencial: no se puede desactivar (administración, seguridad, acceso).
 *  - requiere: módulos que deben estar activos para que este funcione.
 *  - datos: tablas que conserva al desactivarse (nunca se borran).
 *  - funciones: qué deja de estar disponible mientras está desactivado.
 *
 * El estado (activo/inactivo) vive en organizacion_modulos; sin fila = activo.
 */
final class CatalogoModulos
{
    public const MODULOS = [
        'dashboard' => [
            'nombre' => 'Dashboard', 'grupo' => 'General', 'esencial' => true, 'requiere' => [],
            'descripcion' => 'Panel principal con indicadores del SGSI según el rol y los módulos activos.',
            'datos' => [], 'funciones' => [],
        ],
        'activos' => [
            'nombre' => 'Activos de información', 'grupo' => 'Gestión de seguridad', 'esencial' => false, 'requiere' => [],
            'descripcion' => 'Inventario y clasificación (confidencialidad, integridad, disponibilidad) de activos, ficha técnica y código QR.',
            'datos' => ['activos'], 'funciones' => ['Alta, edición y consulta de activos', 'Código QR', 'Reportes PDF y Excel de activos', 'Análisis de activos con IA'],
        ],
        'inventario' => [
            'nombre' => 'Inventario TI', 'grupo' => 'Gestión de seguridad', 'esencial' => false, 'requiere' => ['activos'],
            'descripcion' => 'Edificios, laboratorios, ubicaciones, computadoras, software instalado y mantenimientos.',
            'datos' => ['edificios', 'laboratorios', 'ubicaciones', 'computadoras', 'software_catalogo', 'computadora_software', 'mantenimientos_equipo'],
            'funciones' => ['Inventario de equipos', 'Importación y exportación Excel', 'Indicadores de infraestructura del dashboard'],
        ],
        'riesgos' => [
            'nombre' => 'Gestión de riesgos', 'grupo' => 'Gestión de seguridad', 'esencial' => false, 'requiere' => ['activos'],
            'descripcion' => 'Evaluación (matriz probabilidad × impacto) y tratamiento de riesgos sobre los activos.',
            'datos' => ['riesgos', 'planes_tratamiento', 'riesgo_control'],
            'funciones' => ['Evaluación y tratamiento de riesgos', 'Matriz de riesgo del dashboard', 'Reportes de riesgos', 'Alertas de riesgo crítico'],
        ],
        'incidentes' => [
            'nombre' => 'Incidentes de seguridad', 'grupo' => 'Gestión de seguridad', 'esencial' => false, 'requiere' => [],
            'descripcion' => 'Registro, ciclo de vida y evidencias de incidentes de seguridad de la información.',
            'datos' => ['incidentes', 'evidencias', 'comentarios'],
            'funciones' => ['Registro y seguimiento de incidentes', 'Subida y descarga de evidencias', 'Notificaciones de incidentes'],
        ],
        'auditorias' => [
            'nombre' => 'Auditorías y acciones correctivas', 'grupo' => 'Gestión de seguridad', 'esencial' => false, 'requiere' => [],
            'descripcion' => 'Auditorías internas, hallazgos, no conformidades y planes de acción correctiva.',
            'datos' => ['auditorias', 'hallazgos', 'no_conformidades', 'acciones_correctivas'],
            'funciones' => ['Auditorías y hallazgos', 'No conformidades', 'Acciones correctivas y su aviso de vencimiento'],
        ],
        'documentos' => [
            'nombre' => 'Documentación', 'grupo' => 'Gestión de seguridad', 'esencial' => false, 'requiere' => [],
            'descripcion' => 'Políticas y documentos del SGSI con versiones, aprobación y vencimiento.',
            'datos' => ['documentos', 'documento_version'],
            'funciones' => ['Gestión de documentos y versiones', 'Avisos de documentos por vencer'],
        ],
        'cumplimiento' => [
            'nombre' => 'Controles ISO/IEC 27001:2022', 'grupo' => 'Cumplimiento', 'esencial' => false, 'requiere' => [],
            'descripcion' => 'Estado de implementación de los 93 controles del Anexo A y porcentaje de cumplimiento.',
            'datos' => ['controles_iso', 'clausulas_iso'],
            'funciones' => ['Declaración de aplicabilidad', 'Indicadores de cumplimiento'],
        ],
        'reportes' => [
            'nombre' => 'Reportes e indicadores', 'grupo' => 'Cumplimiento', 'esencial' => false, 'requiere' => [],
            'descripcion' => 'Reportes PDF y Excel institucionales e indicadores del SGSI. Cada reporte requiere además su módulo de origen.',
            'datos' => ['exportaciones_log'], 'funciones' => ['Página de reportes', 'Indicadores', 'Exportaciones PDF y Excel'],
        ],
        'asistente_ia' => [
            'nombre' => 'SGSI Intelligence Assistant', 'grupo' => 'General', 'esencial' => false, 'requiere' => [],
            'descripcion' => 'Asistente de IA (Gemini) para consultas, análisis y base de conocimiento.',
            'datos' => ['ia_conversaciones', 'ia_mensajes', 'ia_analisis', 'ia_documentos_conocimiento'],
            'funciones' => ['Chat del asistente', 'Análisis asistidos', 'Base de conocimiento'],
        ],
        'notificaciones' => [
            'nombre' => 'Notificaciones', 'grupo' => 'General', 'esencial' => true, 'requiere' => [],
            'descripcion' => 'Avisos en el sistema, por correo y push.', 'datos' => [], 'funciones' => [],
        ],
        'usuarios' => [
            'nombre' => 'Usuarios, roles y permisos', 'grupo' => 'Administración', 'esencial' => true, 'requiere' => [],
            'descripcion' => 'Cuentas, roles, permisos y verificación en dos pasos.', 'datos' => [], 'funciones' => [],
        ],
        'bitacora' => [
            'nombre' => 'Bitácora', 'grupo' => 'Administración', 'esencial' => true, 'requiere' => [],
            'descripcion' => 'Registro de auditoría de las acciones del sistema (evidencia ISO 27001).', 'datos' => [], 'funciones' => [],
        ],
        'configuracion' => [
            'nombre' => 'Configuración de la organización', 'grupo' => 'Administración', 'esencial' => true, 'requiere' => [],
            'descripcion' => 'Identidad, marca, estructura organizacional, módulos y parámetros.', 'datos' => [], 'funciones' => [],
        ],
    ];

    /** Tipo de entidad de las rutas polimórficas (/{tipo}/{id}/timeline|comentarios) → módulo. */
    public const POR_TIPO_ENTIDAD = [
        'activos' => 'activos', 'riesgos' => 'riesgos', 'incidentes' => 'incidentes', 'auditorias' => 'auditorias',
        'acciones-correctivas' => 'auditorias', 'documentos' => 'documentos', 'computadoras' => 'inventario',
    ];

    /** Dueño polimórfico de una evidencia → módulo (rutas /evidencias/{evidencia}/…). */
    public const POR_MODELO = [
        \App\Models\Incidente::class => 'incidentes',
        \App\Models\Auditoria::class => 'auditorias',
        \App\Models\Hallazgo::class => 'auditorias',
    ];

    /** Indicador del dashboard → módulo del que proviene. */
    public const POR_INDICADOR = [
        'cumplimiento_iso' => 'cumplimiento', 'cumplimiento_por_categoria' => 'cumplimiento',
        'controles_implementados' => 'cumplimiento', 'controles_pendientes' => 'cumplimiento',
        'riesgos_criticos' => 'riesgos', 'riesgos_sin_tratamiento' => 'riesgos', 'riesgos_por_nivel' => 'riesgos',
        'incidentes_abiertos' => 'incidentes', 'incidentes_sin_resolver' => 'incidentes',
        'incidentes_por_estado' => 'incidentes', 'ultimos_incidentes' => 'incidentes',
        'auditorias_en_curso' => 'auditorias', 'no_conformidades_abiertas' => 'auditorias',
        'proximas_auditorias' => 'auditorias', 'auditorias_por_estado' => 'auditorias',
        'documentos_proximos_a_vencer' => 'documentos', 'documentos_recientes' => 'documentos',
        'activos_totales' => 'activos',
        'computadoras_total' => 'inventario', 'computadoras_operativas' => 'inventario', 'computadoras_mantenimiento' => 'inventario',
        'computadoras_fuera_servicio' => 'inventario', 'computadoras_antivirus_desactualizado' => 'inventario',
        'computadoras_software_pendiente' => 'inventario', 'computadoras_por_laboratorio' => 'inventario',
    ];

    public static function existe(string $clave): bool
    {
        return array_key_exists($clave, self::MODULOS);
    }

    public static function claves(): array
    {
        return array_keys(self::MODULOS);
    }

    /** Módulos que declaran depender directamente de $clave. */
    public static function dependientesDe(string $clave): array
    {
        return array_keys(array_filter(self::MODULOS, static fn ($m) => in_array($clave, $m['requiere'], true)));
    }
}
