package com.uptex.sgsi

import android.app.Activity
import android.app.Instrumentation.ActivityResult
import android.content.Intent
import android.net.Uri
import android.os.SystemClock
import android.webkit.CookieManager
import androidx.lifecycle.Lifecycle
import androidx.test.espresso.Espresso.onView
import androidx.test.espresso.action.ViewActions.click
import androidx.test.espresso.assertion.ViewAssertions.matches
import androidx.test.espresso.intent.Intents
import androidx.test.espresso.intent.Intents.intended
import androidx.test.espresso.intent.Intents.intending
import androidx.test.espresso.intent.matcher.IntentMatchers.hasAction
import androidx.test.espresso.intent.matcher.IntentMatchers.hasData
import androidx.test.espresso.intent.matcher.IntentMatchers.isInternal
import androidx.test.espresso.matcher.RootMatchers.isDialog
import androidx.test.espresso.matcher.ViewMatchers.isDisplayed
import androidx.test.espresso.matcher.ViewMatchers.withText
import androidx.test.ext.junit.runners.AndroidJUnit4
import org.hamcrest.Matchers.allOf
import org.hamcrest.Matchers.not
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import org.junit.runner.RunWith

@RunWith(AndroidJUnit4::class)
class AppTest {

    @Before fun limpiar() = U.borrarCookies()

    @Test fun arranca_en_el_servidor_autorizado_con_la_marca_de_la_app() {
        U.lanzar().use { e ->
            U.esperarContenido(e)
            U.esperar("pantalla de login") { U.ruta(e) == "/login" }
            val ua = U.js(e, "navigator.userAgent")!!
            assertTrue(ua, ua.contains("SGSIUPTex-Android/"))
            // La SPA reconoce la app: no ofrece «Instalar» (PWA) dentro de ella.
            assertEquals("false", U.js(e, "document.body.innerText.includes('Instala SGSI UPTex')"))
            assertEquals(MainActivity.Estado.CONTENIDO, U.en(e) { it.estado })
        }
    }

    @Test fun inicio_y_cierre_de_sesion_con_sanctum() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            assertEquals(200, U.estadoApi(e, "/api/v1/me"))
            // La cookie de sesión es HttpOnly: JavaScript no la ve.
            assertFalse(U.js(e, "document.cookie")!!.contains("session"))

            U.cerrarSesionDesdeLaSpa(e)
            assertEquals(401, U.estadoApi(e, "/api/v1/me"))
            U.esperar("caché limpiada al cerrar sesión") { U.en(e) { it.limpiezasDeCache } >= 1 }
        }
    }

    @Test fun la_sesion_persiste_al_recrear_la_pantalla() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            e.recreate()
            U.esperarContenido(e)
            U.esperar("sigue en el dashboard") { U.ruta(e) == "/" && U.js(e, "!!document.querySelector('.topbar')") == "true" }
            assertEquals(200, U.estadoApi(e, "/api/v1/me"))
        }
    }

    @Test fun sesion_expirada_regresa_al_login() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            // Simula que la cookie venció (Max-Age): el WebView deja de enviarla.
            val origen = U.en(e) { it.config!!.urlInicial }
            U.instrumentacion.runOnMainSync {
                val cm = CookieManager.getInstance()
                cm.getCookie(origen)?.split(';')?.map { it.substringBefore('=').trim() }?.forEach { nombre ->
                    cm.setCookie(origen, "$nombre=; Max-Age=0; Path=/")
                }
                cm.flush()
            }
            U.en(e) { it.webView.reload() }
            U.esperar("redirige a /login") { U.ruta(e) == "/login" }
            assertEquals(401, U.estadoApi(e, "/api/v1/me"))
        }
    }

    @Test fun enlaces_externos_salen_de_la_app_y_los_peligrosos_se_bloquean() {
        Intents.init()
        try {
            intending(not(isInternal())).respondWith(ActivityResult(Activity.RESULT_CANCELED, null))
            U.lanzar().use { e ->
                U.esperarContenido(e)
                U.esperar("login") { U.ruta(e) == "/login" }
                val local = U.en(e) { it.config!!.origen.toString() }

                U.js(e, "location.href='https://www.example.com/'; 'ok'")
                SystemClock.sleep(1500)
                intended(allOf(hasAction(Intent.ACTION_VIEW), hasData(Uri.parse("https://www.example.com/"))))

                for (peligrosa in listOf(
                    "intent://scan/#Intent;scheme=zxing;package=com.malicioso;end",
                    "file:///data/data/com.uptex.sgsi/app_webview/Default/Cookies",
                    "content://com.uptex.sgsi.archivos/camara/x.jpg",
                )) {
                    U.js(e, "location.href=${org.json.JSONObject.quote(peligrosa)}; 'ok'")
                    SystemClock.sleep(800)
                    assertEquals(peligrosa, "/login", U.ruta(e))
                }
                // window.open no abre ventanas ni carga sitios ajenos dentro de la app.
                U.js(e, "window.open('https://www.example.org/'); 'ok'")
                SystemClock.sleep(1500)
                val actual = U.en(e) { it.webView.url }!!
                assertTrue(actual, actual.startsWith(local))
                assertEquals("/login", U.ruta(e))
            }
        } finally {
            Intents.release()
        }
    }

    @Test fun confirm_de_javascript_usa_dialogo_nativo() {
        U.lanzar().use { e ->
            U.esperarContenido(e)
            U.js(e, "setTimeout(function(){ window.__r = confirm('¿Eliminar elemento de prueba?'); }, 0); 'ok'")
            onView(withText("¿Eliminar elemento de prueba?")).inRoot(isDialog()).check(matches(isDisplayed()))
            onView(withText("Cancelar")).inRoot(isDialog()).perform(click())
            U.esperar("confirm devuelve false") { U.js(e, "String(window.__r)") == "false" }

            U.js(e, "setTimeout(function(){ window.__r = confirm('¿Confirmar?'); }, 0); 'ok'")
            // Se espera el NUEVO diálogo antes de pulsar (el anterior puede seguir cerrándose).
            onView(withText("¿Confirmar?")).inRoot(isDialog()).check(matches(isDisplayed()))
            onView(withText("Aceptar")).inRoot(isDialog()).perform(click())
            U.esperar("confirm devuelve true") { U.js(e, "String(window.__r)") == "true" }
        }
    }

    @Test fun la_rotacion_conserva_la_pagina_y_el_formulario() {
        U.lanzar().use { e ->
            U.esperarContenido(e)
            U.esperar("login") { U.ruta(e) == "/login" }
            U.js(e, "(function(){var i=document.querySelector('input[type=email]');i.value='rotacion@uptex.edu.mx';i.dispatchEvent(new Event('input',{bubbles:true}));return 'ok'})()")
            val instancia = U.en(e) { System.identityHashCode(it) }
            try {
                U.dispositivo.setOrientationLandscape()
                SystemClock.sleep(2000)
                assertEquals("rotacion@uptex.edu.mx", U.js(e, "document.querySelector('input[type=email]').value"))
                assertEquals("/login", U.ruta(e))
                assertEquals("la actividad no se recrea (no se pierde el formulario)", instancia, U.en(e) { System.identityHashCode(it) })
                assertTrue("la página ocupa el ancho horizontal", U.js(e, "String(window.innerWidth > window.innerHeight)") == "true")
            } finally {
                U.dispositivo.setOrientationNatural()
                U.dispositivo.unfreezeRotation()
            }
            SystemClock.sleep(1500)
            assertEquals("rotacion@uptex.edu.mx", U.js(e, "document.querySelector('input[type=email]').value"))
        }
    }

    @Test fun boton_atras_regresa_y_pide_doble_pulsacion_para_salir() {
        val e = U.lanzar()
        U.iniciarSesion(e)
        // Navegación interna de la SPA con TOQUES REALES en la barra inferior: Dashboard → Activos → Inventario.
        // (Chromium ignora para «atrás» las entradas de historial creadas por JS sin gesto del usuario.)
        U.tocar(e, "document.querySelector('.bottom-nav a[href=\"/activos\"]')")
        U.esperar("activos") { U.ruta(e) == "/activos" }
        SystemClock.sleep(800)
        U.tocar(e, "document.querySelector('.bottom-nav a[href=\"/inventario\"]')")
        U.esperar("inventario") { U.ruta(e) == "/inventario" }
        SystemClock.sleep(800)

        val diagnostico = U.en(e) { "estado=${it.estado} canGoBack=${it.webView.canGoBack()} url=${it.webView.url}" }
        assertTrue(diagnostico, diagnostico.contains("estado=CONTENIDO") && diagnostico.contains("canGoBack=true"))
        U.dispositivo.pressBack()
        U.esperar("regresa a activos ($diagnostico → ${U.ruta(e)})") { U.ruta(e) == "/activos" }
        U.dispositivo.pressBack()
        U.esperar("regresa al dashboard") { U.ruta(e) == "/" }

        // En la raíz: primera pulsación avisa y NO sale.
        U.dispositivo.pressBack()
        onView(withText("Presiona atrás nuevamente para salir")).check(matches(isDisplayed()))
        SystemClock.sleep(500)
        assertEquals(Lifecycle.State.RESUMED, e.state)

        // Si pasan más de 2 s, el contador se reinicia: vuelve a avisar sin salir.
        SystemClock.sleep(2600)
        U.dispositivo.pressBack()
        SystemClock.sleep(500)
        assertEquals(Lifecycle.State.RESUMED, e.state)

        // Segunda pulsación dentro de ~2 s: se cierra la aplicación.
        U.dispositivo.pressBack()
        U.esperar("la app se cierra", 5_000) { e.state == Lifecycle.State.DESTROYED }
        e.close()
    }
}
