<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\ConfiguracionSistema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Parámetros numéricos de configuracion_sistema que el código USA de verdad.
 *
 * Cada uno tiene un valor por defecto (el que estaba fijo en el código, así
 * nada cambia mientras nadie lo edite) y límites. El mínimo de los parámetros
 * de seguridad es el valor original: se puede endurecer, nunca debilitar.
 * UpdateConfiguracionRequest valida con estos mismos límites.
 */
final class ParametrosSistema
{
    public const LIMITES = [
        // Minutos de bloqueo tras 5 intentos fallidos (antes fijo en 15).
        'dias_bloqueo_login_fallido' => ['defecto' => 15, 'min' => 15, 'max' => 1440, 'seguridad' => true],
        // Días de anticipación del aviso de documentos por vencer (antes fijo en 30).
        'dias_alerta_documentos_por_vencer' => ['defecto' => 30, 'min' => 1, 'max' => 365, 'seguridad' => false],
    ];

    public static function entero(string $clave): int
    {
        $limite = self::LIMITES[$clave] ?? throw new \InvalidArgumentException("Parámetro sin límites: {$clave}");
        $valor = Cache::remember(CacheVersionado::clave('parametros', $clave), now()->addMinutes(30), static function () use ($clave) {
            return Schema::hasTable('configuracion_sistema')
                ? ConfiguracionSistema::query()->where('clave', $clave)->value('valor')
                : null;
        });

        return is_numeric($valor) ? max($limite['min'], min($limite['max'], (int) $valor)) : $limite['defecto'];
    }
}
