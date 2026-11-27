<?php

declare(strict_types=1);

use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\Evidencia;
use App\Models\Incidente;
use App\Models\Organizacion;
use App\Models\Usuario;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\Archivos\RutasOrganizacion;
use App\Support\ContextoOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Multiempresa · F6: archivos privados con prefijo por organización
 * (EVI-01…03, DOC-01, ARC-01/02 y ANO-01…06 con anomalías inyectadas).
 */
beforeEach(function () {
    config(['filesystems.default' => 'local']);
    $this->privado = Storage::fake('local');
    $this->publico = Storage::fake('public');
    $this->seed(RolesPermisosSeeder::class);
    $instalador = app(InstaladorRolesOrganizacion::class);
    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $this->orgB = new Organizacion(['nombre' => 'Comercial Demo', 'nombre_sistema' => 'SGSI', 'nombre_corto' => 'Comercial']);
    $this->orgB->forceFill(['uuid' => (string) Str::uuid(), 'slug' => 'comercial-demo'])->save();
    $this->rolesA = $instalador->instalar($this->orgA);
    $rolesB = $instalador->instalar($this->orgB);
    $this->ana = Usuario::factory()->create(['rol_id' => $this->rolesA[PlantillasRoles::ADMINISTRADOR]->id]);
    $this->carla = Usuario::factory()->create(['rol_id' => $rolesB[PlantillasRoles::ADMINISTRADOR]->id]);
});

function mt6En(Usuario $u, Organizacion $o): \Tests\TestCase
{
    app('session')->driver()->flush();

    return test()->actingAs(Usuario::query()->findOrFail($u->id))
        ->withHeader('Referer', 'http://localhost')
        ->withSession([SelectorOrganizacion::CLAVE_SESION => $o->id]);
}

function mt6Evidencia(Incidente $incidente, string $ruta, string $contenido, ?string $hash = null): Evidencia
{
    test()->privado->put($ruta, $contenido);

    return Evidencia::query()->create(['evidenciable_type' => Incidente::class, 'evidenciable_id' => $incidente->id,
        'path_storage' => $ruta, 'mime_type' => 'image/png', 'hash_sha256' => $hash ?? hash('sha256', $contenido)]);
}

function mt6Migrar(array $opciones = []): array
{
    $codigo = Artisan::call('sgsi:migrar-archivos-organizacion', ['--json' => true] + $opciones);

    return ['codigo' => $codigo] + (array) json_decode(trim(Artisan::output()), true);
}

// ------------------------------------------------------------------ Subidas nuevas

it('EVI-01: una evidencia nueva se guarda bajo orgs/{uuid}/evidencias con su tamaño', function () {
    $incidente = Incidente::factory()->create();
    $ev = app(\App\Support\EvidenciaUploader::class)->subir(UploadedFile::fake()->image('e.png'), $incidente, $this->ana->id);
    expect($ev->path_storage)->toStartWith('orgs/' . $this->orgA->uuid . '/evidencias/')
        ->and($ev->tamano_bytes)->toBeGreaterThan(0)
        ->and($this->privado->exists($ev->path_storage))->toBeTrue();
});

it('DOC-01: una versión de documento se guarda bajo el prefijo con hash, MIME y tamaño', function () {
    $doc = app(\App\Services\DocumentoService::class)->crear(['titulo' => 'Política'], UploadedFile::fake()->create('p.pdf', 12, 'application/pdf'), $this->ana->id);
    $v = DocumentoVersion::query()->where('documento_id', $doc->id)->firstOrFail();
    expect($v->path_storage)->toStartWith('orgs/' . $this->orgA->uuid . '/documentos/')
        ->and($v->hash_sha256)->toBe(hash('sha256', $this->privado->get($v->path_storage)))
        ->and((int) $v->tamano_bytes)->toBe(strlen($this->privado->get($v->path_storage)));
});

it('EVI-02/03: una ruta fuera del prefijo de su organización no se sirve ni se verifica como íntegra', function () {
    $incidente = Incidente::factory()->create(['reportado_por' => $this->ana->id]);
    $ajena = mt6Evidencia($incidente, 'orgs/' . $this->orgB->uuid . '/evidencias/x.png', 'de B');
    $propia = mt6Evidencia($incidente, RutasOrganizacion::carpeta('evidencias') . '/y.png', 'de A');

    mt6En($this->ana, $this->orgA)->get("/api/v1/evidencias/{$ajena->uuid}/descargar")->assertNotFound();
    mt6En($this->ana, $this->orgA)->getJson("/api/v1/evidencias/{$ajena->uuid}/verificar")->assertOk()
        ->assertJsonPath('data.archivo_disponible', false)->assertJsonPath('data.integra', false);
    mt6En($this->ana, $this->orgA)->get("/api/v1/evidencias/{$propia->uuid}/descargar")->assertOk();
});

// ------------------------------------------------------------------ Foto privada

it('ARC-02: la foto de perfil se guarda en privado (nunca en public/) y su URL es la del endpoint', function () {
    mt6En($this->ana, $this->orgA)->post('/api/v1/perfil/foto', ['foto' => UploadedFile::fake()->image('yo.png', 300, 300)])->assertOk();
    $ana = $this->ana->fresh();
    expect($ana->foto_perfil_path)->toStartWith("usuarios/{$ana->uuid}/")
        ->and($this->privado->exists($ana->foto_perfil_path))->toBeTrue()
        ->and($this->publico->allFiles())->toBe([])
        ->and(\App\Services\PerfilService::urlFoto($ana))->toStartWith("/api/v1/usuarios/{$ana->uuid}/foto?v=");
});

it('ARC-01: la foto la ve la persona y quien comparte su organización activa; nadie más', function () {
    mt6En($this->ana, $this->orgA)->post('/api/v1/perfil/foto', ['foto' => UploadedFile::fake()->image('yo.png', 300, 300)])->assertOk();
    $url = "/api/v1/usuarios/{$this->ana->uuid}/foto";
    $companera = Usuario::factory()->create(['rol_id' => $this->rolesA[PlantillasRoles::CONSULTA]->id]);

    mt6En($this->ana, $this->orgA)->get($url)->assertOk()->assertHeader('Cache-Control', 'max-age=86400, private');
    mt6En($companera, $this->orgA)->get($url)->assertOk();
    mt6En($this->carla, $this->orgB)->get($url)->assertNotFound();
    app('session')->driver()->flush();
    app('auth')->forgetGuards();
    $this->getJson($url)->assertUnauthorized();
});

// ------------------------------------------------------------------ Migración de archivos (ANO)

it('ANO-01/04: traslada copiando y verificando; las ausencias se reportan sin tocar su ruta; los originales privados quedan', function () {
    $incidente = Incidente::factory()->create();
    $presente = mt6Evidencia($incidente, 'evidencias/b1.png', 'B1');
    $ausente = Evidencia::query()->create(['evidenciable_type' => Incidente::class, 'evidenciable_id' => $incidente->id,
        'path_storage' => 'evidencias/a1.png', 'mime_type' => 'image/png', 'hash_sha256' => str_repeat('a', 64)]);

    $r = mt6Migrar();
    expect($r['codigo'])->toBe(0)->and($r['trasladados'])->toBe(1)->and($r['ausentes'])->toBe(["evidencias#{$ausente->id}"]);
    $nueva = $presente->fresh()->path_storage;
    expect($nueva)->toBe('orgs/' . $this->orgA->uuid . '/evidencias/b1.png')
        ->and($this->privado->get($nueva))->toBe('B1')
        ->and($this->privado->exists('evidencias/b1.png'))->toBeTrue()          // original conservado
        ->and($ausente->fresh()->path_storage)->toBe('evidencias/a1.png')       // A1–A7: ruta original
        ->and(DB::table('migracion_archivos')->count())->toBe(1);
    mt6En($this->ana, $this->orgA)->get("/api/v1/evidencias/{$presente->uuid}/descargar")->assertOk();
});

it('ANO-02: un hash registrado distinto del archivo detiene la migración SIN cambios', function () {
    $incidente = Incidente::factory()->create();
    $buena = mt6Evidencia($incidente, 'evidencias/ok.png', 'OK');
    $mala = mt6Evidencia($incidente, 'evidencias/alterada.png', 'ALTERADA', str_repeat('0', 64));

    $r = mt6Migrar();
    expect($r['codigo'])->toBe(1)->and($r['violaciones'])->toHaveCount(1)
        ->and($buena->fresh()->path_storage)->toBe('evidencias/ok.png')
        ->and($mala->fresh()->path_storage)->toBe('evidencias/alterada.png')
        ->and(DB::table('migracion_archivos')->count())->toBe(0);
});

it('ANO-03: un huérfano privado nuevo detiene la migración; uno público va a cuarentena privada sin perder bytes (PD-03)', function () {
    $this->privado->put('evidencias/sin-registro.png', 'X');
    expect(mt6Migrar()['codigo'])->toBe(1);
    $this->privado->delete('evidencias/sin-registro.png');

    $this->publico->put('fotos-perfil/huerfana.webp', 'C1');
    $r = mt6Migrar();
    expect($r['codigo'])->toBe(0)->and($r['huerfanos_publicos'])->toBe(['fotos-perfil/huerfana.webp'])
        ->and($this->publico->exists('fotos-perfil/huerfana.webp'))->toBeFalse()
        ->and($this->privado->get('cuarentena/public/fotos-perfil/huerfana.webp'))->toBe('C1');
});

it('ANO-04: una foto heredada pública pasa a privado y deja de ser pública, con copia para el rollback', function () {
    $this->publico->put('fotos-perfil/vieja.webp', 'FOTO');
    $this->ana->forceFill(['foto_perfil_path' => 'fotos-perfil/vieja.webp'])->save();

    expect(mt6Migrar()['codigo'])->toBe(0);
    $ana = $this->ana->fresh();
    expect($ana->foto_perfil_path)->toBe("usuarios/{$ana->uuid}/vieja.webp")
        ->and($this->privado->get($ana->foto_perfil_path))->toBe('FOTO')
        ->and($this->publico->allFiles())->toBe([])
        ->and($this->privado->get('_rollback/f6/public/fotos-perfil/vieja.webp'))->toBe('FOTO');
    mt6En($this->ana, $this->orgA)->get("/api/v1/usuarios/{$ana->uuid}/foto")->assertOk();
});

it('ANO-05: es idempotente; --simular no cambia nada', function () {
    $incidente = Incidente::factory()->create();
    $ev = mt6Evidencia($incidente, 'evidencias/b1.png', 'B1');
    expect(mt6Migrar(['--simular' => true])['por_trasladar'])->toBe(1)->and($ev->fresh()->path_storage)->toBe('evidencias/b1.png');

    mt6Migrar();
    $r = mt6Migrar(); // el original conservado (evidencias/b1.png) no cuenta como huérfano
    expect($r['codigo'])->toBe(0)->and($r['violaciones'])->toBe([])
        ->and($r['trasladados'])->toBe(0)->and($r['ya_en_prefijo'])->toBe(1)->and(DB::table('migracion_archivos')->count())->toBe(1);
});

it('ANO-06: --revertir restablece rutas y archivos públicos desde la tabla de equivalencias', function () {
    $incidente = Incidente::factory()->create();
    $ev = mt6Evidencia($incidente, 'evidencias/b1.png', 'B1');
    $this->publico->put('fotos-perfil/vieja.webp', 'FOTO');
    $this->ana->forceFill(['foto_perfil_path' => 'fotos-perfil/vieja.webp'])->save();
    $this->publico->put('fotos-perfil/huerfana.webp', 'C1');
    mt6Migrar();

    expect(mt6Migrar(['--revertir' => true])['revertidos'])->toBe(3)
        ->and($ev->fresh()->path_storage)->toBe('evidencias/b1.png')
        ->and($this->ana->fresh()->foto_perfil_path)->toBe('fotos-perfil/vieja.webp')
        ->and($this->publico->get('fotos-perfil/vieja.webp'))->toBe('FOTO')
        ->and($this->publico->get('fotos-perfil/huerfana.webp'))->toBe('C1')
        ->and(DB::table('migracion_archivos')->where('estado', 'revertido')->count())->toBe(3);
});

it('las versiones de documento trasladadas reciben hash, MIME y tamaño si no los tenían', function () {
    $doc = Documento::factory()->create();
    $this->privado->put('documentos/v1.pdf', '%PDF-1.4 prueba');
    $v = DocumentoVersion::query()->create(['documento_id' => $doc->id, 'numero_version' => 1, 'path_storage' => 'documentos/v1.pdf', 'creado_por' => $this->ana->id]);

    expect(mt6Migrar()['codigo'])->toBe(0);
    $v = $v->fresh();
    expect($v->path_storage)->toBe('orgs/' . $this->orgA->uuid . '/documentos/v1.pdf')
        ->and($v->hash_sha256)->toBe(hash('sha256', '%PDF-1.4 prueba'))
        ->and((int) $v->tamano_bytes)->toBe(15);
});
