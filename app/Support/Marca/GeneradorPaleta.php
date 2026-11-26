<?php

declare(strict_types=1);

namespace App\Support\Marca;

/**
 * Convierte (a) el análisis del logo en una propuesta de colores base y
 * (b) los colores base + un preset en los tokens de diseño del frontend,
 * en modo claro y oscuro, con su informe de contraste.
 *
 * Reglas (deterministas y documentadas en docs/plataforma/marca-dinamica.md):
 *  - Primario: color cromático del logo con mayor proporción × (0.6 + saturación).
 *  - Secundario: siguiente cromático con ≥ 25° de diferencia de matiz; si el
 *    logo no tiene otro, análogo del primario (+30°).
 *  - Acento: siguiente cromático distinto de los dos anteriores; si no hay, el secundario.
 *  - Logo sin colores (monocromo): primario = su tono oscuro dominante; si el
 *    logo es blanco, pizarra #334155.
 *  - Los colores de ESTADO (éxito, advertencia, peligro, información) NO salen
 *    del logo: se mantienen fijos para que sigan siendo reconocibles.
 *  - Los botones y enlaces se oscurecen (claro) o aclaran (oscuro) hasta
 *    cumplir WCAG AA 4.5:1; cada ajuste se informa.
 */
final class GeneradorPaleta
{
    /** Identidad inicial de la plataforma (UPTex), igual que tokens.css. */
    public const COLORES_INICIALES = ['primario' => '#0A7A3D', 'secundario' => '#7AB51D', 'acento' => '#C8102E'];

    /** Colores funcionales: independientes de la marca (tokens.css). */
    public const ESTADOS = [
        'exito' => '#15803D', 'advertencia' => '#B86E00', 'peligro' => '#C8102E', 'info' => '#1D4ED8',
    ];

    public const PRESETS = [
        'automatica' => 'Automática (fiel al logo)',
        'corporativa' => 'Corporativa',
        'minimalista' => 'Minimalista',
        'institucional' => 'Institucional',
        'moderna' => 'Moderna',
        'alto_contraste' => 'Alto contraste',
        'elegante' => 'Elegante',
    ];

    private const SUPERFICIE_CLARA = '#FFFFFF';
    private const FONDO_CLARO = '#F4F6F5';
    private const SUPERFICIE_OSCURA = '#171B1E';
    private const FONDO_OSCURO = '#0F1214';

    /** @return array{primario: string, secundario: string, acento: string, reglas: list<string>} */
    public function proponer(array $analisis): array
    {
        $colores = $analisis['colores'] ?? [];
        $cromaticos = array_values(array_filter($colores, static fn ($c) => $c['cromatico'] && $c['proporcion'] >= 0.01));
        usort($cromaticos, static fn ($a, $b) => ($b['proporcion'] * (0.6 + $b['saturacion'])) <=> ($a['proporcion'] * (0.6 + $a['saturacion'])));
        $reglas = [];

        if ($cromaticos === []) {
            $oscuros = array_values(array_filter($colores, static fn ($c) => $c['luminosidad'] < 0.5));
            $primario = $oscuros[0]['hex'] ?? '#334155';
            $reglas[] = $oscuros ? 'Logo monocromo: el primario es su tono oscuro dominante.' : 'Logo claro sin color: se usa pizarra #334155 como primario.';
            [$h, $s, $l] = Color::aHsl($primario);

            return [
                'primario' => $primario,
                'secundario' => Color::deHsl($h, $s, min(0.62, $l + 0.28)),
                'acento' => Color::deHsl($h, $s, min(0.75, $l + 0.42)),
                'reglas' => [...$reglas, 'Secundario y acento: el mismo tono, más claro.'],
            ];
        }

        $primario = $cromaticos[0]['hex'];
        $reglas[] = "Primario {$primario}: color con más presencia del logo.";
        $resto = array_values(array_filter($cromaticos, static fn ($c) => Color::distanciaMatiz($c['hex'], $primario) >= 25));
        if ($resto !== []) {
            $secundario = $resto[0]['hex'];
            $reglas[] = "Secundario {$secundario}: segundo color del logo.";
        } else {
            [$h, $s, $l] = Color::aHsl($primario);
            $secundario = Color::deHsl($h + 30, $s, $l);
            $reglas[] = "Secundario {$secundario}: el logo tiene un solo color; se usa su análogo (+30°).";
        }
        $acentos = array_values(array_filter($resto, static fn ($c) => Color::distanciaMatiz($c['hex'], $secundario) >= 25));
        $acento = $acentos[0]['hex'] ?? $secundario;
        $reglas[] = $acentos ? "Acento {$acento}: tercer color del logo." : 'Acento = secundario (el logo no tiene un tercer color).';

        return ['primario' => $primario, 'secundario' => $secundario, 'acento' => $acento, 'reglas' => $reglas];
    }

    /**
     * Tokens CSS (nombres de tokens.css) para claro y oscuro + informe de contraste.
     *
     * @param  array{primario: string, secundario: string, acento: string}  $base
     * @return array{claro: array<string,string>, oscuro: array<string,string>, comunes: array<string,string>, escalas: array, contraste: list<array>, ajustes: list<string>}
     */
    public function tokens(array $base, string $preset = 'automatica'): array
    {
        $preset = array_key_exists($preset, self::PRESETS) ? $preset : 'automatica';
        $primario = Color::normalizar($base['primario']);
        $secundario = Color::normalizar($base['secundario']);
        $acento = Color::normalizar($base['acento']);
        $ajustes = [];

        // Presets: transforman los colores de forma verificable antes de derivar.
        [$h, $s, $l] = Color::aHsl($primario);
        $minimo = Color::AA_TEXTO;
        switch ($preset) {
            case 'corporativa':
                $primario = Color::deHsl($h, min($s, 0.7), max(0.18, $l - 0.08));
                $secundario = Color::mezclar($secundario, '#64748B', 0.45);
                break;
            case 'minimalista':
                $secundario = Color::mezclar($primario, '#FFFFFF', 0.35);
                $acento = $primario;
                break;
            case 'moderna':
                $primario = Color::deHsl($h, min(1, $s + 0.12), $l);
                $acento = Color::deHsl(Color::aHsl($acento)[0], min(1, Color::aHsl($acento)[1] + 0.15), Color::aHsl($acento)[2]);
                break;
            case 'alto_contraste':
                $minimo = Color::AAA_TEXTO;
                break;
            case 'elegante':
                $primario = Color::deHsl($h, $s * 0.7, max(0.16, $l - 0.1));
                $secundario = Color::deHsl(Color::aHsl($secundario)[0], Color::aHsl($secundario)[1] * 0.6, Color::aHsl($secundario)[2]);
                break;
        }

        $boton = Color::asegurarContraste($primario, self::SUPERFICIE_CLARA, $minimo);
        if ($boton !== $primario) {
            $ajustes[] = "Modo claro: el primario se oscureció de {$primario} a {$boton} para que el texto blanco de los botones y los enlaces cumplan " . ($minimo >= 7 ? 'AAA 7:1' : 'AA 4.5:1') . '.';
        }
        $botonOscuro = Color::asegurarContraste($primario, self::SUPERFICIE_OSCURA, $minimo);
        if ($botonOscuro !== $primario) {
            $ajustes[] = "Modo oscuro: el primario se aclaró a {$botonOscuro} para ser legible sobre superficies oscuras.";
        }
        $acentoClaro = Color::asegurarContraste($acento, self::SUPERFICIE_CLARA, Color::AA_GRANDE);
        $acentoOscuro = Color::asegurarContraste($acento, self::SUPERFICIE_OSCURA, Color::AA_GRANDE);
        $secundarioOscuro = Color::asegurarContraste($secundario, self::SUPERFICIE_OSCURA, Color::AA_GRANDE);

        $fuerte = Color::mezclar($boton, '#000000', 0.22);
        $claro = [
            '--c-primary' => $boton,
            '--c-primary-strong' => $fuerte,
            '--c-primary-soft' => Color::mezclar($boton, '#FFFFFF', 0.9),
            '--on-primary' => Color::textoSobre($boton),
            '--c-signal' => $boton,
            '--c-signal-soft' => Color::mezclar($boton, '#FFFFFF', 0.88),
            '--c-lime' => $secundario,
            '--c-lime-soft' => Color::mezclar($secundario, '#FFFFFF', 0.86),
            '--c-brand-accent' => $acentoClaro,
            '--c-primary-on-light' => $boton,
            '--focus-ring' => '0 0 0 3px rgba(' . Color::canales($boton) . ', 0.24)',
            '--shadow-brand' => '0 8px 20px -8px rgba(' . Color::canales($boton) . ', 0.55)',
            '--brand-gradient' => "linear-gradient(135deg, {$fuerte} 0%, {$boton} 52%, " . Color::mezclar($boton, $secundario, 0.55) . ' 100%)',
            '--brand-stripe' => "linear-gradient(90deg, {$boton} 0 40%, {$secundario} 40% 64%, {$acentoClaro} 64% 84%, #9AA2A8 84% 100%)",
            '--chart-1' => $boton,
            '--chart-3' => $secundario,
        ];
        $oscuroFuerte = Color::mezclar($botonOscuro, '#FFFFFF', 0.15);
        $oscuro = [
            '--c-primary' => $botonOscuro,
            '--c-primary-strong' => $oscuroFuerte,
            '--c-primary-soft' => Color::mezclar($botonOscuro, self::SUPERFICIE_OSCURA, 0.84),
            '--on-primary' => Color::textoSobre($botonOscuro, '#FFFFFF', '#05130A'),
            '--c-signal' => $botonOscuro,
            '--c-signal-soft' => Color::mezclar($botonOscuro, self::SUPERFICIE_OSCURA, 0.85),
            '--c-lime' => $secundarioOscuro,
            '--c-lime-soft' => Color::mezclar($secundarioOscuro, self::SUPERFICIE_OSCURA, 0.85),
            '--c-brand-accent' => $acentoOscuro,
            '--c-primary-on-light' => $boton,
            '--focus-ring' => '0 0 0 3px rgba(' . Color::canales($botonOscuro) . ', 0.3)',
            '--shadow-brand' => '0 8px 22px -10px rgba(' . Color::canales($botonOscuro) . ', 0.55)',
            '--brand-gradient' => 'linear-gradient(135deg, ' . Color::mezclar($boton, '#000000', 0.55) . ' 0%, ' . Color::mezclar($boton, '#000000', 0.38) . ' 55%, ' . Color::mezclar($secundario, '#000000', 0.4) . ' 100%)',
            '--brand-stripe' => "linear-gradient(90deg, {$botonOscuro} 0 40%, {$secundarioOscuro} 40% 64%, {$acentoOscuro} 64% 84%, #6E787F 84% 100%)",
            '--chart-1' => $botonOscuro,
            '--chart-3' => $secundarioOscuro,
        ];

        $comunes = match ($preset) {
            'corporativa' => ['--radius-sm' => '6px', '--radius-md' => '8px', '--radius-lg' => '10px', '--radius-xl' => '14px'],
            'minimalista' => ['--shadow-sm' => 'none', '--shadow-md' => '0 1px 3px rgba(16, 24, 32, 0.08)', '--brand-stripe' => 'none'],
            'moderna' => ['--radius-sm' => '10px', '--radius-md' => '16px', '--radius-lg' => '22px', '--radius-xl' => '28px'],
            'alto_contraste' => ['--border' => '#9AA2A8', '--border-strong' => '#4D555B', '--text-muted' => '#343A3F'],
            'elegante' => ['--font-display' => "Georgia, 'Times New Roman', serif", '--radius-md' => '10px'],
            'institucional' => ['--radius-sm' => '6px'],
            default => [],
        };
        if ($preset === 'minimalista') {
            unset($claro['--brand-stripe'], $oscuro['--brand-stripe']);
        }
        if ($preset === 'alto_contraste') {
            // Solo modo claro: en oscuro los neutros de tokens.css ya contrastan.
            $claro += $comunes;
            $comunes = [];
        }

        return [
            'claro' => $claro,
            'oscuro' => $oscuro,
            'comunes' => $comunes,
            'escalas' => ['primario' => Color::escala($boton), 'secundario' => Color::escala($secundario)],
            'contraste' => $this->informe($boton, $botonOscuro, $claro['--on-primary'], $oscuro['--on-primary'], $secundario, $acentoClaro),
            'ajustes' => $ajustes,
            'base_aplicada' => ['primario' => $boton, 'secundario' => $secundario, 'acento' => $acentoClaro],
        ];
    }

    /** @return list<array{par: string, frente: string, fondo: string, relacion: float, minimo: float, cumple: bool}> */
    private function informe(string $boton, string $botonOscuro, string $sobreBoton, string $sobreBotonOscuro, string $secundario, string $acento): array
    {
        $pares = [
            ['Texto de botón primario (claro)', $sobreBoton, $boton, Color::AA_TEXTO],
            ['Enlace sobre tarjeta (claro)', $boton, self::SUPERFICIE_CLARA, Color::AA_TEXTO],
            ['Enlace sobre fondo de página (claro)', $boton, self::FONDO_CLARO, Color::AA_TEXTO],
            ['Texto de botón primario (oscuro)', $sobreBotonOscuro, $botonOscuro, Color::AA_TEXTO],
            ['Enlace sobre tarjeta (oscuro)', $botonOscuro, self::SUPERFICIE_OSCURA, Color::AA_TEXTO],
            ['Enlace sobre fondo de página (oscuro)', $botonOscuro, self::FONDO_OSCURO, Color::AA_TEXTO],
            ['Secundario decorativo (claro)', $secundario, self::SUPERFICIE_CLARA, Color::AA_GRANDE],
            ['Acento decorativo (claro)', $acento, self::SUPERFICIE_CLARA, Color::AA_GRANDE],
        ];

        return array_map(static function (array $p): array {
            $relacion = Color::contraste($p[1], $p[2]);

            return ['par' => $p[0], 'frente' => $p[1], 'fondo' => $p[2], 'relacion' => $relacion, 'minimo' => $p[3], 'cumple' => $relacion >= $p[3]];
        }, $pares);
    }
}
