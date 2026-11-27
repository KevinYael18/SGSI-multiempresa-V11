<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Multiempresa F9b (diseño §30.1): El acceso de soporte ya no está vigente. */
class SoporteFinalizadoException extends DomainException
{
    protected string $errorCode = 'SOPORTE_FINALIZADO';
    protected int $httpStatus = 403;

    public function __construct(?string $mensaje = null)
    {
        parent::__construct($mensaje ?? 'El acceso de soporte terminó (expiró, se revocó o ya no es válido).');
    }
}
