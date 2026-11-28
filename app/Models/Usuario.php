<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoUsuario;
use App\Models\Concerns\TieneUuidPublico;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Usuario extends Authenticatable
{
    use HasFactory, SoftDeletes, TieneUuidPublico, HasApiTokens, Notifiable;

    protected $table = 'usuarios';

    protected $fillable = ['nombre', 'email', 'password_hash', 'rol_id', 'estado'];

    protected $hidden = ['password_hash', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected $casts = [
        'estado' => EstadoUsuario::class,
        'ultimo_acceso' => 'datetime',
        'bloqueado_hasta' => 'datetime',
        'suspendido_at' => 'datetime',
        // 2FA: el secreto se cifra con APP_KEY; los códigos de recuperación se
        // guardan como hashes SHA-256 (un respaldo de la BD no permite usarlos).
        'two_factor_secret' => 'encrypted',
        'two_factor_recovery_codes' => 'array',
        'two_factor_confirmado_at' => 'datetime',
    ];

    // Sanctum/Auth esperan getAuthPassword(); el campo se llama password_hash
    // por convención explícita del diccionario de datos (Fase 2 §5.1).
    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class);
    }

    /** Multiempresa F1: pertenencias de esta identidad a organizaciones (ADR-02). */
    public function membresias(): HasMany
    {
        return $this->hasMany(Membresia::class);
    }

    /**
     * Membresías que permiten trabajar: membresía activa en una organización
     * operable (diseño §11.1). La cuenta global activa la verifica AsegurarCuentaActiva.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Membresia>
     */
    public function membresiasOperables(): \Illuminate\Database\Eloquent\Collection
    {
        return $this->membresias()
            ->where('estado', \App\Enums\EstadoMembresia::Activa->value)
            ->whereHas('organizacion', fn ($q) => $q->where('estado', \App\Enums\EstadoOrganizacion::Activa->value))
            ->with('organizacion')
            ->orderBy('organizacion_id')
            ->get();
    }

    /**
     * Multiempresa F2 (ADR-02, ADR-03): la autorización usa la membresía de la
     * organización ACTIVA. `usuarios.rol_id` queda como espejo heredado de la
     * membresía de la organización principal (solo para rollback; lo escribe
     * MembresiaService). La sincronización usuario → membresía de la F1 se retiró.
     */
    public function membresiaActiva(): ?Membresia
    {
        $membresia = app(\App\Support\ContextoOrganizacion::class)->membresia();

        return $membresia !== null && (int) $membresia->usuario_id === (int) $this->id ? $membresia : null;
    }

    /** Membresía de esta identidad en una organización (cualquier estado), con su rol. */
    public function membresiaEn(?int $organizacionId): ?Membresia
    {
        if ($organizacionId === null) {
            return null;
        }
        $activa = $this->membresiaActiva();
        if ($activa !== null && (int) $activa->organizacion_id === $organizacionId) {
            return $activa;
        }

        return $this->relationLoaded('membresias')
            ? $this->membresias->firstWhere('organizacion_id', $organizacionId)
            : $this->membresias()->with('rol')->where('organizacion_id', $organizacionId)->first();
    }

    /** Rol de la membresía activa (null sin contexto o con la membresía no activa). */
    public function rolActivo(): ?Rol
    {
        $membresia = $this->membresiaActiva();

        return $membresia?->estaActiva() ? $membresia->rol : null;
    }

    public function tieneRolSistema(string $claveSistema): bool
    {
        return $this->rolActivo()?->clave_sistema === $claveSistema;
    }

    public function operador(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OperadorPlataforma::class);
    }

    /** Operador de plataforma ACTIVO (ADR-04). No implica ningún permiso organizacional. */
    public function esOperadorPlataforma(): bool
    {
        return OperadorPlataforma::query()->where('usuario_id', $this->id)->where('activo', true)->exists();
    }

    /** Permisos del Centro de Control de un operador ACTIVO (vacío si no lo es). */
    public function permisosPlataforma(): array
    {
        $operador = OperadorPlataforma::query()->where('usuario_id', $this->id)->where('activo', true)->first();

        return $operador?->permisos() ?? [];
    }

    public function tienePermisoPlataforma(string $permiso): bool
    {
        return in_array($permiso, $this->permisosPlataforma(), true);
    }

    /**
     * ¿Esta persona está OBLIGADA a tener 2FA en la organización activa?
     * (P-7 / ADR-21): administradores siempre; todos si la organización tiene
     * `politica_2fa = todos`. Los operadores se controlan en EsOperadorPlataforma.
     */
    public function requiereDosFactores(): bool
    {
        $membresia = $this->membresiaActiva();
        if ($membresia === null || !$membresia->estaActiva()) {
            return false;
        }
        if ($membresia->rol?->esAdministrador()) {
            return true;
        }

        return ($membresia->organizacion?->politica_2fa ?? 'administradores') === 'todos';
    }

    public function esAdministradorDeOrganizacion(): bool
    {
        return $this->tieneRolSistema(\App\Support\Roles\PlantillasRoles::ADMINISTRADOR);
    }

    public function departamentosConAlcance(): BelongsToMany
    {
        return $this->belongsToMany(Departamento::class, 'user_department_scope', 'usuario_id', 'departamento_id')->withPivotValue('organizacion_id', app(\App\Support\ContextoOrganizacion::class)->id());
    }

    public function activosResponsable(): HasMany
    {
        return $this->hasMany(Activo::class, 'responsable_id');
    }

    public function incidentesReportados(): HasMany
    {
        return $this->hasMany(Incidente::class, 'reportado_por');
    }

    public function notificaciones(): HasMany
    {
        return $this->hasMany(Notificacion::class);
    }

    /**
     * Permiso de la membresía ACTIVA (diseño §12). Sin contexto o con la
     * membresía no activa devuelve false (fail-closed). Los permisos nunca se
     * suman entre organizaciones.
     */
    public function tienePermiso(string $clave): bool
    {
        // F9b: en un acceso de soporte, solo «{módulo}.ver» de los módulos aprobados.
        $soporte = app(\App\Support\ContextoOrganizacion::class)->soporte();
        if ($soporte !== null) {
            return (int) $soporte->solicitado_por === (int) $this->id && in_array($clave, self::permisosDeSoporte($soporte), true);
        }

        $membresia = $this->membresiaActiva();

        return $membresia !== null && $membresia->estaActiva() && in_array($clave, $membresia->clavesPermisos(), true);
    }

    /** Permisos sintetizados de un acceso de soporte (solo lectura; PD-05: dashboard). @return list<string> */
    public static function permisosDeSoporte(\App\Models\AccesoSoporte $acceso): array
    {
        $permisos = ['dashboard.ver'];
        foreach ((array) $acceso->modulos as $modulo) {
            $permisos[] = ($modulo === 'inventario' ? 'activos' : $modulo) . '.ver';
        }

        return array_values(array_unique($permisos));
    }

    public function bloqueado(): bool
    {
        return $this->bloqueado_hasta !== null && $this->bloqueado_hasta->isFuture();
    }
    /** 2FA activo = secreto confirmado con un código de la app autenticadora. */
    public function tieneDosFactores(): bool
    {
        return $this->two_factor_confirmado_at !== null && $this->two_factor_secret !== null;
    }

    public function estaSuspendido(): bool
    {
        return $this->estado === EstadoUsuario::Suspendido;
    }

    public function suspendidoPor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'suspendido_por');
    }

    public function sendPasswordResetNotification($token): void
    {
    $this->notify(new \App\Notifications\RestablecerPasswordNotification($token));
    } 
}