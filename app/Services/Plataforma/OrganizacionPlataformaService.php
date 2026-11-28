<?php

declare(strict_types=1);

namespace App\Services\Plataforma;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoOrganizacion;
use App\Models\ActivityLog;
use App\Models\Activo;
use App\Models\ConfiguracionSistema;
use App\Models\DocumentoVersion;
use App\Models\Evidencia;
use App\Models\IaRegistroUso;
use App\Models\Incidente;
use App\Models\Membresia;
use App\Models\Organizacion;
use App\Models\Riesgo;
use App\Models\Usuario;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Services\Organizacion\InvitacionService;
use App\Support\ContextoOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Administración GLOBAL de organizaciones por el operador de plataforma
 * (multiempresa F9a, diseño §30). Nunca devuelve registros operativos: solo
 * metadatos de la organización y CONTEOS agregados (PLT-03).
 */
final class OrganizacionPlataformaService
{
    /** Transiciones permitidas: acción => [estados de origen, estado destino]. */
    private const TRANSICIONES = [
        // También se reactiva una desactivada (los datos se conservaron).
        'activar' => [[EstadoOrganizacion::EnConfiguracion, EstadoOrganizacion::Suspendida, EstadoOrganizacion::Desactivada], EstadoOrganizacion::Activa],
        'suspender' => [[EstadoOrganizacion::Activa], EstadoOrganizacion::Suspendida],
        'desactivar' => [[EstadoOrganizacion::EnConfiguracion, EstadoOrganizacion::Suspendida], EstadoOrganizacion::Desactivada],
    ];

    public function __construct(
        private readonly ContextoOrganizacion $contexto,
        private readonly InstaladorRolesOrganizacion $instalador,
        private readonly InvitacionService $invitaciones,
    ) {
    }

    /** @return array<string, mixed> */
    public function describir(Organizacion $o, bool $conAdministradores = false): array
    {
        // Identidad pública (logo compacto y color) para reconocerla en el Centro de Control.
        $marca = $this->contexto->ejecutarEn($o, function () {
            $publica = app(\App\Services\Marca\MarcaService::class)->publica();

            return ['logo' => $publica['logos']['compacto'] ?? null, 'color' => $publica['colores']['primario'] ?? null];
        });
        $estadisticas = $this->contexto->ejecutarEn($o, fn () => [
            'miembros_activos' => Membresia::query()->where('organizacion_id', $o->id)->where('estado', EstadoMembresia::Activa->value)->count(),
            'activos' => Activo::query()->count(),
            'riesgos' => Riesgo::query()->count(),
            'incidentes' => Incidente::query()->count(),
            'archivos' => Evidencia::query()->count() + DocumentoVersion::query()->count(),
            'bytes' => (int) Evidencia::query()->sum('tamano_bytes') + (int) DocumentoVersion::query()->sum('tamano_bytes'),
            'tokens_ia_hoy' => (int) IaRegistroUso::query()->where('created_at', '>=', now()->startOfDay())->sum(DB::raw('tokens_entrada + tokens_salida')),
            'modulos_activos' => count(app(\App\Services\Organizacion\ModuloService::class)->activos()),
        ]);
        // Última actividad registrada en su bitácora (solo la fecha).
        $ultima = $this->contexto->ejecutarEn($o, fn () => ActivityLog::query()->max('created_at'));

        return array_filter([
            'uuid' => $o->uuid,
            'nombre' => $o->nombre,
            'nombre_corto' => $o->nombre_corto,
            'slug' => $o->slug,
            'portal' => '/acceso/' . $o->slug, // dirección de acceso de la organización
            'estado' => $o->estado?->value ?? EstadoOrganizacion::Activa->value,
            'estado_cambiado_en' => $o->estado_cambiado_en?->toIso8601String(),
            'motivo_estado' => $o->motivo_estado,
            'principal' => $o->slug === 'principal',
            'creada_en' => $o->created_at?->toIso8601String(),
            'ultima_actividad' => $ultima ? \Illuminate\Support\Carbon::parse($ultima)->toIso8601String() : null,
            'logo' => $marca['logo'],
            'color' => $marca['color'],
            'estadisticas' => $estadisticas,
            'administradores' => $conAdministradores ? $this->administradores($o) : null,
        ], fn ($v) => $v !== null);
    }

    /** @return list<array{uuid: string, nombre: string, email: string, estado: string}> */
    public function administradores(Organizacion $o): array
    {
        return Membresia::query()->with('usuario:id,uuid,nombre,email')
            ->where('organizacion_id', $o->id)
            ->whereHas('rol', fn ($q) => $q->where('clave_sistema', PlantillasRoles::ADMINISTRADOR))
            ->get()->map(fn (Membresia $m) => [
                'uuid' => $m->usuario->uuid, 'nombre' => $m->usuario->nombre, 'email' => $m->usuario->email, 'estado' => $m->estado->value,
            ])->values()->all();
    }

    public function crear(array $datos, Usuario $operador): Organizacion
    {
        return DB::transaction(function () use ($datos, $operador) {
            // Sin nulos: las columnas con valor por defecto (tipo, sector…) lo conservan.
            $organizacion = new Organizacion(array_filter([
                'nombre' => $datos['nombre'], 'nombre_sistema' => $datos['nombre_sistema'] ?? 'SGSI',
                'nombre_corto' => $datos['nombre_corto'] ?? Str::limit($datos['nombre'], 20, ''),
                'tipo' => $datos['tipo'] ?? null, 'sector' => $datos['sector'] ?? null,
            ], fn ($v) => $v !== null));
            $organizacion->forceFill([
                'uuid' => (string) Str::uuid(), 'slug' => $this->slugLibre($datos['nombre']),
                'estado' => EstadoOrganizacion::EnConfiguracion, 'estado_cambiado_en' => now(), 'estado_cambiado_por' => $operador->id,
            ])->save();

            // Plantillas de roles, matriz de riesgo y parámetros por defecto (dentro de la organización nueva).
            $this->instalador->instalar($organizacion);
            $this->contexto->ejecutarEn($organizacion, function () use ($organizacion) {
                (new \Database\Seeders\MatrizRiesgoSeeder())->run();
                (new \Database\Seeders\ConfiguracionSistemaSeeder())->run();
                ConfiguracionSistema::query()->where('clave', 'nombre_institucion')->update(['valor' => $organizacion->nombre]);
            });
            $this->registrar($organizacion, $operador, 'organizacion_creada', ['estado' => EstadoOrganizacion::EnConfiguracion->value]);

            return $organizacion;
        });
    }

    public function cambiarEstado(Organizacion $organizacion, string $accion, string $motivo, Usuario $operador): Organizacion
    {
        [$origenes, $destino] = self::TRANSICIONES[$accion] ?? throw ValidationException::withMessages(['accion' => 'Acción no reconocida.']);
        if ($organizacion->slug === 'principal' && $destino !== EstadoOrganizacion::Activa) {
            // Salvaguarda: suspender la organización de la instalación dejaría fuera a todo UPTex.
            throw ValidationException::withMessages(['accion' => 'La organización de la instalación no se puede suspender ni desactivar desde el panel.']);
        }
        $actual = $organizacion->estado ?? EstadoOrganizacion::Activa;
        if (!in_array($actual, $origenes, true)) {
            throw ValidationException::withMessages(['accion' => "No se puede {$accion} una organización en estado «{$actual->value}»."]);
        }

        return DB::transaction(function () use ($organizacion, $accion, $motivo, $operador, $actual, $destino) {
            $organizacion->forceFill([
                'estado' => $destino, 'estado_cambiado_en' => now(), 'estado_cambiado_por' => $operador->id, 'motivo_estado' => $motivo,
            ])->save();
            $this->registrar($organizacion, $operador, 'organizacion_' . $destino->value, ['antes' => $actual->value, 'despues' => $destino->value, 'motivo' => $motivo]);

            return $organizacion->refresh();
        });
    }

    /**
     * Cambia la dirección de acceso (/acceso/{portal}). La de la instalación es fija
     * («principal»). Los enlaces y apps anteriores dejan de abrir esta organización.
     */
    public function cambiarPortal(Organizacion $organizacion, string $portal, Usuario $operador): Organizacion
    {
        $portal = mb_strtolower(trim($portal));
        if ($organizacion->slug === \App\Support\Organizacion\PortalOrganizacion::INSTALACION) {
            throw ValidationException::withMessages(['portal' => 'La dirección de la organización de la instalación es fija (/acceso/principal).']);
        }
        if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])$/', $portal) || in_array($portal, ['principal', 'plataforma', 'login', 'api'], true)) {
            throw ValidationException::withMessages(['portal' => 'Usa de 2 a 40 letras minúsculas, números o guiones (sin espacios ni acentos).']);
        }
        if (Organizacion::query()->where('slug', $portal)->whereKeyNot($organizacion->id)->exists()) {
            throw ValidationException::withMessages(['portal' => 'Esa dirección ya la usa otra organización.']);
        }
        $anterior = $organizacion->slug;
        $organizacion->forceFill(['slug' => $portal])->save();
        $this->registrar($organizacion, $operador, 'portal_cambiado', ['antes' => $anterior, 'despues' => $portal]);

        return $organizacion->refresh();
    }

    /** Primera membresía de administrador (por invitación). Solo si la organización no tiene uno activo. */
    public function invitarPrimerAdministrador(Organizacion $organizacion, string $email, Usuario $operador): void
    {
        $tieneAdmin = collect($this->administradores($organizacion))->contains(fn ($a) => $a['estado'] === EstadoMembresia::Activa->value);
        if ($tieneAdmin) {
            throw ValidationException::withMessages(['email' => 'La organización ya tiene un administrador activo: él gestiona sus usuarios.']);
        }
        $rol = \App\Models\Rol::query()->where('organizacion_id', $organizacion->id)->where('clave_sistema', PlantillasRoles::ADMINISTRADOR)->firstOrFail();
        $this->contexto->ejecutarEn($organizacion, fn () => $this->invitaciones->invitar($organizacion, $email, $rol, $operador));
        $this->registrar($organizacion, $operador, 'primer_administrador_invitado', []);
    }

    /** Bitácora de plataforma (organizacion_id NULL): solo metadatos del evento. */
    public function bitacora(int $porPagina, array $filtros = []): \Illuminate\Pagination\LengthAwarePaginator
    {
        return $this->contexto->comoPlataforma(fn () => ActivityLog::query()->with('usuario:id,uuid,nombre')
            ->whereNull('organizacion_id')
            ->when($filtros['evento'] ?? null, fn ($q, $e) => $q->where('cambios->evento', $e))
            ->when($filtros['organizacion'] ?? null, fn ($q, $o) => $q->where('cambios->organizacion', $o))
            ->when($filtros['operador'] ?? null, fn ($q, $u) => $q->whereHas('usuario', fn ($w) => $w->where('uuid', $u)))
            ->when($filtros['desde'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($d)->startOfDay()))
            ->when($filtros['hasta'] ?? null, fn ($q, $h) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($h)->endOfDay()))
            ->latest('id')->paginate($porPagina));
    }

    /** Evento en la plataforma (metadatos) y en la organización (diseño §25: ámbito plataforma y organización). */
    private function registrar(Organizacion $organizacion, Usuario $operador, string $evento, array $detalle): void
    {
        $datos = ['entidad' => 'organizaciones', 'entidad_id' => $organizacion->id, 'usuario_id' => $operador->id, 'accion' => 'update', 'created_at' => now()];
        $this->contexto->comoPlataforma(fn () => ActivityLog::registrar($datos + ['cambios' => ['evento' => $evento, 'organizacion' => $organizacion->uuid] + array_diff_key($detalle, ['motivo' => 1])]));
        $this->contexto->ejecutarEn($organizacion, fn () => ActivityLog::registrar($datos + ['cambios' => ['evento' => $evento] + $detalle]));
    }

    private function slugLibre(string $nombre): string
    {
        $base = Str::limit(Str::slug($nombre) ?: 'organizacion', 50, '');
        $slug = $base;
        for ($i = 2; Organizacion::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
