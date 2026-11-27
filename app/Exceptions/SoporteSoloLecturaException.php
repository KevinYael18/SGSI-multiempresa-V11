<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Multiempresa F9b (diseño §30.1): El acceso de soporte es de solo lectura. */
class SoporteSoloLecturaException extends DomainException
{
    protected string $errorCode = 'SOPORTE_SOLO_LECTURA';
    protected int $httpStatus = 403;

    public function __construct(?string $mensaje = null)
    {
        parent::__construct($mensaje ?? 'Durante un acceso de soporte solo se permite consultar.');
    }
}
