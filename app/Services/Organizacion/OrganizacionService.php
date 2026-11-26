<?php

declare(strict_types=1);

namespace App\Services\Organizacion;

use App\Models\Organizacion;
use App\Models\Usuario;
use App\Support\Bitacora;
use App\Support\CacheVersionado;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Punto único de acceso a la organización que usa la plataforma.
 *
 * Toda lectura pasa por actual(). Desde la F1 multiempresa, en las peticiones
 * autenticadas devuelve la organización ACTIVA de la sesión (ContextoOrganizacion);
 * fuera de ellas, la organización de la instalación (ver actual()).
 */
class OrganizacionService
{
    public const TIPOS = [
        'educativa' => 'Institución educativa', 'empresa' => 'Empresa', 'gobierno' => 'Gobierno o sector público',
        'salud' => 'Salud', 'financiera' => 'Servicios financieros', 'ong' => 'Organización sin fines de lucro', 'otra' => 'Otra',
    ];

    public const TIPOS_UNIDAD = [
        'direccion' => 'Dirección', 'departamento' => 'Departamento', 'area' => 'Área', 'unidad' => 'Unidad administrativa',
        'sucursal' => 'Sucursal', 'coordinacion' => 'Coordinación', 'oficina' => 'Oficina', 'equipo' => 'Equipo',
    ];

    /** Formatos de fecha admitidos (patrón PHP => ejemplo). */
    public const FORMATOS_FECHA = ['d/m/Y' => '31/12/2026', 'Y-m-d' => '2026-12-31', 'm/d/Y' => '12/31/2026', 'd-m-Y' => '31-12-2026'];

    /**
     * Preferencias con estructura fija: solo se guardan estas claves, con su tipo.
     * Cada una tiene un efecto real en el sistema (ver docs/plataforma).
     */
    public const PREFERENCIAS = [
        'reportes_pie' => ['tipo' => 'texto', 'max' => 240, 'defecto' => null],
        'reportes_marca_agua' => ['tipo' => 'booleano', 'defecto' => true],
        'reportes_mostrar_contacto' => ['tipo' => 'booleano', 'defecto' => true],
        'correo_pie' => ['tipo' => 'texto', 'max' => 240, 'defecto' => null],
    ];

    private ?Organizacion $enMemoria = null;

    public function actual(): Organizacion
    {
        // Multiempresa F1 (diseño §13.1): en una petición autenticada la
        // organización es la del contexto validado por ResolverOrganizacionActiva.
        $contexto = app(\App\Support\ContextoOrganizacion::class)->organizacion();
        if ($contexto !== null) {
            return $contexto;
        }

        // Sin contexto (páginas públicas de marca, jobs, scheduler y consola) se
        // conserva el comportamiento anterior: la organización de la instalación.
        // Esos procesos reciben un contexto explícito en F7 (jobs) y F9 (marca
        // pública, ADR-23); hasta entonces solo existe una organización real.
        if ($this->enMemoria !== null) {
            return $this->enMemoria;
        }

        $id = Cache::remember(CacheVersionado::clave('organizacion', 'id'), now()->addHour(), fn () => Organizacion::query()->orderBy('id')->value('id'));
        $organizacion = $id ? Organizacion::query()->find($id) : null;

        // Instalación sin la fila (no debería ocurrir: la crea la migración).
        return $this->enMemoria = $organizacion ?? Organizacion::query()->firstOrCreate(['slug' => 'principal'], [
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'nombre' => 'Mi organización', 'nombre_sistema' => 'Sistema de Gestión de Seguridad de la Información', 'nombre_corto' => 'SGSI',
        ]);
    }

    public function preferencia(string $clave): mixed
    {
        $definicion = self::PREFERENCIAS[$clave] ?? null;

        return $definicion === null ? null : ($this->actual()->preferencias[$clave] ?? $definicion['defecto']);
    }

    public function actualizar(array $datos, Usuario $actor): Organizacion
    {
        return DB::transaction(function () use ($datos, $actor) {
            /** @var Organizacion $org */
            $org = Organizacion::query()->lockForUpdate()->findOrFail($this->actual()->id);
            if (array_key_exists('preferencias', $datos)) {
                $datos['preferencias'] = array_merge($org->preferencias ?? [], $datos['preferencias'] ?? []);
            }
            $antes = $org->only(array_keys($datos));
            $org->fill($datos)->save();
            $cambios = Bitacora::diferencias($antes, $org->only(array_keys($datos)));
            if ($cambios !== []) {
                Bitacora::registrar('organizaciones', $org->id, $actor->id, 'update', ['evento' => 'organizacion_actualizada'] + $cambios);
            }
            $this->olvidar();

            return $org;
        });
    }

    public function avanzarAsistente(int $paso, Usuario $actor): Organizacion
    {
        $org = $this->actual();
        if ($org->configurada_en === null && $paso > $org->asistente_paso) {
            $org->forceFill(['asistente_paso' => min(8, $paso)])->save();
        }

        return $org;
    }

    public function finalizarAsistente(Usuario $actor): Organizacion
    {
        $org = $this->actual();
        if ($org->configurada_en === null) {
            $org->forceFill(['configurada_en' => now(), 'asistente_paso' => 8])->save();
            Bitacora::registrar('organizaciones', $org->id, $actor->id, 'update', ['evento' => 'asistente_inicial_completado']);
        }
        $this->olvidar();

        return $org;
    }

    public function olvidar(): void
    {
        $this->enMemoria = null;
        // La organización del contexto es la misma fila: se recarga para no servir datos viejos.
        app(\App\Support\ContextoOrganizacion::class)->organizacion()?->refresh();
        CacheVersionado::invalidar('organizacion');
    }
}
