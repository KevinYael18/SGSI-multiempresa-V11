<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * Conocimiento fijo sobre el FUNCIONAMIENTO de la plataforma (no sobre la
 * organización). Lo redacta el equipo del proyecto, no el usuario, y se entrega
 * al modelo como referencia citable.
 *
 * Antes describía «GSI UPTex, el SGSI de la Universidad Politécnica de
 * Texcoco» con todos los módulos. Ahora:
 *  - el nombre de la plataforma y la organización salen de la configuración;
 *  - solo se describen los módulos ACTIVOS de la organización;
 *  - los roles listados son los que existen en la instalación.
 */
final class AIPlatformGuide
{
    public const FUENTE = 'Guía de la plataforma SGSI';

    /** Clave de CatalogoModulos → descripción funcional (null = siempre presente). */
    private const SECCIONES = [
        [null, '- Dashboard: indicadores generales de los módulos activos (cumplimiento ISO, riesgos críticos, incidentes abiertos, auditorías en curso, documentos por vencer, inventario).'],
        ['activos', '- Activos: registro de activos de información (tipos: hardware, software, información, servicio, infraestructura) con confidencialidad, integridad y disponibilidad en escala 1-5; la criticidad es el máximo de las tres. Cada activo tiene unidad organizacional, ubicación, responsable, ficha técnica y código QR. Botón «Nuevo activo» en Activos.'],
        ['inventario', '- Inventario TI: edificios, espacios (laboratorios, salas u oficinas), computadoras, software instalado, antivirus y mantenimientos. Cada computadora es también un activo.'],
        ['riesgos', '- Riesgos: un riesgo une activo + amenaza + vulnerabilidad. Probabilidad e impacto en escala 1-5; el nivel (bajo, medio, alto, crítico) se resuelve con la matriz de riesgo configurada 5x5. El impacto sugerido proviene de la criticidad del activo y la probabilidad sugerida de la categoría de la amenaza ajustada por los controles del activo. Tratamientos: mitigar, transferir, evitar o aceptar. Se registra riesgo residual y fecha de revisión. Botón «Registrar riesgo» en Riesgos.'],
        ['incidentes', '- Incidentes: se reportan con título, descripción, activo afectado y fecha de detección. Estados: abierto → en_analisis → contenido → resuelto → cerrado (también abierto/en_analisis → cerrado). Admiten evidencias, comentarios internos y línea de tiempo.'],
        ['auditorias', '- Auditorías: alcance, fechas y auditor. Se registran hallazgos (menor, mayor, crítica); un hallazgo puede generar una no conformidad con acción correctiva (responsable y fecha compromiso). Las no conformidades se cierran cuando sus acciones correctivas están cerradas. Existe la vista «Acciones correctivas».'],
        ['documentos', '- Documentos: políticas y procedimientos con versiones. Estados: borrador → en_revision → aprobado → publicado → obsoleto. Cada versión puede tener vigencia.'],
        ['cumplimiento', '- Cumplimiento ISO: estado de implementación de los 93 controles del Anexo A (no_implementado, en_proceso, implementado, no_aplica).'],
        ['reportes', '- Reportes: exportación en PDF y Excel de la información del SGSI e indicadores.'],
        [null, '- Notificaciones, búsqueda global y «Mi perfil» para todos los usuarios.'],
        [null, '- Administración (solo Administrador): organización (identidad, estructura, módulos), usuarios, roles y permisos, configuración y bitácora.'],
        ['asistente_ia', '- SGSI Intelligence Assistant: este asistente. Sus análisis son propuestas: nunca modifica registros por sí mismo; el usuario las revisa y decide.'],
    ];

    /**
     * @param  callable(string): bool  $moduloActivo
     * @param  list<string>  $roles  nombres de los roles existentes
     */
    public static function texto(string $plataforma, callable $moduloActivo, array $roles = []): string
    {
        $lineas = ["{$plataforma} es la plataforma de gestión de seguridad de la información (SGSI) de la organización, alineada a ISO/IEC 27001:2022. Cada usuario ve solo los módulos activos que su rol permite. Módulos disponibles:"];
        foreach (self::SECCIONES as [$modulo, $texto]) {
            if ($modulo === null || $moduloActivo($modulo)) {
                $lineas[] = $texto;
            }
        }
        if ($roles !== []) {
            $lineas[] = 'Roles definidos en esta instalación: ' . implode(', ', array_slice($roles, 0, 15)) . '.';
        }

        return implode("\n", $lineas);
    }
}
