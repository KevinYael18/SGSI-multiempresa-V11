<?php

declare(strict_types=1);

namespace App\Services\Plataforma;

use App\Models\ActivityLog;
use App\Models\Organizacion;
use App\Models\OrganizacionApp;
use App\Models\Usuario;
use App\Support\Archivos\RutasOrganizacion;
use App\Support\ContextoOrganizacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Publicación de la APK de cada organización (multiempresa). El archivo va al
 * prefijo PRIVADO de la organización (orgs/{uuid}/apps/android/…); la versión
 * anterior deja de ser vigente pero se conserva (historial y rollback).
 */
final class AppMovilService
{
    public const TAMANO_MAXIMO = 80 * 1024 * 1024;

    public function __construct(private readonly ContextoOrganizacion $contexto)
    {
    }

    public function publicar(Organizacion $organizacion, string $rutaLocal, string $version, Usuario $operador): OrganizacionApp
    {
        if (!preg_match('/^[0-9A-Za-z.\-]{1,30}$/', $version)) {
            throw ValidationException::withMessages(['version' => 'Versión no válida (p. ej. 1.1.0).']);
        }
        $tamano = (int) filesize($rutaLocal);
        $cabecera = (string) file_get_contents($rutaLocal, false, null, 0, 4);
        if ($tamano <= 0 || $tamano > self::TAMANO_MAXIMO || $cabecera !== "PK\x03\x04") {
            throw ValidationException::withMessages(['apk' => 'El archivo no es una APK válida (máximo 80 MB).']);
        }
        $sha = hash_file('sha256', $rutaLocal);

        return $this->contexto->ejecutarEn($organizacion, function () use ($organizacion, $rutaLocal, $version, $operador, $tamano, $sha) {
            $ruta = RutasOrganizacion::prefijo($organizacion) . "/apps/android/sgsi-{$organizacion->slug}-{$version}-" . substr($sha, 0, 8) . '.apk';
            $disco = Storage::disk((string) config('filesystems.default'));
            $disco->put($ruta, fopen($rutaLocal, 'rb'));
            if (!hash_equals($sha, hash('sha256', (string) $disco->get($ruta)))) {
                $disco->delete($ruta);
                throw ValidationException::withMessages(['apk' => 'La copia almacenada no coincide con el archivo subido.']);
            }

            return DB::transaction(function () use ($ruta, $version, $operador, $tamano, $sha, $organizacion) {
                OrganizacionApp::query()->where('plataforma', 'android')->where('vigente', true)->update(['vigente' => false]);
                $app = OrganizacionApp::query()->create([
                    'plataforma' => 'android', 'version' => $version, 'ruta' => $ruta, 'sha256' => $sha,
                    'tamano_bytes' => $tamano, 'publicada_por' => $operador->id, 'vigente' => true,
                ]);
                ActivityLog::registrar(['entidad' => 'organizacion_apps', 'entidad_id' => $app->id, 'usuario_id' => $operador->id, 'accion' => 'create',
                    'cambios' => ['evento' => 'app_android_publicada', 'version' => $version, 'sha256' => $sha], 'created_at' => now()]);
                $this->contexto->comoPlataforma(fn () => ActivityLog::registrar(['entidad' => 'organizacion_apps', 'entidad_id' => $app->id,
                    'usuario_id' => $operador->id, 'accion' => 'create', 'created_at' => now(),
                    'cambios' => ['evento' => 'app_android_publicada', 'organizacion' => $organizacion->uuid, 'version' => $version]]));

                return $app;
            });
        });
    }

    /** APK vigente de la organización ACTIVA (scope del trait), o null. */
    public function vigente(): ?OrganizacionApp
    {
        return OrganizacionApp::query()->where('plataforma', 'android')->where('vigente', true)->latest('id')->first();
    }
}
