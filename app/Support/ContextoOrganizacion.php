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
 * `sinContexto()` (solo plataforma) llega con el panel de plataforma (F9a).
 */
final class ContextoOrganizacion
{
    private ?Organizacion $organizacion = null;

    private ?Membresia $membresia = null;

    public function establecer(Organizacion $organizacion, ?Membresia $membresia = null): void
    {
        if ($membresia !== null && (int) $membresia->organizacion_id !== (int) $organizacion->id) {
            throw new \LogicException('La membresía no pertenece a la organización del contexto.');
        }
        $this->organizacion = $organizacion;
        $this->membresia = $membresia;
    }

    public function limpiar(): void
    {
        $this->organizacion = null;
        $this->membresia = null;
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
        [$anterior, $membresiaAnterior] = [$this->organizacion, $this->membresia];
        $this->establecer($organizacion, $membresia);
        try {
            return $fn();
        } finally {
            $this->organizacion = $anterior;
            $this->membresia = $membresiaAnterior;
        }
    }
}
