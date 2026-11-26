<?php

declare(strict_types=1);

use App\Models\ActivityLog;
use App\Models\MarcaOrganizacion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Marca\MarcaService;
use App\Support\Marca\Color;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** PNG real generado con GD: azul (60 %) y ámbar (40 %) sobre fondo transparente. */
function pngLogo(int $ancho = 400, int $alto = 200, array $bandas = [['#1D4ED8', 0.6], ['#F59E0B', 0.4]]): string
{
    $img = imagecreatetruecolor($ancho, $alto);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    $x = 10;
    foreach ($bandas as [$hex, $p]) {
        $w = (int) round(($ancho - 20) * $p);
        imagefilledrectangle($img, $x, 10, $x + $w - 1, $alto - 11, imagecolorallocate($img, ...Color::aRgb($hex)));
        $x += $w;
    }
    ob_start();
    imagepng($img);

    return (string) ob_get_clean();
}

function subirLogo($test, Usuario $u, string $contenido, string $nombre = 'logo.png')
{
    return $test->actingAs($u)->post('/api/v1/organizacion/marca/logo', [
        'logo' => UploadedFile::fake()->createWithContent($nombre, $contenido),
    ], ['Accept' => 'application/json']);
}

beforeEach(function () {
    Storage::fake('local');
    $this->admin = Usuario::factory()->create(['rol_id' => Rol::factory()->create(['nombre' => 'Administrador'])->id]);
    $this->consulta = Usuario::factory()->create(['rol_id' => Rol::factory()->create(['nombre' => 'Consulta'])->id]);
});

it('analiza el logo, propone sus colores reales y NO los aplica hasta confirmar', function () {
    $r = subirLogo($this, $this->admin, pngLogo())->assertCreated()
        ->assertJsonPath('data.estado', 'borrador')
        ->assertJsonPath('data.analisis.fondo.tipo', 'transparente');

    $primario = $r->json('data.colores.primario');
    expect(Color::distanciaMatiz($primario, '#1D4ED8'))->toBeLessThan(6)
        ->and(Color::distanciaMatiz($r->json('data.colores.secundario'), '#F59E0B'))->toBeLessThan(6)
        ->and($r->json('data.tokens.contraste'))->not->toBeEmpty();

    // Variantes recodificadas y original guardados en el disco privado.
    $borrador = MarcaOrganizacion::query()->sole();
    foreach (['original', 'principal', 'compacto', 'documento', 'correo', 'favicon'] as $v) {
        Storage::disk('local')->assertExists($borrador->logos[$v]);
    }
    expect(getimagesizefromstring(Storage::disk('local')->get($borrador->logos['favicon']))[0])->toBe(64);

    // La plataforma sigue con la identidad inicial.
    $this->getJson('/api/v1/organizacion/publica')->assertJsonPath('data.logos', null)->assertJsonPath('data.version', 'inicial');
    expect($this->get('/api/v1/organizacion/tema.css')->getContent())->toContain('identidad inicial');
});

it('aplica la marca: tema CSS, logos públicos, bitácora y versión nueva', function () {
    $borradorId = subirLogo($this, $this->admin, pngLogo())->json('data.id');

    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/marca/aplicar', ['borrador_id' => $borradorId])
        ->assertOk()->assertJsonPath('data.estado', 'activa');

    $publica = $this->getJson('/api/v1/organizacion/publica')->json('data');
    expect($publica['logos']['principal'])->toStartWith('/api/v1/organizacion/marca/logo/principal?v=')
        ->and($publica['version'])->not->toBe('inicial');

    $css = $this->get($publica['tema_url'])->assertOk()->assertHeader('Content-Type', 'text/css; charset=UTF-8');
    $primario = app(MarcaService::class)->presentar(MarcaOrganizacion::query()->find($borradorId))['tokens']['claro']['--c-primary'];
    expect($css->getContent())->toContain("--c-primary: {$primario};")->toContain("html[data-theme='dark']")
        ->and($css->headers->get('Cache-Control'))->toContain('immutable');

    $logo = $this->get('/api/v1/organizacion/marca/logo/principal')->assertOk();
    expect($logo->headers->get('Content-Type'))->toBe('image/png')
        ->and($logo->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    $log = ActivityLog::query()->where('entidad', 'organizacion_marcas')->latest('id')->first();
    expect($log->cambios['evento'])->toBe('marca_aplicada')
        ->and($log->cambios['colores']['antes']['primario'])->toBe('#0A7A3D')
        ->and($log->cambios['logo']['despues'])->toEndWith('principal.png')
        ->and(json_encode($log->cambios))->not->toContain('base64');   // referencias, no copias de la imagen
});

it('rechaza archivos que no son imágenes válidas aunque tengan extensión de imagen', function (string $contenido, string $nombre) {
    subirLogo($this, $this->admin, $contenido, $nombre)->assertUnprocessable()->assertErrorDeValidacion('logo');
    expect(MarcaOrganizacion::query()->count())->toBe(0);
})->with([
    'texto renombrado a .png' => ['esto no es una imagen', 'logo.png'],
    'PHP disfrazado de PNG' => ["<?php system(\$_GET['c']); ?>", 'logo.png'],
    'SVG (puede contener scripts)' => ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect width="100" height="100"/></svg>', 'logo.svg'],
    'PNG truncado' => [substr(pngLogo(), 0, 60), 'logo.png'],
]);

it('rechaza imágenes demasiado pequeñas o demasiado grandes', function (int $ancho, int $alto) {
    subirLogo($this, $this->admin, pngLogo($ancho, $alto))->assertUnprocessable()->assertErrorDeValidacion('logo');
})->with([[40, 20], [4100, 40]]);

it('acepta JPEG con fondo blanco y descarta el fondo al extraer colores', function () {
    $img = imagecreatetruecolor(300, 150);
    imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
    imagefilledrectangle($img, 40, 30, 260, 120, imagecolorallocate($img, 200, 16, 46));
    ob_start();
    imagejpeg($img, null, 95);
    $r = subirLogo($this, $this->admin, (string) ob_get_clean(), 'logo.jpg')->assertCreated();

    expect($r->json('data.analisis.fondo.tipo'))->toBe('claro')
        ->and(Color::distanciaMatiz($r->json('data.colores.primario'), '#C8102E'))->toBeLessThan(8);
});

it('impide que usuarios sin permiso analicen, editen o apliquen la marca', function () {
    subirLogo($this, $this->consulta, pngLogo())->assertForbidden();
    $this->actingAs($this->consulta)->getJson('/api/v1/organizacion/marca')->assertForbidden();
    $this->actingAs($this->consulta)->patchJson('/api/v1/organizacion/marca/borrador', ['preset' => 'moderna'])->assertForbidden();
    $this->actingAs($this->consulta)->postJson('/api/v1/organizacion/marca/aplicar', ['borrador_id' => 1])->assertForbidden();
    $this->actingAs($this->consulta)->postJson('/api/v1/organizacion/marca/restablecer')->assertForbidden();

    // El logo del borrador tampoco es público.
    subirLogo($this, $this->admin, pngLogo())->assertCreated();
    $this->actingAs($this->consulta)->get('/api/v1/organizacion/marca/borrador/logo/principal')->assertForbidden();
    $this->actingAs($this->admin)->get('/api/v1/organizacion/marca/borrador/logo/principal')->assertOk();
    $this->get('/api/v1/organizacion/marca/logo/principal')->assertNotFound();   // aún no hay marca activa
});

it('no permite rutas arbitrarias en la variante del logo (path traversal)', function () {
    $this->get('/api/v1/organizacion/marca/logo/..%2F..%2F.env')->assertNotFound();
    $this->get('/api/v1/organizacion/marca/logo/original')->assertNotFound();   // el original nunca se sirve
});

it('ajusta colores y preset manualmente, valida y corrige el contraste', function () {
    $this->actingAs($this->admin)->patchJson('/api/v1/organizacion/marca/borrador', ['colores' => ['primario' => 'rojo']])
        ->assertUnprocessable()->assertErrorDeValidacion('colores.primario');
    $this->actingAs($this->admin)->patchJson('/api/v1/organizacion/marca/borrador', ['preset' => 'inventado'])
        ->assertUnprocessable();

    $r = $this->actingAs($this->admin)->patchJson('/api/v1/organizacion/marca/borrador', [
        'colores' => ['primario' => '#FFD400'], 'preset' => 'corporativa', 'marca_agua' => ['opacidad' => 0.1, 'tamano' => 40],
    ])->assertOk();

    // Amarillo ilegible con texto blanco: el botón se oscurece hasta cumplir AA y se informa.
    $boton = $r->json('data.tokens.claro.--c-primary');
    expect(Color::contraste($boton, '#FFFFFF'))->toBeGreaterThanOrEqual(4.5)
        ->and($r->json('data.tokens.ajustes'))->not->toBeEmpty()
        ->and($r->json('data.tokens.comunes.--radius-md'))->toBe('8px')
        ->and($r->json('data.marca_agua'))->toBe(['opacidad' => 0.1, 'tamano' => 40]);

    // Vista previa sin guardar.
    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/marca/previsualizar', ['colores' => ['primario' => '#7C3AED'], 'preset' => 'moderna'])
        ->assertOk()->assertJsonPath('data.comunes.--radius-md', '16px');
});

it('rechaza aplicar un borrador desactualizado (otro administrador lo reemplazó)', function () {
    $id = subirLogo($this, $this->admin, pngLogo())->json('data.id');
    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/marca/aplicar', ['borrador_id' => $id + 99])->assertUnprocessable();
    expect(MarcaOrganizacion::query()->where('estado', 'activa')->count())->toBe(0);
});

it('revierte a una versión anterior y restablece la identidad inicial', function () {
    $v1 = subirLogo($this, $this->admin, pngLogo())->json('data.id');
    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/marca/aplicar', ['borrador_id' => $v1])->assertOk();
    $this->actingAs($this->admin)->patchJson('/api/v1/organizacion/marca/borrador', ['colores' => ['primario' => '#7C3AED']])->assertOk();
    $v2 = MarcaOrganizacion::query()->where('estado', 'borrador')->value('id');
    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/marca/aplicar', ['borrador_id' => $v2])->assertOk();

    $historial = $this->actingAs($this->admin)->getJson('/api/v1/organizacion/marca/historial')->assertOk()->json('data');
    expect(collect($historial)->pluck('estado')->all())->toBe(['activa', 'archivada']);

    $this->actingAs($this->admin)->postJson("/api/v1/organizacion/marca/revertir/{$v1}")->assertOk()->assertJsonPath('data.version', 3);
    expect(app(MarcaService::class)->colores())->toBe(MarcaOrganizacion::query()->find($v1)->colores);

    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/marca/restablecer')->assertOk();
    $this->getJson('/api/v1/organizacion/publica')->assertJsonPath('data.version', 'inicial')->assertJsonPath('data.logos', null);
    expect(MarcaOrganizacion::query()->count())->toBe(3);   // el historial no se borra
});

it('los PDF usan la identidad de la organización y su marca de agua', function () {
    $id = subirLogo($this, $this->admin, pngLogo())->json('data.id');
    $this->actingAs($this->admin)->patchJson('/api/v1/organizacion/marca/borrador', ['marca_agua' => ['opacidad' => 0.12, 'tamano' => 30]])->assertOk();
    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/marca/aplicar', ['borrador_id' => $id])->assertOk();
    $this->actingAs($this->admin)->putJson('/api/v1/organizacion', ['nombre' => 'Clínica Horizonte', 'nombre_corto' => 'SGSI Horizonte'])->assertOk();

    $marca = app(MarcaService::class)->paraDocumentos();
    $html = view('reportes.riesgos', ['riesgos' => collect(), 'documento' => [
        'titulo' => 'Reporte', 'codigo' => 'X', 'version' => '1', 'clasificacion' => 'interno', 'firmas' => false,
        'generado_el' => now(), 'generado_por' => ['nombre' => 'A', 'rol' => 'B'], 'logo' => 'data:image/png;base64,AA==', 'marca' => $marca,
    ]])->render();

    expect($marca['logo'])->toEndWith('documento.png')
        ->and($html)->toContain('SGSI Horizonte')->toContain('Clínica Horizonte')
        ->and($html)->toContain('opacity: 0.12')->toContain('width: 196px')
        ->and($html)->not->toContain('de la UPTex');

    // El endpoint real sigue entregando un PDF válido.
    $this->actingAs($this->admin)->get('/api/v1/reportes/riesgos.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('desactiva la marca de agua del PDF desde las preferencias', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/organizacion', ['preferencias' => ['reportes_marca_agua' => false]])->assertOk();
    $html = view('reportes.riesgos', ['riesgos' => collect(), 'documento' => [
        'titulo' => 'R', 'codigo' => 'X', 'version' => '1', 'clasificacion' => 'interno', 'firmas' => false, 'generado_el' => now(),
        'generado_por' => ['nombre' => 'A', 'rol' => 'B'], 'logo' => 'data:image/png;base64,AA==', 'marca' => app(MarcaService::class)->paraDocumentos(),
    ]])->render();

    expect($html)->not->toContain('class="marca-agua"');
});

it('los Excel usan color, propiedades y logo de impresión de la organización sin mover los datos', function () {
    $id = subirLogo($this, $this->admin, pngLogo())->json('data.id');
    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/marca/aplicar', ['borrador_id' => $id])->assertOk();
    $primario = app(MarcaService::class)->paraDocumentos()['colores']['primario'];

    $archivo = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($archivo, $this->actingAs($this->admin)->get('/api/v1/reportes/riesgos.xlsx')->assertOk()->getContent());
    $libro = IOFactory::load($archivo);
    $hoja = $libro->getActiveSheet();

    expect($hoja->getCell('A1')->getValue())->toBe('Activo')   // la fila 1 sigue siendo el encabezado
        ->and($hoja->getStyle('A1')->getFill()->getStartColor()->getRGB())->toBe(ltrim($primario, '#'))
        ->and($libro->getProperties()->getCompany())->toBe('Universidad Politécnica de Texcoco')
        ->and($hoja->getHeaderFooter()->getOddHeader())->toContain('&G')
        ->and($hoja->getHeaderFooter()->getOddFooter())->toContain('Página &P de &N');
    @unlink($archivo);
});

it('el correo de recuperación usa el nombre, colores y logo (CID) de la organización', function () {
    $id = subirLogo($this, $this->admin, pngLogo())->json('data.id');
    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/marca/aplicar', ['borrador_id' => $id])->assertOk();
    $this->actingAs($this->admin)->putJson('/api/v1/organizacion', ['nombre_corto' => 'SGSI Horizonte', 'nombre' => 'Clínica Horizonte'])->assertOk();
    config(['mail.default' => 'array']);

    $this->postJson('/api/v1/olvide-password', ['email' => $this->consulta->email])->assertOk();
    $correo = app('mailer')->getSymfonyTransport()->messages()[0]->getOriginalMessage();
    $primario = app(MarcaService::class)->paraCorreo()['primario'];

    expect($correo->getSubject())->toBe('Restablece tu contraseña · SGSI Horizonte')
        ->and($correo->getHtmlBody())->toContain($primario)->toContain('Clínica Horizonte')->toContain('src="cid:')
        ->and($correo->getHtmlBody())->not->toContain('UPTex')
        ->and($correo->getTextBody())->toContain('SGSI Horizonte');
});

it('las notificaciones por correo usan la marca y funcionan sin logo', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/organizacion', ['nombre_corto' => 'SGSI Valle', 'nombre' => 'Valle S.A.'])->assertOk();
    $this->actingAs($this->admin)->patchJson('/api/v1/organizacion/marca/borrador', ['colores' => ['primario' => '#7C3AED']])->assertOk();
    $this->actingAs($this->admin)->postJson('/api/v1/organizacion/marca/aplicar', ['borrador_id' => MarcaOrganizacion::query()->value('id')])->assertOk();

    $correo = (new \Illuminate\Notifications\Messages\MailMessage())->subject('Prueba')->line('Hola')->action('Abrir', 'https://sgsi.example/x')->render();
    $primario = app(MarcaService::class)->paraCorreo()['primario'];

    expect((string) $correo)->toContain('SGSI Valle')->toContain('Valle S.A.')->toContain("background-color: {$primario}")
        ->and((string) $correo)->not->toContain('<img');   // sin logo propio: alternativa textual
});
