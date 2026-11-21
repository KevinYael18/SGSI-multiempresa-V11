package com.uptex.sgsi.web

import android.content.res.Configuration
import androidx.core.graphics.toColorInt
import android.os.Handler
import android.os.Looper
import android.view.View
import android.view.Window
import android.webkit.WebView
import androidx.core.view.WindowCompat

/**
 * E3 — Barra de estado y de navegación sincronizadas con el tema (claro/oscuro) elegido
 * DENTRO de SGSI UPTex.
 *
 * Sin puente JavaScript y sin cambios en el frontend: la app solo LEE el atributo
 * `data-theme` que la SPA ya pone en <html> (frontend/src/stores/ui.js). La lectura se
 * hace al terminar cada carga, en cada cambio de ruta, al volver a primer plano y poco
 * después de cada toque (el botón de tema no cambia la ruta).
 */
class SincronizadorTema(
    private val webView: WebView,
    private val ventana: Window,
    private val fondo: View,
) {
    enum class Tema { CLARO, OSCURO }

    /** Último tema aplicado desde la SPA (null = se usa el del sistema). Visible para pruebas. */
    var tema: Tema? = null
        private set

    private val principal = Handler(Looper.getMainLooper())
    private val leer = Runnable { leerAhora() }

    /** Programa una lectura (se agrupan las lecturas muy seguidas). */
    fun programar(retrasoMs: Long = 0) {
        principal.removeCallbacks(leer)
        principal.postDelayed(leer, retrasoMs)
    }

    fun detener() = principal.removeCallbacks(leer)

    private fun leerAhora() {
        webView.evaluateJavascript(SCRIPT_LEER_TEMA) { resultado -> interpretar(resultado)?.let(::aplicar) }
    }

    fun aplicar(nuevo: Tema) {
        if (nuevo == tema) return
        tema = nuevo
        val oscuro = nuevo == Tema.OSCURO
        WindowCompat.getInsetsController(ventana, ventana.decorView).apply {
            isAppearanceLightStatusBars = !oscuro
            isAppearanceLightNavigationBars = !oscuro
        }
        // Zonas nativas bajo las barras del sistema y el recorte de pantalla: mismo color que la SPA.
        fondo.setBackgroundColor(if (oscuro) SUPERFICIE_OSCURA else SUPERFICIE_CLARA)
    }

    /** Pantallas nativas (sin conexión, error…): vuelven al tema del sistema. */
    fun restaurarSistema() {
        tema = null
        val oscuroSistema = (fondo.resources.configuration.uiMode and Configuration.UI_MODE_NIGHT_MASK) ==
            Configuration.UI_MODE_NIGHT_YES
        WindowCompat.getInsetsController(ventana, ventana.decorView).apply {
            isAppearanceLightStatusBars = !oscuroSistema
            isAppearanceLightNavigationBars = !oscuroSistema
        }
        fondo.setBackgroundColor(if (oscuroSistema) SUPERFICIE_OSCURA else SUPERFICIE_CLARA)
    }

    companion object {
        /** Solo lectura de un atributo; no modifica la página ni expone nada a la web. */
        const val SCRIPT_LEER_TEMA = "document.documentElement.getAttribute('data-theme')"

        /** Mismos valores que --surface en frontend/src/assets/styles/tokens.css. */
        val SUPERFICIE_CLARA = "#FFFFFF".toColorInt()
        val SUPERFICIE_OSCURA = "#171B1E".toColorInt()

        /** Resultado de evaluateJavascript (JSON) → tema. Cualquier otro valor se ignora. */
        fun interpretar(resultadoJs: String?): Tema? = when (resultadoJs?.trim()) {
            "\"dark\"" -> Tema.OSCURO
            "\"light\"" -> Tema.CLARO
            else -> null
        }
    }
}
