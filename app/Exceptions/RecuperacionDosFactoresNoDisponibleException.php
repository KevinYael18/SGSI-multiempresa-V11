<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Paso de la recuperación asistida de la 2FA que no procede (token inválido, falta un requisito o la espera de 24 h). */
class RecuperacionDosFactoresNoDisponibleException extends DomainException
{
    protected string $errorCode = 'RECUPERACION_2FA_NO_DISPONIBLE';
    protected int $httpStatus = 422;

    public function __construct(string $mensaje = 'El enlace o la solicitud de recuperación no es válido, ya se usó o expiró.')
    {
        parent::__construct($mensaje);
    }
}
