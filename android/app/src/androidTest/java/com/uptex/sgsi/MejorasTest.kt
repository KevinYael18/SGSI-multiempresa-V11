package com.uptex.sgsi

import android.content.Intent
import android.graphics.drawable.ColorDrawable
import android.os.SystemClock
import android.view.View
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.lifecycle.Lifecycle
import androidx.test.core.app.ActivityScenario
import androidx.test.espresso.Espresso.onView
import androidx.test.espresso.assertion.ViewAssertions.matches
import androidx.test.espresso.matcher.ViewMatchers.isDisplayed
import androidx.test.espresso.matcher.ViewMatchers.withText
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.uptex.sgsi.descargas.GestorDescargas
import com.uptex.sgsi.web.SincronizadorTema
import org.json.JSONArray
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import org.junit.runner.RunWith

/** Pruebas de las mejoras E1, E3, E4 y E5 (docs/mobile/android-implementation.md Parte D). */
@RunWith(AndroidJUnit4::class)
class MejorasTest {

    @Before fun limpiar() = U.borrarCookies()

    private fun traerAlFrente(e: ActivityScenario<MainActivity>) {
        val ctx = U.instrumentacion.targetContext
        ctx.startActivity(Intent(ctx, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
        U.esperar("app en primer plano") { e.state == Lifecycle.State.RESUMED }
    }

    // ------------------------------------------------------------------ E1

    @Test fun e1_javascript_se_pausa_en_segundo_plano_y_se_reanuda_sin_cerrar_sesion() {
        val e = U.lanzar()
        U.iniciarSesion(e)
        // Sonda de prueba: registra la hora de cada «tic» de un temporizador de la página.
        U.js(e, "window.__tics=[]; setInterval(function(){ window.__tics.push(Date.now()); }, 200); 'ok'")
        SystemClock.sleep(1500)

        U.dispositivo.pressHome()
        U.esperar("app en segundo plano") { e.state == Lifecycle.State.CREATED }
        assertTrue("JS pausado", U.en(e) { it.jsPausado })
        val desde = System.currentTimeMillis() + 500
        SystemClock.sleep(5000)
        val hasta = System.currentTimeMillis()

        traerAlFrente(e)
        SystemClock.sleep(1500)
        assertFalse("JS reanudado", U.en(e) { it.jsPausado })
        val tics = JSONArray(U.js(e, "JSON.stringify(window.__tics)"))
        val todos = (0 until tics.length()).map { tics.getLong(it) }
        val enSegundoPlano = todos.count { it in desde..hasta }
        val despues = todos.count { it > hasta }
        assertEquals("ningún temporizador corre en segundo plano", 0, enSegundoPlano)
        assertTrue("los temporizadores se reanudan ($despues)", despues >= 3)
        // La sesión sigue activa.
        assertEquals(200, U.estadoApi(e, "/api/v1/me"))
        e.close()
    }

    // ------------------------------------------------------------------ E3

    private fun barraClara(e: ActivityScenario<MainActivity>) =
        U.en(e) { WindowCompat.getInsetsController(it.window, it.window.decorView).isAppearanceLightStatusBars }

    private fun colorFondo(e: ActivityScenario<MainActivity>) =
        U.en(e) { (it.findViewById<View>(R.id.raiz).background as? ColorDrawable)?.color }

    private fun pulsarBotonTema(e: ActivityScenario<MainActivity>) {
        val selector = "document.querySelector('button[aria-label=\"Modo oscuro\"], button[aria-label=\"Modo claro\"]')"
        U.esperar("botón de tema presente") { U.js(e, "!!$selector") == "true" }
        U.tocar(e, selector)
    }

    @Test fun e3_barra_de_estado_sigue_el_tema_de_la_spa_y_no_el_del_sistema() {
        val modoOriginal = U.shell("cmd uimode night").trim()
        val e = U.lanzar()
        try {
            U.iniciarSesion(e)
            // Marca en la página actual: tras la recarga desaparece (así se espera la recarga REAL).
            U.js(e, "localStorage.setItem('sgsi_tema','light'); window.__antesDeRecargar = true; 'ok'")
            U.en(e) { it.webView.reload() }
            U.esperar("página recargada") { U.js(e, "String(window.__antesDeRecargar === true)") == "false" }
            U.esperarContenido(e)
            U.esperar("topbar lista") { U.js(e, "!!document.querySelector('.topbar')") == "true" }
            U.esperar("tema claro aplicado") { U.en(e) { it.tema?.tema } == SincronizadorTema.Tema.CLARO }
            assertTrue("iconos oscuros sobre barra clara", barraClara(e))
            assertEquals(SincronizadorTema.SUPERFICIE_CLARA, colorFondo(e))

            // El usuario cambia a modo oscuro DENTRO de SGSI UPTex (toque real en el botón de la SPA).
            pulsarBotonTema(e)
            U.esperar("la SPA cambió a oscuro") { U.js(e, "document.documentElement.dataset.theme") == "dark" }
            U.esperar("barra de estado oscura") { U.en(e) { it.tema?.tema } == SincronizadorTema.Tema.OSCURO }
            assertFalse(barraClara(e))
            assertEquals(SincronizadorTema.SUPERFICIE_OSCURA, colorFondo(e))

            // El sistema pasa a modo CLARO: la barra sigue el tema de la SPA (oscuro).
            // Android recrea la actividad de forma asíncrona: se espera a la NUEVA instancia.
            val instancia = U.en(e) { System.identityHashCode(it) }
            U.shell("cmd uimode night no")
            U.esperar("actividad recreada por el cambio de tema del sistema", 20_000) { U.en(e) { System.identityHashCode(it) } != instancia }
            U.esperarContenido(e, 40_000)
            U.esperar("tema de la SPA reaplicado tras el cambio del sistema", 20_000) { U.en(e) { it.tema?.tema } == SincronizadorTema.Tema.OSCURO }
            assertFalse(barraClara(e))

            // Vuelta a claro dentro de la SPA.
            pulsarBotonTema(e)
            U.esperar("barra de estado clara") { U.en(e) { it.tema?.tema } == SincronizadorTema.Tema.CLARO }
            assertTrue(barraClara(e))
        } finally {
            U.shell("cmd uimode night " + if (modoOriginal.endsWith("yes")) "yes" else "no")
            e.close()
        }
    }

    // ------------------------------------------------------------------ E4

    private fun hayAbierto(e: ActivityScenario<MainActivity>, selector: String) =
        U.js(e, "!!document.querySelector(${org.json.JSONObject.quote(selector)})") == "true"

    private fun ocultarTecladoSiVisible(e: ActivityScenario<MainActivity>) {
        val visible = U.en(e) { a -> ViewCompat.getRootWindowInsets(a.window.decorView)?.isVisible(WindowInsetsCompat.Type.ime()) == true }
        if (visible) { U.dispositivo.pressBack(); SystemClock.sleep(600) }
    }

    private fun atrasCierra(e: ActivityScenario<MainActivity>, nombre: String, abrir: () -> Unit, abierto: String) {
        abrir()
        U.esperar("$nombre abierto") { hayAbierto(e, abierto) }
        ocultarTecladoSiVisible(e)
        val ruta = U.ruta(e)
        U.dispositivo.pressBack()
        U.esperar("atrás cierra: $nombre") { !hayAbierto(e, abierto) }
        assertEquals("$nombre: no se navegó", ruta, U.ruta(e))
        assertEquals(Lifecycle.State.RESUMED, e.state)
        SystemClock.sleep(400)
    }

    @Test fun e4_atras_cierra_ventanas_emergentes_antes_de_navegar_o_salir() {
        val e = U.lanzar()
        U.iniciarSesion(e)
        U.cargar(e, "/incidentes")

        atrasCierra(e, "modal", {
            U.js(e, "[...document.querySelectorAll('button')].find(b=>b.textContent.includes('Reportar incidente')).click(); 'ok'")
        }, "[aria-modal=\"true\"]")
        atrasCierra(e, "menú lateral", { U.tocar(e, "[...document.querySelectorAll('.bottom-nav button')].pop()") }, ".shell--menu-abierto")
        atrasCierra(e, "notificaciones", { U.tocar(e, "document.querySelector('.bell__btn')") }, ".bell__btn[aria-expanded=\"true\"]")
        atrasCierra(e, "búsqueda", { U.tocar(e, "document.querySelector('button[aria-label=\"Buscar\"]')") }, "[aria-expanded=\"true\"]")
        atrasCierra(e, "menú de usuario", { U.tocar(e, "document.querySelector('button.topbar__perfil')") }, ".topbar__perfil[aria-expanded=\"true\"]")

        // Sin nada abierto: atrás navega en el historial…
        U.dispositivo.pressBack()
        U.esperar("regresa al dashboard") { U.ruta(e) == "/" }
        // …y en la raíz se conserva la doble pulsación para salir.
        U.dispositivo.pressBack()
        onView(withText("Presiona atrás nuevamente para salir")).check(matches(isDisplayed()))
        assertEquals(Lifecycle.State.RESUMED, e.state)
        U.dispositivo.pressBack()
        U.esperar("la app se cierra", 5_000) { e.state == Lifecycle.State.DESTROYED }
        e.close()
    }

    // ------------------------------------------------------------------ E5

    @Test fun e5_el_panel_de_descargas_no_tapa_la_barra_inferior() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            U.cargar(e, "/riesgos")
            U.tocar(e, "document.querySelector('a[href$=\"/v1/reportes/riesgos.pdf\"]')")
            U.esperar("descarga terminada", 30_000) { U.en(e) { it.descargas!!.estado } == GestorDescargas.Estado.COMPLETADA }

            val bordeInferiorPanel = U.en(e) { a ->
                val v = a.findViewById<View>(R.id.panel_descarga)
                IntArray(2).also { v.getLocationOnScreen(it) }[1] + v.height
            }
            val r = org.json.JSONObject(U.js(e, "(function(){var r=document.querySelector('.bottom-nav').getBoundingClientRect();return JSON.stringify({top:r.top,d:devicePixelRatio});})()")!!)
            val origenWebView = U.en(e) { a -> IntArray(2).also { a.webView.getLocationOnScreen(it) }[1] }
            val bordeSuperiorBarra = origenWebView + (r.getDouble("top") * r.getDouble("d")).toInt()
            assertTrue("panel ($bordeInferiorPanel) por encima de la barra inferior ($bordeSuperiorBarra)", bordeInferiorPanel <= bordeSuperiorBarra + 2)

            // La barra inferior sigue usable con el panel visible.
            U.tocar(e, "document.querySelector('.bottom-nav a[href=\"/activos\"]')")
            U.esperar("navega con la barra inferior") { U.ruta(e) == "/activos" }
        }
    }
}
