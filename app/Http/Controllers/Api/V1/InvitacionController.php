<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AutorizacionInsuficienteException;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Invitacion;
use App\Models\Rol;
use App\Policies\UsuarioPolicy;
use App\Services\Organizacion\InvitacionService;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\ContextoOrganizacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Invitaciones (multiempresa F2, MT-05, diseño §11.2). El token siempre viaja en
 * el CUERPO de la petición (nunca en la ruta: no queda en los registros de acceso).
 */
class InvitacionController extends Controller
{
    public const MENSAJE_INVITACION = 'Invitación enviada. Si la persona aún no es miembro, recibirá un correo para unirse.';

    public function __construct(private readonly InvitacionService $invitaciones, private readonly ContextoOrganizacion $contexto)
    {
    }

    // ---- Administración (organización activa) --------------------------------

    public function index(Request $request): JsonResponse
    {
        $this->exigirGestion($request);
        $vigentes = Invitacion::query()->with('rol')->where('organizacion_id', $this->contexto->exigir()->id)
            ->whereNull('aceptada_en')->whereNull('revocada_en')->where('expira_en', '>', now())->orderByDesc('id')->get();

        return response()->json(['data' => $vigentes->map(fn (Invitacion $i) => [
            'uuid' => $i->uuid, 'email' => $i->email, 'rol' => $i->rol?->nombre, 'expira_en' => $i->expira_en->toIso8601String(),
        ])->values()]);
    }

    /** MEM-01: respuesta idéntica exista o no la cuenta, y sea o no miembro. */
    public function store(Request $request): JsonResponse
    {
        $this->exigirGestion($request);
        $organizacion = $this->contexto->exigir();
        $datos = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'rol_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('organizacion_id', $organizacion->id)],
        ]);
        if (!UsuarioPolicy::puedeAsignarRol($request->user(), $datos['rol_id'])) {
            throw new AutorizacionInsuficienteException('invitar con el rol de administrador');
        }
        $rol = Rol::query()->deOrganizacion($organizacion->id)->findOrFail($datos['rol_id']);
        $this->invitaciones->invitar($organizacion, $datos['email'], $rol, $request->user());

        return ApiResponse::mensaje(self::MENSAJE_INVITACION, 202);
    }

    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $this->exigirGestion($request);
        $invitacion = Invitacion::query()->where('organizacion_id', $this->contexto->exigir()->id)->where('uuid', $uuid)->firstOrFail();
        $this->invitaciones->revocar($invitacion, $request->user());

        return ApiResponse::mensaje('Invitación revocada.');
    }

    // ---- Persona invitada -----------------------------------------------------

    /** Datos públicos mínimos de una invitación vigente (sin sesión). */
    public function consultar(Request $request): JsonResponse
    {
        $invitacion = $this->invitaciones->porToken($this->token($request));

        return response()->json(['data' => [
            'organizacion' => $invitacion->organizacion->nombre, 'rol' => $invitacion->rol?->nombre,
            'portal' => $invitacion->organizacion->slug, // multiempresa: su portal de acceso
            'email' => $invitacion->email, 'expira_en' => $invitacion->expira_en->toIso8601String(),
        ]]);
    }

    /** Con sesión iniciada en la cuenta invitada: se activa la membresía (sesión regenerada). */
    public function aceptar(Request $request): JsonResponse
    {
        $membresia = $this->invitaciones->aceptar($this->token($request), $request->user());
        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put(SelectorOrganizacion::CLAVE_SESION, $membresia->organizacion_id);
            \App\Support\Organizacion\PortalOrganizacion::fijar($request, $membresia->organizacion); // en adelante, el portal de esa organización
        }

        return ApiResponse::mensaje('Te uniste a la organización.');
    }

    /** Sin cuenta: se crea con el correo invitado y se inicia sesión. */
    public function registrar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:255', \Illuminate\Validation\Rules\Password::min(12)->letters()->mixedCase()->numbers()],
        ]);
        $usuario = $this->invitaciones->registrarYAceptar($this->token($request), $datos['nombre'], $datos['password']);
        Auth::guard('web')->login($usuario);
        if ($request->hasSession()) {
            $request->session()->regenerate();
            $membresia = $usuario->membresias()->with('organizacion')->latest('id')->first();
            if ($membresia !== null) {
                \App\Support\Organizacion\PortalOrganizacion::fijar($request, $membresia->organizacion); // su organización y su portal
            }
        }

        return ApiResponse::mensaje('Cuenta creada. Ya formas parte de la organización.', 201);
    }

    private function token(Request $request): string
    {
        return (string) $request->validate(['token' => ['required', 'string', 'size:80']])['token'];
    }

    private function exigirGestion(Request $request): void
    {
        $actor = $request->user();
        if (!$actor->esAdministradorDeOrganizacion() && !$actor->tienePermiso('usuarios.crear')) {
            throw new AutorizacionInsuficienteException('gestionar invitaciones');
        }
    }
}
