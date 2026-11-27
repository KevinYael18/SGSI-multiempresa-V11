<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Multiempresa · F4 · MT-08: rellena hash SHA-256, tipo MIME y tamaño de los
 * archivos PRESENTES de evidencias y versiones de documento.
 *
 * - Nunca toca un archivo (solo lo lee).
 * - Nunca sobrescribe un metadato ya presente.
 * - Un archivo ausente (A1–A7 de la línea base) se deja en NULL y se reporta.
 * - Una evidencia con hash previo distinto del archivo se REPORTA, no se corrige.
 * - Con --simular no escribe nada.
 */
class CompletarMetadatosArchivosCommand extends Command
{
    protected $signature = 'sgsi:completar-metadatos-archivos {--simular}';

    protected $description = 'Completa (solo si faltan) hash, MIME y tamaño de los archivos presentes.';

    public function handle(): int
    {
        $disco = Storage::disk(config('filesystems.default'));
        $simular = (bool) $this->option('simular');
        $resumen = ['completados' => 0, 'ausentes' => 0, 'hash_distinto' => 0, 'sin_cambios' => 0];

        $procesar = function (string $tabla, bool $conMime) use ($disco, $simular, &$resumen): void {
            DB::table($tabla)->whereNotNull('path_storage')->orderBy('id')->chunkById(200, function ($filas) use ($tabla, $conMime, $disco, $simular, &$resumen) {
                foreach ($filas as $fila) {
                    if (!$disco->exists($fila->path_storage)) {
                        $resumen['ausentes']++;
                        $this->line("ausente: {$tabla}#{$fila->id}");

                        continue;
                    }
                    $cambios = [];
                    $hash = hash_file('sha256', $disco->path($fila->path_storage));
                    if ($fila->hash_sha256 === null) {
                        $cambios['hash_sha256'] = $hash;
                    } elseif (!hash_equals((string) $fila->hash_sha256, $hash)) {
                        $resumen['hash_distinto']++;
                        $this->warn("hash distinto (no se corrige): {$tabla}#{$fila->id}");
                    }
                    if ($fila->tamano_bytes === null) {
                        $cambios['tamano_bytes'] = $disco->size($fila->path_storage);
                    }
                    if ($conMime && $fila->mime_type === null) {
                        $cambios['mime_type'] = $disco->mimeType($fila->path_storage) ?: null;
                    }
                    if ($cambios === []) {
                        $resumen['sin_cambios']++;

                        continue;
                    }
                    $resumen['completados']++;
                    if (!$simular) {
                        // Solo columnas aún NULL (nunca se sobrescribe).
                        $q = DB::table($tabla)->where('id', $fila->id);
                        foreach (array_keys($cambios) as $col) {
                            $q->whereNull($col);
                        }
                        $q->update($cambios);
                    }
                }
            });
        };

        $procesar('evidencias', false);
        $procesar('documento_version', true);

        $this->info(($simular ? '[simulación] ' : '') . json_encode($resumen));

        return self::SUCCESS;
    }
}
