<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Verificación en dos pasos (2FA). */
class VerificacionDosFactoresExpiradaException extends DomainException
{
    protected string $errorCode = 'VERIFICACION_2FA_EXPIRADA';
    protected int $httpStatus = 401;

    public function __construct()
    {
        parent::__construct('La verificación expiró o superó el número de intentos. Vuelve a iniciar sesión.');
    }
}
