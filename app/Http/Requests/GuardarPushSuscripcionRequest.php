<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Suscripción Web Push que entrega el navegador (PushSubscription.toJSON()).
 * El servidor hará POST al `endpoint`, así que solo se aceptan HTTPS hacia
 * servicios push conocidos (config sgsi.web_push.hosts_permitidos): un
 * endpoint arbitrario permitiría usar el servidor para atacar la red interna (SSRF).
 */
class GuardarPushSuscripcionRequest extends FormRequest
{
    private const PATRON_BASE64URL = '/^[A-Za-z0-9_-]+={0,2}$/';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string', 'max:2048', 'url:https', $this->hostPermitido(...)],
            'keys.p256dh' => ['required', 'string', 'max:255', 'regex:' . self::PATRON_BASE64URL],
            'keys.auth' => ['required', 'string', 'max:64', 'regex:' . self::PATRON_BASE64URL],
        ];
    }

    public function messages(): array
    {
        return [
            'endpoint.required' => 'Falta la dirección de la suscripción push.',
            'endpoint.url' => 'La suscripción push debe usar HTTPS.',
            'keys.*.required' => 'La suscripción push está incompleta.',
            'keys.*.regex' => 'La suscripción push no tiene un formato válido.',
        ];
    }

    private function hostPermitido(string $atributo, mixed $valor, Closure $fallar): void
    {
        $host = mb_strtolower((string) parse_url((string) $valor, PHP_URL_HOST));

        foreach ((array) config('sgsi.web_push.hosts_permitidos', []) as $permitido) {
            $permitido = mb_strtolower((string) $permitido);
            $coincide = str_starts_with($permitido, '*.')
                ? str_ends_with($host, substr($permitido, 1))
                : $host === $permitido;
            if ($coincide) {
                return;
            }
        }

        $fallar('Este navegador usa un servicio de notificaciones no admitido.');
    }
}
