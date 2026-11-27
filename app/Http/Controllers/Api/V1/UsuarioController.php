<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoUsuario;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUsuarioRequest;
use App\Http\Requests\UpdateUsuarioRequest;
use App\Http\Resources\UsuarioResource;
use App\Http\Responses\ApiResponse;
use App\Models\Membresia;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\GestionCuentasService;
use App\Services\Organizacion\MembresiaService;
use App\Support\Bitacora;
use App\Support\ContextoOrganizacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

/**
 * Gestión de las personas de la ORGANIZACIÓN ACTIVA (multiempresa F2, P-1).
 *
 * - Solo se listan y gestionan miembros de la organización activa; un uuid de
 *   otra persona responde 404 (aunque el actor sea administrador: el
 *   Gate::before no salta esta regla, que se aplica aquí explícitamente).
 * - El rol y el estado son los de la MEMBRESÍA (MembresiaService).
 * - Los datos de la IDENTIDAD global (nombre, correo, contraseña) solo se editan
 *   si la cuenta no pertenece a otras organizaciones: así el administrador de
 *   una organización no puede tomar el control del acceso de esa persona a otra.
 * - La suspensión GLOBAL de la cuenta es del operador de plataforma
 *   (PlataformaUsuarioController).
 */
class UsuarioController extends Controller
{
    public function __construct(
        private readonly ContextoOrganizacion $contexto,
        private readonly MembresiaService $membresias,
    ) {
    }

    #[OA\Get(path: '/api/v1/usuarios', tags: ['Usuarios'], summary: 'Lista las personas con membresía en la organización activa')]
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Usuario::class);
        $organizacionId = $this->contexto->exigir()->id;

        $usuarios = Usuario::query()
            ->whereHas('membresias', fn ($q) => $q->where('organizacion_id', $organizacionId))
            ->with(['membresias' => fn ($q) => $q->where('organizacion_id', $organizacionId)->with('rol.permisos'), 'rol'])
            ->orderBy('nombre')
            ->paginate(\App\Support\Paginacion::porPagina($request, 15));

        return ApiResponse::coleccion(UsuarioResource::collection($usuarios));
    }

    #[OA\Post(path: '/api/v1/usuarios', tags: ['Usuarios'], summary: 'Crea una cuenta nueva y su membresía en la organización activa')]
    public function store(StoreUsuarioRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $organizacion = $this->contexto->exigir();
        $rol = Rol::query()->deOrganizacion($organizacion->id)->findOrFail($datos['rol_id']);

        $usuario = DB::transaction(function () use ($datos, $organizacion, $rol, $request) {
            $usuario = Usuario::query()->create([
                'nombre' => $datos['nombre'],
                'email' => $datos['email'],
                'password_hash' => Hash::make($datos['password']),
                // Espejo heredado (compatibilidad): el rol de su primera membresía.
                'rol_id' => $rol->id,
                'estado' => EstadoUsuario::Activo->value,
            ]);
            $this->membresias->crear($usuario, $organizacion, $rol);

            Bitacora::registrar('usuarios', $usuario->id, $request->user()->id, 'create', [
                'evento' => 'usuario_creado',
                'nombre' => $usuario->nombre,
                'email' => $usuario->email,
                'rol_id' => $rol->id,
                'organizacion_id' => $organizacion->id,
            ]);

            return $usuario;
        });

        return ApiResponse::creado(new UsuarioResource($usuario->load('rol.permisos')));
    }

    #[OA\Put(path: '/api/v1/usuarios/{usuario}', tags: ['Usuarios'], summary: 'Edita el rol (membresía) y, si la cuenta solo pertenece a esta organización, nombre, correo o contraseña')]
    public function update(UpdateUsuarioRequest $request, Usuario $usuario): JsonResponse
    {
        $membresia = $this->membresiaEnContexto($usuario);
        $datos = $request->validated();
        $rolId = $datos['rol_id'] ?? null;
        unset($datos['rol_id']);

        if (!empty($datos['password'])) {
            $datos['password_hash'] = Hash::make($datos['password']);
        }
        unset($datos['password']);
        $passwordCambiada = isset($datos['password_hash']);

        if ($datos !== [] && $this->perteneceAOtrasOrganizaciones($usuario)) {
            throw ValidationException::withMessages(['usuario' => 'Esta cuenta también pertenece a otras organizaciones: aquí solo puedes cambiar su rol y su estado en esta organización.']);
        }

        $antes = $usuario->only(['nombre', 'email']);
        DB::transaction(function () use ($usuario, $membresia, $datos, $rolId, $request) {
            if ($datos !== []) {
                $usuario->update($datos);
            }
            if ($rolId !== null) {
                $rol = Rol::query()->deOrganizacion((int) $membresia->organizacion_id)->findOrFail($rolId);
                $this->membresias->cambiarRol($membresia, $rol, $request->user());
            }
        });

        // Contraseña restablecida por un administrador: se cierran las sesiones
        // abiertas de esa cuenta (salvo la propia, si se edita a sí mismo).
        if ($passwordCambiada && !$usuario->is($request->user())) {
            app(GestionCuentasService::class)->cerrarTodasLasSesiones($usuario);
        }

        $cambios = Bitacora::diferencias($antes, $usuario->only(['nombre', 'email']));
        if ($passwordCambiada) {
            $cambios['contrasena_restablecida_por_administrador'] = true;
        }
        if ($cambios !== []) {
            Bitacora::registrar('usuarios', $usuario->id, $request->user()->id, 'update', ['evento' => 'usuario_editado'] + $cambios);
        }

        return ApiResponse::item(new UsuarioResource($usuario->fresh()->load('rol.permisos')));
    }

    #[OA\Patch(
        path: '/api/v1/usuarios/{usuario}/suspender',
        tags: ['Usuarios'],
        summary: 'Alterna suspendida/activa la MEMBRESÍA de la persona en la organización activa (nunca la propia). No cambia la cuenta global. Acepta `motivo` al suspender.'
    )]
    public function suspender(Request $request, Usuario $usuario): JsonResponse
    {
        $membresia = $this->membresiaEnContexto($usuario);
        $this->authorize('suspender', $usuario);
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:255']], [
            'motivo.max' => 'El motivo no puede superar 255 caracteres.',
        ]);

        $membresia->estado === EstadoMembresia::Activa
            ? $this->membresias->suspender($membresia, $request->user(), $datos['motivo'] ?? null)
            : $this->membresias->reactivar($membresia, $request->user());

        return ApiResponse::item(new UsuarioResource($usuario->fresh()->load('rol.permisos')));
    }

    #[OA\Patch(
        path: '/api/v1/usuarios/{usuario}/revocar',
        tags: ['Usuarios'],
        summary: 'Revoca la membresía de la persona en la organización activa (deja de ser miembro; su historia se conserva)'
    )]
    public function revocar(Request $request, Usuario $usuario): JsonResponse
    {
        $membresia = $this->membresiaEnContexto($usuario);
        $this->authorize('suspender', $usuario);
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:255']]);

        $this->membresias->revocar($membresia, $request->user(), $datos['motivo'] ?? null);

        return ApiResponse::item(new UsuarioResource($usuario->fresh()->load('rol.permisos')));
    }

    /** Membresía de la persona en la organización activa; 404 si no es miembro (no revela cuentas ajenas). */
    private function membresiaEnContexto(Usuario $usuario): Membresia
    {
        $membresia = $usuario->membresias()->with('rol')->where('organizacion_id', $this->contexto->exigir()->id)->first();

        return $membresia ?? throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(Usuario::class);
    }

    private function perteneceAOtrasOrganizaciones(Usuario $usuario): bool
    {
        return $usuario->membresias()->where('organizacion_id', '<>', $this->contexto->exigir()->id)
            ->where('estado', '<>', EstadoMembresia::Revocada->value)->exists();
    }
}
