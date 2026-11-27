<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Plataforma\AppMovilService;
use App\Support\Archivos\RutasOrganizacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * App Android de la organización ACTIVA (multiempresa): cada organización ve y
 * descarga SOLO la suya (scope del trait + ruta dentro de su prefijo privado).
 */
class AppMovilController extends Controller
{
    public function __construct(private readonly AppMovilService $apps)
    {
    }

    public function show(): JsonResponse
    {
        $app = $this->apps->vigente();

        return response()->json(['data' => $app?->describir() ?? ['disponible' => false]]);
    }

    public function descargar(): BinaryFileResponse
    {
        $app = $this->apps->vigente();
        $ruta = $app ? RutasOrganizacion::rutaSegura($app, 'ruta') : null;
        $disco = Storage::disk((string) config('filesystems.default'));
        abort_if($ruta === null || !$disco->exists($ruta), 404, 'Tu organización aún no tiene app Android publicada.');
        $nombre = 'sgsi-' . app(\App\Support\ContextoOrganizacion::class)->exigir()->slug . "-{$app->version}.apk";

        return response()->download($disco->path($ruta), $nombre, [
            'Content-Type' => 'application/vnd.android.package-archive',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
