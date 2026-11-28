<?php

declare(strict_types=1);

use App\Models\Membresia;
use App\Models\OperadorPlataforma;
use App\Models\Organizacion;
use App\Models\Usuario;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Services\Organizacion\SelectorOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Multiempresa: APK y PWA PROPIAS de cada organización (ninguna ve las de otra). */
beforeEach(function () {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
    $this->seed(RolesPermisosSeeder::class);
    $instalador = app(InstaladorRolesOrganizacion::class);
    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $this->orgB = new Organizacion(['nombre' => 'Plantel Demo', 'nombre_sistema' => 'SGSI', 'nombre_corto' => 'PDemo']);
    $this->orgB->forceFill(['uuid' => (string) Str::uuid(), 'slug' => 'plantel-demo'])->save();
    $this->ana = Usuario::factory()->create(['rol_id' => $instalador->instalar($this->orgA)[PlantillasRoles::CONSULTA]->id]);
    $this->beto = Usuario::factory()->create(['rol_id' => $instalador->instalar($this->orgB)[PlantillasRoles::CONSULTA]->id]);
    $this->hugo = Usuario::factory()->create(['rol_id' => \App\Models\Rol::query()->where('organizacion_id', $this->orgA->id)->where('clave_sistema', PlantillasRoles::CONSULTA)->value('id')]);
    Membresia::query()->where('usuario_id', $this->hugo->id)->delete();
    $this->hugo->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmado_at' => now()])->save();
    OperadorPlataforma::query()->create(['usuario_id' => $this->hugo->id, 'activo' => true, 'permisos' => \App\Support\Plataforma\PermisosPlataforma::todos()]);
});

function mtaEn(Usuario $u, ?Organizacion $o = null): \Tests\TestCase
{
    app('session')->driver()->invalidate();

    return test()->actingAs(Usuario::query()->findOrFail($u->id))->withHeader('Referer', 'http://localhost')
        ->withSession($o ? [SelectorOrganizacion::CLAVE_SESION => $o->id] : []);
}

function mtaApk(string $contenido = 'APK de prueba'): UploadedFile
{
    $ruta = tempnam(sys_get_temp_dir(), 'apk');
    file_put_contents($ruta, "PK\x03\x04" . $contenido);

    return new UploadedFile($ruta, 'app.apk', 'application/vnd.android.package-archive', null, true);
}

it('solo la plataforma publica la APK de una organización y solo sus miembros la ven y descargan', function () {
    mtaEn($this->beto, $this->orgB)->getJson('/api/v1/organizacion/app-android')->assertOk()->assertJsonPath('data.disponible', false);
    mtaEn($this->beto, $this->orgB)->postJson("/api/v1/plataforma/organizaciones/{$this->orgB->uuid}/app-android", ['apk' => mtaApk(), 'version' => '1.1.0'])->assertForbidden();

    mtaEn($this->hugo)->post("/api/v1/plataforma/organizaciones/{$this->orgB->uuid}/app-android", ['apk' => mtaApk('de B'), 'version' => '1.1.0'], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.version', '1.1.0');

    mtaEn($this->beto, $this->orgB)->getJson('/api/v1/organizacion/app-android')->assertJsonPath('data.disponible', true)->assertJsonPath('data.version', '1.1.0');
    $descarga = mtaEn($this->beto, $this->orgB)->get('/api/v1/organizacion/app-android/descargar')->assertOk();
    expect($descarga->headers->get('content-disposition'))->toContain('sgsi-plantel-demo-1.1.0.apk');

    // A no ve ni descarga la de B.
    mtaEn($this->ana, $this->orgA)->getJson('/api/v1/organizacion/app-android')->assertJsonPath('data.disponible', false);
    mtaEn($this->ana, $this->orgA)->get('/api/v1/organizacion/app-android/descargar')->assertNotFound();
});

it('rechaza un archivo que no es APK y conserva la versión anterior como historial', function () {
    $falso = UploadedFile::fake()->createWithContent('app.apk', 'no soy un zip');
    mtaEn($this->hugo)->post("/api/v1/plataforma/organizaciones/{$this->orgB->uuid}/app-android", ['apk' => $falso, 'version' => '1.0.0'], ['Accept' => 'application/json'])->assertStatus(422);

    mtaEn($this->hugo)->post("/api/v1/plataforma/organizaciones/{$this->orgB->uuid}/app-android", ['apk' => mtaApk('v1'), 'version' => '1.0.0'], ['Accept' => 'application/json'])->assertCreated();
    mtaEn($this->hugo)->post("/api/v1/plataforma/organizaciones/{$this->orgB->uuid}/app-android", ['apk' => mtaApk('v2'), 'version' => '1.1.0'], ['Accept' => 'application/json'])->assertCreated();
    expect(\Illuminate\Support\Facades\DB::table('organizacion_apps')->where('organizacion_id', $this->orgB->id)->count())->toBe(2);
    mtaEn($this->beto, $this->orgB)->getJson('/api/v1/organizacion/app-android')->assertJsonPath('data.version', '1.1.0');
});

it('cada organización tiene su propia PWA (nombre e inicio en su portal)', function () {
    $m = $this->getJson('/api/v1/organizacion/manifest.webmanifest?portal=plantel-demo')->assertOk()->json();
    expect($m['id'])->toBe('/acceso/plantel-demo')->and($m['start_url'])->toBe('/acceso/plantel-demo')->and($m['short_name'])->toBe('PDemo');
    $this->getJson('/api/v1/organizacion/publica?portal=plantel-demo')->assertJsonPath('data.manifest_url', '/api/v1/organizacion/manifest.webmanifest?portal=plantel-demo');
});
