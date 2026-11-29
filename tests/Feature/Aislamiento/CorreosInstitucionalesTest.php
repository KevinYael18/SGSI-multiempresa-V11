<?php

declare(strict_types=1);

use App\Models\Incidente;
use App\Models\Organizacion;
use App\Models\Riesgo;
use App\Models\Usuario;
use App\Notifications\AccesoOperadorNotification;
use App\Notifications\IncidenteReportadoNotification;
use App\Notifications\InvitacionOrganizacionNotification;
use App\Notifications\RecuperacionDosFactoresNotification;
use App\Notifications\RiesgoCriticoNotification;
use App\Services\Organizacion\InstaladorRolesOrganizacion;
use App\Support\ContextoOrganizacion;
use App\Support\Roles\PlantillasRoles;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Str;

/** Todos los correos usan el formato institucional con la identidad de SU organización. */
beforeEach(function () {
    $this->seed(RolesPermisosSeeder::class);
    $this->orgB = new Organizacion(['nombre' => 'Clínica Horizonte', 'nombre_sistema' => 'SGSI', 'nombre_corto' => 'SGSI Horizonte']);
    $this->orgB->forceFill(['uuid' => (string) Str::uuid(), 'slug' => 'clinica-horizonte', 'sitio_web' => 'https://horizonte.test'])->save();
    $this->ana = Usuario::factory()->create(['nombre' => 'Ana López', 'rol_id' => app(InstaladorRolesOrganizacion::class)->instalar($this->orgB)[PlantillasRoles::CONSULTA]->id]);
});

/** HTML y texto del correo armado DENTRO de la organización B. */
function ccCorreo(callable $notificacion, $destino): array
{
    $mail = app(ContextoOrganizacion::class)->ejecutarEn(test()->orgB, fn () => $notificacion()->toMail($destino));
    $html = (string) $mail->render();
    $texto = view($mail->view['text'], $mail->viewData)->render();

    return [$mail, $html, $texto];
}

it('los avisos (riesgo, incidente) salen con nombre, colores, firma y confidencialidad de la organización', function () {
    $riesgo = app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => Riesgo::factory()->create());
    $incidente = app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => Incidente::factory()->create(['titulo' => 'Acceso indebido']));
    $primario = app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => app(\App\Services\Marca\MarcaService::class)->paraCorreo()['primario']);

    foreach ([fn () => new RiesgoCriticoNotification($riesgo), fn () => new IncidenteReportadoNotification($incidente)] as $n) {
        [$mail, $html, $texto] = ccCorreo($n, $this->ana);
        expect($html)->toContain('Clínica Horizonte')->toContain('SGSI Horizonte')->toContain('ISO/IEC 27001:2022')
            ->toContain('horizonte.test')->toContain('Aviso de confidencialidad')->toContain('no respondas a este correo')
            ->toContain('© ' . now()->year . ' Clínica Horizonte')->toContain($primario)->toContain('Hola, Ana.')
            ->not->toContain('UPTex')->not->toContain('Universidad Politécnica');
        expect($mail->actionUrl)->toContain('/acceso/clinica-horizonte?redirect=');
        expect($texto)->toContain('Clínica Horizonte')->toContain('Aviso de confidencialidad')->not->toContain('&amp;');
    }
});

it('la invitación, el acceso de operador y la recuperación de la 2FA también usan el formato institucional', function () {
    $casos = [
        [fn () => new InvitacionOrganizacionNotification(str_repeat('a', 80), 'Clínica Horizonte', 'Consulta'), new AnonymousNotifiable(), 'VER LA INVITACIÓN'],
        [fn () => new AccesoOperadorNotification('tok', 'Clínica Horizonte', 'clinica-horizonte'), $this->ana, 'CREAR MI CONTRASEÑA'],
        [fn () => new RecuperacionDosFactoresNotification(RecuperacionDosFactoresNotification::CONFIRMAR, 'a', 'b'), $this->ana, 'CONFIRMAR LA SOLICITUD'],
    ];
    foreach ($casos as [$n, $destino, $boton]) {
        [, $html] = ccCorreo($n, $destino);
        expect($html)->toContain($boton)->toContain('Clínica Horizonte')->toContain('Aviso de confidencialidad')
            ->toContain('ISO/IEC 27001:2022')->not->toContain('UPTex');
    }
});

it('el contenido dinámico se escapa (no se puede inyectar HTML en el correo)', function () {
    $incidente = app(ContextoOrganizacion::class)->ejecutarEn($this->orgB, fn () => Incidente::factory()->create(['titulo' => '<script>alert(1)</script>']));
    [, $html] = ccCorreo(fn () => new IncidenteReportadoNotification($incidente), $this->ana);
    expect($html)->not->toContain('<script>alert(1)</script>')->toContain('&lt;script&gt;');
});

it('el sitio web de respaldo de la instalación no aparece en el correo de otra organización', function () {
    config(['sgsi.correo.sitio_web' => 'https://instalacion.example']);
    $this->orgB->forceFill(['sitio_web' => null])->save();
    [, $html] = ccCorreo(fn () => new InvitacionOrganizacionNotification(str_repeat('a', 80), 'Clínica Horizonte', 'Consulta'), new AnonymousNotifiable());
    expect($html)->not->toContain('instalacion.example');
});
