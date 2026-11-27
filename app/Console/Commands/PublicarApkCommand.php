<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Organizacion;
use App\Models\Usuario;
use App\Services\Plataforma\AppMovilService;
use Illuminate\Console\Command;

/**
 * Multiempresa: publica desde la consola del servidor la APK de una organización
 * (alternativa a subirla en el panel de plataforma). Exige un operador vigente.
 *   php artisan sgsi:publicar-apk ept /ruta/sgsi-ept-1.1.0.apk --version=1.1.0 --operador=correo@…
 */
class PublicarApkCommand extends Command
{
    protected $signature = 'sgsi:publicar-apk {portal} {archivo} {--version=} {--operador=}';

    protected $description = 'Publica la APK Android de una organización (solo la verán y descargarán sus miembros).';

    public function handle(AppMovilService $apps): int
    {
        $org = Organizacion::query()->where('slug', (string) $this->argument('portal'))->first();
        $operador = Usuario::query()->where('email', (string) $this->option('operador'))->first();
        $archivo = (string) $this->argument('archivo');
        if ($org === null || !is_file($archivo)) {
            $this->error('Organización o archivo no encontrados.');

            return self::FAILURE;
        }
        if ($operador === null || !$operador->esOperadorPlataforma()) {
            $this->error('--operador debe ser el correo de un operador de plataforma vigente.');

            return self::FAILURE;
        }
        $app = $apps->publicar($org, $archivo, (string) ($this->option('version') ?: '1.0.0'), $operador);
        $this->info("Publicada la app {$app->version} de «{$org->nombre}» (sha256 {$app->sha256}).");

        return self::SUCCESS;
    }
}
