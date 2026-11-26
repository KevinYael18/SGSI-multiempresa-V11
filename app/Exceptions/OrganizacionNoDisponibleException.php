<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Se pidió activar una organización sin membresía activa u organización no operable. No revela cuál de las dos ocurre. */
class OrganizacionNoDisponibleException extends DomainException
{
    protected string $errorCode = 'ORGANIZACION_NO_DISPONIBLE';
    protected int $httpStatus = 403;

    public function __construct(?string $mensaje = null)
    {
        parent::__construct($mensaje ?? 'No puedes trabajar en esa organización.');
    }
}
