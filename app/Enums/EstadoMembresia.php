<?php

declare(strict_types=1);

namespace App\Enums;

/** Estados de una membresía (diseño multiempresa §11.1). */
enum EstadoMembresia: string
{
    case Invitada = 'invitada';
    case Activa = 'activa';
    case Suspendida = 'suspendida';
    case Revocada = 'revocada';
}
