<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Operación de una organización sin organización activa resuelta (multiempresa, diseño §13.1). */
class ContextoOrganizacionalRequeridoException extends DomainException
{
    protected string $errorCode = 'CONTEXTO_ORGANIZACIONAL_REQUERIDO';
    protected int $httpStatus = 403;

    public function __construct(?string $mensaje = null)
    {
        parent::__construct($mensaje ?? 'Esta operación requiere una organización activa.');
    }
}
