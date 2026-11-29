<?php

declare(strict_types=1);

namespace App\Providers;

use App\Repositories\Contracts\AccionCorrectivaRepositoryInterface;
use App\Repositories\Contracts\ActivityLogRepositoryInterface;
use App\Repositories\Contracts\ActivoRepositoryInterface;
use App\Repositories\Contracts\AuditoriaRepositoryInterface;
use App\Repositories\Contracts\ComentarioRepositoryInterface;
use App\Repositories\Contracts\ConfiguracionRepositoryInterface;
use App\Repositories\Contracts\ControlIsoRepositoryInterface;
use App\Repositories\Contracts\DocumentoRepositoryInterface;
use App\Repositories\Contracts\IncidenteRepositoryInterface;
use App\Repositories\Contracts\MatrizRiesgoRepositoryInterface;
use App\Repositories\Contracts\NotificacionRepositoryInterface;
use App\Repositories\Contracts\RiesgoRepositoryInterface;
use App\Repositories\Contracts\UsuarioRepositoryInterface;
use App\Repositories\Eloquent\AccionCorrectivaRepository;
use App\Repositories\Eloquent\ActivityLogRepository;
use App\Repositories\Eloquent\ActivoRepository;
use App\Repositories\Eloquent\AuditoriaRepository;
use App\Repositories\Eloquent\ComentarioRepository;
use App\Repositories\Eloquent\ConfiguracionRepository;
use App\Repositories\Eloquent\ControlIsoRepository;
use App\Repositories\Eloquent\DocumentoRepository;
use App\Repositories\Eloquent\IncidenteRepository;
use App\Repositories\Eloquent\MatrizRiesgoRepository;
use App\Repositories\Eloquent\NotificacionRepository;
use App\Repositories\Eloquent\RiesgoRepository;
use App\Repositories\Eloquent\UsuarioRepository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Laravel 11+/12 no autodescubre app/Exceptions/Handler.php (el
        // esqueleto configura excepciones en bootstrap/app.php) — se liga
        // aquí explícitamente para que el formato JSON uniforme de errores
        // (ver App\Exceptions\Handler) realmente entre en efecto en toda
        // /api/v1, sin tener que editar bootstrap/app.php con parches frágiles.
        $this->app->singleton(ExceptionHandler::class, \App\Exceptions\Handler::class);

        $this->app->bind(UsuarioRepositoryInterface::class, UsuarioRepository::class);
        $this->app->bind(ActivoRepositoryInterface::class, ActivoRepository::class);
        $this->app->bind(RiesgoRepositoryInterface::class, RiesgoRepository::class);
        $this->app->bind(MatrizRiesgoRepositoryInterface::class, MatrizRiesgoRepository::class);
        $this->app->bind(IncidenteRepositoryInterface::class, IncidenteRepository::class);
        $this->app->bind(AuditoriaRepositoryInterface::class, AuditoriaRepository::class);
        $this->app->bind(AccionCorrectivaRepositoryInterface::class, AccionCorrectivaRepository::class);
        $this->app->bind(ComentarioRepositoryInterface::class, ComentarioRepository::class);
        $this->app->bind(DocumentoRepositoryInterface::class, DocumentoRepository::class);
        $this->app->bind(ControlIsoRepositoryInterface::class, ControlIsoRepository::class);
        $this->app->bind(NotificacionRepositoryInterface::class, NotificacionRepository::class);
        $this->app->bind(ConfiguracionRepositoryInterface::class, ConfiguracionRepository::class);
        $this->app->bind(ActivityLogRepositoryInterface::class, ActivityLogRepository::class);

        // Plataforma configurable: una instancia por petición o trabajo de cola
        // (se reinician entre peticiones y jobs) para no consultar la
        // organización y su marca varias veces en la misma petición.
        $this->app->scoped(\App\Services\Organizacion\OrganizacionService::class);
        $this->app->scoped(\App\Services\Organizacion\ModuloService::class);
        $this->app->scoped(\App\Services\Marca\MarcaService::class);

        // Multiempresa F1: organización activa de la petición o del job (diseño §13.1).
        // scoped(): se reinicia en cada petición y en cada job, sin contexto residual.
        $this->app->scoped(\App\Support\ContextoOrganizacion::class);
        // Multiempresa: cookie XSRF propia de cada portal (sesiones independientes por organización).
        $this->app->bind(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, \App\Http\Middleware\ValidarCsrfPorPortal::class);
    }

    public function boot(): void
    {
        // Multiempresa F5: la organización activa viaja con cada trabajo en cola.
        \App\Support\Aislamiento\ContextoEnCola::registrar();

        // Multiempresa F7 (ADR-22): solo se confía en el CIDR configurado, nunca en '*'
        // (sustituye al `trustProxies` del esqueleto; aquí la configuración ya está cargada).
        $proxies = array_values(array_filter(
            array_map('trim', explode(',', (string) config('sgsi.proxies_confianza'))),
            fn (string $p) => $p !== '' && $p !== '*' && $p !== '**'
        ));
        \Illuminate\Http\Middleware\TrustProxies::at($proxies);

        // Multiempresa F5: la organización activa debe fijarse ANTES del route model
        // binding (SubstituteBindings); si no, el modelo se resolvería sin contexto
        // (fail-closed → error) o, peor, con el de otra petición.
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
        if ($kernel instanceof \Illuminate\Foundation\Http\Kernel) {
            // Una sesión por portal: el nombre de la cookie se decide antes de StartSession.
            $kernel->prependMiddleware(\App\Http\Middleware\UsarSesionDelPortal::class);
            // Correos pegados con caracteres invisibles (iPhone): se limpian antes de validar.
            $kernel->pushMiddleware(\App\Http\Middleware\LimpiarCorreos::class);
            $kernel->addToMiddlewarePriorityBefore(\Illuminate\Routing\Middleware\SubstituteBindings::class, \App\Http\Middleware\AsegurarCuentaActiva::class);
            $kernel->addToMiddlewarePriorityBefore(\Illuminate\Routing\Middleware\SubstituteBindings::class, \App\Http\Middleware\ResolverOrganizacionActiva::class);
        }
    }
}
