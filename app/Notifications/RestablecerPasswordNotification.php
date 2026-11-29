<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Support\Correo\CorreoInstitucional;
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
 * Formato: el correo institucional común (CorreoInstitucional →
 * resources/views/emails/institucional[-texto].blade.php), con la marca de la
 * organización del portal desde el que se pidió.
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
        $vigencia = self::describirVigencia($minutos);
        // La marca es SIEMPRE la de la organización del portal, aunque el correo se arme después.
        $organizacion = $this->organizacionId !== null ? \App\Models\Organizacion::query()->find($this->organizacionId) : null;
        $correo = CorreoInstitucional::nuevo($organizacion);
        $marca = $organizacion !== null
            ? app(\App\Support\ContextoOrganizacion::class)->ejecutarEn($organizacion, fn () => app(\App\Services\Marca\MarcaService::class)->paraCorreo())
            : app(\App\Services\Marca\MarcaService::class)->paraCorreo();
        $sistema = $marca['nombre_corto'];

        return $correo
            ->asunto("Restablece tu contraseña · {$sistema}")
            ->categoria('Seguridad de tu cuenta')
            ->titulo('Restablecimiento de contraseña')
            ->previa("Usa el enlace seguro para crear una nueva contraseña de {$sistema}. Es válido durante {$vigencia} y solo funciona una vez.")
            ->saludo((string) ($notifiable->nombre ?? ''))
            ->parrafo("Hemos recibido una solicitud para restablecer la contraseña de tu cuenta en **{$sistema}**.")
            ->parrafo('Para continuar, presiona el siguiente botón. Se abrirá una página segura del sistema en la que podrás establecer tu nueva contraseña.')
            ->boton('Restablecer mi contraseña', $this->urlRestablecimiento($notifiable))
            ->dato('Vigencia del enlace', "{$vigencia} · un solo uso")
            ->dato('Cuenta', (string) $notifiable->getEmailForPasswordReset())
            ->nota("Después de {$vigencia}, o en cuanto lo utilices, el enlace dejará de funcionar y tendrás que solicitar uno nuevo. Solicitud recibida el "
                . now()->locale('es')->translatedFormat('j \d\e F \d\e Y, H:i') . ' h.')
            ->aviso('¿No solicitaste este cambio?', [
                'Ignora este mensaje: tu contraseña actual seguirá funcionando y nadie podrá cambiarla sin este enlace. Si recibes solicitudes que no reconoces, avisa al Responsable del SGSI o al área de Tecnologías de la Información de tu organización.',
                "**Importante:** nadie de {$marca['nombre']} te pedirá tu contraseña por correo electrónico, teléfono ni mensaje. Nunca la compartas.",
            ])
            ->confidencialidad('Este mensaje y su contenido son confidenciales y están dirigidos exclusivamente a la persona titular de la cuenta indicada. Si lo recibiste por error, elimínalo y no compartas el enlace.')
            ->mail();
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
