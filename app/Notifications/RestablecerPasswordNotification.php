<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo de recuperación de contraseña (Password Broker nativo de Laravel).
 *
 * Se dispara desde Usuario::sendPasswordResetNotification() cuando
 * AuthController::solicitarRecuperacion() llama a Password::sendResetLink().
 *
 * Es SÍNCRONA a propósito (no ShouldQueue): la API solo confirma al usuario
 * después de que el servidor SMTP aceptó el mensaje. Si el envío falla, la
 * excepción llega al controlador y el usuario recibe un error real en lugar
 * de un "correo enviado" falso.
 *
 * Plantillas: resources/views/emails/restablecer-password.blade.php (HTML,
 * tablas + estilos en línea para Gmail/Outlook/móviles) y
 * resources/views/emails/restablecer-password-texto.blade.php (texto plano).
 */
class RestablecerPasswordNotification extends Notification
{
    /** Multiempresa: organización del portal desde el que se pidió (fijada al crear el aviso). */
    private readonly ?int $organizacionId;

    private readonly ?string $portal;

    public function __construct(private readonly string $token)
    {
        $org = app(\App\Support\ContextoOrganizacion::class)->organizacion();
        $this->organizacionId = $org?->id;
        $this->portal = $org?->slug;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * El enlace SIEMPRE se construye con APP_URL (nunca con el Host de la
     * petición) para evitar el envenenamiento de enlaces de recuperación
     * mediante cabeceras Host manipuladas.
     */
    public function urlRestablecimiento(object $notifiable): string
    {
        return rtrim((string) config('app.url'), '/')
            . '/restablecer-password?token=' . urlencode($this->token)
            . '&email=' . urlencode((string) $notifiable->getEmailForPasswordReset())
            // Multiempresa: vuelve al portal de la organización desde la que se pidió.
            . ($this->portal !== null ? '&org=' . urlencode($this->portal) : '');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutos = (int) config('auth.passwords.' . config('auth.defaults.passwords', 'users') . '.expire', 60);
        // La marca es SIEMPRE la de la organización del portal, aunque el correo se arme después.
        $organizacion = $this->organizacionId !== null ? \App\Models\Organizacion::query()->find($this->organizacionId) : null;
        $marca = $organizacion !== null
            ? app(\App\Support\ContextoOrganizacion::class)->ejecutarEn($organizacion, fn () => app(\App\Services\Marca\MarcaService::class)->paraCorreo())
            : app(\App\Services\Marca\MarcaService::class)->paraCorreo();

        return (new MailMessage())
            ->subject('Restablece tu contraseña · ' . $marca['nombre_corto'])
            ->view(
                [
                    'html' => 'emails.restablecer-password',
                    'text' => 'emails.restablecer-password-texto',
                ],
                [
                    'nombre' => (string) ($notifiable->nombre ?? ''),
                    'correo' => (string) $notifiable->getEmailForPasswordReset(),
                    'url' => $this->urlRestablecimiento($notifiable),
                    'vigencia' => self::describirVigencia($minutos),
                    'solicitadoEn' => now()->locale('es')->translatedFormat('j \d\e F \d\e Y, H:i') . ' h',
                    'institucion' => (string) $marca['nombre'],
                    'sitioWeb' => (string) ($marca['sitio_web'] ?? ''),
                ]
            );
    }

    /** "60 minutos" -> "1 hora"; "90" -> "90 minutos"; "1440" -> "24 horas". */
    public static function describirVigencia(int $minutos): string
    {
        if ($minutos > 0 && $minutos % 60 === 0) {
            $horas = intdiv($minutos, 60);

            return $horas === 1 ? '1 hora' : "{$horas} horas";
        }

        return $minutos === 1 ? '1 minuto' : "{$minutos} minutos";
    }
}
