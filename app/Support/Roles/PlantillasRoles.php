<?php

declare(strict_types=1);

namespace App\Support\Roles;

/**
 * Plantillas de roles definidas en código (multiempresa F2, ADR-03, diseño §12).
 *
 * Cada organización recibe una copia de estas plantillas como roles propios
 * (`roles.organizacion_id`). Las reglas de negocio usan SIEMPRE `clave_sistema`,
 * nunca el nombre visible, que la organización podría querer mostrar distinto.
 * Los roles personalizados tienen `clave_sistema = NULL`.
 */
final class PlantillasRoles
{
    public const ADMINISTRADOR = 'administrador_organizacion';
    public const RESPONSABLE_SGSI = 'responsable_sgsi';
    public const AUDITOR = 'auditor';
    public const DIRECTOR = 'director';
    public const RESPONSABLE_ACTIVO = 'responsable_activo';
    public const CONSULTA = 'consulta';

    /**
     * clave_sistema => [nombre visible inicial, patrones de permisos].
     * Patrones: '*' (todos), 'modulo.*', '*.accion' o una clave exacta.
     * Son los mismos permisos que asignaba RolesPermisosSeeder.
     *
     * @var array<string, array{nombre: string, permisos: string|list<string>}>
     */
    public const PLANTILLAS = [
        self::ADMINISTRADOR => ['nombre' => 'Administrador', 'permisos' => '*'],
        self::AUDITOR => ['nombre' => 'Auditor', 'permisos' => ['auditorias.*', 'documentos.ver', 'documentos.crear', 'ia.usar']],
        self::RESPONSABLE_SGSI => ['nombre' => 'Responsable SGSI', 'permisos' => ['riesgos.*', 'cumplimiento.*', 'dashboard.ver', 'activos.ver', 'ia.usar', 'ia.conocimiento']],
        self::RESPONSABLE_ACTIVO => ['nombre' => 'Responsable de Activo', 'permisos' => ['activos.ver', 'activos.editar_propio', 'incidentes.ver', 'incidentes.crear', 'ia.usar']],
        self::DIRECTOR => ['nombre' => 'Director', 'permisos' => ['dashboard.ver', '*.ver', 'ia.usar']],
        self::CONSULTA => ['nombre' => 'Consulta', 'permisos' => ['*.ver', 'ia.usar']],
    ];

    /** clave_sistema de una plantilla a partir de su nombre visible inicial, o null (rol personalizado). */
    public static function claveDeNombre(?string $nombre): ?string
    {
        if ($nombre === null) {
            return null;
        }
        foreach (self::PLANTILLAS as $clave => $plantilla) {
            if (mb_strtolower(trim($nombre)) === mb_strtolower($plantilla['nombre'])) {
                return $clave;
            }
        }

        return null;
    }

    /** ¿El nombre está reservado para una plantilla? (un rol personalizado no puede usarlo). */
    public static function nombreReservado(string $nombre): bool
    {
        return self::claveDeNombre($nombre) !== null;
    }

    /** @return list<string> */
    public static function claves(): array
    {
        return array_keys(self::PLANTILLAS);
    }
}
