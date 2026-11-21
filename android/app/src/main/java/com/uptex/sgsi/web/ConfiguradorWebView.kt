package com.uptex.sgsi.web

import android.annotation.SuppressLint
import android.webkit.CookieManager
import android.webkit.WebSettings
import android.webkit.WebView
import androidx.webkit.ServiceWorkerControllerCompat
import androidx.webkit.WebSettingsCompat
import androidx.webkit.WebViewFeature

/**
 * Todos los ajustes de seguridad del WebView en un solo lugar
 * (docs/mobile/android-implementation.md §A5). No se registra NINGÚN
 * puente JavaScript (addJavascriptInterface).
 */
object ConfiguradorWebView {

    /** Marca que la SPA reconoce (frontend/src/pwa/entorno.js → MARCA_APP_ANDROID). */
    const val MARCA_UA = "SGSIUPTex-Android"

    // La SPA de Vue no funciona sin JavaScript; el contenido solo puede venir del
    // origen autorizado (PoliticaNavegacion) y no hay interfaces nativas expuestas.
    @SuppressLint("SetJavaScriptEnabled")
    fun aplicar(webView: WebView, versionApp: String, depuracion: Boolean) {
        // Inspección remota (chrome://inspect) SOLO en compilaciones de depuración.
        WebView.setWebContentsDebuggingEnabled(depuracion)

        with(webView.settings) {
            javaScriptEnabled = true
            domStorageEnabled = true            // tema claro/oscuro y avisos de la PWA (sin datos privados)
            allowFileAccess = false             // nunca file://
            allowContentAccess = false          // nunca content:// desde la web
            setGeolocationEnabled(false)
            mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
            setSupportMultipleWindows(false)    // target="_blank" se abre en la misma vista (y pasa por la política)
            javaScriptCanOpenWindowsAutomatically = false
            mediaPlaybackRequiresUserGesture = true
            // Zoom con pellizco como en el navegador (tablas extensas), sin botones en pantalla.
            builtInZoomControls = true
            displayZoomControls = false
            userAgentString = "$userAgentString $MARCA_UA/$versionApp"
        }

        if (WebViewFeature.isFeatureSupported(WebViewFeature.SAFE_BROWSING_ENABLE)) {
            WebSettingsCompat.setSafeBrowsingEnabled(webView.settings, true)
        }
        // La SPA ya tiene modo oscuro propio: no dejar que el WebView altere los colores institucionales.
        if (WebViewFeature.isFeatureSupported(WebViewFeature.ALGORITHMIC_DARKENING)) {
            WebSettingsCompat.setAlgorithmicDarkeningAllowed(webView.settings, false)
        }

        // Service Worker de la PWA: permitido, pero sin acceso a archivos locales.
        if (WebViewFeature.isFeatureSupported(WebViewFeature.SERVICE_WORKER_BASIC_USAGE)) {
            val sw = ServiceWorkerControllerCompat.getInstance().serviceWorkerWebSettings
            if (WebViewFeature.isFeatureSupported(WebViewFeature.SERVICE_WORKER_FILE_ACCESS)) sw.allowFileAccess = false
            if (WebViewFeature.isFeatureSupported(WebViewFeature.SERVICE_WORKER_CONTENT_ACCESS)) sw.allowContentAccess = false
        }

        // Cookies: solo de primera parte (la sesión de Sanctum es del mismo origen).
        CookieManager.getInstance().apply {
            setAcceptCookie(true)
            setAcceptThirdPartyCookies(webView, false)
        }
    }
}
