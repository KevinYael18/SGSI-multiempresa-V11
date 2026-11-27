<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\EstadoMembresia;
use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\PerfilService;
use App\Support\ContextoOrganizacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Foto de perfil PRIVADA (multiempresa F6, ARC-01). La ve:
 *  - la propia persona;
 *  - quien comparte con ella la organización ACTIVA (miembro activo o
 *    suspendido de esa organización), p. ej. autores de comentarios.
 * Cualquier otro caso responde 404 (no revela si la persona existe o tiene foto).
 */
class FotoPerfilController extends Controller
{
    public function show(Request $request, string $uuid): BinaryFileResponse|Response
    {
        $usuario = Usuario::query()->where('uuid', $uuid)->first();
        if ($usuario === null || !$this->puedeVer($request->user(), $usuario)) {
            abort(404);
        }
        $ubicacion = PerfilService::ubicacionFoto($usuario);
        if ($ubicacion === null) {
            abort(404);
        }
        [$disco, $ruta] = $ubicacion;
        $almacen = Storage::disk($disco);
        if (!$almacen->exists($ruta)) {
            abort(404);
        }

        $respuesta = response()->file($almacen->path($ruta), [
            'Content-Type' => str_ends_with($ruta, '.webp') ? 'image/webp' : 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        // Privada: nunca en cachés compartidas; la URL cambia (?v=) con cada foto nueva.
        $respuesta->setPrivate();
        $respuesta->setMaxAge(86400);

        return $respuesta;
    }

    private function puedeVer(Usuario $quien, Usuario $duena): bool
    {
        if ($quien->is($duena)) {
            return true;
        }
        $organizacionId = app(ContextoOrganizacion::class)->id();
        if ($organizacionId === null) {
            return false;
        }

        return $duena->membresias()->where('organizacion_id', $organizacionId)
            ->whereIn('estado', [EstadoMembresia::Activa->value, EstadoMembresia::Suspendida->value])->exists();
    }
}
