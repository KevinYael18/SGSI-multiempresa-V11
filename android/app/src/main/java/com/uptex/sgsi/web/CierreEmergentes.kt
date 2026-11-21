package com.uptex.sgsi.web

import android.os.SystemClock
import android.view.KeyEvent
import android.webkit.WebView

/**
 * E4 — El botón atrás cierra primero lo que esté abierto en la SPA, sin puente JS y sin
 * cambios en el frontend. Comportamiento verificado componente por componente (docs §D2):
 *
 *  - Modales (AppModal, `[aria-modal="true"]`) y menú lateral (`.shell--menu-abierto`):
 *    se cierran con la tecla Escape, que la SPA ya atiende → la app envía un evento de
 *    teclado NATIVO (igual que un teclado físico).
 *  - Desplegables del topbar (`[aria-expanded="true"]`: notificaciones, búsqueda, menú de
 *    usuario): no todos atienden Escape; se cierran activando su propio botón, que es su
 *    mecanismo normal de cierre.
 *  - Si no hay nada abierto, se continúa con el historial / doble pulsación (D5).
 */
object CierreEmergentes {

    enum class Abierto { MODAL, MENU_LATERAL, DESPLEGABLE, NADA }

    /** Solo lectura del DOM: indica qué está abierto. */
    const val SCRIPT_DETECTAR = """(function(){
        if (document.querySelector('[aria-modal="true"]')) return 'modal';
        if (document.querySelector('.shell--menu-abierto')) return 'menu';
        var d = document.querySelector('[aria-expanded="true"]');
        if (d && d.offsetParent !== null) return 'desplegable';
        return '';
    })()"""

    /** Activa el botón del desplegable abierto (su propio cierre). */
    const val SCRIPT_CERRAR_DESPLEGABLE = """(function(){
        var d = document.querySelector('[aria-expanded="true"]');
        if (d && d.offsetParent !== null) d.click();
    })()"""

    fun interpretar(resultadoJs: String?): Abierto = when (resultadoJs?.trim()) {
        "\"modal\"" -> Abierto.MODAL
        "\"menu\"" -> Abierto.MENU_LATERAL
        "\"desplegable\"" -> Abierto.DESPLEGABLE
        else -> Abierto.NADA
    }

    /**
     * Intenta cerrar lo abierto. [siNoHabiaNada] se llama (en el hilo principal) cuando no
     * había ninguna ventana emergente, para seguir con la navegación normal.
     */
    fun cerrarOContinuar(webView: WebView, siNoHabiaNada: () -> Unit) {
        webView.evaluateJavascript(SCRIPT_DETECTAR) { resultado ->
            when (interpretar(resultado)) {
                Abierto.MODAL, Abierto.MENU_LATERAL -> enviarEscape(webView)
                Abierto.DESPLEGABLE -> webView.evaluateJavascript(SCRIPT_CERRAR_DESPLEGABLE, null)
                Abierto.NADA -> siNoHabiaNada()
            }
        }
    }

    private fun enviarEscape(webView: WebView) {
        if (!webView.hasFocus()) webView.requestFocus()
        val ahora = SystemClock.uptimeMillis()
        webView.dispatchKeyEvent(KeyEvent(ahora, ahora, KeyEvent.ACTION_DOWN, KeyEvent.KEYCODE_ESCAPE, 0))
        webView.dispatchKeyEvent(KeyEvent(ahora, ahora, KeyEvent.ACTION_UP, KeyEvent.KEYCODE_ESCAPE, 0))
    }
}
