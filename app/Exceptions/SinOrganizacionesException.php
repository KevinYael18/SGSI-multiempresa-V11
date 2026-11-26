<?php

declare(strict_types=1);

namespace App\Exceptions;

/** La cuenta no tiene ninguna membresía activa en una organización operable (diseño §11.3). */
class SinOrganizacionesException extends DomainException
{
    protected string $errorCode = 'SIN_ORGANIZACIONES';
    protected int $httpStatus = 403;

    public function __construct(?string $mensaje = null)
    {
        parent::__construct($mensaje ?? 'Tu cuenta no tiene organizaciones disponibles. Comunícate con el administrador de tu organización.');
    }
}
