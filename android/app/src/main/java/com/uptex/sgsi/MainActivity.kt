package com.uptex.sgsi

import android.content.ActivityNotFoundException
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.os.SystemClock
import android.view.MotionEvent
import android.view.View
import android.view.ViewGroup
import android.webkit.CookieManager
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebView
import android.widget.ImageView
import android.widget.TextView
import androidx.activity.addCallback
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.net.toUri
import androidx.core.splashscreen.SplashScreen.Companion.installSplashScreen
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import androidx.webkit.WebViewCompat
import com.google.android.material.button.MaterialButton
import com.google.android.material.progressindicator.LinearProgressIndicator
import com.google.android.material.snackbar.Snackbar
import com.uptex.sgsi.archivos.SelectorArchivos
import com.uptex.sgsi.config.ServidorConfig
import com.uptex.sgsi.descargas.GestorDescargas
import com.uptex.sgsi.red.MonitorConexion
import com.uptex.sgsi.web.CierreEmergentes
import com.uptex.sgsi.web.ConfiguradorWebView
import com.uptex.sgsi.web.PoliticaNavegacion
import com.uptex.sgsi.web.SgsiChromeClient
import com.uptex.sgsi.web.SgsiWebViewClient
import com.uptex.sgsi.web.SincronizadorTema
import kotlin.math.max

/**
 * Única pantalla de la app: WebView a pantalla completa con el sistema SGSI UPTex
 * del servidor configurado, más los estados nativos (sin conexión, servidor no
 * disponible, conexión no segura, servidor no configurado).
 */
class MainActivity : AppCompatActivity(), SgsiWebViewClient.Eventos, SgsiChromeClient.Eventos {

    enum class Estado { CARGANDO, CONTENIDO, SIN_CONEXION, SERVIDOR_NO_DISPONIBLE, ERROR_SSL, NO_CONFIGURADO }

    // Visibles para las pruebas instrumentadas (mismo módulo).
    internal lateinit var webView: WebView
        private set
    internal var estado: Estado = Estado.CARGANDO
        private set
    internal var descargas: GestorDescargas? = null
        private set
    internal var config: ServidorConfig? = null
        private set
    /** Veces que se limpió la caché HTTP por cierre/expiración de sesión (pruebas). */
    internal var limpiezasDeCache = 0
        private set
    /** E3: sincroniza las barras del sistema con el tema elegido en la SPA. */
    internal var tema: SincronizadorTema? = null
        private set
    /** E1: true mientras la app está en segundo plano y JavaScript está pausado (pruebas). */
    internal var jsPausado = false
        private set

    private lateinit var raiz: View
    private lateinit var progreso: LinearProgressIndicator
    private lateinit var vistaEstado: View
    private lateinit var monitor: MonitorConexion
    private lateinit var selector: SelectorArchivos
    private var politica: PoliticaNavegacion? = null

    private val inicio = SystemClock.elapsedRealtime()
    private var listoParaMostrar = false
    private var errorEnCarga = false
    private var ultimaPulsacionAtras = 0L
    private var rutaAnterior: String? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        val splash = installSplashScreen()
        super.onCreate(savedInstanceState)
        // El splash se mantiene hasta la primera carga (máx. ~2.5 s) para evitar el destello en blanco.
        splash.setKeepOnScreenCondition { !listoParaMostrar && SystemClock.elapsedRealtime() - inicio < MAX_SPLASH_MS }

        enableEdgeToEdge()
        setContentView(R.layout.activity_main)
        raiz = findViewById(R.id.raiz)
        webView = findViewById(R.id.webview)
        progreso = findViewById(R.id.progreso)
        vistaEstado = findViewById(R.id.vista_estado)
        aplicarMargenesDelSistema()

        selector = SelectorArchivos(this)
        selector.limpiarTemporales()
        monitor = MonitorConexion(this, ::alCambiarConexion)
        registrarBotonAtras()
        findViewById<MaterialButton>(R.id.estado_reintentar).setOnClickListener { reintentar() }

        val cfg = ServidorConfig.desde(BuildConfig.SERVER_URL, BuildConfig.PERMITE_HTTP_LOCAL)
        config = cfg
        if (cfg == null) {
            mostrarEstado(Estado.NO_CONFIGURADO)
            listoParaMostrar = true
            return
        }
        politica = PoliticaNavegacion(cfg.origen)

        ConfiguradorWebView.aplicar(webView, BuildConfig.VERSION_NAME, BuildConfig.DEBUG)
        webView.webViewClient = SgsiWebViewClient(politica!!, this)
        webView.webChromeClient = SgsiChromeClient(this, this)
        tema = SincronizadorTema(webView, window, raiz)
        descargas = GestorDescargas(
            this, cfg.origen, findViewById(R.id.panel_descarga),
            userAgent = { webView.settings.userAgentString },
            paginaActual = { webView.url },
            margenInferior = ::margenInferiorPanel,
        )
        // Respaldo: descargas que el WebView detecta por su cuenta (p. ej. <a download>).
        webView.setDownloadListener { url, _, _, _, _ -> alDescargar(url) }

        advertirSiWebViewAntiguo()

        if (savedInstanceState == null || webView.restoreState(savedInstanceState) == null) {
            cargarInicio()
        }
    }

    override fun onStart() {
        super.onStart()
        monitor.iniciar()
        // E1: al volver a primer plano se reanudan los temporizadores de JavaScript
        // (la SPA retoma sus consultas de notificaciones). La sesión nunca se cierra.
        if (config != null) {
            webView.resumeTimers()
            jsPausado = false
        }
    }

    override fun onResume() {
        super.onResume()
        if (::webView.isInitialized) webView.onResume()
        if (estado == Estado.CONTENIDO) tema?.programar()
    }

    override fun onPause() {
        // La cookie de sesión se escribe en disco para sobrevivir a que el sistema cierre la app.
        CookieManager.getInstance().flush()
        if (::webView.isInitialized) webView.onPause()
        super.onPause()
    }

    override fun onStop() {
        monitor.detener()
        // E1: en segundo plano se pausan los temporizadores de JavaScript (WebView.onPause() NO lo
        // hace): la SPA deja de consultar notificaciones cada 30 s → sin gasto de batería ni datos.
        // Solo hay un WebView en la app, así que pauseTimers() (global del proceso) no afecta a otro.
        if (config != null) {
            webView.pauseTimers()
            jsPausado = true
        }
        tema?.detener()
        super.onStop()
    }

    /** E3: el botón de tema de la SPA no cambia la ruta; se relee el tema poco después de cada toque. */
    override fun dispatchTouchEvent(ev: MotionEvent): Boolean {
        if (ev.actionMasked == MotionEvent.ACTION_UP && estado == Estado.CONTENIDO) tema?.programar(RETRASO_TEMA_TRAS_TOQUE_MS)
        return super.dispatchTouchEvent(ev)
    }

    override fun onSaveInstanceState(outState: Bundle) {
        super.onSaveInstanceState(outState)
        if (config != null) webView.saveState(outState)
    }

    override fun onDestroy() {
        descargas?.cerrar()
        (webView.parent as? ViewGroup)?.removeView(webView)
        webView.destroy()
        super.onDestroy()
    }

    // ------------------------------------------------------------ Carga y estados

    private fun cargarInicio() {
        val cfg = config ?: return
        errorEnCarga = false
        mostrarEstado(Estado.CARGANDO)
        // Multiempresa: la app de una organización abre SU portal de acceso.
        webView.loadUrl(cfg.urlInicial + BuildConfig.ORG_PORTAL)
    }

    private fun reintentar() {
        val actual = webView.url
        if (actual.isNullOrEmpty() || actual == "about:blank" || politica?.esDelOrigen(actual) != true) {
            cargarInicio()
        } else {
            errorEnCarga = false
            mostrarEstado(Estado.CARGANDO)
            webView.reload()
        }
    }

    private fun mostrarEstado(nuevo: Estado) {
        estado = nuevo
        if (nuevo == Estado.CONTENIDO || nuevo == Estado.CARGANDO) {
            vistaEstado.visibility = View.GONE
            return
        }
        // Pantallas nativas: las barras del sistema siguen el tema del sistema.
        tema?.restaurarSistema()
        val (titulo, mensaje, icono) = when (nuevo) {
            Estado.SIN_CONEXION -> Triple(R.string.estado_sin_conexion_titulo, R.string.estado_sin_conexion_mensaje, R.drawable.ic_sin_conexion)
            Estado.SERVIDOR_NO_DISPONIBLE -> Triple(R.string.estado_servidor_titulo, R.string.estado_servidor_mensaje, R.drawable.ic_servidor)
            Estado.ERROR_SSL -> Triple(R.string.estado_ssl_titulo, R.string.estado_ssl_mensaje, R.drawable.ic_candado)
            else -> Triple(R.string.estado_no_configurado_titulo, R.string.estado_no_configurado_mensaje, R.drawable.ic_servidor)
        }
        findViewById<TextView>(R.id.estado_titulo).setText(titulo)
        findViewById<TextView>(R.id.estado_mensaje).setText(mensaje)
        findViewById<ImageView>(R.id.estado_icono).setImageResource(icono)
        findViewById<MaterialButton>(R.id.estado_reintentar).visibility =
            if (nuevo == Estado.NO_CONFIGURADO) View.GONE else View.VISIBLE
        progreso.visibility = View.GONE
        vistaEstado.visibility = View.VISIBLE
    }

    private fun alCambiarConexion(conectado: Boolean) {
        // Al volver la red se reintenta solo si la pantalla quedó en error de conexión.
        if (conectado && (estado == Estado.SIN_CONEXION || estado == Estado.SERVIDOR_NO_DISPONIBLE)) reintentar()
    }

    // ------------------------------------------------------- SgsiWebViewClient.Eventos

    override fun alIniciarCarga(url: String?) {
        errorEnCarga = false
        progreso.visibility = View.VISIBLE
    }

    override fun alTerminarCarga(url: String?) {
        progreso.visibility = View.GONE
        listoParaMostrar = true
        if (!errorEnCarga && estado != Estado.ERROR_SSL) {
            mostrarEstado(Estado.CONTENIDO)
            tema?.programar()
        }
    }

    override fun alErrorCarga(tipo: SgsiWebViewClient.TipoError) {
        errorEnCarga = true
        listoParaMostrar = true
        mostrarEstado(
            when (tipo) {
                SgsiWebViewClient.TipoError.SSL -> Estado.ERROR_SSL
                SgsiWebViewClient.TipoError.SERVIDOR -> Estado.SERVIDOR_NO_DISPONIBLE
                SgsiWebViewClient.TipoError.RED -> if (monitor.conectado) Estado.SERVIDOR_NO_DISPONIBLE else Estado.SIN_CONEXION
            },
        )
    }

    override fun alCambiarRuta(url: String?) {
        val ruta = url?.let { it.toUri().path }
        // Cierre o expiración de sesión: la SPA vuelve a /login desde una vista protegida →
        // se vacía la caché HTTP del WebView (las cookies no se tocan; el servidor ya invalidó la sesión).
        if (ruta == "/login" && rutaAnterior != null && rutaAnterior !in RUTAS_PUBLICAS) {
            webView.clearCache(true)
            limpiezasDeCache++
        }
        rutaAnterior = ruta
        if (estado == Estado.CONTENIDO) tema?.programar(RETRASO_TEMA_RUTA_MS)
    }

    override fun alDescargar(url: String) {
        when (politica?.decidir(url)) {
            PoliticaNavegacion.Decision.DESCARGA, PoliticaNavegacion.Decision.INTERNA -> descargas?.iniciar(url)
            PoliticaNavegacion.Decision.EXTERNA -> alAbrirExterna(url)
            else -> Snackbar.make(raiz, R.string.descarga_no_compatible, Snackbar.LENGTH_LONG).show()
        }
    }

    override fun alAbrirExterna(url: String) = abrirFuera(url)

    override fun alAbrirSistema(url: String) = abrirFuera(url)

    override fun alProcesoWebTerminado() {
        // El renderizador del WebView terminó (memoria / actualización): se reconstruye la pantalla.
        recreate()
    }

    private fun abrirFuera(url: String) {
        // Sitios externos: en el navegador/app del sistema, nunca dentro de la app ni con sus cookies.
        try {
            startActivity(Intent(Intent.ACTION_VIEW, url.toUri()).addCategory(Intent.CATEGORY_BROWSABLE))
        } catch (e: ActivityNotFoundException) {
            Snackbar.make(raiz, R.string.enlace_sin_app, Snackbar.LENGTH_LONG).show()
        }
    }

    // ------------------------------------------------------- SgsiChromeClient.Eventos

    override fun alProgreso(porcentaje: Int) {
        progreso.setProgressCompat(porcentaje, true)
        if (porcentaje >= 100) progreso.visibility = View.GONE
    }

    override fun alElegirArchivos(callback: ValueCallback<Array<Uri>>, params: WebChromeClient.FileChooserParams) {
        selector.abrir(callback, params)
    }

    // ------------------------------------------------------------ Botón atrás (D5)

    private fun registrarBotonAtras() {
        onBackPressedDispatcher.addCallback(this) {
            // E4: 1) y 2) primero se cierran modales, menú lateral y desplegables abiertos de la SPA.
            if (estado == Estado.CONTENIDO && politica?.esDelOrigen(webView.url) == true) {
                CierreEmergentes.cerrarOContinuar(webView) { retrocederOSalir() }
            } else {
                retrocederOSalir()
            }
        }
    }

    private fun retrocederOSalir() {
        val ruta = if (::webView.isInitialized) webView.url?.let { it.toUri().path } else null
        // 3) Navegación interna: regresar a la pantalla anterior.
        if (estado == Estado.CONTENIDO && webView.canGoBack() && ruta !in RUTAS_RAIZ) {
            webView.goBack()
            return
        }
        // 4) Pantalla raíz: doble pulsación en ~2 s para salir; si pasa el tiempo, se reinicia.
        val ahora = SystemClock.elapsedRealtime()
        if (ahora - ultimaPulsacionAtras <= INTERVALO_SALIDA_MS) {
            finish()
        } else {
            ultimaPulsacionAtras = ahora
            Snackbar.make(raiz, R.string.salir_confirmar, INTERVALO_SALIDA_MS.toInt()).show()
        }
    }

    /**
     * E5: en anchos de teléfono (≤ 640 px CSS, el mismo corte que usa la SPA) la SPA muestra su
     * barra inferior de 64 px; el panel de descargas se coloca por encima para no taparla.
     * En la WebView 1 px CSS = 1 dp (sin zoom).
     */
    internal fun margenInferiorPanel(): Int {
        val densidad = resources.displayMetrics.density
        val anchoCss = webView.width / densidad
        val ruta = webView.url?.toUri()?.path
        val hayBarraInferior = estado == Estado.CONTENIDO && anchoCss <= ANCHO_MAX_BARRA_INFERIOR && ruta !in RUTAS_PUBLICAS
        val dp = if (hayBarraInferior) ALTO_BARRA_INFERIOR_DP + MARGEN_PANEL_DP else MARGEN_PANEL_DP
        return (dp * densidad).toInt()
    }

    // ------------------------------------------------------------------- Apoyo

    /** Edge-to-edge (obligatorio con targetSdk 35+): nada queda bajo barras, recorte o teclado. */
    private fun aplicarMargenesDelSistema() {
        ViewCompat.setOnApplyWindowInsetsListener(raiz) { vista, insets ->
            val barras = insets.getInsets(WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.displayCutout())
            val teclado = insets.getInsets(WindowInsetsCompat.Type.ime())
            vista.setPadding(barras.left, barras.top, barras.right, max(barras.bottom, teclado.bottom))
            WindowInsetsCompat.CONSUMED
        }
    }

    private fun advertirSiWebViewAntiguo() {
        val version = WebViewCompat.getCurrentWebViewPackage(this)?.versionName ?: return
        val mayor = version.substringBefore('.').toIntOrNull() ?: return
        if (mayor < VERSION_MINIMA_WEBVIEW) {
            Snackbar.make(raiz, R.string.webview_antiguo, Snackbar.LENGTH_INDEFINITE)
                .setAction(R.string.aceptar) {}
                .show()
        }
    }

    internal companion object {
        const val MAX_SPLASH_MS = 2_500L
        const val INTERVALO_SALIDA_MS = 2_000L
        const val VERSION_MINIMA_WEBVIEW = 120
        const val RETRASO_TEMA_TRAS_TOQUE_MS = 600L // el cambio de tema de la SPA se anima en 460 ms
        const val RETRASO_TEMA_RUTA_MS = 150L
        const val ANCHO_MAX_BARRA_INFERIOR = 640f    // @media (max-width: 640px) de BottomNav.vue
        const val ALTO_BARRA_INFERIOR_DP = 64        // --bottomnav-height
        const val MARGEN_PANEL_DP = 0               // sin barra inferior el panel sigue pegado al borde (como antes)
        val RUTAS_RAIZ = setOf("/", "/login", "")
        val RUTAS_PUBLICAS = setOf("/login", "/olvide-password", "/restablecer-password")
    }
}
