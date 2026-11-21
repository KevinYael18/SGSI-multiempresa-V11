<?php

declare(strict_types=1);

namespace App\Services\WebPush;

/** Resultado de enviar un push a UNA suscripción. */
enum ResultadoEnvioPush
{
    case Entregado;
    /** El servicio push respondió 404/410: el navegador canceló la suscripción. */
    case Expirada;
    /** Error temporal (red, 5xx, 429): se conserva la suscripción. */
    case Fallida;
}
