<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Support\Modulos\CatalogoModulos;

/** Petición a una función de un módulo que la organización desactivó (403, no 404: el recurso existe). */
class ModuloDesactivadoException extends DomainException
{
    protected string $errorCode = 'MODULO_DESACTIVADO';
    protected int $httpStatus = 403;

    public function __construct(string $clave)
    {
        $nombre = CatalogoModulos::MODULOS[$clave]['nombre'] ?? $clave;
        parent::__construct("El módulo «{$nombre}» está desactivado para esta organización. Un administrador puede activarlo en Configuración → Módulos.");
        $this->details = ['modulo' => $clave];
    }
}
