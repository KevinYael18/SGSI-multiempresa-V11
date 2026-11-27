<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Multiempresa: los módulos de una organización solo los cambia el administrador de la plataforma. */
class ModulosDePlataformaException extends DomainException
{
    protected string $errorCode = 'MODULOS_DE_PLATAFORMA';
    protected int $httpStatus = 403;

    public function __construct()
    {
        parent::__construct('Los módulos de la organización los define el administrador de la plataforma.');
    }
}
