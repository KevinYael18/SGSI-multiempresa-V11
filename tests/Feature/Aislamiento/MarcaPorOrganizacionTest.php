<?php

declare(strict_types=1);

use App\Models\Organizacion;
use App\Support\ContextoOrganizacion;
use Illuminate\Support\Str;

/** Multiempresa: cada organización ve SU marca (tema y logos públicos llevan ?org=uuid). */
beforeEach(function () {
    $this->orgA = Organizacion::query()->where('slug', 'principal')->firstOrFail();
    $this->orgB = new Organizacion(['nombre' => 'Plantel Demo', 'nombre_sistema' => 'SGSI', 'nombre_corto' => 'PDemo']);
    $this->orgB->forceFill(['uuid' => (string) Str::uuid(), 'slug' => 'plantel-demo'])->save();
});

it('la marca pública de B (por ?org) es la de B, no la de la instalación', function () {
    app(ContextoOrganizacion::class)->limpiar();
    $sinOrg = $this->getJson('/api/v1/organizacion/publica')->assertOk()->json('data');
    $deB = $this->getJson("/api/v1/organizacion/publica?org={$this->orgB->uuid}")->assertOk()->json('data');

    expect($sinOrg['nombre_corto'])->toBe($this->orgA->nombre_corto)
        ->and($deB['nombre_corto'])->toBe('PDemo')
        ->and($deB['tema_url'])->toContain('org=' . $this->orgB->uuid)
        ->and($sinOrg['tema_url'])->toContain('org=' . $this->orgA->uuid);
    $this->get("/api/v1/organizacion/tema.css?org={$this->orgB->uuid}")->assertOk();
    $this->getJson('/api/v1/organizacion/publica?org=' . Str::uuid())->assertNotFound();
});

it('una organización sin marca propia no usa el logo ni los colores de la instalación en correos y documentos', function () {
    $marca = app(\App\Services\Marca\MarcaService::class);
    $ctx = app(ContextoOrganizacion::class);
    $deB = $ctx->ejecutarEn($this->orgB, fn () => [$marca->paraCorreo(), $marca->paraDocumentos()]);
    $deA = $ctx->ejecutarEn($this->orgA, fn () => [$marca->paraCorreo(), $marca->paraDocumentos()]);

    expect($deB[0]['personalizada'])->toBeTrue()
        ->and($deB[0]['nombre_corto'])->toBe('PDemo')
        ->and($deB[0]['logo_ruta'])->toBeNull()
        ->and($deB[0]['primario'])->toBe(\App\Services\Marca\MarcaService::COLORES_NEUTROS['primario'])
        ->and($deB[1]['logo'])->toBe('')
        ->and($deB[1]['colores']['primario'])->toBe(\App\Services\Marca\MarcaService::COLORES_NEUTROS['primario']);
    expect($deA[0]['primario'])->toBe(\App\Support\Marca\GeneradorPaleta::COLORES_INICIALES['primario'])
        ->and($deA[1]['logo'])->toBe((string) config('sgsi.reportes.logo'));

    $html = $ctx->ejecutarEn($this->orgB, fn () => (string) (new \App\Notifications\InvitacionOrganizacionNotification('tok', 'Plantel Demo', 'Consulta'))
        ->toMail(new \Illuminate\Notifications\AnonymousNotifiable())->render());
    expect($html)->toContain('PDemo')->not->toContain('#0A7A3D');
});
