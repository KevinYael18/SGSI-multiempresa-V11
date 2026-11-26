<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class)->in('Feature', 'Unit');

/*
 * Errores de validación con el formato propio de la API
 * ({"error": {"code": "VALIDACION_FALLIDA", "details": {campo: [...]}}}), que
 * assertJsonValidationErrors() de Laravel no reconoce. Las claves con punto
 * (p. ej. "colores.primario") se comparan literalmente.
 */
\Illuminate\Testing\TestResponse::macro('assertErrorDeValidacion', function (string $campo) {
    /** @var \Illuminate\Testing\TestResponse $this */
    $this->assertStatus(422)->assertJsonPath('error.code', 'VALIDACION_FALLIDA');
    \PHPUnit\Framework\Assert::assertArrayHasKey($campo, (array) $this->json('error.details'), "No hay error de validación para «{$campo}».");

    return $this;
});
