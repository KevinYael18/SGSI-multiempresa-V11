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
    /** INT-02: hallazgos del detector de consultas en TODA la suite (SGSI_DETECTOR=1). @var array<string, int> */
    private static array $hallazgosDetector = [];

    private static bool $resumenRegistrado = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('SGSI_DETECTOR') === '1') {
            $this->activarDetectorConsultas();
        }
        if (Schema::hasTable('organizaciones')) {
            $principal = Organizacion::query()->where('slug', 'principal')->first();
            if ($principal !== null) {
                app(ContextoOrganizacion::class)->establecer($principal);
            }
        }
    }

    /**
     * INT-02 (diseño §34): toda consulta a una tabla organizacional sin
     * `organizacion_id` hecha desde código de app/ es sospechosa, salvo en modo
     * plataforma explícito o en las piezas autorizadas (reglas, integridad,
     * comandos de operador). Las consultas del propio código de prueba no cuentan.
     */
    private function activarDetectorConsultas(): void
    {
        $permitidos = ['app/Rules/', 'app/Support/Aislamiento/', 'app/Console/Commands/', 'app/Models/Scopes/'];
        $raiz = base_path() . '/';
        $detector = new \App\Support\Aislamiento\DetectorConsultas();
        \Illuminate\Support\Facades\DB::listen(function (\Illuminate\Database\Events\QueryExecuted $q) use ($detector, $permitidos, $raiz) {
            if (app(ContextoOrganizacion::class)->esPlataforma()) {
                return;
            }
            $origen = null;
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60) as $marco) {
                $archivo = str_replace($raiz, '', $marco['file'] ?? '');
                if (str_starts_with($archivo, 'app/')) {
                    $origen = $archivo . ':' . ($marco['line'] ?? 0);
                    break;
                }
            }
            if ($origen === null) {
                return; // pruebas, migraciones o el propio framework
            }
            foreach ($permitidos as $p) {
                if (str_starts_with($origen, $p)) {
                    return;
                }
            }
            // Tablas organizacionales «por construcción» (roles, membresías, marca, módulos,
            // invitaciones): acceso por clave o token desde un registro ya validado (lista blanca).
            $sql = strtolower($q->sql);
            if (preg_match_all('/(?:from|join|update)\s+`?([a-z_]+)`?/', $sql, $m)
                && array_diff($m[1], ['roles', 'organizacion_membresias', 'organizacion_marcas', 'organizacion_modulos', 'organizacion_invitaciones', 'permisos', 'role_permission']) === []
                && preg_match('/`?id`? (=|in) |token_hash/', $sql)) {
                return;
            }
            $antes = count($detector->sospechosas());
            $detector->revisar($q->sql);
            if (count($detector->sospechosas()) > $antes) {
                $clave = $origen . ' | ' . mb_substr(preg_replace('/\s+/', ' ', $q->sql), 0, 160);
                self::$hallazgosDetector[$clave] = (self::$hallazgosDetector[$clave] ?? 0) + 1;
            }
        });
        if (!self::$resumenRegistrado) {
            self::$resumenRegistrado = true;
            register_shutdown_function(function () {
                fwrite(STDERR, "\nDETECTOR INT-02: " . count(self::$hallazgosDetector) . " consultas sospechosas distintas\n");
                foreach (self::$hallazgosDetector as $c => $n) {
                    fwrite(STDERR, "  [{$n}x] {$c}\n");
                }
            });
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
