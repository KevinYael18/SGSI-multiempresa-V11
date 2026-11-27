<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\EstadoUsuario;
use App\Exceptions\CodigoDosFactoresInvalidoException;
use App\Exceptions\CuentaSuspendidaException;
use App\Exceptions\VerificacionDosFactoresExpiradaException;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RestablecerPasswordRequest;
use App\Http\Requests\SolicitarRecuperacionRequest;
use App\Http\Requests\ValidarTokenRecuperacionRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Responses\RespuestaSesion;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\ContextoOrganizacion;
use App\Models\Usuario;
use App\Support\Bitacora;
use App\Services\AuthService;
use App\Services\DosFactoresService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use OpenApi\Attributes as OA;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AuthController extends Controller
{
    /** Clave de sesión del primer paso superado (contraseña correcta, falta el 2FA). */
    private const SESION_2FA = 'login.dos_factores';
    private const MINUTOS_VIGENCIA_2FA = 5;
    private const MAX_INTENTOS_2FA = 5;

    private const MENSAJE_RECUPERACION ='Si el correo pertenece a una cuenta de esta organización, recibirás en unos minutos un enlace para restablecer tu contraseña. '
        . 'Si ya lo solicitaste, espera un minuto antes de pedir otro.';

    public function __construct(private readonly AuthService $authService)
    {
    }

    #[OA\Post(
        path: '/api/v1/login',
        tags: ['Auth'],
        summary: 'Inicia sesión vía Sanctum (cookie + CSRF), no tokens Bearer',
        requestBody: new OA\RequestBody(required: true),
        responses: [
            new OA\Response(response: 200, description: 'Autenticado, cookie de sesión emitida'),
            new OA\Response(response: 401, description: 'Credenciales inválidas o cuenta bloqueada'),
        ]
    )]
    public function login(LoginRequest $request): JsonResponse
    {
        $usuario = $this->authService->autenticar(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->ip()
        );

        // Multiempresa: cada organización tiene SU portal; solo sus miembros entran por él.
        // Misma respuesta que unas credenciales incorrectas (no revela si la cuenta existe en otra).
        $portal = \App\Support\Organizacion\PortalOrganizacion::deSolicitud($request);
        if (!\App\Support\Organizacion\PortalOrganizacion::admite($portal, $usuario)) {
            Bitacora::registrar('usuarios', $usuario->id, null, 'update', [
                'evento' => 'login_fuera_de_portal', 'portal' => mb_substr((string) $request->input('organizacion', 'principal'), 0, 60), 'ip' => $request->ip(),
            ]);
            throw new \Illuminate\Auth\AuthenticationException('Credenciales inválidas.');
        }

        if ($usuario->tieneDosFactores()) {
            // Contraseña correcta pero SIN sesión: solo se recuerda, por unos
            // minutos, quién superó el primer paso (nuevo ID contra fijación).
            $request->session()->regenerate();
            $request->session()->put(self::SESION_2FA, [
                'id' => $usuario->id,
                'expira' => now()->addMinutes(self::MINUTOS_VIGENCIA_2FA)->getTimestamp(),
                'intentos' => 0,
                'portal' => $portal->id,
            ]);

            return response()->json(['data' => ['requiere_2fa' => true]]);
        }

        return $this->completarInicioSesion($request, $usuario, $portal);
    }

    #[OA\Post(
        path: '/api/v1/login/2fa',
        tags: ['Auth'],
        summary: 'Segundo paso del inicio de sesión: código TOTP o código de recuperación',
        responses: [
            new OA\Response(response: 200, description: 'Autenticado, cookie de sesión emitida'),
            new OA\Response(response: 401, description: 'Sin primer paso vigente o demasiados intentos'),
            new OA\Response(response: 422, description: 'Código incorrecto'),
        ]
    )]
    public function verificarDosFactores(Request $request, DosFactoresService $dosFactores): JsonResponse
    {
        $datos = $request->validate([
            'codigo' => ['nullable', 'string', 'max:10', 'required_without:codigo_recuperacion'],
            'codigo_recuperacion' => ['nullable', 'string', 'max:20'],
        ], ['codigo.required_without' => 'Escribe el código de 6 dígitos de tu app o un código de recuperación.']);

        $pendiente = $request->session()->get(self::SESION_2FA);
        $usuario = is_array($pendiente) && ($pendiente['expira'] ?? 0) >= now()->getTimestamp()
            ? Usuario::query()->find($pendiente['id'] ?? null)
            : null;
        if ($usuario === null) {
            $request->session()->forget(self::SESION_2FA);
            throw new VerificacionDosFactoresExpiradaException();
        }

        // La cuenta pudo suspenderse entre el primer y el segundo paso.
        if ($usuario->estado !== EstadoUsuario::Activo) {
            $request->session()->forget(self::SESION_2FA);
            throw new CuentaSuspendidaException();
        }

        if (!$dosFactores->verificarInicioSesion($usuario, $datos['codigo'] ?? null, $datos['codigo_recuperacion'] ?? null)) {
            $this->registrarFalloDosFactores($request, $usuario, $pendiente);
        }

        $request->session()->forget(self::SESION_2FA);
        $usoCodigoRecuperacion = !empty($datos['codigo_recuperacion']);
        $portal = \App\Models\Organizacion::query()->find($pendiente['portal'] ?? null)
            ?? \App\Models\Organizacion::query()->where('slug', \App\Support\Organizacion\PortalOrganizacion::INSTALACION)->first();

        $respuesta = $this->completarInicioSesion($request, $usuario, $portal);
        // R2FA-01 (F2): tras entrar con un código de recuperación la sesión queda
        // restringida al perfil hasta generar códigos nuevos (ExigirDosFactores).
        if ($usoCodigoRecuperacion) {
            $request->session()->put(\App\Http\Middleware\ExigirDosFactores::SESION_REGENERAR_CODIGOS, true);
        }

        return $respuesta;
    }

    /** @param array{id:int, expira:int, intentos:int} $pendiente */
    private function registrarFalloDosFactores(Request $request, Usuario $usuario, array $pendiente): never
    {
        $intentos = (int) $pendiente['intentos'] + 1;
        Bitacora::registrar('usuarios', $usuario->id, null, 'update', [
            'evento' => '2fa_fallido',
            'intento' => $intentos,
            'ip' => $request->ip(),
        ]);

        if ($intentos >= self::MAX_INTENTOS_2FA) {
            $request->session()->forget(self::SESION_2FA);
            throw new VerificacionDosFactoresExpiradaException();
        }

        $request->session()->put(self::SESION_2FA, array_merge($pendiente, ['intentos' => $intentos]));
        throw new CodigoDosFactoresInvalidoException();
    }

    private function completarInicioSesion(Request $request, Usuario $usuario, ?\App\Models\Organizacion $portal = null): JsonResponse
    {
        Auth::login($usuario);
        $request->session()->regenerate();
        if ($portal !== null) {
            \App\Support\Organizacion\PortalOrganizacion::fijar($request, $portal); // la sesión queda en la organización del portal
        }
        $this->authService->registrarInicioSesion($usuario);

        // Multiempresa F1 (diseño §11.3): con una sola membresía operable la
        // organización se activa sola; con varias, la SPA muestra el selector.
        $membresia = app(SelectorOrganizacion::class)->activarTrasInicioSesion($request, $usuario);
        // F2: la respuesta lleva el rol y los permisos de la membresía activa.
        if ($membresia !== null) {
            app(ContextoOrganizacion::class)->establecer($membresia->organizacion, $membresia);
        }

        return RespuestaSesion::crear($request, $usuario, $membresia);
    }

    #[OA\Post(path: '/api/v1/logout', tags: ['Auth'], summary: 'Cierra la sesión actual')]
    public function logout(Request $request): JsonResponse
{
    Auth::guard('web')->logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return ApiResponse::mensaje('Sesión cerrada.');
}

    #[OA\Get(path: '/api/v1/me', tags: ['Auth'], summary: 'Usuario autenticado actual')]
    public function me(Request $request): JsonResponse
    {
        // El contexto lo resolvió ResolverOrganizacionActiva (modo opcional).
        return RespuestaSesion::crear($request, $request->user(), app(ContextoOrganizacion::class)->membresia());
    }

    #[OA\Post(
        path: '/api/v1/olvide-password',
        tags: ['Auth'],
        summary: 'Envía por SMTP un enlace de recuperación de contraseña (respuesta genérica: no revela si el correo existe)',
        responses: [
            new OA\Response(response: 200, description: 'Solicitud procesada'),
            new OA\Response(response: 503, description: 'El servidor de correo rechazó o no aceptó el envío'),
        ]
    )]
    public function solicitarRecuperacion(SolicitarRecuperacionRequest $request): JsonResponse
    {
        $email = $request->string('email')->trim()->toString();

        // Cuentas suspendidas: no se envía enlace (no podrían usarlo para entrar),
        // pero la respuesta es la misma para no revelar el estado de la cuenta.
        $titular = Usuario::query()->where('email', $email)->first();
        if ($titular !== null && $titular->estaSuspendido()) {
            Bitacora::registrar('usuarios', $titular->id, null, 'update', [
                'evento' => 'recuperacion_rechazada_cuenta_suspendida',
                'ip' => $request->ip(),
            ]);

            return ApiResponse::mensaje(self::MENSAJE_RECUPERACION);
        }

        try {
            // Password Broker nativo: genera el token (se guarda HASHEADO en
            // password_reset_tokens), y llama a Usuario::sendPasswordResetNotification(),
            // que envía el correo de forma SÍNCRONA por el mailer configurado.
            // Multiempresa: el correo sale con la marca del PORTAL desde el que se pidió y su
            // enlace vuelve a ese portal. Solo a miembros de esa organización (respuesta igual si no).
            $portal = \App\Support\Organizacion\PortalOrganizacion::deSolicitud($request);
            if ($titular === null || !\App\Support\Organizacion\PortalOrganizacion::admite($portal, $titular)) {
                return ApiResponse::mensaje(self::MENSAJE_RECUPERACION);
            }
            $estado = app(ContextoOrganizacion::class)->ejecutarEn($portal, fn () => Password::sendResetLink(['email' => $email]));
        } catch (TransportExceptionInterface $e) {
            // El servidor SMTP no aceptó el mensaje: NO se responde "enviado".
            Log::error('Recuperación de contraseña: el servidor de correo rechazó el envío.', [
                'mailer' => config('mail.default'),
                'host' => config('mail.mailers.smtp.host'),
                'puerto' => config('mail.mailers.smtp.port'),
                'error' => $e->getMessage(),
            ]);

            // El token ya se había creado: se elimina para que el usuario pueda
            // reintentar de inmediato (si no, el throttle del broker haría que
            // el siguiente intento respondiera "enviado" sin enviar nada).
            $broker = Password::broker();
            if ($usuario = $broker->getUser(['email' => $email])) {
                $broker->deleteToken($usuario);
            }

            return response()->json([
                'error' => [
                    'code' => 'CORREO_NO_ENVIADO',
                    'message' => 'No fue posible enviar el correo de recuperación en este momento. Intenta de nuevo en unos minutos o contacta al administrador del sistema.',
                    'details' => [],
                ],
            ], 503);
        }

        // Rastro operativo sin datos sensibles (ni token ni correo completo).
        Log::info('Recuperación de contraseña solicitada.', [
            'estado' => $estado,
            'mailer' => config('mail.default'),
            'ip' => $request->ip(),
        ]);

        if (config('mail.default') === 'log' && $estado === Password::RESET_LINK_SENT) {
            Log::warning('MAIL_MAILER=log: el correo de recuperación se escribió en storage/logs/laravel.log y NO se entregó a ningún buzón. Configure SMTP en el .env.');
        }

        // Respuesta idéntica para correo inexistente, enviado o en espera
        // (throttle de AUTH_PASSWORD_RESET_THROTTLE s): evita enumerar cuentas.
        if ($estado === Password::RESET_LINK_SENT && $titular !== null) {
            Bitacora::registrar('usuarios', $titular->id, null, 'update', [
                'evento' => 'recuperacion_password_solicitada',
                'ip' => $request->ip(),
            ]);
        }

        return ApiResponse::mensaje(self::MENSAJE_RECUPERACION);
    }

    #[OA\Post(
        path: '/api/v1/restablecer-password/validar',
        tags: ['Auth'],
        summary: 'Comprueba (sin consumirlo) si un enlace de recuperación sigue siendo válido',
        responses: [
            new OA\Response(response: 200, description: 'Token vigente'),
            new OA\Response(response: 422, description: 'Token inválido, expirado o ya utilizado'),
        ]
    )]
    public function validarTokenRecuperacion(ValidarTokenRecuperacionRequest $request): JsonResponse
    {
        $broker = Password::broker();
        $usuario = $broker->getUser(['email' => $request->string('email')->toString()]);

        if ($usuario === null || !$broker->tokenExists($usuario, $request->string('token')->toString())) {
            return $this->respuestaTokenInvalido();
        }

        return ApiResponse::mensaje('Enlace válido.');
    }

    #[OA\Post(
        path: '/api/v1/restablecer-password',
        tags: ['Auth'],
        summary: 'Aplica una nueva contraseña usando el token recibido por correo (un solo uso)',
        responses: [new OA\Response(response: 422, description: 'Token inválido, expirado, o no coincide con el correo')]
    )]
    public function restablecer(RestablecerPasswordRequest $request): JsonResponse
    {
        $estado = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($usuario, $password) {
                // ÚNICAMENTE se modifica el hash de la contraseña: rol, permisos,
                // estado y datos personales quedan intactos.
                $usuario->forceFill(['password_hash' => Hash::make($password)])->save();

                // Cierra las sesiones abiertas con la contraseña anterior
                // (p. ej. si alguien más la conocía). El broker elimina el token
                // justo después de este callback: el enlace ya no sirve otra vez.
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $usuario->getAuthIdentifier())->delete();
                }

                $usuario->tokens()->delete();

                Log::info('Contraseña restablecida mediante enlace de recuperación.', ['usuario_id' => $usuario->getAuthIdentifier()]);
                Bitacora::registrar('usuarios', (int) $usuario->getAuthIdentifier(), (int) $usuario->getAuthIdentifier(), 'update', [
                    'evento' => 'password_restablecida_por_enlace',
                    'ip' => request()->ip(),
                ]);
            }
        );

        if ($estado !== Password::PASSWORD_RESET) {
            return $this->respuestaTokenInvalido();
        }

        return ApiResponse::mensaje('Contraseña actualizada. Ya puedes iniciar sesión con tu nueva contraseña.');
    }

    private function respuestaTokenInvalido(): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => 'TOKEN_INVALIDO',
                'message' => 'El enlace de recuperación no es válido, ya se utilizó o expiró. Solicita uno nuevo.',
                'details' => [],
            ],
        ], 422);
    }
}
