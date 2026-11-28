<?php

declare(strict_types=1);

namespace App\Support\Plataforma;

/**
 * Permisos de los OPERADORES de plataforma (equipo de la instalación). Son
 * distintos de los roles de una organización: un administrador de organización
 * nunca los tiene. Ser operador activo con 2FA da acceso al Centro de Control
 * (resumen, organizaciones e invitaciones en modo consulta); cada acción
 * administrativa exige además su permiso.
 */
final class PermisosPlataforma
{
    public const CREAR_ORGANIZACIONES = 'organizaciones.crear';
    public const ESTADO_ORGANIZACIONES = 'organizaciones.estado';
    public const CONFIGURAR_ORGANIZACIONES = 'organizaciones.configurar';
    public const INVITACIONES = 'invitaciones.gestionar';
    public const SOPORTE = 'soporte.gestionar';
    public const BITACORA = 'bitacora.ver';
    public const CUENTAS = 'cuentas.gestionar';
    public const OPERADORES = 'operadores.gestionar';

    /** @var array<string, array{0: string, 1: string}> clave => [nombre, descripción] */
    public const CATALOGO = [
        self::CREAR_ORGANIZACIONES => ['Crear organizaciones', 'Dar de alta organizaciones nuevas.'],
        self::ESTADO_ORGANIZACIONES => ['Cambiar el estado', 'Activar, suspender, reactivar y desactivar organizaciones.'],
        self::CONFIGURAR_ORGANIZACIONES => ['Configurar organizaciones', 'Módulos, dirección de acceso y app Android.'],
        self::INVITACIONES => ['Invitaciones', 'Invitar, reenviar y cancelar la invitación del primer administrador.'],
        self::SOPORTE => ['Accesos de soporte', 'Solicitar, iniciar y finalizar accesos de soporte (los aprueba la organización).'],
        self::BITACORA => ['Bitácora', 'Consultar la bitácora de plataforma.'],
        self::CUENTAS => ['Cuentas y recuperaciones', 'Suspender o reactivar cuentas y atender recuperaciones de la verificación en dos pasos.'],
        self::OPERADORES => ['Operadores de plataforma', 'Crear operadores, cambiar sus permisos, habilitarlos y deshabilitarlos.'],
    ];

    /** @return list<string> */
    public static function todos(): array
    {
        return array_keys(self::CATALOGO);
    }

    /** @param  array<mixed>  $permisos  @return list<string> solo claves conocidas, sin repetir y en orden de catálogo */
    public static function normalizar(array $permisos): array
    {
        return array_values(array_intersect(self::todos(), $permisos));
    }

    /** @return list<array{clave: string, nombre: string, descripcion: string}> */
    public static function catalogo(): array
    {
        return array_map(fn (string $k) => ['clave' => $k, 'nombre' => self::CATALOGO[$k][0], 'descripcion' => self::CATALOGO[$k][1]], self::todos());
    }
}
