<?php

declare(strict_types=1);

namespace App\Services\Plataforma;

use App\Enums\EstadoOrganizacion;
use App\Models\AccesoSoporte;
use App\Models\Invitacion;
use App\Models\OperadorPlataforma;
use App\Models\Organizacion;
use App\Models\Usuario;
use App\Services\Organizacion\InvitacionService;
use App\Support\ContextoOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

/**
 * Centro de Control: indicadores GLOBALES de la plataforma e invitaciones de
 * incorporación (las del primer administrador que envía la plataforma). Solo
 * conteos y metadatos: nunca registros operativos de una organización.
 */
final class CentroControlService
{
    public function __construct(
        private readonly ContextoOrganizacion $contexto,
        private readonly OrganizacionPlataformaService $organizaciones,
        private readonly InvitacionService $invitaciones,
    ) {
    }

    /** @return array<string, mixed> */
    public function resumen(): array
    {
        $porEstado = Organizacion::query()->selectRaw('estado, COUNT(*) AS total')->groupBy('estado')->pluck('total', 'estado')
            ->map(fn ($n) => (int) $n)->all();
        $estados = [];
        foreach (EstadoOrganizacion::cases() as $e) {
            $estados[$e->value] = $porEstado[$e->value] ?? 0;
        }
        $invitaciones = $this->consultaInvitaciones();
        $soporte = AccesoSoporte::query()->whereIn('estado', AccesoSoporte::VIGENTES)->selectRaw('estado, COUNT(*) AS total')
            ->groupBy('estado')->pluck('total', 'estado')->map(fn ($n) => (int) $n)->all();
        $operadores = OperadorPlataforma::query()->with('usuario:id,two_factor_secret,two_factor_confirmado_at')->where('activo', true)->get();

        return [
            'organizaciones' => [
                'total' => array_sum($estados),
                'por_estado' => $estados,
                'creadas_30_dias' => Organizacion::query()->where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'invitaciones' => [
                'pendientes' => (clone $invitaciones)->whereNull('aceptada_en')->whereNull('revocada_en')->where('expira_en', '>', now())->count(),
                'aceptadas' => (clone $invitaciones)->whereNotNull('aceptada_en')->count(),
                'vencidas' => (clone $invitaciones)->whereNull('aceptada_en')->whereNull('revocada_en')->where('expira_en', '<=', now())->count(),
            ],
            'operadores' => [
                'activos' => $operadores->count(),
                'sin_dos_factores' => $operadores->filter(fn (OperadorPlataforma $o) => !$o->usuario?->tieneDosFactores())->count(),
            ],
            'soporte' => [
                'solicitadas' => $soporte['solicitado'] ?? 0,
                'aprobadas' => $soporte['aprobado'] ?? 0,
                'en_curso' => $soporte['activo'] ?? 0,
            ],
        ];
    }

    /** Invitaciones de incorporación: rol de administrador y enviadas por un operador. */
    private function consultaInvitaciones(): Builder
    {
        return Invitacion::query()
            ->whereHas('rol', fn ($q) => $q->where('clave_sistema', PlantillasRoles::ADMINISTRADOR))
            ->whereIn('creada_por', OperadorPlataforma::query()->select('usuario_id'));
    }

    public function invitaciones(?string $estado, ?string $organizacion, int $porPagina): LengthAwarePaginator
    {
        $q = $this->consultaInvitaciones()->with(['organizacion:id,uuid,nombre,estado', 'creador:id,nombre'])->latest('id');
        if ($organizacion) {
            $q->whereHas('organizacion', fn ($o) => $o->where('uuid', $organizacion));
        }
        match ($estado) {
            'pendiente' => $q->whereNull('aceptada_en')->whereNull('revocada_en')->where('expira_en', '>', now()),
            'aceptada' => $q->whereNotNull('aceptada_en'),
            'cancelada' => $q->whereNull('aceptada_en')->whereNotNull('revocada_en'),
            'vencida' => $q->whereNull('aceptada_en')->whereNull('revocada_en')->where('expira_en', '<=', now()),
            default => null,
        };

        return $q->paginate($porPagina);
    }

    /** @return array<string, mixed> */
    public function describirInvitacion(Invitacion $i): array
    {
        $estado = match (true) {
            $i->aceptada_en !== null => 'aceptada',
            $i->revocada_en !== null => 'cancelada',
            $i->expira_en->isPast() => 'vencida',
            default => 'pendiente',
        };

        return [
            'uuid' => $i->uuid, 'estado' => $estado, 'email' => $i->email,
            'organizacion' => $i->organizacion ? ['uuid' => $i->organizacion->uuid, 'nombre' => $i->organizacion->nombre, 'estado' => $i->organizacion->estado?->value] : null,
            'enviada_en' => $i->created_at?->toIso8601String(), 'expira_en' => $i->expira_en?->toIso8601String(),
            'aceptada_en' => $i->aceptada_en?->toIso8601String(), 'cancelada_en' => $i->revocada_en?->toIso8601String(),
            'enviada_por' => $i->creador?->nombre,
        ];
    }

    /** Reenvío: la misma lógica de incorporación (revoca la anterior y envía un enlace nuevo). */
    public function reenviar(string $uuid, Usuario $operador): void
    {
        $invitacion = $this->buscar($uuid);
        if ($invitacion->aceptada_en !== null) {
            throw ValidationException::withMessages(['invitacion' => 'Esa invitación ya se aceptó.']);
        }
        $this->organizaciones->invitarPrimerAdministrador($invitacion->organizacion, $invitacion->email, $operador);
    }

    public function cancelar(string $uuid, Usuario $operador): void
    {
        $invitacion = $this->buscar($uuid);
        if (!$invitacion->vigente()) {
            throw ValidationException::withMessages(['invitacion' => 'Solo se cancela una invitación pendiente.']);
        }
        $org = $invitacion->organizacion;
        $this->contexto->ejecutarEn($org, fn () => $this->invitaciones->revocar($invitacion, $operador));
        app(BitacoraPlataforma::class)->organizacion($org, $operador->id, 'invitacion_cancelada');
    }

    private function buscar(string $uuid): Invitacion
    {
        return $this->consultaInvitaciones()->with('organizacion')->where('uuid', $uuid)->firstOrFail();
    }
}
