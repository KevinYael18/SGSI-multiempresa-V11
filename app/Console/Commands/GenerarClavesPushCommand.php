<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/**
 * Genera el par de claves VAPID (P-256) para Web Push. Se generan UNA vez por
 * instalación: si se cambian, todas las suscripciones existentes dejan de
 * funcionar y cada usuario debe volver a activar las notificaciones.
 */
class GenerarClavesPushCommand extends Command
{
    protected $signature = 'sgsi:generar-claves-push';

    protected $description = 'Genera las claves VAPID para notificaciones push (copiarlas al .env)';

    public function handle(): int
    {
        if (filled(config('sgsi.web_push.clave_privada'))) {
            $this->warn('Ya hay claves VAPID configuradas. Si las reemplaza, todos los dispositivos deberán volver a activar las notificaciones.');
        }

        $claves = VAPID::createVapidKeys();

        $this->line('Agregue estas líneas al .env (la clave privada es SECRETA, no la comparta ni la versione):');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY=' . $claves['publicKey']);
        $this->line('VAPID_PRIVATE_KEY=' . $claves['privateKey']);
        $this->newLine();
        $this->line('Después: docker compose up -d app');

        return self::SUCCESS;
    }
}
