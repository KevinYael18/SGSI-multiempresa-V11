<?php

declare(strict_types=1);

namespace App\Services\Plataforma;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoUsuario;
use App\Exceptions\SoporteFinalizadoException;
use App\Exceptions\SoporteNoPermitidoException;
use App\Models\AccesoSoporte;
use App\Models\ActivityLog;
use App\Models\Membresia;
use App\Models\Notificacion;
use App\Models\Organizacion;
use App\Models\Usuario;
use App\Services\Organizacion\ModuloService;
use App\Support\ContextoOrganizacion;
use App\Support\Modulos\CatalogoModulos;
use App\Support\Roles\PlantillasRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de vida del acceso de soporte (multiempresa F9b, diseño §30.1, ADR-05):
 * solicitud (operador) → aprobación (admin de la org con 2FA, ≠ solicitante) →
 * inicio (sesión regenerada, ≤ 2 h) → finalización, expiración o revocación.
 *
 * El estado NUNCA se cachea: cada petición lo relee de la BD (revocación inmediata).
 */
final class AccesoSoporteService
{
    public const SESION = 'acceso_soporte_id';

    /** Módulos que nunca se conceden por soporte (lista de denegación, I-05). */
    public const MODULOS_NO_CONCEDIBLES = ['asistente_ia', 'dashboard'];

    public function __construct(private readonly ContextoOrganizacion $contexto)
    {
    }

    // ------------------------------------------------------------------ Operador

    public function solicitar(Usuario $operador, Organizacion $organizacion, string $motivo, array $modulos, bool $descargas): AccesoSoporte
    {
        $this->exigirOperadorVigente($operador);
        if (!$organizacion->esOperable()) {
            throw ValidationException::withMessages(['organizacion' => 'La organización no está activa.']);
        }
        $modulos = array_values(array_unique($modulos));
        $activos = $this->contexto->ejecutarEn($organizacion, fn () => app(ModuloService::class)->activos());
        foreach ($modulos as $m) {
            if (!isset(CatalogoModulos::MODULOS[$m]) || in_array($m, self::MODULOS_NO_CONCEDIBLES, true) || !in_array($m, $activos, true)) {
                throw ValidationException::withMessages(['modulos' => "El módulo «{$m}» no se puede incluir en un acceso de soporte."]);
            }
        }

        return DB::transaction(function () use ($operador, $organizacion, $motivo, $modulos, $descargas) {
            $acceso = new AccesoSoporte();
            $acceso->forceFill([
                'organizacion_id' => $organizacion->id, 'solicitado_por' => $operador->id, 'motivo' => $motivo,
                'modulos' => $modulos, 'incluye_descargas' => $descargas, 'estado' => 'solicitado', 'solicitado_en' => now(),
            ])->save();
            $this->registrar($acceso, 'soporte_solicitado', $operador);
            $this->notificarAdministradores($acceso, 'acceso_soporte_solicitado');

            return $acceso;
        });
    }

    public function iniciar(AccesoSoporte $acceso, Usuario $operador, Request $request): AccesoSoporte
    {
        $this->exigirOperadorVigente($operador);
        $acceso = AccesoSoporte::query()->lockForUpdate()->findOrFail($acceso->id);
        if ((int) $acceso->solicitado_por !== (int) $operador->id) {
            throw new SoporteNoPermitidoException('Solo quien solicitó el acceso puede iniciarlo.');
        }
        $this->caducarSiCorresponde($acceso);
        if ($acceso->estado !== 'aprobado') {
            throw new SoporteNoPermitidoException('El acceso no está aprobado por la organización.');
        }
        if (AccesoSoporte::query()->where('solicitado_por', $operador->id)->where('estado', 'activo')->exists()) {
            throw new SoporteNoPermitidoException('Ya tienes un acceso de soporte activo: finalízalo antes de iniciar otro.');
        }
        if (!$acceso->organizacion->esOperable()) {
            throw new SoporteNoPermitidoException('La organización no está activa.');
        }
        if (!$this->aprobadorVigente($acceso)) {
            $this->cerrar($acceso, 'revocado', null, 'aprobador_no_vigente');
            throw new SoporteNoPermitidoException('Quien aprobó el acceso ya no es administrador vigente de la organización.');
        }

        $acceso->forceFill(['estado' => 'activo', 'iniciado_en' => now(), 'expira_en' => now()->addMinutes(AccesoSoporte::MAX_MINUTOS)])->save();
        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put(self::SESION, $acceso->id);
        }
        $this->registrar($acceso, 'soporte_iniciado', $operador);
        $this->notificarAdministradores($acceso, 'acceso_soporte_iniciado');

        return $acceso;
    }

    public function finalizar(AccesoSoporte $acceso, Usuario $actor, ?Request $request = null): AccesoSoporte
    {
        if ($request?->hasSession() && (int) $request->session()->get(self::SESION) === (int) $acceso->id) {
            $request->session()->forget(self::SESION);
        }
        if (in_array($acceso->estado, AccesoSoporte::VIGENTES, true)) {
            $this->cerrar($acceso, 'finalizado', $actor, null);
            $this->notificarAdministradores($acceso, 'acceso_soporte_finalizado');
        }

        return $acceso->refresh();
    }

    /**
     * Validación en CADA petición del operador (middleware). Relee el acceso de la
     * BD; la expiración se aplica aunque la sesión siga abierta.
     */
    public function validarParaPeticion(Usuario $usuario, int $accesoId): AccesoSoporte
    {
        $acceso = AccesoSoporte::query()->with('organizacion')->find($accesoId);
        if ($acceso === null || (int) $acceso->solicitado_por !== (int) $usuario->id || $acceso->estado !== 'activo') {
            throw new SoporteFinalizadoException();
        }
        if ($acceso->expira_en === null || now()->greaterThanOrEqualTo($acceso->expira_en)) {
            $this->cerrar($acceso, 'expirado', null, 'tiempo_maximo');
            throw new SoporteFinalizadoException('El acceso de soporte expiró (máximo 2 horas).');
        }
        if (!$usuario->esOperadorPlataforma() || $usuario->estado !== EstadoUsuario::Activo) {
            $this->cerrar($acceso, 'revocado', null, 'solicitante_no_vigente');
            throw new SoporteFinalizadoException();
        }
        if (!$acceso->organizacion?->esOperable()) {
            $this->cerrar($acceso, 'revocado', null, 'organizacion_no_operable');
            throw new SoporteFinalizadoException();
        }
        if (!$this->aprobadorVigente($acceso)) {
            $this->cerrar($acceso, 'revocado', null, 'aprobador_no_vigente');
            throw new SoporteFinalizadoException();
        }

        return $acceso;
    }

    // ------------------------------------------------------------------ Organización

    public function aprobar(AccesoSoporte $acceso, Usuario $admin): AccesoSoporte
    {
        if ((int) $acceso->solicitado_por === (int) $admin->id) {
            throw new SoporteNoPermitidoException('Nadie puede aprobar su propio acceso de soporte.');
        }
        if (!$this->esAdministradorVigente($admin, (int) $acceso->organizacion_id)) {
            throw new SoporteNoPermitidoException('Solo un administrador de la organización con verificación en dos pasos puede aprobar.');
        }
        if ($acceso->estado !== 'solicitado') {
            throw ValidationException::withMessages(['estado' => 'Solo se puede aprobar una solicitud pendiente.']);
        }
        $acceso->forceFill(['estado' => 'aprobado', 'aprobado_por' => $admin->id, 'aprobado_en' => now()])->save();
        $this->registrar($acceso, 'soporte_aprobado', $admin);

        return $acceso;
    }

    public function rechazar(AccesoSoporte $acceso, Usuario $admin): AccesoSoporte
    {
        if ($acceso->estado !== 'solicitado') {
            throw ValidationException::withMessages(['estado' => 'Solo se puede rechazar una solicitud pendiente.']);
        }
        $this->cerrar($acceso, 'rechazado', $admin, null);

        return $acceso->refresh();
    }

    public function revocar(AccesoSoporte $acceso, Usuario $admin, ?string $motivo): AccesoSoporte
    {
        if (!in_array($acceso->estado, ['aprobado', 'activo'], true)) {
            throw ValidationException::withMessages(['estado' => 'El acceso ya no está vigente.']);
        }
        $this->cerrar($acceso, 'revocado', $admin, $motivo ?: 'revocado_por_la_organizacion');

        return $acceso->refresh();
    }

    // ------------------------------------------------------------------ Integridad (§30.1.1)

    /**
     * Revoca los accesos vigentes en los que la persona es solicitante o
     * aprobadora (en una organización o en todas): baja de membresía, cambio de
     * rol, suspensión global. Fail-closed.
     */
    public function revocarPorPersona(int $usuarioId, ?int $organizacionId, string $motivo): int
    {
        $accesos = AccesoSoporte::query()->whereIn('estado', AccesoSoporte::VIGENTES)
            ->where(fn ($q) => $q->where('aprobado_por', $usuarioId)->orWhere('solicitado_por', $usuarioId))
            ->when($organizacionId !== null, fn ($q) => $q->where('organizacion_id', $organizacionId))->get();
        foreach ($accesos as $acceso) {
            $porAprobador = (int) $acceso->aprobado_por === $usuarioId;
            if ($porAprobador && $organizacionId !== null && $this->aprobadorVigente($acceso)) {
                continue; // sigue siendo administradora vigente (p. ej. cambio a otro rol de admin)
            }
            $this->cerrar($acceso, 'revocado', null, $porAprobador ? 'aprobador_no_vigente' : $motivo);
        }

        return $accesos->count();
    }

    /** Tarea programada: solo actualiza estados y notifica (la petición ya aplica la expiración). */
    public function actualizarEstados(): array
    {
        $caducados = 0;
        foreach (AccesoSoporte::query()->where('estado', 'aprobado')->get() as $acceso) {
            $caducados += $this->caducarSiCorresponde($acceso) ? 1 : 0;
        }
        $expirados = 0;
        foreach (AccesoSoporte::query()->where('estado', 'activo')->where('expira_en', '<=', now())->get() as $acceso) {
            $this->cerrar($acceso, 'expirado', null, 'tiempo_maximo');
            $this->notificarAdministradores($acceso, 'acceso_soporte_finalizado');
            $expirados++;
        }

        return ['caducados' => $caducados, 'expirados' => $expirados];
    }

    public function aprobadorVigente(AccesoSoporte $acceso): bool
    {
        $aprobador = $acceso->aprobado_por ? Usuario::query()->find($acceso->aprobado_por) : null;

        return $aprobador !== null && $this->esAdministradorVigente($aprobador, (int) $acceso->organizacion_id);
    }

    private function esAdministradorVigente(Usuario $u, int $organizacionId): bool
    {
        return $u->estado === EstadoUsuario::Activo && $u->tieneDosFactores()
            && Membresia::query()->where('usuario_id', $u->id)->where('organizacion_id', $organizacionId)
                ->where('estado', EstadoMembresia::Activa->value)
                ->whereHas('rol', fn ($q) => $q->where('clave_sistema', PlantillasRoles::ADMINISTRADOR))->exists();
    }

    private function exigirOperadorVigente(Usuario $operador): void
    {
        if (!$operador->esOperadorPlataforma() || !$operador->tieneDosFactores() || $operador->estado !== EstadoUsuario::Activo) {
            throw new SoporteNoPermitidoException('Solo un operador de plataforma vigente con 2FA puede solicitar o usar soporte.');
        }
    }

    private function caducarSiCorresponde(AccesoSoporte $acceso): bool
    {
        if ($acceso->estado === 'aprobado' && $acceso->aprobado_en !== null
            && $acceso->aprobado_en->copy()->addHours(AccesoSoporte::HORAS_CADUCIDAD_APROBACION)->lessThanOrEqualTo(now())) {
            $this->cerrar($acceso, 'caducado', null, 'aprobacion_no_usada_24h');

            return true;
        }

        return false;
    }

    private function cerrar(AccesoSoporte $acceso, string $estado, ?Usuario $actor, ?string $motivo): void
    {
        $cambios = ['estado' => $estado];
        if (in_array($estado, ['revocado'], true)) {
            $cambios += ['revocado_en' => now(), 'revocado_por' => $actor?->id, 'motivo_revocacion' => $motivo];
        } else {
            $cambios += ['finalizado_en' => now()];
            if ($motivo !== null) {
                $cambios['motivo_revocacion'] = $motivo;
            }
        }
        $acceso->forceFill($cambios)->save();
        $this->registrar($acceso, 'soporte_' . $estado, $actor, $motivo);
    }

    // ------------------------------------------------------------------ Bitácora y avisos

    /** Plataforma (solo metadatos) y organización (con acceso_soporte_id), diseño §25. */
    private function registrar(AccesoSoporte $acceso, string $evento, ?Usuario $actor, ?string $motivo = null): void
    {
        $base = ['entidad' => 'accesos_soporte', 'entidad_id' => $acceso->id, 'usuario_id' => $actor?->id, 'accion' => 'update', 'created_at' => now()];
        $detalle = array_filter(['evento' => $evento, 'acceso' => $acceso->uuid, 'motivo' => $motivo]);
        $this->contexto->comoPlataforma(function () use ($base, $detalle, $acceso) {
            $r = new ActivityLog($base + ['cambios' => $detalle + ['organizacion' => $acceso->organizacion?->uuid]]);
            $r->forceFill(['ambito' => 'plataforma', 'acceso_soporte_id' => $acceso->id])->save();
        });
        $this->contexto->ejecutarEn($acceso->organizacion, function () use ($base, $detalle, $acceso) {
            $r = new ActivityLog($base + ['cambios' => $detalle + ['modulos' => $acceso->modulos, 'incluye_descargas' => $acceso->incluye_descargas]]);
            $r->forceFill(['ambito' => 'soporte', 'acceso_soporte_id' => $acceso->id])->save();
        });
    }

    private function notificarAdministradores(AccesoSoporte $acceso, string $tipo): void
    {
        $organizacion = $acceso->organizacion;
        $this->contexto->ejecutarEn($organizacion, function () use ($acceso, $tipo, $organizacion) {
            $admins = Membresia::query()->where('organizacion_id', $organizacion->id)->where('estado', EstadoMembresia::Activa->value)
                ->whereHas('rol', fn ($q) => $q->where('clave_sistema', PlantillasRoles::ADMINISTRADOR))->pluck('usuario_id');
            foreach ($admins as $id) {
                Notificacion::query()->create(['usuario_id' => $id, 'tipo' => $tipo, 'leida' => false, 'datos' => [
                    'acceso' => $acceso->uuid, 'operador' => $acceso->solicitante?->nombre, 'modulos' => $acceso->modulos,
                    'expira_en' => $acceso->expira_en?->toIso8601String(),
                ]]);
            }
        });
    }

    /** @return array<string, mixed> */
    public function describir(AccesoSoporte $a): array
    {
        return [
            'uuid' => $a->uuid, 'estado' => $a->estado, 'organizacion' => $a->organizacion?->uuid, 'organizacion_nombre' => $a->organizacion?->nombre,
            'operador' => $a->solicitante?->nombre, 'aprobado_por' => $a->aprobador?->nombre, 'motivo' => $a->motivo,
            'modulos' => $a->modulos, 'incluye_descargas' => $a->incluye_descargas,
            'solicitado_en' => $a->solicitado_en?->toIso8601String(), 'aprobado_en' => $a->aprobado_en?->toIso8601String(),
            'iniciado_en' => $a->iniciado_en?->toIso8601String(), 'expira_en' => $a->expira_en?->toIso8601String(),
            'finalizado_en' => ($a->finalizado_en ?? $a->revocado_en)?->toIso8601String(), 'motivo_revocacion' => $a->motivo_revocacion,
        ];
    }
}
