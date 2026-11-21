package com.uptex.sgsi.web

import android.graphics.Bitmap
import android.net.http.SslError
import android.webkit.RenderProcessGoneDetail
import android.webkit.SslErrorHandler
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebResourceResponse
import android.webkit.WebView
import android.webkit.WebViewClient

/**
 * Navegación, errores y SSL. Toda navegación pasa por [PoliticaNavegacion].
 */
class SgsiWebViewClient(
    private val politica: PoliticaNavegacion,
    private val eventos: Eventos,
) : WebViewClient() {

    enum class TipoError { RED, SERVIDOR, SSL }

    interface Eventos {
        fun alAbrirExterna(url: String)
        fun alAbrirSistema(url: String)
        fun alDescargar(url: String)
        fun alIniciarCarga(url: String?)
        fun alTerminarCarga(url: String?)
        fun alErrorCarga(tipo: TipoError)
        fun alCambiarRuta(url: String?)
        fun alProcesoWebTerminado()
    }

    override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
        val url = request.url?.toString()
        val decision = politica.decidir(url)
        if (!request.isForMainFrame) {
            // Marcos internos (visor de evidencias): solo contenido del propio origen.
            return decision != PoliticaNavegacion.Decision.INTERNA && decision != PoliticaNavegacion.Decision.DESCARGA
        }
        return when (decision) {
            PoliticaNavegacion.Decision.INTERNA -> false
            // Se descarga ANTES de que el WebView haga la petición: una sola petición al servidor
            // (las exportaciones quedan registradas una vez en la bitácora).
            PoliticaNavegacion.Decision.DESCARGA -> { eventos.alDescargar(url!!); true }
            PoliticaNavegacion.Decision.EXTERNA -> { eventos.alAbrirExterna(url!!); true }
            PoliticaNavegacion.Decision.SISTEMA -> { eventos.alAbrirSistema(url!!); true }
            PoliticaNavegacion.Decision.BLOQUEADA -> true
        }
    }

    override fun onPageStarted(view: WebView, url: String?, favicon: Bitmap?) {
        eventos.alIniciarCarga(url)
    }

    override fun onPageFinished(view: WebView, url: String?) {
        eventos.alTerminarCarga(url)
    }

    override fun onReceivedError(view: WebView, request: WebResourceRequest, error: WebResourceError) {
        if (request.isForMainFrame) eventos.alErrorCarga(TipoError.RED)
    }

    override fun onReceivedHttpError(view: WebView, request: WebResourceRequest, errorResponse: WebResourceResponse) {
        // Solo la carga de la página principal; los errores de la API los muestra la SPA, como hoy.
        if (request.isForMainFrame && errorResponse.statusCode >= 500) eventos.alErrorCarga(TipoError.SERVIDOR)
    }

    /** Certificado inválido: SIEMPRE se cancela. No existe forma de «continuar de todos modos». */
    override fun onReceivedSslError(view: WebView, handler: SslErrorHandler, error: SslError) {
        handler.cancel()
        eventos.alErrorCarga(TipoError.SSL)
    }

    override fun doUpdateVisitedHistory(view: WebView, url: String?, isReload: Boolean) {
        eventos.alCambiarRuta(url)
    }

    /** El proceso de renderizado murió (memoria, actualización del WebView): se reconstruye sin cerrar la app. */
    override fun onRenderProcessGone(view: WebView, detail: RenderProcessGoneDetail): Boolean {
        eventos.alProcesoWebTerminado()
        return true
    }
}
