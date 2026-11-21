package com.uptex.sgsi

import android.os.SystemClock
import androidx.test.espresso.Espresso.onView
import androidx.test.espresso.action.ViewActions.click
import androidx.test.espresso.assertion.ViewAssertions.matches
import androidx.test.espresso.matcher.ViewMatchers.isDisplayed
import androidx.test.espresso.matcher.ViewMatchers.withId
import androidx.test.espresso.matcher.ViewMatchers.withText
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.uptex.sgsi.descargas.GestorDescargas
import com.uptex.sgsi.descargas.Motivo
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotEquals
import org.junit.Test
import org.junit.runner.RunWith
import java.net.HttpURLConnection
import java.net.URL

/**
 * Pruebas que requieren acciones del host ENTRE pasos (matar el proceso, borrar
 * sesiones en el servidor, cortar la red, detener el servidor, certificado inválido).
 * Las ejecuta android/scripts/pruebas-orquestadas.sh; se excluyen de la suite normal
 * con `-e notAnnotation com.uptex.sgsi.Orquestada`.
 */
@Retention(AnnotationRetention.RUNTIME)
@Target(AnnotationTarget.CLASS, AnnotationTarget.FUNCTION)
annotation class Orquestada

@Orquestada
@RunWith(AndroidJUnit4::class)
class OrquestadasTest {

    /** Paso 1: iniciar sesión (después el host hace `am force-stop`). */
    @Test fun sesion_fase1_iniciar() {
        U.borrarCookies()
        U.lanzar().use { e -> U.iniciarSesion(e) }
        // onPause → CookieManager.flush() al cerrar la actividad.
    }

    /** Paso 2: tras matar el proceso, la app abre directamente con la sesión activa. */
    @Test fun sesion_fase2_persiste_tras_cerrar_el_proceso() {
        U.lanzar().use { e ->
            U.esperarContenido(e)
            U.esperar("sigue autenticado") { U.ruta(e) == "/" && U.js(e, "!!document.querySelector('.topbar')") == "true" }
            assertEquals(200, U.estadoApi(e, "/api/v1/me"))
        }
    }

    /** Tras borrar las sesiones en el servidor (expiración real): login y descargas rechazadas. */
    @Test fun expiracion_en_el_servidor() {
        U.lanzar().use { e ->
            U.esperarContenido(e)
            U.esperar("redirige al login") { U.ruta(e) == "/login" }
            val base = U.en(e) { it.config!!.urlInicial.trimEnd('/') }
            U.en(e) { it.alDescargar("$base/api/v1/reportes/riesgos.pdf") }
            U.esperar("descarga rechazada") { U.en(e) { it.descargas!!.estado } == GestorDescargas.Estado.FALLIDA }
            assertEquals(Motivo.SESION_EXPIRADA, U.en(e) { it.descargas!!.ultimoMotivo })
        }
    }

    /** Sin red: pantalla nativa «Sin conexión»; al volver la red (el host la reactiva) se recupera sola. */
    @Test fun sin_conexion_y_reconexion_automatica() {
        U.lanzar().use { e ->
            U.esperar("pantalla sin conexión", 30_000) { U.en(e) { it.estado } == MainActivity.Estado.SIN_CONEXION }
            onView(withText("Sin conexión")).check(matches(isDisplayed()))
            onView(withId(R.id.estado_reintentar)).check(matches(isDisplayed()))
            println("SGSI-ORQUESTA: LISTO_SIN_CONEXION")
            // El host restablece la red; la app reintenta sola.
            U.esperar("recupera el contenido sin intervención", 120_000) { U.en(e) { it.estado } == MainActivity.Estado.CONTENIDO }
        }
    }

    /** Servidor caído (con red): pantalla «No se pudo conectar»; «Reintentar» recupera cuando vuelve. */
    @Test fun servidor_no_disponible_y_reintentar() {
        U.lanzar().use { e ->
            U.esperar("pantalla servidor no disponible", 30_000) { U.en(e) { it.estado } == MainActivity.Estado.SERVIDOR_NO_DISPONIBLE }
            onView(withText("No se pudo conectar con SGSI UPTex")).check(matches(isDisplayed()))
            println("SGSI-ORQUESTA: LISTO_SERVIDOR_CAIDO")
            val salud = U.en(e) { it.config!!.urlInicial } + "api/health"
            U.esperar("el servidor vuelve", 120_000) {
                runCatching { (URL(salud).openConnection() as HttpURLConnection).run { connectTimeout = 2000; responseCode } }.getOrNull() == 200
            }
            onView(withId(R.id.estado_reintentar)).perform(click())
            U.esperar("contenido tras reintentar", 30_000) { U.en(e) { it.estado } == MainActivity.Estado.CONTENIDO }
        }
    }

    /**
     * Con el Service Worker de la PWA ya instalado, si el servidor cae, el propio SW responde
     * con su página estática «Sin conexión» (sin datos). Es el comportamiento documentado (§A9).
     */
    @Test fun servidor_caido_con_service_worker_muestra_la_pagina_offline_de_la_pwa() {
        U.lanzar().use { e ->
            U.esperar("página offline de la PWA", 30_000) { U.js(e, "document.title") == "Sin conexión · SGSI UPTex" }
            val texto = U.js(e, "document.body.innerText")!!
            org.junit.Assert.assertTrue(texto, texto.contains("Reintentar"))
            org.junit.Assert.assertFalse("sin datos del sistema", texto.contains("Administrador") || texto.contains("Riesgos críticos"))
        }
    }

    /** Certificado autofirmado: se cancela SIEMPRE; sin opción de continuar ni contenido cargado. */
    @Test fun certificado_invalido_se_rechaza() {
        U.lanzar().use { e ->
            U.esperar("pantalla de conexión no segura", 30_000) { U.en(e) { it.estado } == MainActivity.Estado.ERROR_SSL }
            onView(withText("Conexión no segura")).check(matches(isDisplayed()))
            SystemClock.sleep(3000)
            // Sigue en error: no se mostró la página del servidor no confiable.
            assertEquals(MainActivity.Estado.ERROR_SSL, U.en(e) { it.estado })
            assertNotEquals("SGSI UPTex", U.js(e, "document.title"))
            // Reintentar vuelve a validar el certificado y vuelve a fallar.
            onView(withId(R.id.estado_reintentar)).perform(click())
            U.esperar("vuelve a rechazarlo", 15_000) { U.en(e) { it.estado } == MainActivity.Estado.ERROR_SSL }
        }
    }
}
