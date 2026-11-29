<?php

declare(strict_types=1);

namespace App\Services\Marca;

use App\Models\MarcaOrganizacion;
use App\Models\Organizacion;
use App\Models\Usuario;
use App\Services\Organizacion\OrganizacionService;
use App\Support\Bitacora;
use App\Support\CacheVersionado;
use App\Support\Marca\Color;
use App\Support\Marca\ExtractorColores;
use App\Support\Marca\GeneradorPaleta;
use App\Support\Marca\ProcesadorLogo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Motor de identidad visual: ÚNICA fuente de la marca para la interfaz
 * (tema.css), PDF, correos y Excel.
 *
 * Ciclo de vida de una versión: borrador → activa → archivada.
 *  - Subir un logo o ajustar colores crea o actualiza el BORRADOR, que solo se
 *    ve en la vista previa del administrador.
 *  - Aplicar convierte el borrador en la versión activa y archiva la anterior.
 *  - Revertir crea una versión nueva con los datos de una archivada.
 *  - Sin versión activa se usa la identidad inicial (UPTex), idéntica a la de
 *    siempre: tokens.css, config/sgsi.php y los logotipos de resources/.
 *
 * Archivos: disco privado `local`, en branding/<uuid org>/v<versión>/. Se
 * sirven solo las variantes PNG recodificadas, por nombre de una lista fija.
 */
class MarcaService
{
    private const CARPETA = 'branding';

    private ?MarcaOrganizacion $activaEnMemoria = null;
    private bool $activaResuelta = false;

    /** Organización para la que se resolvió la marca en memoria (multiempresa: nunca se mezcla). */
    private ?int $activaDeOrganizacion = null;

    public function __construct(
        private readonly OrganizacionService $organizaciones,
        private readonly GeneradorPaleta $paleta,
        private readonly ProcesadorLogo $procesador,
        private readonly ExtractorColores $extractor,
    ) {
    }

    // ------------------------------------------------------------ lectura

    /** Colores de una organización que aún no configura su marca (neutros, sin identidad ajena). */
    public const COLORES_NEUTROS = ['primario' => '#1F4E79', 'secundario' => '#4F81BD', 'acento' => '#C8102E'];

    /** ¿La organización actual es la de la instalación (la única con la identidad inicial)? */
    public function esInstalacion(): bool
    {
        return $this->organizaciones->actual()->slug === \App\Support\Organizacion\PortalOrganizacion::INSTALACION;
    }

    private function sitioWeb(?string $valor): string
    {
        $valor = trim((string) $valor);
        if ($valor !== '' && !preg_match('#^https?://#i', $valor) && preg_match('/^[a-z0-9.-]+\.[a-z]{2,}(\/\S*)?$/i', $valor)) {
            $valor = 'https://' . $valor;
        }

        return filter_var($valor, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $valor) ? $valor : '';
    }

    public function activa(): ?MarcaOrganizacion
    {
        $orgId = $this->organizaciones->actual()->id;
        if (! $this->activaResuelta || $this->activaDeOrganizacion !== $orgId) {
            $this->activaDeOrganizacion = $orgId;
            $id = Cache::remember(CacheVersionado::clave('marca', "activa-{$orgId}"), now()->addHour(), fn () => MarcaOrganizacion::query()
                ->where('organizacion_id', $orgId)->where('estado', MarcaOrganizacion::ACTIVA)->value('id') ?? 0);
            $this->activaEnMemoria = $id ? MarcaOrganizacion::query()->find($id) : null;
            $this->activaResuelta = true;
        }

        return $this->activaEnMemoria;
    }

    public function borrador(): ?MarcaOrganizacion
    {
        return MarcaOrganizacion::query()->where('organizacion_id', $this->organizaciones->actual()->id)
            ->where('estado', MarcaOrganizacion::BORRADOR)->latest('id')->first();
    }

    /** @return array{primario: string, secundario: string, acento: string} */
    public function colores(?MarcaOrganizacion $marca = null): array
    {
        $marca ??= $this->activa();

        return $marca ? array_intersect_key($marca->colores, GeneradorPaleta::COLORES_INICIALES) + GeneradorPaleta::COLORES_INICIALES : GeneradorPaleta::COLORES_INICIALES;
    }

    /** Número que cambia con cada aplicación: invalida tema.css y logos en caché del navegador. */
    public function versionPublica(): string
    {
        $activa = $this->activa();

        return $activa ? $activa->version . '-' . $activa->aplicada_en?->timestamp : 'inicial';
    }

    /** Datos públicos (sin sesión): login, recuperación de contraseña, título y favicon. */
    public function publica(): array
    {
        $org = $this->organizaciones->actual();
        $activa = $this->activa();
        $version = $this->versionPublica();

        return [
            'nombre' => $org->nombre,
            'nombre_comercial' => $org->nombre_comercial,
            'nombre_sistema' => $org->nombre_sistema,
            'nombre_corto' => $org->nombre_corto,
            // Multiempresa: portal de acceso de la organización y si es la de la instalación
            // (solo esa usa el logotipo inicial de UPTex cuando no tiene logo propio).
            'portal' => $org->slug,
            'es_instalacion' => $org->slug === \App\Support\Organizacion\PortalOrganizacion::INSTALACION,
            'logos' => $activa && ! empty($activa->logos) ? $this->urlsLogos('marca/logo', $version) : null,
            'logo_oscuro' => (bool) ($activa?->analisis['logo_oscuro'] ?? false),
            'colores' => $this->colores(),
            'version' => $version,
            // Multiempresa: la URL lleva la organización (los endpoints públicos no tienen sesión).
            'tema_url' => '/api/v1/organizacion/tema.css?v=' . rawurlencode($version) . '&org=' . rawurlencode($org->uuid),
            // PWA propia de la organización (nombre, icono e inicio en su portal).
            'manifest_url' => '/api/v1/organizacion/manifest.webmanifest?portal=' . rawurlencode($org->slug),
        ];
    }

    /** Vista completa para la pantalla de identidad visual (solo administradores). */
    public function estado(): array
    {
        return [
            'activa' => $this->presentar($this->activa()),
            'borrador' => $this->presentar($this->borrador()),
            'inicial' => ['colores' => GeneradorPaleta::COLORES_INICIALES, 'tokens' => $this->paleta->tokens(GeneradorPaleta::COLORES_INICIALES)],
            'presets' => GeneradorPaleta::PRESETS,
            'estados' => GeneradorPaleta::ESTADOS,
            'limites' => ['formatos' => ['PNG', 'JPG', 'WebP'], 'max_mb' => ProcesadorLogo::MAX_BYTES / 1048576, 'lado_min' => ProcesadorLogo::LADO_MINIMO, 'lado_max' => ProcesadorLogo::LADO_MAXIMO],
        ];
    }

    public function presentar(?MarcaOrganizacion $marca): ?array
    {
        if ($marca === null) {
            return null;
        }
        $ruta = $marca->estado === MarcaOrganizacion::BORRADOR ? 'marca/borrador/logo' : 'marca/logo';
        $sello = $marca->estado === MarcaOrganizacion::BORRADOR ? $marca->id . '-' . $marca->updated_at?->timestamp : $this->versionPublica();

        return [
            'id' => $marca->id,
            'version' => $marca->version,
            'estado' => $marca->estado,
            'preset' => $marca->preset,
            'colores' => $this->colores($marca),
            'analisis' => $marca->analisis,
            'logos' => ! empty($marca->logos) && in_array($marca->estado, [MarcaOrganizacion::BORRADOR, MarcaOrganizacion::ACTIVA], true) ? $this->urlsLogos($ruta, $sello) : null,
            'tiene_logo' => ! empty($marca->logos),
            'marca_agua' => $this->marcaAgua($marca),
            'tokens' => $this->paleta->tokens($this->colores($marca), $marca->preset),
            'aplicada_en' => $marca->aplicada_en?->toIso8601String(),
            'autor' => $marca->autor?->nombre,
        ];
    }

    public function historial(): array
    {
        return MarcaOrganizacion::query()->with('autor')
            ->where('organizacion_id', $this->organizaciones->actual()->id)
            ->where('estado', '!=', MarcaOrganizacion::BORRADOR)
            ->orderByDesc('version')->limit(30)->get()
            ->map(fn (MarcaOrganizacion $m) => [
                'id' => $m->id, 'version' => $m->version, 'estado' => $m->estado, 'preset' => $m->preset,
                'colores' => $this->colores($m), 'tiene_logo' => ! empty($m->logos),
                'aplicada_en' => $m->aplicada_en?->toIso8601String(), 'autor' => $m->autor?->nombre,
            ])->all();
    }

    /** Hoja de estilos con los tokens de la marca activa (vacía = identidad inicial de tokens.css). */
    public function css(): string
    {
        $activa = $this->activa();
        if ($activa === null) {
            return "/* SGSI: identidad inicial (tokens.css). */\n";
        }
        $tokens = $this->paleta->tokens($this->colores($activa), $activa->preset);
        $bloque = static function (array $variables): string {
            $lineas = [];
            foreach ($variables as $nombre => $valor) {
                // Nombres y valores provienen de GeneradorPaleta (no del usuario); se
                // eliminan igualmente caracteres que podrían cerrar la regla CSS.
                $lineas[] = '  ' . $nombre . ': ' . str_replace(['}', '{', ';', '<'], '', (string) $valor) . ';';
            }

            return implode("\n", $lineas);
        };

        // html:root y html[data-theme] ganan en especificidad a tokens.css sin depender del orden de carga.
        return "/* SGSI: identidad v{$activa->version} ({$activa->preset}). Generado por MarcaService. */\n"
            . "html:root {\n" . $bloque($tokens['claro'] + $tokens['comunes']) . "\n}\n"
            . "html[data-theme='dark'] {\n" . $bloque($tokens['oscuro']) . "\n}\n";
    }

    // ----------------------------------------------------------- escritura

    /** Valida y analiza el logo; deja el resultado en el borrador (no se aplica todavía). */
    public function analizarLogo(UploadedFile $archivo, Usuario $actor): MarcaOrganizacion
    {
        $datos = $this->procesador->validar($archivo);
        $analisis = $this->extractor->analizar($datos['imagen']);
        if ($analisis['pixeles_analizados'] === 0) {
            throw ValidationException::withMessages(['logo' => 'La imagen no tiene contenido visible (es totalmente transparente o de un solo color de fondo).']);
        }
        $variantes = $this->procesador->generarVariantes($datos['imagen']);
        $propuesta = $this->paleta->proponer($analisis);

        return DB::transaction(function () use ($datos, $analisis, $variantes, $propuesta, $actor) {
            $org = $this->bloquearOrganizacion();
            $borrador = $this->borradorEditable($org, $actor);
            $carpeta = self::CARPETA . "/{$org->uuid}/v{$borrador->version}";
            $disco = Storage::disk('local');
            $disco->deleteDirectory($carpeta);   // solo el borrador: las versiones aplicadas nunca se tocan
            $disco->put("{$carpeta}/original.{$datos['extension']}", $datos['binario']);
            $logos = ['original' => "{$carpeta}/original.{$datos['extension']}"];
            foreach ($variantes as $variante => $png) {
                $disco->put("{$carpeta}/{$variante}.png", $png);
                $logos[$variante] = "{$carpeta}/{$variante}.png";
            }

            $borrador->fill([
                'colores' => array_intersect_key($propuesta, GeneradorPaleta::COLORES_INICIALES),
                'analisis' => $analisis + ['reglas' => $propuesta['reglas'], 'ancho' => $datos['ancho'], 'alto' => $datos['alto'], 'formato' => $datos['mime']],
                'logos' => $logos,
            ])->save();

            return $borrador->refresh();
        });
    }

    /** Ajustes manuales del borrador: colores, preset y marca de agua. */
    public function editarBorrador(array $cambios, Usuario $actor): MarcaOrganizacion
    {
        return DB::transaction(function () use ($cambios, $actor) {
            $borrador = $this->borradorEditable($this->bloquearOrganizacion(), $actor);
            if (isset($cambios['colores'])) {
                $borrador->colores = array_map([Color::class, 'normalizar'], array_intersect_key($cambios['colores'], GeneradorPaleta::COLORES_INICIALES)) + $this->colores($borrador);
            }
            if (isset($cambios['preset'])) {
                $borrador->preset = $cambios['preset'];
            }
            if (isset($cambios['marca_agua'])) {
                $borrador->marca_agua = array_merge($this->marcaAgua($borrador), $cambios['marca_agua']);
            }
            $borrador->save();

            return $borrador->refresh();
        });
    }

    /**
     * Publica el borrador. $borradorId evita aplicar un borrador que otro
     * administrador reemplazó mientras se revisaba la vista previa.
     */
    public function aplicar(int $borradorId, Usuario $actor): MarcaOrganizacion
    {
        return DB::transaction(function () use ($borradorId, $actor) {
            $org = $this->bloquearOrganizacion();
            $borrador = $this->borrador();
            if ($borrador === null || $borrador->id !== $borradorId) {
                throw ValidationException::withMessages(['borrador_id' => 'El borrador cambió o ya fue aplicado. Revisa la vista previa de nuevo.']);
            }
            $tokens = $this->paleta->tokens($this->colores($borrador), $borrador->preset);
            $ilegibles = array_filter($tokens['contraste'], static fn ($p) => ! $p['cumple'] && $p['minimo'] >= Color::AA_TEXTO);
            if ($ilegibles !== []) {
                throw ValidationException::withMessages(['colores' => 'La combinación no es legible: ' . implode('; ', array_column($ilegibles, 'par')) . '. Elige otro color primario.']);
            }

            $anterior = $this->activa();
            $anterior?->forceFill(['estado' => MarcaOrganizacion::ARCHIVADA])->save();
            $borrador->forceFill(['estado' => MarcaOrganizacion::ACTIVA, 'aplicada_en' => now()])->save();

            Bitacora::registrar('organizacion_marcas', $borrador->id, $actor->id, 'update', [
                'evento' => 'marca_aplicada',
                'version' => ['antes' => $anterior?->version, 'despues' => $borrador->version],
                'colores' => ['antes' => $this->colores($anterior), 'despues' => $this->colores($borrador)],
                'preset' => ['antes' => $anterior?->preset, 'despues' => $borrador->preset],
                // Referencias a los archivos, nunca copias de las imágenes.
                'logo' => ['antes' => $anterior?->logos['principal'] ?? 'inicial', 'despues' => $borrador->logos['principal'] ?? ($anterior?->logos['principal'] ?? 'inicial')],
                'organizacion' => $org->slug,
            ]);
            $this->olvidar();

            return $borrador->refresh();
        });
    }

    public function descartarBorrador(Usuario $actor): void
    {
        DB::transaction(function () {
            $org = $this->bloquearOrganizacion();
            $borrador = $this->borrador();
            if ($borrador === null) {
                return;
            }
            $carpeta = self::CARPETA . "/{$org->uuid}/v{$borrador->version}";
            // Solo se borran los archivos propios del borrador (no heredados de la versión activa).
            if (str_starts_with((string) ($borrador->logos['principal'] ?? ''), $carpeta . '/')) {
                Storage::disk('local')->deleteDirectory($carpeta);
            }
            $borrador->delete();
        });
    }

    /** Vuelve a una versión anterior creando una versión nueva con sus datos (el historial no se reescribe). */
    public function revertir(int $marcaId, Usuario $actor): MarcaOrganizacion
    {
        $origen = MarcaOrganizacion::query()->where('organizacion_id', $this->organizaciones->actual()->id)
            ->where('estado', MarcaOrganizacion::ARCHIVADA)->findOrFail($marcaId);

        return DB::transaction(function () use ($origen, $actor) {
            $this->bloquearOrganizacion();
            $this->borrador()?->delete();
            $copia = MarcaOrganizacion::query()->create([
                'organizacion_id' => $origen->organizacion_id,
                'version' => $this->siguienteVersion($origen->organizacion_id),
                'estado' => MarcaOrganizacion::BORRADOR,
                'preset' => $origen->preset, 'colores' => $origen->colores, 'analisis' => $origen->analisis,
                'logos' => $origen->logos, 'marca_agua' => $origen->marca_agua, 'creado_por' => $actor->id,
            ]);

            return $this->aplicar($copia->id, $actor);
        });
    }

    /** Vuelve a la identidad inicial (UPTex) archivando la versión activa. */
    public function restablecer(Usuario $actor): void
    {
        DB::transaction(function () use ($actor) {
            $this->bloquearOrganizacion();
            $activa = $this->activa();
            if ($activa === null) {
                return;
            }
            $activa->forceFill(['estado' => MarcaOrganizacion::ARCHIVADA])->save();
            Bitacora::registrar('organizacion_marcas', $activa->id, $actor->id, 'update', [
                'evento' => 'marca_restablecida', 'version' => ['antes' => $activa->version, 'despues' => 'inicial'],
            ]);
            $this->olvidar();
        });
    }

    // ------------------------------------------------------- archivos

    /** Ruta absoluta de una variante del logo, o null si la marca no tiene logo propio. */
    public function rutaLogo(string $variante, ?MarcaOrganizacion $marca = null): ?string
    {
        if (! in_array($variante, ProcesadorLogo::VARIANTES, true)) {
            return null;
        }
        $marca ??= $this->activa();
        $relativa = $marca?->logos[$variante] ?? null;
        if (! is_string($relativa) || ! str_starts_with($relativa, self::CARPETA . '/') || str_contains($relativa, '..')) {
            return null;
        }
        $disco = Storage::disk('local');

        return $disco->exists($relativa) ? $disco->path($relativa) : null;
    }

    // ------------------------------------------- salidas para documentos

    /**
     * Identidad para PDF y Excel. Sin marca propia devuelve EXACTAMENTE los
     * valores de config/sgsi.php (los reportes de UPTex no cambian).
     */
    public function paraDocumentos(): array
    {
        $org = $this->organizaciones->actual();
        $colores = config('sgsi.reportes.colores');
        $activa = $this->activa();
        if ($activa === null && ! $this->esInstalacion()) {
            // Organización sin marca propia todavía: colores neutros, nunca los de la instalación.
            $n = self::COLORES_NEUTROS;
            $colores = array_merge($colores, [
                'primario' => $n['primario'], 'primario_fuerte' => Color::mezclar($n['primario'], '#000000', 0.22),
                'primario_suave' => Color::mezclar($n['primario'], '#FFFFFF', 0.9), 'lima' => $n['secundario'],
                'zebra' => Color::mezclar($n['primario'], '#FFFFFF', 0.95),
            ]);
        }
        if ($activa !== null) {
            $base = $this->paleta->tokens($this->colores($activa), $activa->preset)['base_aplicada'];
            $colores = array_merge($colores, [
                'primario' => $base['primario'],
                'primario_fuerte' => Color::mezclar($base['primario'], '#000000', 0.22),
                'primario_suave' => Color::mezclar($base['primario'], '#FFFFFF', 0.9),
                'lima' => $base['secundario'],
                'zebra' => Color::mezclar($base['primario'], '#FFFFFF', 0.95),
            ]);
        }
        $contacto = array_filter([$org->correo, $org->telefono, $org->sitio_web]);

        return [
            'institucion' => $org->nombre,
            'nombre_corto' => $org->nombre_corto,
            'sistema' => $org->nombre_sistema,
            'colores' => $colores,
            'acento' => $activa ? $this->paleta->tokens($this->colores($activa), $activa->preset)['base_aplicada']['acento'] : $colores['rojo'],
            // El logo de respaldo (UPTex) es SOLO de la organización de la instalación.
            'logo' => $this->rutaLogo('documento') ?? ($this->esInstalacion() ? (string) config('sgsi.reportes.logo') : ''),
            'marca_agua' => $this->marcaAgua($activa) + ['activa' => (bool) $this->organizaciones->preferencia('reportes_marca_agua')],
            'contacto' => $this->organizaciones->preferencia('reportes_mostrar_contacto') ? implode(' · ', $contacto) : '',
            'zona_horaria' => $org->zona_horaria ?: 'America/Mexico_City',
            'formato_fecha' => $org->formato_fecha ?: 'd/m/Y',
            'pie' => $this->organizaciones->preferencia('reportes_pie'),
        ];
    }

    /** Identidad para correos (HTML compatible con Gmail y Outlook). */
    public function paraCorreo(): array
    {
        $org = $this->organizaciones->actual();
        $activa = $this->activa();
        $instalacion = $this->esInstalacion();
        $base = $activa ? $this->paleta->tokens($this->colores($activa), $activa->preset)['base_aplicada']
            : ($instalacion ? GeneradorPaleta::COLORES_INICIALES : self::COLORES_NEUTROS);
        $rutaLogo = $this->rutaLogo('correo');

        return [
            // Solo la instalación usa la identidad inicial (UPTex); las demás, la suya o su nombre.
            'personalizada' => $activa !== null || ! $instalacion,
            'nombre' => $org->nombre,
            'nombre_corto' => $org->nombre_corto,
            'sistema' => $org->nombre_sistema,
            'primario' => $base['primario'],
            'primario_oscuro' => Color::mezclar($base['primario'], '#000000', 0.22),
            'texto_boton' => Color::textoSobre($base['primario']),
            'secundario' => $base['secundario'],
            'acento' => $base['acento'],
            // CID (adjunto en línea) cuando hay acceso al mensaje; si no, URL pública absoluta.
            'logo_ruta' => $rutaLogo ?? (is_file(resource_path('images/correo/logo-uptex.png')) && $activa === null && $instalacion ? resource_path('images/correo/logo-uptex.png') : null),
            'logo_url' => $rutaLogo ? rtrim((string) config('app.url'), '/') . '/api/v1/organizacion/marca/logo/correo?v=' . rawurlencode($this->versionPublica()) . '&org=' . rawurlencode($this->organizaciones->actual()->uuid) : null,
            // El sitio de respaldo (INSTITUCION_SITIO_WEB) es solo de la instalación; y solo si es una dirección web.
            'sitio_web' => $this->sitioWeb($org->sitio_web ?: ($instalacion ? (string) config('sgsi.correo.sitio_web') : '')),
            'pie' => $this->organizaciones->preferencia('correo_pie'),
        ];
    }

    // ----------------------------------------------------------- internos

    private function marcaAgua(?MarcaOrganizacion $marca): array
    {
        return array_merge(['opacidad' => 0.05, 'tamano' => 55], array_intersect_key($marca?->marca_agua ?? [], ['opacidad' => 1, 'tamano' => 1]));
    }

    private function urlsLogos(string $ruta, string $sello): array
    {
        $urls = [];
        foreach (['principal', 'compacto', 'favicon', 'documento', 'correo'] as $v) {
            $urls[$v] = "/api/v1/organizacion/{$ruta}/{$v}?v=" . rawurlencode($sello) . '&org=' . rawurlencode($this->organizaciones->actual()->uuid);
        }

        return $urls;
    }

    private function bloquearOrganizacion(): Organizacion
    {
        /** @var Organizacion */
        return Organizacion::query()->lockForUpdate()->findOrFail($this->organizaciones->actual()->id);
    }

    /** Borrador existente o uno nuevo basado en la versión activa (o en la identidad inicial). */
    private function borradorEditable(Organizacion $org, Usuario $actor): MarcaOrganizacion
    {
        $borrador = $this->borrador();
        if ($borrador !== null) {
            return $borrador;
        }
        $activa = $this->activa();

        return MarcaOrganizacion::query()->create([
            'organizacion_id' => $org->id,
            'version' => $this->siguienteVersion($org->id),
            'estado' => MarcaOrganizacion::BORRADOR,
            'preset' => $activa?->preset ?? 'automatica',
            'colores' => $this->colores($activa),
            'analisis' => $activa?->analisis,
            'logos' => $activa?->logos,
            'marca_agua' => $activa?->marca_agua,
            'creado_por' => $actor->id,
        ]);
    }

    private function siguienteVersion(int $orgId): int
    {
        return (int) MarcaOrganizacion::query()->where('organizacion_id', $orgId)->max('version') + 1;
    }

    private function olvidar(): void
    {
        $this->activaEnMemoria = null;
        $this->activaResuelta = false;
        CacheVersionado::invalidar('marca');
    }
}
