<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\ActivoController;
use App\Http\Controllers\Api\V1\ActivoQrController;
use App\Http\Controllers\Api\V1\AuditoriaController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BusquedaController;
use App\Http\Controllers\Api\V1\CatalogoController;
use App\Http\Controllers\Api\V1\ComentarioController;
use App\Http\Controllers\Api\V1\ConfiguracionController;
use App\Http\Controllers\Api\V1\ControlIsoController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DocumentoController;
use App\Http\Controllers\Api\V1\EvidenciaController;
use App\Http\Controllers\Api\V1\PerfilController;
use App\Http\Controllers\Api\V1\DosFactoresController;
use App\Http\Controllers\Api\V1\PushSuscripcionController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\IncidenteController;
use App\Http\Controllers\Api\V1\NotificacionController;
use App\Http\Controllers\Api\V1\ReporteController;
use App\Http\Controllers\Api\V1\RiesgoController;
use App\Http\Controllers\Api\V1\TimelineController;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\AsegurarModuloActivo;
use App\Http\Controllers\Api\V1\OrganizacionController;
use App\Http\Controllers\Api\V1\MarcaController;
use App\Http\Controllers\Api\V1\ModuloController;
use App\Http\Controllers\Api\V1\UnidadOrganizacionalController;
use App\Http\Controllers\Api\V1\RolController;
use App\Http\Controllers\Api\V1\UsuarioController;
use App\Http\Controllers\Api\V1\BitacoraController;
use App\Http\Controllers\Api\V1\IndicadorController;
use App\Http\Controllers\Api\V1\AccionCorrectivaController;
use App\Http\Controllers\Api\V1\ComputadoraController;
use App\Http\Controllers\Api\V1\InventarioController;
use App\Http\Controllers\Api\V1\SoftwareController;
use App\Http\Controllers\Api\V1\IaController;
use App\Http\Controllers\Api\V1\IaConocimientoController;
use App\Http\Controllers\Api\V1\IaConversacionController;

Route::prefix('v1')->group(function () {
        // Plataforma configurable — datos PÚBLICOS de la marca (login, título, favicon,
        // correos). Solo nombre, logos y tema: nada sensible. Ver docs/plataforma.
        // Cada límite tiene SU contador (3.er parámetro): sin él, Laravel suma en un mismo
        // contador por usuario/IP todas las rutas con throttle:N,M y el login se agotaba
        // con las peticiones normales de la marca (falso «demasiadas solicitudes»).
        Route::middleware('throttle:600,1,marca-publica')->group(function () {
            Route::get('/organizacion/publica', [OrganizacionController::class, 'publica']);
            Route::get('/organizacion/tema.css', [OrganizacionController::class, 'tema']);
            // Multiempresa: PWA propia de cada organización (manifiesto e icono desde su logo).
            Route::get('/organizacion/manifest.webmanifest', [OrganizacionController::class, 'manifest']);
            Route::get('/organizacion/icono/{lado}', [OrganizacionController::class, 'icono'])->whereNumber('lado');
            Route::get('/organizacion/marca/logo/{variante}', [OrganizacionController::class, 'logo'])
                ->whereIn('variante', \App\Support\Marca\ProcesadorLogo::VARIANTES);
        });
        // Recuperación de contraseña (limitadores con nombre propio, ver AuthServiceProvider).
        Route::post('/olvide-password', [AuthController::class, 'solicitarRecuperacion'])
           ->middleware('throttle:recuperacion-solicitar');
        Route::post('/restablecer-password', [AuthController::class, 'restablecer'])
           ->middleware('throttle:recuperacion-restablecer');
        Route::post('/restablecer-password/validar', [AuthController::class, 'validarTokenRecuperacion'])
           ->middleware('throttle:recuperacion-validar');
        // F2 (MT-05): invitaciones, pasos públicos de la persona invitada (token en el cuerpo).
        Route::post('/invitaciones/consultar', [\App\Http\Controllers\Api\V1\InvitacionController::class, 'consultar'])->middleware('throttle:recuperacion-validar');
        Route::post('/invitaciones/registrar', [\App\Http\Controllers\Api\V1\InvitacionController::class, 'registrar'])
           ->middleware(['throttle:recuperacion-restablecer', \Illuminate\Session\Middleware\StartSession::class]);
        // F2 (P-7 / ADR-21): recuperación ASISTIDA de la 2FA, pasos públicos de la persona.
        Route::post('/recuperacion-2fa', [\App\Http\Controllers\Api\V1\RecuperacionDosFactoresController::class, 'solicitar'])
           ->middleware('throttle:recuperacion-solicitar');
        Route::post('/recuperacion-2fa/confirmar', [\App\Http\Controllers\Api\V1\RecuperacionDosFactoresController::class, 'confirmar'])
           ->middleware('throttle:recuperacion-validar');
        Route::post('/recuperacion-2fa/cancelar', [\App\Http\Controllers\Api\V1\RecuperacionDosFactoresController::class, 'cancelar'])
           ->middleware('throttle:recuperacion-validar');
        Route::post('/login', [AuthController::class, 'login'])
           ->middleware(['throttle:10,1,login', \Illuminate\Session\Middleware\StartSession::class]);
        // Segundo paso (2FA): además del límite por IP, el controlador anula el
        // primer paso tras 5 códigos incorrectos.
        Route::post('/login/2fa', [AuthController::class, 'verificarDosFactores'])
           ->middleware(['throttle:10,1,login-2fa', \Illuminate\Session\Middleware\StartSession::class]);

        // Multiempresa F1: sesión sin organización exigida (diseño §11.3). Aquí se
        // consulta el contexto (/me), se elige la organización o se cierra la sesión
        // aunque la cuenta pertenezca a varias organizaciones o a ninguna.
        Route::middleware(['auth:sanctum', \App\Http\Middleware\AsegurarCuentaActiva::class, \App\Http\Middleware\ResolverOrganizacionActiva::class.':opcional', \App\Http\Middleware\RestringirAccesoSoporte::class])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/contexto/organizacion', [\App\Http\Controllers\Api\V1\ContextoOrganizacionController::class, 'cambiar'])
                ->middleware('throttle:30,1,contexto-organizacion');
            // Centro de Control: un operador nuevo (sin organización) activa aquí su 2FA, requisito
            // del panel. Siempre sobre la propia cuenta y con su contraseña (ConfirmarPasswordRequest).
            Route::middleware('throttle:perfil-2fa')->group(function () {
                Route::post('/perfil/2fa', [DosFactoresController::class, 'activar']);
                Route::post('/perfil/2fa/confirmar', [DosFactoresController::class, 'confirmar']);
            });
            // F2 (MT-05): aceptar una invitación (puede no tener aún organización activa).
            Route::post('/invitaciones/aceptar', [\App\Http\Controllers\Api\V1\InvitacionController::class, 'aceptar'])->middleware('throttle:30,1,invitaciones-aceptar');
            // F6 (ARC-01): foto de perfil privada; la propia siempre (incluso sin organización
            // activa o durante el enrolamiento 2FA), la de otros solo si comparten la organización activa.
            Route::get('/usuarios/{uuid}/foto', [\App\Http\Controllers\Api\V1\FotoPerfilController::class, 'show'])
                ->whereUuid('uuid')->middleware('throttle:240,1,usuarios-foto');
        });

        // Multiempresa F2 (ADR-04): plataforma. Solo operadores activos con 2FA; sin
        // organización activa y sin Gate::before organizacional.
        Route::prefix('plataforma')->middleware(['auth:sanctum', \App\Http\Middleware\AsegurarCuentaActiva::class, \App\Http\Middleware\EsOperadorPlataforma::class, 'throttle:180,1,plataforma'])->group(function () {
            // Centro de Control: cada acción exige además el permiso explícito del operador.
            $P = fn (string $permiso) => \App\Http\Middleware\PermisoPlataforma::class . ':' . $permiso;
            $OP = \App\Http\Controllers\Api\V1\Plataforma\OrganizacionPlataformaController::class;
            $CC = \App\Http\Controllers\Api\V1\Plataforma\CentroControlController::class;
            $SOP = \App\Http\Controllers\Api\V1\Plataforma\AccesoSoportePlataformaController::class;
            $permisos = \App\Support\Plataforma\PermisosPlataforma::class;

            Route::post('/usuarios/{uuid}/suspender', [\App\Http\Controllers\Api\V1\Plataforma\UsuarioPlataformaController::class, 'suspender'])->whereUuid('uuid')->middleware($P($permisos::CUENTAS));
            Route::post('/usuarios/{uuid}/reactivar', [\App\Http\Controllers\Api\V1\Plataforma\UsuarioPlataformaController::class, 'reactivar'])->whereUuid('uuid')->middleware($P($permisos::CUENTAS));
            // Consulta (todo operador activo con 2FA): resumen global, organizaciones e invitaciones.
            Route::get('/resumen', [$CC, 'resumen']);
            Route::get('/organizaciones', [$OP, 'index']);
            Route::get('/organizaciones/{uuid}', [$OP, 'show'])->whereUuid('uuid');
            Route::get('/invitaciones', [$CC, 'invitaciones']);
            // F9a (diseño §30): alta, estado, dirección, primer administrador y bitácora.
            Route::post('/organizaciones', [$OP, 'store'])->middleware($P($permisos::CREAR_ORGANIZACIONES));
            Route::post('/organizaciones/{uuid}/{accion}', [$OP, 'cambiarEstado'])
                ->whereUuid('uuid')->whereIn('accion', ['activar', 'suspender', 'desactivar'])->middleware($P($permisos::ESTADO_ORGANIZACIONES));
            Route::patch('/organizaciones/{uuid}/portal', [$OP, 'cambiarPortal'])->whereUuid('uuid')->middleware($P($permisos::CONFIGURAR_ORGANIZACIONES));
            Route::post('/organizaciones/{uuid}/administradores', [$OP, 'invitarAdministrador'])->whereUuid('uuid')->middleware($P($permisos::INVITACIONES));
            Route::post('/invitaciones/{uuid}/reenviar', [$CC, 'reenviarInvitacion'])->whereUuid('uuid')->middleware($P($permisos::INVITACIONES));
            Route::post('/invitaciones/{uuid}/cancelar', [$CC, 'cancelarInvitacion'])->whereUuid('uuid')->middleware($P($permisos::INVITACIONES));
            Route::get('/bitacora', [$OP, 'bitacora'])->middleware($P($permisos::BITACORA));
            // App Android de cada organización: la publica SOLO la plataforma.
            Route::get('/organizaciones/{uuid}/app-android', [$OP, 'appAndroid'])->whereUuid('uuid');
            Route::post('/organizaciones/{uuid}/app-android', [$OP, 'publicarAppAndroid'])->whereUuid('uuid')->middleware(['throttle:10,1,organizaciones-app-android', $P($permisos::CONFIGURAR_ORGANIZACIONES)]);
            // Módulos de cada organización: los decide SOLO la plataforma.
            Route::get('/organizaciones/{uuid}/modulos', [$OP, 'modulos'])->whereUuid('uuid');
            Route::get('/organizaciones/{uuid}/modulos/{clave}/impacto', [$OP, 'impactoModulo'])->whereUuid('uuid');
            Route::patch('/organizaciones/{uuid}/modulos/{clave}', [$OP, 'cambiarModulo'])->whereUuid('uuid')->middleware($P($permisos::CONFIGURAR_ORGANIZACIONES));
            // F9b (diseño §30.1): accesos de soporte (los aprueba la organización).
            Route::get('/accesos-soporte', [$SOP, 'index'])->middleware($P($permisos::SOPORTE));
            Route::post('/accesos-soporte', [$SOP, 'store'])->middleware($P($permisos::SOPORTE));
            Route::post('/accesos-soporte/{uuid}/iniciar', [$SOP, 'iniciar'])->whereUuid('uuid')->middleware($P($permisos::SOPORTE));
            Route::post('/accesos-soporte/{uuid}/finalizar', [$SOP, 'finalizar'])->whereUuid('uuid')->middleware($P($permisos::SOPORTE));
            Route::get('/recuperaciones-2fa', [\App\Http\Controllers\Api\V1\Plataforma\RecuperacionDosFactoresPlataformaController::class, 'index'])->middleware($P($permisos::CUENTAS));
            Route::post('/recuperaciones-2fa/{uuid}/ejecutar', [\App\Http\Controllers\Api\V1\Plataforma\RecuperacionDosFactoresPlataformaController::class, 'ejecutar'])->whereUuid('uuid')->middleware($P($permisos::CUENTAS));
            // Operadores de plataforma: alta PRIVADA y permisos (nunca por invitación de organización).
            Route::middleware($P($permisos::OPERADORES))->group(function () use ($CC) {
                Route::get('/operadores', [$CC, 'operadores']);
                Route::post('/operadores', [$CC, 'crearOperador'])->middleware('throttle:10,1,operadores');
                Route::put('/operadores/{uuid}/permisos', [$CC, 'permisosOperador'])->whereUuid('uuid');
                Route::post('/operadores/{uuid}/habilitar', [$CC, 'habilitarOperador'])->whereUuid('uuid');
                Route::post('/operadores/{uuid}/deshabilitar', [$CC, 'deshabilitarOperador'])->whereUuid('uuid');
                Route::post('/operadores/{uuid}/reenviar-acceso', [$CC, 'reenviarAccesoOperador'])->whereUuid('uuid')->middleware('throttle:6,1,operadores-reenviar');
            });
        });

        // AsegurarCuentaActiva: una cuenta suspendida pierde el acceso en su
        // siguiente petición, aunque tenga una sesión o token emitidos antes.
        // ResolverOrganizacionActiva (multiempresa F1, ADR-06): toda ruta de negocio
        // exige una membresía activa en una organización operable, validada en cada
        // petición, y rechaza con 409 una pestaña que esperaba otra organización.
        // ExigirDosFactores (F2, P-7): administradores sin 2FA solo pueden enrolarse.
        Route::middleware(['auth:sanctum', \App\Http\Middleware\AsegurarCuentaActiva::class, \App\Http\Middleware\ResolverOrganizacionActiva::class, \App\Http\Middleware\ExigirDosFactores::class, \App\Http\Middleware\RestringirAccesoSoporte::class])->group(function () {
        // ---- Configuración de la organización (lectura de contexto: cualquier usuario;
        //      todo lo demás: Gate 'gestionar-configuracion' = Administrador) ----
        Route::get('/organizacion/contexto', [OrganizacionController::class, 'contexto']);
        Route::get('/organizacion', [OrganizacionController::class, 'show']);
        Route::put('/organizacion', [OrganizacionController::class, 'update'])->middleware('throttle:30,1,organizacion');
        Route::patch('/organizacion/asistente', [OrganizacionController::class, 'avanzarAsistente']);
        Route::post('/organizacion/asistente/finalizar', [OrganizacionController::class, 'finalizarAsistente']);
        Route::get('/organizacion/marca', [MarcaController::class, 'show']);
        Route::post('/organizacion/marca/logo', [MarcaController::class, 'analizarLogo'])->middleware('throttle:10,1,organizacion-marca-logo');
        Route::post('/organizacion/marca/previsualizar', [MarcaController::class, 'previsualizar'])->middleware('throttle:120,1,organizacion-marca-previsualizar');
        Route::patch('/organizacion/marca/borrador', [MarcaController::class, 'editarBorrador'])->middleware('throttle:60,1,organizacion-marca-borrador');
        Route::delete('/organizacion/marca/borrador', [MarcaController::class, 'descartarBorrador']);
        Route::get('/organizacion/marca/borrador/logo/{variante}', [OrganizacionController::class, 'logoBorrador'])
            ->whereIn('variante', \App\Support\Marca\ProcesadorLogo::VARIANTES);
        Route::post('/organizacion/marca/aplicar', [MarcaController::class, 'aplicar'])->middleware('throttle:10,1,organizacion-marca-aplicar');
        Route::get('/organizacion/marca/historial', [MarcaController::class, 'historial']);
        Route::post('/organizacion/marca/revertir/{marca}', [MarcaController::class, 'revertir'])->whereNumber('marca')->middleware('throttle:10,1,organizacion-marca-revertir-marca');
        Route::post('/organizacion/marca/restablecer', [MarcaController::class, 'restablecer'])->middleware('throttle:10,1,organizacion-marca-restablecer');
        Route::get('/organizacion/modulos', [ModuloController::class, 'index']);
        Route::get('/organizacion/modulos/{clave}/impacto', [ModuloController::class, 'impacto']);
        Route::patch('/organizacion/modulos/{clave}', [ModuloController::class, 'update'])->middleware('throttle:30,1,organizacion-modulos-clave');
        Route::get('/organizacion/unidades', [UnidadOrganizacionalController::class, 'index']);
        Route::post('/organizacion/unidades', [UnidadOrganizacionalController::class, 'store']);
        Route::put('/organizacion/unidades/{departamento}', [UnidadOrganizacionalController::class, 'update']);
        Route::delete('/organizacion/unidades/{departamento}', [UnidadOrganizacionalController::class, 'destroy']);
        Route::post('/roles', [RolController::class, 'store']);
        Route::delete('/roles/{rol}', [RolController::class, 'destroy']);

        // Módulo «Mi perfil»: siempre sobre el usuario autenticado (sin IDs en la ruta).
        Route::get('/perfil', [PerfilController::class, 'show']);
        Route::put('/perfil', [PerfilController::class, 'update'])->middleware('throttle:perfil-datos');
        Route::post('/perfil/foto', [PerfilController::class, 'subirFoto'])->middleware('throttle:perfil-foto');
        Route::delete('/perfil/foto', [PerfilController::class, 'eliminarFoto'])->middleware('throttle:perfil-foto');
        Route::put('/perfil/password', [PerfilController::class, 'cambiarPassword'])->middleware('throttle:perfil-password');
        // Verificación en dos pasos de la cuenta propia.
        Route::middleware('throttle:perfil-2fa')->group(function () {
            Route::post('/perfil/2fa/codigos-recuperacion', [DosFactoresController::class, 'regenerarCodigos']);
            Route::post('/perfil/2fa/desactivar', [DosFactoresController::class, 'desactivar']);
        });

        // Rutas fijas de activos ANTES de apiResource (si no, /activos/{activo} las capturaría).
        Route::get('/activos/tipos-tecnicos', [\App\Http\Controllers\Api\V1\TiposActivoController::class, 'index'])->middleware(AsegurarModuloActivo::class . ':activos');
        Route::get('/activos/reconocer', [\App\Http\Controllers\Api\V1\TiposActivoController::class, 'reconocer'])->middleware('throttle:120,1,activos-reconocer')->middleware(AsegurarModuloActivo::class . ':activos');
                Route::apiResource('activos', ActivoController::class)->middleware(AsegurarModuloActivo::class . ':activos');
        Route::get('/activos/{activo}/qr', ActivoQrController::class)->middleware(AsegurarModuloActivo::class . ':activos');
        Route::get('/riesgos/impacto-sugerido', [RiesgoController::class, 'impactoSugerido'])->middleware(AsegurarModuloActivo::class . ':riesgos');
        Route::get('/riesgos/sugerencia', [RiesgoController::class, 'sugerencia'])->middleware(AsegurarModuloActivo::class . ':riesgos');
        Route::apiResource('riesgos', RiesgoController::class)->only(['index', 'store', 'update', 'destroy'])->middleware(AsegurarModuloActivo::class . ':riesgos');
        // SGSI Intelligence Assistant — análisis de riesgos (evolución del «Asistente de IA» original).
        // Limitador propio (ver AuthServiceProvider): cada llamada consume cuota externa.
        Route::post('/ia/sugerir-riesgo', [IaController::class, 'sugerirRiesgo'])->middleware('throttle:ia-sugerencias')->middleware(AsegurarModuloActivo::class . ':asistente_ia,riesgos');

        // SGSI Intelligence Assistant (proveedor interno: Gemini, vía App\Services\AI\GeminiService).
        // Rutas fijas antes que las parametrizadas.
        Route::get('/ia/estado', [IaController::class, 'estado'])->middleware(AsegurarModuloActivo::class . ':asistente_ia');
        Route::get('/ia/consumo', [IaController::class, 'consumo'])->middleware(AsegurarModuloActivo::class . ':asistente_ia');
        Route::post('/ia/chat', [IaConversacionController::class, 'chat'])->middleware('throttle:ia-chat')->middleware(AsegurarModuloActivo::class . ':asistente_ia');
        Route::get('/ia/conversaciones', [IaConversacionController::class, 'index'])->middleware(AsegurarModuloActivo::class . ':asistente_ia');
        Route::get('/ia/conversaciones/{uuid}', [IaConversacionController::class, 'show'])->whereUuid('uuid')->middleware(AsegurarModuloActivo::class . ':asistente_ia');
        Route::delete('/ia/conversaciones/{uuid}', [IaConversacionController::class, 'destroy'])->whereUuid('uuid')->middleware(AsegurarModuloActivo::class . ':asistente_ia');
        Route::post('/ia/analizar/activo', [IaController::class, 'analizarActivo'])->middleware('throttle:ia-sugerencias')->middleware(AsegurarModuloActivo::class . ':asistente_ia,activos');
        Route::post('/ia/analizar/incidentes/{incidente}', [IaController::class, 'analizarIncidente'])->middleware('throttle:ia-sugerencias')->middleware(AsegurarModuloActivo::class . ':asistente_ia,incidentes');
        Route::post('/ia/analizar/auditorias/{auditoria}', [IaController::class, 'analizarAuditoria'])->middleware('throttle:ia-sugerencias')->middleware(AsegurarModuloActivo::class . ':asistente_ia,auditorias');
        Route::post('/ia/analizar/documentos/{documento}', [IaController::class, 'analizarDocumento'])->middleware('throttle:ia-sugerencias')->middleware(AsegurarModuloActivo::class . ':asistente_ia,documentos');
        Route::post('/ia/analizar/dashboard', [IaController::class, 'analizarDashboard'])->middleware('throttle:ia-sugerencias')->middleware(AsegurarModuloActivo::class . ':asistente_ia');
        Route::patch('/ia/analisis/{uuid}/decision', [IaController::class, 'decidir'])->whereUuid('uuid')->middleware(AsegurarModuloActivo::class . ':asistente_ia');
        Route::get('/ia/conocimiento', [IaConocimientoController::class, 'index'])->middleware(AsegurarModuloActivo::class . ':asistente_ia');
        Route::post('/ia/conocimiento', [IaConocimientoController::class, 'store'])->middleware('throttle:ia-conocimiento')->middleware(AsegurarModuloActivo::class . ':asistente_ia');
        Route::patch('/ia/conocimiento/{uuid}', [IaConocimientoController::class, 'update'])->whereUuid('uuid')->middleware(AsegurarModuloActivo::class . ':asistente_ia');
        Route::delete('/ia/conocimiento/{uuid}', [IaConocimientoController::class, 'destroy'])->whereUuid('uuid')->middleware(AsegurarModuloActivo::class . ':asistente_ia');

        Route::get('/incidentes', [IncidenteController::class, 'index'])->middleware(AsegurarModuloActivo::class . ':incidentes');
        Route::post('/incidentes', [IncidenteController::class, 'store'])->middleware('throttle:20,1,incidentes')->middleware(AsegurarModuloActivo::class . ':incidentes');
        Route::get('/incidentes/{incidente}', [IncidenteController::class, 'show'])->middleware(AsegurarModuloActivo::class . ':incidentes');
        Route::put('/incidentes/{incidente}', [IncidenteController::class, 'update'])->middleware(AsegurarModuloActivo::class . ':incidentes');
        Route::delete('/incidentes/{incidente}', [IncidenteController::class, 'destroy'])->middleware(AsegurarModuloActivo::class . ':incidentes');
        Route::patch('/incidentes/{incidente}/estado', [IncidenteController::class, 'cambiarEstado'])->middleware(AsegurarModuloActivo::class . ':incidentes');

        Route::get('/evidencias/{evidencia}/descargar', [EvidenciaController::class, 'descargar'])->middleware(AsegurarModuloActivo::class);
        Route::get('/evidencias/{evidencia}/verificar', [EvidenciaController::class, 'verificar'])->middleware('throttle:30,1,evidencias-evidencia-verificar')->middleware(AsegurarModuloActivo::class);

        Route::get('/auditorias', [AuditoriaController::class, 'index'])->middleware(AsegurarModuloActivo::class . ':auditorias');
        Route::post('/auditorias', [AuditoriaController::class, 'store'])->middleware(AsegurarModuloActivo::class . ':auditorias');
        Route::get('/auditorias/{auditoria}', [AuditoriaController::class, 'show'])->middleware(AsegurarModuloActivo::class . ':auditorias');
        Route::put('/auditorias/{auditoria}', [AuditoriaController::class, 'update'])->middleware(AsegurarModuloActivo::class . ':auditorias');
        Route::delete('/auditorias/{auditoria}', [AuditoriaController::class, 'destroy'])->middleware(AsegurarModuloActivo::class . ':auditorias');
        Route::post('/auditorias/{auditoria}/hallazgos', [AuditoriaController::class, 'registrarHallazgo'])->middleware(AsegurarModuloActivo::class . ':auditorias');
        Route::patch('/no-conformidades/{no_conformidad}/cerrar', [AuditoriaController::class, 'cerrarNoConformidad'])->middleware(AsegurarModuloActivo::class . ':auditorias');
        Route::get('/acciones-correctivas', [AccionCorrectivaController::class, 'index'])->middleware(AsegurarModuloActivo::class . ':auditorias');
        Route::patch('/acciones-correctivas/{accion_correctiva}/cerrar', [AccionCorrectivaController::class, 'cerrar'])->middleware(AsegurarModuloActivo::class . ':auditorias');

        Route::get('/documentos', [DocumentoController::class, 'index'])->middleware(AsegurarModuloActivo::class . ':documentos');
        Route::post('/documentos', [DocumentoController::class, 'store'])->middleware('throttle:20,1,documentos')->middleware(AsegurarModuloActivo::class . ':documentos');
        Route::get('/documentos/{documento}', [DocumentoController::class, 'show'])->middleware(AsegurarModuloActivo::class . ':documentos');
        Route::post('/documentos/{documento}/versiones', [DocumentoController::class, 'nuevaVersion'])->middleware('throttle:20,1,documentos-documento-versiones')->middleware(AsegurarModuloActivo::class . ':documentos');
        Route::patch('/documentos/{documento}/estado', [DocumentoController::class, 'cambiarEstado'])->middleware(AsegurarModuloActivo::class . ':documentos');
        Route::put('/documentos/{documento}', [DocumentoController::class, 'update'])->middleware(AsegurarModuloActivo::class . ':documentos');
        Route::delete('/documentos/{documento}', [DocumentoController::class, 'destroy'])->middleware(AsegurarModuloActivo::class . ':documentos');

        Route::get('/controles-iso', [ControlIsoController::class, 'index'])->middleware(AsegurarModuloActivo::class . ':cumplimiento');
        Route::patch('/controles-iso/{control_iso}/estado', [ControlIsoController::class, 'actualizarEstado'])->middleware(AsegurarModuloActivo::class . ':cumplimiento');
        Route::get('/cumplimiento/resumen', [ControlIsoController::class, 'resumen'])->middleware(AsegurarModuloActivo::class . ':cumplimiento');

        Route::get('/notificaciones', [NotificacionController::class, 'index']);
        // F9b: la organización aprueba, rechaza o revoca los accesos de soporte a sus datos.
        // App Android de ESTA organización (solo la suya).
        Route::get('/organizacion/app-android', [\App\Http\Controllers\Api\V1\AppMovilController::class, 'show']);
        Route::get('/organizacion/app-android/descargar', [\App\Http\Controllers\Api\V1\AppMovilController::class, 'descargar'])->middleware('throttle:20,1,organizacion-app-android-descargar');
        Route::get('/organizacion/accesos-soporte', [\App\Http\Controllers\Api\V1\AccesoSoporteController::class, 'index']);
        Route::post('/organizacion/accesos-soporte/{uuid}/aprobar', [\App\Http\Controllers\Api\V1\AccesoSoporteController::class, 'aprobar'])->whereUuid('uuid')->middleware('throttle:30,1,organizacion-accesos-soporte-aprobar');
        Route::post('/organizacion/accesos-soporte/{uuid}/rechazar', [\App\Http\Controllers\Api\V1\AccesoSoporteController::class, 'rechazar'])->whereUuid('uuid')->middleware('throttle:30,1,organizacion-accesos-soporte-rechazar');
        Route::post('/organizacion/accesos-soporte/{uuid}/revocar', [\App\Http\Controllers\Api\V1\AccesoSoporteController::class, 'revocar'])->whereUuid('uuid')->middleware('throttle:30,1,organizacion-accesos-soporte-revocar');
        Route::get('/notificaciones/no-leidas/conteo', [NotificacionController::class, 'contarNoLeidas']);
        Route::get('/notificaciones/no-leidas/por-organizacion', [NotificacionController::class, 'resumenOrganizaciones']); // F7 (NOT-02)
        Route::patch('/notificaciones/{notificacion}/leida', [NotificacionController::class, 'marcarLeida']);
        Route::post('/notificaciones/marcar-todas-leidas', [NotificacionController::class, 'marcarTodasLeidas']);

        // Notificaciones push (Web Push) del dispositivo actual.
        Route::middleware('throttle:20,1,push')->group(function () {
            Route::get('/push/clave-publica', [PushSuscripcionController::class, 'clavePublica']);
            Route::post('/push/suscripciones', [PushSuscripcionController::class, 'guardar']);
            Route::delete('/push/suscripciones', [PushSuscripcionController::class, 'eliminar']);
            Route::post('/push/prueba', [PushSuscripcionController::class, 'prueba'])->middleware('throttle:3,1,push-prueba');
        });

        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/dashboard/matriz-riesgo', [DashboardController::class, 'matrizRiesgo'])->middleware(AsegurarModuloActivo::class . ':riesgos');
        Route::get('/dashboard/graficas', [DashboardController::class, 'graficas']);

        Route::get('/{tipo}/{identificador}/timeline', [TimelineController::class, 'index'])
            ->whereIn('tipo', \App\Support\RegistroTimeline::tiposValidos())->middleware(AsegurarModuloActivo::class);

        Route::get('/busqueda', [BusquedaController::class, 'index']);

        Route::get('/catalogos/departamentos', [CatalogoController::class, 'departamentos']);
        Route::get('/catalogos/ubicaciones', [CatalogoController::class, 'ubicaciones']);
        Route::get('/catalogos/usuarios', [CatalogoController::class, 'usuarios']);
        Route::get('/catalogos/activos', [CatalogoController::class, 'activos']);
        Route::get('/catalogos/amenazas', [CatalogoController::class, 'amenazas']);
        Route::get('/catalogos/vulnerabilidades', [CatalogoController::class, 'vulnerabilidades']);

        Route::get('/reportes/activos.pdf', [ReporteController::class, 'activos'])->middleware(AsegurarModuloActivo::class . ':reportes,activos');
        Route::get('/reportes/riesgos.pdf', [ReporteController::class, 'riesgos'])->middleware(AsegurarModuloActivo::class . ':reportes,riesgos');
        Route::get('/reportes/activos.xlsx', [ReporteController::class, 'activosExcel'])->middleware(AsegurarModuloActivo::class . ':reportes,activos');
        Route::get('/reportes/riesgos.xlsx', [ReporteController::class, 'riesgosExcel'])->middleware(AsegurarModuloActivo::class . ':reportes,riesgos');
        Route::get('/reportes/indicadores.pdf', [ReporteController::class, 'indicadoresPdf'])->middleware(AsegurarModuloActivo::class . ':reportes');
        Route::get('/reportes/indicadores.xlsx', [ReporteController::class, 'indicadoresExcel'])->middleware(AsegurarModuloActivo::class . ':reportes');

        Route::get('/indicadores', [IndicadorController::class, 'index'])->middleware(AsegurarModuloActivo::class . ':reportes');

        // ---- Inventario tecnológico (edificios, laboratorios, computadoras, software) ----
        Route::get('/inventario/catalogos', [InventarioController::class, 'catalogos'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::get('/inventario/resumen', [InventarioController::class, 'resumen'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::post('/inventario/edificios', [InventarioController::class, 'guardarEdificio'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::put('/inventario/edificios/{edificio}', [InventarioController::class, 'actualizarEdificio'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::delete('/inventario/edificios/{edificio}', [InventarioController::class, 'eliminarEdificio'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::post('/inventario/laboratorios', [InventarioController::class, 'guardarLaboratorio'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::get('/inventario/laboratorios/{laboratorio}', [InventarioController::class, 'laboratorio'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::put('/inventario/laboratorios/{laboratorio}', [InventarioController::class, 'actualizarLaboratorio'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::delete('/inventario/laboratorios/{laboratorio}', [InventarioController::class, 'eliminarLaboratorio'])->middleware(AsegurarModuloActivo::class . ':inventario');

        // Rutas fijas ANTES de /computadoras/{computadora} para que no colisionen.
        Route::get('/computadoras/exportar.xlsx', [ComputadoraController::class, 'exportar'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::get('/computadoras/plantilla.xlsx', [ComputadoraController::class, 'plantilla'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::post('/computadoras/importar/analizar', [ComputadoraController::class, 'analizarImportacion'])->middleware('throttle:20,1,computadoras-importar-analizar')->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::post('/computadoras/importar', [ComputadoraController::class, 'importar'])->middleware('throttle:10,1,computadoras-importar')->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::get('/computadoras', [ComputadoraController::class, 'index'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::post('/computadoras', [ComputadoraController::class, 'store'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::get('/computadoras/{computadora}', [ComputadoraController::class, 'show'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::put('/computadoras/{computadora}', [ComputadoraController::class, 'update'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::delete('/computadoras/{computadora}', [ComputadoraController::class, 'destroy'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::post('/computadoras/{computadora}/software', [ComputadoraController::class, 'instalarSoftware'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::put('/computadoras/{computadora}/software/{software}', [ComputadoraController::class, 'actualizarSoftware'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::delete('/computadoras/{computadora}/software/{software}', [ComputadoraController::class, 'quitarSoftware'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::post('/computadoras/{computadora}/mantenimientos', [ComputadoraController::class, 'registrarMantenimiento'])->middleware(AsegurarModuloActivo::class . ':inventario');

        Route::get('/inventario/ubicaciones', [\App\Http\Controllers\Api\V1\UbicacionController::class, 'index'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::post('/inventario/ubicaciones', [\App\Http\Controllers\Api\V1\UbicacionController::class, 'store'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::put('/inventario/ubicaciones/{ubicacion}', [\App\Http\Controllers\Api\V1\UbicacionController::class, 'update'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::delete('/inventario/ubicaciones/{ubicacion}', [\App\Http\Controllers\Api\V1\UbicacionController::class, 'destroy'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::get('/software/{software}/equipos', [SoftwareController::class, 'equipos'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::get('/software', [SoftwareController::class, 'index'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::post('/software', [SoftwareController::class, 'store'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::put('/software/{software}', [SoftwareController::class, 'update'])->middleware(AsegurarModuloActivo::class . ':inventario');
        Route::delete('/software/{software}', [SoftwareController::class, 'destroy'])->middleware(AsegurarModuloActivo::class . ':inventario');

        Route::get('/configuracion', [ConfiguracionController::class, 'index']);
        Route::put('/configuracion', [ConfiguracionController::class, 'update']);
        
        Route::get('/usuarios', [UsuarioController::class, 'index']);
        Route::post('/usuarios', [UsuarioController::class, 'store']);
        Route::put('/usuarios/{usuario}', [UsuarioController::class, 'update']);
        Route::patch('/usuarios/{usuario}/suspender', [UsuarioController::class, 'suspender']);
        Route::patch('/usuarios/{usuario}/revocar', [UsuarioController::class, 'revocar']);
        // F2 (MT-05): invitaciones de la organización activa.
        Route::get('/organizacion/invitaciones', [\App\Http\Controllers\Api\V1\InvitacionController::class, 'index']);
        Route::post('/organizacion/invitaciones', [\App\Http\Controllers\Api\V1\InvitacionController::class, 'store'])->middleware('throttle:30,1,organizacion-invitaciones');
        Route::delete('/organizacion/invitaciones/{uuid}', [\App\Http\Controllers\Api\V1\InvitacionController::class, 'destroy'])->whereUuid('uuid');
        // F2 (ADR-21): atestación de recuperaciones de 2FA por el administrador de la organización.
        Route::get('/organizacion/recuperaciones-2fa', [\App\Http\Controllers\Api\V1\RecuperacionDosFactoresOrganizacionController::class, 'index']);
        Route::post('/organizacion/recuperaciones-2fa/{uuid}/atestiguar', [\App\Http\Controllers\Api\V1\RecuperacionDosFactoresOrganizacionController::class, 'atestiguar'])->whereUuid('uuid');
        // F2 (P-7, I-03): se retiró PATCH /usuarios/{usuario}/2fa/restablecer. La 2FA de una identidad
        // global solo se recupera por la vía asistida (correo + atestación + 24 h + operador).

        Route::get('/roles', [RolController::class, 'index']);
        Route::get('/permisos', [RolController::class, 'permisosDisponibles']);
        Route::put('/roles/{rol}', [RolController::class, 'actualizarPermisos']);
        Route::get('/bitacora', [BitacoraController::class, 'index']);
        Route::get('/bitacora/entidades', [BitacoraController::class, 'entidadesDisponibles']);
        Route::get('/bitacora.pdf', [BitacoraController::class, 'exportarPdf']);
        Route::get('/bitacora.xlsx', [BitacoraController::class, 'exportarExcel']);

        Route::get('/{tipo}/{identificador}/comentarios', [ComentarioController::class, 'index'])
            ->whereIn('tipo', \App\Support\RegistroComentables::tiposValidos())->middleware(AsegurarModuloActivo::class);
        Route::post('/{tipo}/{identificador}/comentarios', [ComentarioController::class, 'store'])
            ->whereIn('tipo', \App\Support\RegistroComentables::tiposValidos())->middleware(AsegurarModuloActivo::class);
        Route::delete('/comentarios/{comentario}', [ComentarioController::class, 'destroy']);
    });
});

// Este archivo se publica como routes/api.php (prefijo /api): la ruta queda en
// /api/health, la que usa el healthcheck de Docker. Antes estaba declarada como
// '/api/health' y quedaba en /api/api/health; el healthcheck "pasaba" solo
// porque el fallback del SPA respondía 200 con el HTML.
Route::get('/health', HealthController::class);