<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Support\Modulos\CatalogoModulos;

/** Cambio de módulo que rompería una dependencia o un módulo esencial (422). */
class ModuloDependenciaException extends DomainException
{
    protected string $errorCode = 'MODULO_DEPENDENCIA';
    protected int $httpStatus = 422;

    public static function esencial(string $clave): self
    {
        $e = new self('«' . self::nombre($clave) . '» es un módulo esencial de la plataforma y no se puede desactivar.');
        $e->errorCode = 'MODULO_ESENCIAL';
        $e->details = ['modulo' => $clave];

        return $e;
    }

    public static function dependientes(string $clave, array $dependientes): self
    {
        $e = new self('No se puede desactivar «' . self::nombre($clave) . '»: lo usan ' . self::lista($dependientes) . '. Desactívalos primero o confirma la desactivación en cascada.');
        $e->details = ['modulo' => $clave, 'dependientes_activos' => $dependientes];

        return $e;
    }

    public static function requiere(string $clave, array $requeridos): self
    {
        $e = new self('Para activar «' . self::nombre($clave) . '» también deben estar activos ' . self::lista($requeridos) . '. Confirma la activación en cascada.');
        $e->details = ['modulo' => $clave, 'requeridos_inactivos' => $requeridos];

        return $e;
    }

    private static function nombre(string $clave): string
    {
        return CatalogoModulos::MODULOS[$clave]['nombre'] ?? $clave;
    }

    private static function lista(array $claves): string
    {
        return implode(', ', array_map(static fn ($c) => '«' . self::nombre($c) . '»', $claves));
    }
}
