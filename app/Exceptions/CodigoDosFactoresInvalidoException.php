<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Verificación en dos pasos (2FA). */
class CodigoDosFactoresInvalidoException extends DomainException
{
    protected string $errorCode = 'CODIGO_2FA_INVALIDO';
    protected int $httpStatus = 422;

    public function __construct()
    {
        parent::__construct('El código no es válido o ya fue utilizado. Revisa la hora de tu celular e inténtalo de nuevo.');
    }
}
