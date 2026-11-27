<?php

declare(strict_types=1);

namespace App\Exceptions;

/** La operación exige 2FA confirmada (ADR-21): la persona solo puede enrolarse. */
class DosFactoresRequeridoException extends DomainException
{
    protected string $errorCode = 'DOS_FACTORES_REQUERIDO';
    protected int $httpStatus = 403;

    public function __construct(?string $mensaje = null)
    {
        parent::__construct($mensaje ?? 'Debes activar la verificación en dos pasos para continuar. Ve a «Mi perfil» → «Verificación en dos pasos».');
    }
}
