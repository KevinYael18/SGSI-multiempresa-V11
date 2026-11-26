<?php

declare(strict_types=1);

namespace App\Exceptions;

/** La pestaña esperaba otra organización activa (X-Organizacion-Esperada): la operación NO se ejecutó (diseño §13.4). */
class ContextoCambiadoException extends DomainException
{
    protected string $errorCode = 'CONTEXTO_CAMBIADO';
    protected int $httpStatus = 409;

    public function __construct(?string $mensaje = null)
    {
        parent::__construct($mensaje ?? 'La organización activa cambió en otra pestaña. Recarga la página para continuar.');
    }
}
