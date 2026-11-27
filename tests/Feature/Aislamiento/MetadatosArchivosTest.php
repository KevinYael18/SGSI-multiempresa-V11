<?php

declare(strict_types=1);

use App\Models\Documento;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Multiempresa · F4 · MT-08: metadatos solo de archivos presentes; nunca sobrescribe. */
it('completa hash, MIME y tamaño de los presentes y deja en NULL los ausentes', function () {
    $disco = Storage::fake(config('filesystems.default'));
    $disco->put('documentos/presente.txt', 'contenido');
    $doc = Documento::factory()->create();
    $orgId = DB::table('organizaciones')->where('slug', 'principal')->value('id');
    $base = ['documento_id' => $doc->id, 'organizacion_id' => $orgId, 'created_at' => now(), 'updated_at' => now()];
    $presente = DB::table('documento_version')->insertGetId([...$base, 'numero_version' => 90, 'path_storage' => 'documentos/presente.txt']);
    $ausente = DB::table('documento_version')->insertGetId([...$base, 'numero_version' => 91, 'path_storage' => 'documentos/no-existe.pdf']);

    expect(Artisan::call('sgsi:completar-metadatos-archivos', ['--simular' => true]))->toBe(0)
        ->and(DB::table('documento_version')->where('id', $presente)->value('hash_sha256'))->toBeNull();

    Artisan::call('sgsi:completar-metadatos-archivos');
    $fila = DB::table('documento_version')->find($presente);
    expect($fila->hash_sha256)->toBe(hash('sha256', 'contenido'))
        ->and((int) $fila->tamano_bytes)->toBe(9)
        ->and($fila->mime_type)->not->toBeNull()
        ->and(DB::table('documento_version')->find($ausente)->hash_sha256)->toBeNull();
});

it('no corrige una evidencia cuyo hash registrado difiere del archivo', function () {
    $disco = Storage::fake(config('filesystems.default'));
    $disco->put('evidencias/e.txt', 'real');
    $orgId = DB::table('organizaciones')->where('slug', 'principal')->value('id');
    $id = DB::table('evidencias')->insertGetId([
        'uuid' => (string) Str::uuid(), 'organizacion_id' => $orgId, 'evidenciable_type' => 'riesgo', 'evidenciable_id' => 1,
        'path_storage' => 'evidencias/e.txt', 'mime_type' => 'text/plain', 'hash_sha256' => str_repeat('0', 64),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    Artisan::call('sgsi:completar-metadatos-archivos');
    $fila = DB::table('evidencias')->find($id);
    expect($fila->hash_sha256)->toBe(str_repeat('0', 64))->and((int) $fila->tamano_bytes)->toBe(4);
});
