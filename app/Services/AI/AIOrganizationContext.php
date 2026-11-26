<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\Departamento;
use App\Services\Organizacion\ModuloService;
use App\Services\Organizacion\OrganizacionService;
use App\Support\Modulos\CatalogoModulos;
use Illuminate\Support\Str;

/**
 * Contexto de la ORGANIZACIÓN configurada para SGSI Intelligence Assistant.
 *
 * Sustituye las referencias fijas a «GSI UPTex» y a «una universidad»: el
 * nombre, tipo, sector, descripción, estructura y módulos activos salen de la
 * configuración (OrganizacionService / ModuloService), nunca del código.
 *
 * Principios:
 *  - Mínimo necesario: el perfil es corto y acotado en tamaño. NUNCA incluye
 *    correo, teléfono, dirección, responsables ni otros datos de contacto.
 *  - La estructura organizacional solo se envía si la pregunta trata de ella.
 *  - Todo lo que escribe un administrador (nombre, descripción, nombres de
 *    unidades) es DATO: se limpia, se acota, se encierra en <perfil_organizacion>
 *    y, si parece una instrucción para el modelo, se omite.
 *  - Sin datos: se dice que no hay datos. No se suponen docentes, alumnos ni
 *    laboratorios si la organización no los registró.
 */
class AIOrganizationContext
{
    private const MAX_DESCRIPCION = 400;
    private const MAX_UNIDADES = 15;

    public function __construct(
        private readonly OrganizacionService $organizaciones,
        private readonly ModuloService $modulos,
        private readonly AIPromptGuard $guardia,
    ) {
    }

    /** Nombre corto con el que el asistente se refiere a la plataforma (p. ej. «SGSI Valle»). */
    public function nombrePlataforma(): string
    {
        return $this->limpio($this->organizaciones->actual()->nombre_corto, 60) ?: 'SGSI';
    }

    public function nombreOrganizacion(): string
    {
        return $this->limpio($this->organizaciones->actual()->nombre, 160) ?: 'la organización';
    }

    /** Descripción breve para las tareas de los analizadores: «la organización «X» (empresa, sector comercio)». */
    public function descriptorBreve(): string
    {
        $org = $this->organizaciones->actual();
        $detalles = array_filter([
            OrganizacionService::TIPOS[$org->tipo] ?? null,
            $this->limpio($org->sector, 80) ? 'sector ' . $this->limpio($org->sector, 80) : null,
        ]);

        return 'la organización «' . $this->nombreOrganizacion() . '»' . ($detalles !== [] ? ' (' . mb_strtolower(implode(', ', $detalles)) . ')' : '');
    }

    /**
     * Nombres que identifican a ESTA plataforma en una pregunta («¿cómo uso SGSI
     * Valle?»), normalizados como los normaliza el clasificador. Se derivan de la
     * configuración; ya no hay un nombre fijo en el código.
     *
     * @return list<string>
     */
    public function terminosPlataforma(): array
    {
        $org = $this->organizaciones->actual();
        $terminos = [];
        foreach ([$org->nombre_corto, $org->nombre_comercial, $org->nombre] as $valor) {
            $t = AIPromptGuard::normalizar((string) $valor);
            if (mb_strlen($t) >= 3) {
                $terminos[] = $t;
            }
        }
        // «SGSI Valle» → también «valle» y «gsi valle» (así se suele escribir).
        $corto = AIPromptGuard::normalizar((string) $org->nombre_corto);
        $sinPrefijo = trim((string) preg_replace('/^s?gsi\s+/u', '', $corto));
        if ($sinPrefijo !== '' && $sinPrefijo !== $corto && mb_strlen($sinPrefijo) >= 4) {
            $terminos[] = $sinPrefijo;
            $terminos[] = 'gsi ' . $sinPrefijo;
        }

        return array_values(array_unique($terminos));
    }

    /**
     * Bloque de la instrucción de sistema: identidad de la organización,
     * capacidades disponibles y criterios de adaptación. Compacto (~1 KB).
     */
    public function instrucciones(): string
    {
        $org = $this->organizaciones->actual();
        $tipo = OrganizacionService::TIPOS[$org->tipo] ?? 'Otra';
        $sector = $this->limpio($org->sector, 80);
        $descripcion = $this->descripcionSegura();
        [$activos, $inactivos] = $this->modulosFuncionales();

        $perfil = array_filter([
            'Nombre: ' . $this->nombreOrganizacion(),
            'Plataforma: ' . $this->nombrePlataforma(),
            'Tipo: ' . $tipo,
            $sector ? 'Sector: ' . $sector : 'Sector: no registrado',
            $descripcion ? 'Descripción: ' . $descripcion : null,
            'Unidades organizacionales registradas: ' . $this->totalUnidades(),
        ]);

        $lineas = [
            '<perfil_organizacion>',
            ...$perfil,
            '</perfil_organizacion>',
            'Módulos ACTIVOS en esta organización: ' . ($activos !== [] ? implode(', ', $activos) : 'ninguno funcional') . '.',
        ];
        if ($inactivos !== []) {
            $lineas[] = 'Módulos DESACTIVADOS por la organización: ' . implode(', ', $inactivos)
                . '. No están disponibles: no ofrezcas sus funciones como si existieran, no presentes sus datos y, si son relevantes, aclara que un administrador puede activarlos.';
        }

        return implode("\n", $lineas);
    }

    /**
     * Estructura organizacional acotada (solo cuando la pregunta trata de áreas,
     * departamentos, sucursales…). Nombres y tipos de unidad, sin personas.
     */
    public function estructura(): string
    {
        $unidades = Departamento::query()->where('activo', true)
            ->orderBy('orden')->orderBy('nombre')->limit(self::MAX_UNIDADES + 1)
            ->get(['id', 'nombre', 'tipo_unidad', 'parent_id']);
        if ($unidades->isEmpty()) {
            return '[Estructura] La organización no tiene unidades organizacionales registradas.';
        }

        $porId = $unidades->keyBy('id');
        $lista = $unidades->take(self::MAX_UNIDADES)->map(function (Departamento $d) use ($porId) {
            $tipo = OrganizacionService::TIPOS_UNIDAD[$d->tipo_unidad] ?? null;
            $padre = $d->parent_id ? $porId->get($d->parent_id)?->nombre : null;

            return '- ' . $this->limpio($d->nombre, 120) . ($tipo ? " ({$tipo})" : '') . ($padre ? ' · depende de ' . $this->limpio($padre, 120) : '');
        })->implode("\n");
        $total = $this->totalUnidades();
        $resto = $total > self::MAX_UNIDADES ? "\n(+" . ($total - self::MAX_UNIDADES) . ' unidades más)' : '';

        return "[Estructura] Unidades activas: {$total}.\n{$lista}{$resto}";
    }

    /** @return array{0: list<string>, 1: list<string>} nombres de módulos funcionales activos e inactivos */
    public function modulosFuncionales(): array
    {
        $activos = [];
        $inactivos = [];
        foreach ($this->modulos->estados() as $clave => $activo) {
            $def = CatalogoModulos::MODULOS[$clave];
            if ($def['esencial']) {
                continue;   // administración y acceso: siempre presentes, no aportan al modelo
            }
            $activo ? $activos[] = $def['nombre'] : $inactivos[] = $def['nombre'];
        }

        return [$activos, $inactivos];
    }

    public function moduloActivo(string $clave): bool
    {
        return ! CatalogoModulos::existe($clave) || $this->modulos->estaActivo($clave);
    }

    private function totalUnidades(): int
    {
        return Departamento::query()->where('activo', true)->count();
    }

    /** La descripción la escribe un administrador: si contiene órdenes para el modelo, no se envía. */
    private function descripcionSegura(): ?string
    {
        $descripcion = $this->limpio($this->organizaciones->actual()->descripcion, self::MAX_DESCRIPCION);
        if ($descripcion === '' || $this->guardia->detectarManipulacion($descripcion) !== null || $this->guardia->fragmentoSospechoso($descripcion)) {
            return null;
        }

        return $descripcion;
    }

    /**
     * Texto de configuración seguro para el prompt: una sola línea, sin
     * etiquetas (no puede cerrar <perfil_organizacion>), sin secretos y acotado.
     */
    private function limpio(?string $texto, int $max): string
    {
        $t = strip_tags((string) $texto);
        $t = str_replace(['<', '>', '`'], '', $t);
        $t = trim((string) preg_replace('/\s+/u', ' ', $t));

        return Str::limit($this->guardia->redactarSecretos($t), $max, '…');
    }
}
