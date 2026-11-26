<?php

declare(strict_types=1);

namespace App\Exceptions;

/** La cuenta pertenece a varias organizaciones y aún no eligió una (diseño §11.3). */
class SeleccionOrganizacionRequeridaException extends DomainException
{
    protected string $errorCode = 'SELECCION_ORGANIZACION_REQUERIDA';
    protected int $httpStatus = 403;

    public function __construct(?string $mensaje = null)
    {
        parent::__construct($mensaje ?? 'Selecciona la organización con la que quieres trabajar.');
    }
}
