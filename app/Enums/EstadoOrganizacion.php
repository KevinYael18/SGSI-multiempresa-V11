<?php

declare(strict_types=1);

namespace App\Enums;

/** Estados de una organización (diseño multiempresa §10.2). */
enum EstadoOrganizacion: string
{
    case EnConfiguracion = 'en_configuracion';
    case Activa = 'activa';
    case Suspendida = 'suspendida';
    case Desactivada = 'desactivada';
    case EnBaja = 'en_baja';

    /**
     * ¿Sus miembros pueden trabajar en ella?
     * En la F1 solo `activa`. El acceso del administrador a una organización
     * `en_configuracion` depende de los roles por organización (F2) y del alta
     * de organizaciones (F9a), así que todavía no se habilita.
     */
    public function operable(): bool
    {
        return $this === self::Activa;
    }
}
