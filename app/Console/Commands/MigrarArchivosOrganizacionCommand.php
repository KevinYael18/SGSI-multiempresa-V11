<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\DocumentoVersion;
use App\Models\Evidencia;
use App\Models\Organizacion;
use App\Models\Usuario;
use App\Services\PerfilService;
use App\Support\Archivos\RutasOrganizacion;
use App\Support\ContextoOrganizacion;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Multiempresa · F6: traslado de los archivos al almacenamiento privado por
 * organización (plan F6; línea base docs/plataforma/anomalias-preexistentes-uptex.md §5).
 *
 * 1. INVENTARIO (solo lectura). Se detiene SIN cambios si:
 *    - el hash registrado de un archivo presente no coincide con el archivo;
 *    - hay archivos privados heredados (`evidencias/`, `documentos/`) sin referencia.
 *    Las ausencias referenciadas se reportan (deben ser exactamente A1–A7) y su
 *    ruta NO se toca.
 * 2. TRASLADO: COPIA → hash de la copia = hash del original → actualiza la ruta →
 *    fila en `migracion_archivos`. Los originales privados se conservan.
 *    Los archivos PÚBLICOS (fotos heredadas y huérfanos, PD-03) no pueden quedar
 *    públicos: se copian a privado, se guarda una copia privada del original
 *    para el rollback y solo entonces se retira el original público.
 * 3. --revertir: restablece las rutas originales (y los públicos) desde la tabla.
 *
 * Idempotente: lo ya trasladado no se vuelve a copiar.
 */
class MigrarArchivosOrganizacionCommand extends Command
{
    protected $signature = 'sgsi:migrar-archivos-organizacion {--simular} {--revertir} {--json}';

    protected $description = 'Traslada (copiando y verificando) los archivos al prefijo privado de su organización.';

    public const ROLLBACK_PUBLICO = '_rollback/f6/public';

    public const CUARENTENA_PUBLICA = 'cuarentena/public';

    /** @var array<string, mixed> */
    private array $informe = [];

    public function handle(ContextoOrganizacion $contexto): int
    {
        // Artisan reutiliza la instancia del comando: el informe empieza vacío en cada ejecución.
        $this->informe = ['trasladados' => 0, 'ya_en_prefijo' => 0, 'ausentes' => [], 'huerfanos_publicos' => [], 'violaciones' => []];
        return $contexto->comoPlataforma(fn () => $this->option('revertir') ? $this->revertir() : $this->migrar());
    }

    private function privado(): Filesystem
    {
        return Storage::disk((string) config('filesystems.default'));
    }

    private function publico(): Filesystem
    {
        return Storage::disk(PerfilService::DISCO_HEREDADO);
    }

    private function migrar(): int
    {
        $plan = $this->inventario();
        if ($this->informe['violaciones'] !== []) {
            return $this->terminar(self::FAILURE, 'DETENIDO sin cambios: violaciones de la línea base.');
        }
        if ($this->option('simular')) {
            $this->informe['por_trasladar'] = count($plan);

            return $this->terminar(self::SUCCESS, '[simulación] sin cambios.');
        }

        foreach ($plan as $paso) {
            try {
                $this->trasladar($paso);
            } catch (\Throwable $e) {
                $this->informe['violaciones'][] = "{$paso['tipo']} #{$paso['id']}: {$e->getMessage()}";

                return $this->terminar(self::FAILURE, 'DETENIDO: fallo al trasladar (lo anterior quedó registrado y es reversible).');
            }
        }
        if ($this->informe['trasladados'] > 0) {
            ActivityLog::registrar(['entidad' => 'archivos', 'entidad_id' => 0, 'usuario_id' => null, 'accion' => 'update',
                'cambios' => ['evento' => 'archivos_trasladados_a_prefijo', 'trasladados' => $this->informe['trasladados'],
                    'ausentes' => count($this->informe['ausentes'])], 'created_at' => now()]);
        }

        return $this->terminar(self::SUCCESS, 'Traslado completado.');
    }

    /** @return list<array<string, mixed>> */
    private function inventario(): array
    {
        $plan = [];
        $organizaciones = Organizacion::query()->get()->keyBy('id');
        // Los originales conservados de traslados anteriores no son huérfanos (rollback).
        $referenciadosPrivados = DB::table('migracion_archivos')->where('disco_origen', 'privado')
            ->pluck('ruta_origen')->mapWithKeys(fn ($r) => [$r => true])->all();

        foreach ([['evidencia', Evidencia::class], ['documento_version', DocumentoVersion::class]] as [$tipo, $clase]) {
            foreach ($clase::query()->orderBy('id')->get() as $registro) {
                $ruta = (string) $registro->path_storage;
                $referenciadosPrivados[$ruta] = true;
                $organizacion = $organizaciones->get($registro->organizacion_id);
                if (RutasOrganizacion::perteneceA($ruta, $organizacion)) {
                    $this->informe['ya_en_prefijo']++;

                    continue;
                }
                if (!$this->privado()->exists($ruta)) {
                    $this->informe['ausentes'][] = "{$registro->getTable()}#{$registro->id}";

                    continue;
                }
                $hash = hash('sha256', (string) $this->privado()->get($ruta));
                if ($registro->hash_sha256 !== null && !hash_equals((string) $registro->hash_sha256, $hash)) {
                    $this->informe['violaciones'][] = "{$registro->getTable()}#{$registro->id}: el hash registrado no coincide con el archivo";

                    continue;
                }
                $plan[] = ['tipo' => $tipo, 'id' => $registro->id, 'clase' => $clase, 'tabla' => $registro->getTable(), 'disco_origen' => 'privado',
                    'origen' => $ruta, 'destino' => RutasOrganizacion::prefijo($organizacion) . '/' . $ruta, 'sha256' => $hash];
            }
        }

        $fotosReferenciadas = [];
        foreach (Usuario::query()->withTrashed()->whereNotNull('foto_perfil_path')->orderBy('id')->get() as $usuario) {
            $ruta = (string) $usuario->foto_perfil_path;
            if (str_starts_with($ruta, PerfilService::carpetaDe($usuario) . '/')) {
                $this->informe['ya_en_prefijo']++;

                continue;
            }
            $fotosReferenciadas[$ruta] = true;
            if (!str_starts_with($ruta, PerfilService::CARPETA_HEREDADA . '/') || !$this->publico()->exists($ruta)) {
                $this->informe['ausentes'][] = "usuarios#{$usuario->id}.foto_perfil_path";

                continue;
            }
            $plan[] = ['tipo' => 'foto_perfil', 'id' => $usuario->id, 'tabla' => 'usuarios', 'disco_origen' => 'publico', 'origen' => $ruta,
                'destino' => PerfilService::carpetaDe($usuario) . '/' . basename($ruta), 'sha256' => hash('sha256', (string) $this->publico()->get($ruta))];
        }

        // Huérfanos públicos (PD-03: cuarentena privada, sin borrar los bytes).
        foreach ($this->publico()->allFiles() as $ruta) {
            if (basename($ruta) === '.gitignore' || isset($fotosReferenciadas[$ruta])) {
                continue;
            }
            $this->informe['huerfanos_publicos'][] = $ruta;
            $plan[] = ['tipo' => 'huerfano_publico', 'id' => 0, 'tabla' => null, 'disco_origen' => 'publico', 'origen' => $ruta,
                'destino' => self::CUARENTENA_PUBLICA . '/' . $ruta, 'sha256' => hash('sha256', (string) $this->publico()->get($ruta))];
        }

        // Regla 2 de la línea base: un archivo privado heredado sin referencia detiene la migración.
        foreach (['evidencias', 'documentos'] as $carpeta) {
            foreach ($this->privado()->allFiles($carpeta) as $ruta) {
                if (basename($ruta) !== '.gitignore' && !isset($referenciadosPrivados[$ruta])) {
                    $this->informe['violaciones'][] = "huérfano privado nuevo: {$ruta}";
                }
            }
        }

        return $plan;
    }

    /** @param array<string, mixed> $paso */
    private function trasladar(array $paso): void
    {
        $origen = $paso['disco_origen'] === 'publico' ? $this->publico() : $this->privado();
        $this->copiarVerificado($origen, $paso['origen'], $paso['destino'], $paso['sha256']);
        $respaldo = null;

        DB::transaction(function () use ($paso, &$respaldo) {
            match ($paso['tipo']) {
                'evidencia', 'documento_version' => $this->actualizarRuta($paso),
                'foto_perfil' => Usuario::query()->withTrashed()->whereKey($paso['id'])
                    ->where('foto_perfil_path', $paso['origen'])->update(['foto_perfil_path' => $paso['destino']]),
                'huerfano_publico' => null,
            };
            if ($paso['disco_origen'] === 'publico' && $paso['tipo'] === 'foto_perfil') {
                $respaldo = self::ROLLBACK_PUBLICO . '/' . $paso['origen'];
            }
            DB::table('migracion_archivos')->insert([
                'tipo' => $paso['tipo'], 'tabla' => $paso['tabla'], 'registro_id' => $paso['id'] ?: null,
                'disco_origen' => $paso['disco_origen'], 'ruta_origen' => $paso['origen'],
                'disco_destino' => 'privado', 'ruta_destino' => $paso['destino'], 'sha256' => $paso['sha256'],
                'tamano_bytes' => $this->privado()->size($paso['destino']), 'respaldo_publico' => $respaldo,
                'estado' => 'copiado', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        // Un original PÚBLICO no puede seguir siendo público: copia privada verificada y luego se retira.
        if ($paso['disco_origen'] === 'publico') {
            if ($respaldo !== null) {
                $this->copiarVerificado($this->publico(), $paso['origen'], $respaldo, $paso['sha256']);
            }
            $this->publico()->delete($paso['origen']);
        }
        $this->informe['trasladados']++;
    }

    /** @param array<string, mixed> $paso */
    private function actualizarRuta(array $paso): void
    {
        $cambios = ['path_storage' => $paso['destino']];
        if ($paso['tipo'] === 'documento_version') {
            $version = DocumentoVersion::query()->findOrFail($paso['id']);
            $cambios += array_filter([
                'hash_sha256' => $version->hash_sha256 === null ? $paso['sha256'] : null,
                'tamano_bytes' => $version->tamano_bytes === null ? $this->privado()->size($paso['destino']) : null,
                'mime_type' => $version->mime_type === null ? ($this->privado()->mimeType($paso['destino']) ?: null) : null,
            ], fn ($v) => $v !== null);
        }
        $actualizados = $paso['clase']::query()->whereKey($paso['id'])->where('path_storage', $paso['origen'])->update($cambios);
        if ($actualizados !== 1) {
            throw new \RuntimeException('la ruta cambió durante la migración');
        }
    }

    private function copiarVerificado(Filesystem $origen, string $rutaOrigen, string $destino, string $sha256): void
    {
        $privado = $this->privado();
        if ($privado->exists($destino)) {
            if (!hash_equals($sha256, hash('sha256', (string) $privado->get($destino)))) {
                throw new \RuntimeException("ya existe un archivo distinto en {$destino}");
            }

            return;
        }
        $privado->put($destino, (string) $origen->get($rutaOrigen));
        if (!hash_equals($sha256, hash('sha256', (string) $privado->get($destino)))) {
            $privado->delete($destino);
            throw new \RuntimeException("la copia de {$rutaOrigen} no coincide con el original");
        }
    }

    private function revertir(): int
    {
        $revertidos = 0;
        foreach (DB::table('migracion_archivos')->where('estado', 'copiado')->orderByDesc('id')->get() as $fila) {
            if ($this->option('simular')) {
                $revertidos++;

                continue;
            }
            DB::transaction(function () use ($fila) {
                match ($fila->tipo) {
                    'evidencia' => Evidencia::query()->whereKey($fila->registro_id)->where('path_storage', $fila->ruta_destino)->update(['path_storage' => $fila->ruta_origen]),
                    'documento_version' => DocumentoVersion::query()->whereKey($fila->registro_id)->where('path_storage', $fila->ruta_destino)->update(['path_storage' => $fila->ruta_origen]),
                    'foto_perfil' => Usuario::query()->withTrashed()->whereKey($fila->registro_id)->where('foto_perfil_path', $fila->ruta_destino)->update(['foto_perfil_path' => $fila->ruta_origen]),
                    default => null,
                };
                DB::table('migracion_archivos')->where('id', $fila->id)->update(['estado' => 'revertido', 'updated_at' => now()]);
            });
            if ($fila->disco_origen === 'publico' && !$this->publico()->exists($fila->ruta_origen)) {
                $copia = $fila->respaldo_publico ?? $fila->ruta_destino;
                $this->publico()->put($fila->ruta_origen, (string) $this->privado()->get($copia));
                if (!hash_equals($fila->sha256, hash('sha256', (string) $this->publico()->get($fila->ruta_origen)))) {
                    $this->informe['violaciones'][] = "rollback de {$fila->ruta_origen}: hash distinto";
                }
            }
            $revertidos++;
        }
        $this->informe['revertidos'] = $revertidos;

        return $this->terminar($this->informe['violaciones'] === [] ? self::SUCCESS : self::FAILURE, ($this->option('simular') ? '[simulación] ' : '') . 'Rollback de rutas.');
    }

    private function terminar(int $codigo, string $mensaje): int
    {
        $this->informe['resultado'] = $mensaje;
        if ($this->option('json')) {
            $this->line(json_encode($this->informe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            $this->line($mensaje);
            $this->line(json_encode($this->informe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }

        return $codigo;
    }
}
