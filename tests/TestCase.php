<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use App\Models\Organizacion;
use App\Support\ContextoOrganizacion;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    /**
     * Multiempresa F5: el código de PRUEBA (fábricas, aserciones) trabaja por
     * defecto dentro de la organización principal, como un administrador de UPTex.
     * Las pruebas de fail-closed limpian el contexto explícitamente.
     */
    protected function setUp(): void
    {
        parent::setUp();
        if (Schema::hasTable('organizaciones')) {
            $principal = Organizacion::query()->where('slug', 'principal')->first();
            if ($principal !== null) {
                app(ContextoOrganizacion::class)->establecer($principal);
            }
        }
    }

    /**
     * Cada petición HTTP de prueba empieza SIN contexto (como en producción, donde
     * el contenedor lo reinicia): solo ResolverOrganizacionActiva lo fija. Al
     * terminar se restaura el contexto del código de prueba.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $ctx = app(ContextoOrganizacion::class);
        [$organizacion, $membresia] = [$ctx->organizacion(), $ctx->membresia()];
        $ctx->limpiar();
        try {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        } finally {
            $actual = app(ContextoOrganizacion::class);
            $actual->limpiar();
            if ($organizacion !== null) {
                // Recargada: la petición pudo cambiar la organización (nombre, marca…).
                $actual->establecer($organizacion->fresh() ?? $organizacion, $membresia?->fresh());
            }
        }
    }

    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        // Salvaguarda: las pruebas usan RefreshDatabase. Si la configuración
        // está cacheada (config:cache en el contenedor), `php artisan test`
        // apuntaría a la base REAL e intentaría reconstruirla. Se aborta antes
        // de tocar cualquier dato si la base no es de pruebas.
        $conexion = $app['config']->get('database.default');
        $base = (string) $app['config']->get("database.connections.{$conexion}.database");
        if ($conexion !== 'sqlite' && !str_ends_with($base, '_testing')) {
            throw new \RuntimeException(
                "Pruebas abortadas: la base «{$base}» no es de pruebas (debe terminar en _testing). "
                . 'Ejecute `php artisan config:clear` o use DB_DATABASE=sgsi_uptex_testing.'
            );
        }

        return $app;
    }
}
