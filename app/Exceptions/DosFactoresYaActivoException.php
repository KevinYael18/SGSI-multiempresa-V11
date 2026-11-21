<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Verificación en dos pasos (2FA). */
class DosFactoresYaActivoException extends DomainException
{
    protected string $errorCode = 'DOS_FACTORES_YA_ACTIVO';
    protected int $httpStatus = 409;

    public function __construct()
    {
        parent::__construct('La verificación en dos pasos ya está activa en tu cuenta.');
    }
}
