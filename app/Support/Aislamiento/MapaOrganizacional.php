<?php

declare(strict_types=1);

namespace App\Support\Aislamiento;

/**
 * Mapa ÚNICO de la pertenencia de cada tabla a una organización (multiempresa
 * F3, diseño §15–§17). Lo usan el comando de integridad, el detector de
 * consultas y las migraciones de la F4: así no hay listas divergentes.
 *
 * Verificado contra el esquema real de UPTex (columnas de relación y valores
 * polimórficos) el 2026-11-27.
 */
final class MapaOrganizacional
{
    /** Tablas cuyo registro pertenece SIEMPRE a una organización (organizacion_id NOT NULL tras la F4). */
    public const ORGANIZACIONALES = [
        'departamentos', 'user_department_scope', 'ubicaciones', 'edificios', 'laboratorios',
        'activos', 'computadoras', 'software_catalogo', 'computadora_software', 'mantenimientos_equipo',
        'riesgos', 'planes_tratamiento', 'riesgo_control', 'activo_control', 'matriz_riesgo',
        'incidentes', 'evidencias', 'comentarios',
        'auditorias', 'hallazgos', 'no_conformidades', 'acciones_correctivas',
        'documentos', 'documento_version',
        'configuracion_sistema', 'notificaciones', 'exportaciones_log',
        'ia_conversaciones', 'ia_analisis', 'ia_documentos_conocimiento', 'ia_fragmentos_documento', 'ia_registros_uso',
    ];

    /**
     * Mixtas: `organizacion_id NULL` = registro global de referencia (no editable
     * por las organizaciones); con valor = propio de esa organización.
     * `activity_log`: NULL = evento de plataforma.
     */
    public const MIXTAS = ['amenazas', 'vulnerabilidades', 'activity_log'];

    /** Ya organizacionales antes de la F4 (nacieron con organizacion_id). */
    public const YA_ORGANIZACIONALES = ['organizacion_marcas', 'organizacion_modulos', 'roles', 'organizacion_membresias', 'organizacion_invitaciones', 'organizacion_controles', 'organizacion_apps'];

    /**
     * Relaciones que deben quedar DENTRO de la misma organización:
     * [tabla hija, columna, tabla padre]. Las de `ON DELETE SET NULL` no pueden ser
     * FK compuestas (diseño §16): para ellas este control es la garantía principal.
     */
    public const RELACIONES = [
        ['departamentos', 'parent_id', 'departamentos'],
        ['user_department_scope', 'departamento_id', 'departamentos'],
        ['ubicaciones', 'departamento_id', 'departamentos'],
        ['ubicaciones', 'edificio_id', 'edificios'],
        ['laboratorios', 'departamento_id', 'departamentos'],
        ['laboratorios', 'edificio_id', 'edificios'],
        ['laboratorios', 'ubicacion_id', 'ubicaciones'],
        ['activos', 'departamento_id', 'departamentos'],
        ['activos', 'ubicacion_id', 'ubicaciones'],
        ['computadoras', 'activo_id', 'activos'],
        ['computadoras', 'laboratorio_id', 'laboratorios'],
        ['software_catalogo', 'activo_id', 'activos'],
        ['computadora_software', 'computadora_id', 'computadoras'],
        ['computadora_software', 'software_id', 'software_catalogo'],
        ['mantenimientos_equipo', 'computadora_id', 'computadoras'],
        ['riesgos', 'activo_id', 'activos'],
        ['planes_tratamiento', 'riesgo_id', 'riesgos'],
        ['riesgo_control', 'riesgo_id', 'riesgos'],
        ['activo_control', 'activo_id', 'activos'],
        ['incidentes', 'activo_id', 'activos'],
        ['hallazgos', 'auditoria_id', 'auditorias'],
        ['no_conformidades', 'hallazgo_id', 'hallazgos'],
        ['acciones_correctivas', 'no_conformidad_id', 'no_conformidades'],
        ['documento_version', 'documento_id', 'documentos'],
        ['ia_fragmentos_documento', 'documento_id', 'ia_documentos_conocimiento'],
    ];

    /** Mixtas referenciadas: el hijo puede apuntar a un global (NULL) o a uno de SU organización. */
    public const RELACIONES_A_MIXTAS = [
        ['riesgos', 'amenaza_id', 'amenazas'],
        ['riesgos', 'vulnerabilidad_id', 'vulnerabilidades'],
    ];

    /** Polimórficas: [tabla, columna de tipo, columna de id, mapa valor de tipo → tabla dueña]. */
    public const POLIMORFICAS = [
        ['evidencias', 'evidenciable_type', 'evidenciable_id', ['App\\Models\\Incidente' => 'incidentes', 'App\\Models\\Auditoria' => 'auditorias', 'App\\Models\\Riesgo' => 'riesgos', 'App\\Models\\Activo' => 'activos']],
        ['comentarios', 'comentable_type', 'comentable_id', ['App\\Models\\Incidente' => 'incidentes', 'App\\Models\\Riesgo' => 'riesgos', 'App\\Models\\Auditoria' => 'auditorias', 'App\\Models\\Activo' => 'activos']],
        ['ia_analisis', 'entidad_tipo', 'entidad_id', ['activo' => 'activos', 'incidente' => 'incidentes', 'riesgo' => 'riesgos']],
    ];

    /** Archivos con ruta propia por organización (`orgs/{uuid}/…`, F6): [tabla, columna de ruta]. */
    public const RUTAS_DE_ARCHIVO = [
        ['evidencias', 'path_storage'],
        ['documento_version', 'path_storage'],
    ];

    /** @return list<string> */
    public static function todas(): array
    {
        return array_values(array_unique([...self::ORGANIZACIONALES, ...self::MIXTAS, ...self::YA_ORGANIZACIONALES]));
    }

    public static function esOrganizacional(string $tabla): bool
    {
        return in_array($tabla, self::todas(), true);
    }
}
