<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Multiempresa F9b (diseño §30.1): Ruta o módulo fuera del acceso de soporte. */
class SoporteNoPermitidoException extends DomainException
{
    protected string $errorCode = 'SOPORTE_NO_PERMITIDO';
    protected int $httpStatus = 403;

    public function __construct(?string $mensaje = null)
    {
        parent::__construct($mensaje ?? 'Esta función no está incluida en el acceso de soporte aprobado.');
    }
}
