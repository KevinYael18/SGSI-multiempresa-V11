<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UsuarioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Multiempresa F2: rol y permisos de la MEMBRESÍA de esta persona en la
        // organización activa (nunca el rol heredado de usuarios.rol_id). Sin
        // contexto organizacional (p. ej. falta elegir organización): sin rol.
        $contexto = app(\App\Support\ContextoOrganizacion::class);
        $organizacionId = $contexto->id();
        $soporte = $contexto->soporte();
        $membresia = $soporte !== null ? null : $this->resource->membresiaEn($organizacionId);
        $rol = $membresia?->rol;

        return [
            'uuid' => $this->uuid,
            'nombre' => $this->nombre,
            'email' => $this->email,
            'rol' => $soporte !== null ? 'Soporte de plataforma (solo lectura)' : $rol?->nombre,
            'rol_clave' => $soporte !== null ? 'soporte' : $rol?->clave_sistema,
            'rol_id' => $rol?->id,
            // Usado por el frontend SOLO para mostrar/ocultar UI (nunca para
            // autorizar de verdad — eso vive en las Policies del backend).
            'permisos' => $soporte !== null ? \App\Models\Usuario::permisosDeSoporte($soporte)
                : ($membresia?->estaActiva() ? $membresia->clavesPermisos() : []),
            'estado' => $this->estado->value,
            'estado_membresia' => $membresia?->estado?->value,
            'ultimo_acceso' => $this->ultimo_acceso?->toIso8601String(),
            // Verificación en dos pasos activa (nunca se expone el secreto).
            'dos_factores' => $this->tieneDosFactores(),
            // Trazabilidad de la suspensión (solo se envía si la cuenta está suspendida).
            'suspension' => $this->when($this->estado === \App\Enums\EstadoUsuario::Suspendido, fn () => [
                'desde' => $this->suspendido_at?->toIso8601String(),
                'motivo' => $this->motivo_suspension,
                'por' => $this->suspendidoPor?->nombre,
            ]),
            // Módulo «Mi perfil»: URL (relativa, endpoint autenticado, F6) de la foto, o null → avatar con iniciales.
            'foto_url' => \App\Services\PerfilService::urlFoto($this->resource),
        ];
    }
}