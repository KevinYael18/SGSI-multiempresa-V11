<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ContextoOrganizacionalRequeridoException;
use App\Models\Membresia;
use App\Models\Organizacion;

/**
 * Organización activa de la petición o del job en curso (multiempresa,
 * diseño §13.1, ADR-06).
 *
 * Se registra con `scoped()`: Laravel la reinicia en cada petición y en cada
 * job, así que no puede filtrarse de una operación a otra. Además, el
 * middleware ResolverOrganizacionActiva la limpia explícitamente al terminar.
 *
 * El valor solo lo fija el servidor (desde la sesión validada), nunca un dato
 * enviado por el cliente.
 *
 * F1: los modelos de dominio todavía no se filtran por organización (F3–F5).
 * F3: `comoPlataforma()` es el `sinContexto()` del diseño (solo plataforma, consola y migraciones).
 */
final class ContextoOrganizacion
{
    private ?Organizacion $organizacion = null;

    private ?Membresia $membresia = null;

    /** Modo plataforma (F3): sin filtro de organización. Solo dentro de comoPlataforma(). */
    private bool $plataforma = false;

    /** F9b: acceso de soporte vigente (contexto de SOLO LECTURA, sin membresía). */
    private ?\App\Models\AccesoSoporte $soporte = null;

    /** Contexto de soporte: la organización del acceso, sin membresía (diseño §30.1). */
    public function establecerSoporte(Organizacion $organizacion, \App\Models\AccesoSoporte $acceso): void
    {
        if ((int) $acceso->organizacion_id !== (int) $organizacion->id) {
            throw new \LogicException('El acceso de soporte no pertenece a la organización del contexto.');
        }
        $this->organizacion = $organizacion;
        $this->membresia = null;
        $this->soporte = $acceso;
    }

    public function soporte(): ?\App\Models\AccesoSoporte
    {
        return $this->soporte;
    }

    public function esSoporte(): bool
    {
        return $this->soporte !== null;
    }

    public function establecer(Organizacion $organizacion, ?Membresia $membresia = null): void
    {
        if ($membresia !== null && (int) $membresia->organizacion_id !== (int) $organizacion->id) {
            throw new \LogicException('La membresía no pertenece a la organización del contexto.');
        }
        $this->organizacion = $organizacion;
        $this->membresia = $membresia;
        $this->soporte = null;
    }

    public function limpiar(): void
    {
        $this->organizacion = null;
        $this->membresia = null;
        $this->plataforma = false;
        $this->soporte = null;
    }

    public function tieneContexto(): bool
    {
        return $this->organizacion !== null;
    }

    public function organizacion(): ?Organizacion
    {
        return $this->organizacion;
    }

    public function membresia(): ?Membresia
    {
        return $this->membresia;
    }

    public function id(): ?int
    {
        return $this->organizacion?->id;
    }

    public function esPlataforma(): bool
    {
        return $this->plataforma;
    }

    /**
     * Ejecuta `$fn` en MODO PLATAFORMA (diseño §13.1 `sinContexto()`): las
     * consultas de modelos aislados no se filtran y se pueden crear registros
     * GLOBALES de los modelos mixtos. Solo para App\Plataforma\*, seeders,
     * migraciones y el comando de integridad (prueba de arquitectura). Se restaura
     * el estado anterior aunque falle.
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    public function comoPlataforma(callable $fn): mixed
    {
        [$anterior, $organizacion, $membresia, $soporte] = [$this->plataforma, $this->organizacion, $this->membresia, $this->soporte];
        [$this->plataforma, $this->organizacion, $this->membresia, $this->soporte] = [true, null, null, null];
        try {
            return $fn();
        } finally {
            [$this->plataforma, $this->organizacion, $this->membresia, $this->soporte] = [$anterior, $organizacion, $membresia, $soporte];
        }
    }

    /** Organización activa o excepción: nunca «todas» (fail-closed). */
    public function exigir(): Organizacion
    {
        return $this->organizacion ?? throw new ContextoOrganizacionalRequeridoException();
    }

    /**
     * Ejecuta `$fn` con otra organización activa y restaura la anterior al
     * terminar, aunque falle (para jobs y comandos, diseño §13.4).
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    public function ejecutarEn(Organizacion $organizacion, callable $fn, ?Membresia $membresia = null): mixed
    {
        [$anterior, $membresiaAnterior, $plataformaAnterior, $soporteAnterior] = [$this->organizacion, $this->membresia, $this->plataforma, $this->soporte];
        $this->establecer($organizacion, $membresia);
        $this->plataforma = false; // dentro de una organización, siempre filtrado
        try {
            return $fn();
        } finally {
            [$this->organizacion, $this->membresia, $this->plataforma, $this->soporte] = [$anterior, $membresiaAnterior, $plataformaAnterior, $soporteAnterior];
        }
    }
}
