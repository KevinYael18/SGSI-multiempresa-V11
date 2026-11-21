package com.uptex.sgsi

import android.os.SystemClock
import android.webkit.CookieManager
import androidx.test.core.app.ActivityScenario
import androidx.test.platform.app.InstrumentationRegistry
import androidx.test.uiautomator.UiDevice
import org.json.JSONObject
import org.json.JSONTokener
import org.junit.Assert.assertTrue
import java.util.concurrent.CountDownLatch
import java.util.concurrent.TimeUnit
import java.util.concurrent.atomic.AtomicReference

/**
 * Utilidades de las pruebas instrumentadas.
 *
 * Nota: [js] usa evaluateJavascript SOLO desde las pruebas para leer el estado de la
 * página o simular acciones; la app no expone ningún puente JavaScript.
 *
 * Credenciales: argumentos de instrumentación `usuario` y `clave` (usuario de la pila
 * de pruebas desechable; nunca se guardan en el repositorio).
 */
object U {

    val instrumentacion get() = InstrumentationRegistry.getInstrumentation()
    val dispositivo: UiDevice get() = UiDevice.getInstance(instrumentacion)
    private val args get() = InstrumentationRegistry.getArguments()
    val usuario: String get() = args.getString("usuario") ?: error("Falta el argumento de instrumentación «usuario»")
    val clave: String get() = args.getString("clave") ?: error("Falta el argumento de instrumentación «clave»")

    fun lanzar(): ActivityScenario<MainActivity> = ActivityScenario.launch(MainActivity::class.java)

    fun <T> en(escenario: ActivityScenario<MainActivity>, bloque: (MainActivity) -> T): T {
        val r = AtomicReference<T>()
        escenario.onActivity { r.set(bloque(it)) }
        return r.get()
    }

    fun esperar(descripcion: String, maxMs: Long = 20_000, condicion: () -> Boolean) {
        val limite = SystemClock.elapsedRealtime() + maxMs
        while (SystemClock.elapsedRealtime() < limite) {
            if (runCatching(condicion).getOrDefault(false)) return
            SystemClock.sleep(250)
        }
        assertTrue("Tiempo agotado esperando: $descripcion", runCatching(condicion).getOrDefault(false))
    }

    /** Ejecuta JavaScript en la página y devuelve el resultado decodificado (texto). */
    fun js(escenario: ActivityScenario<MainActivity>, script: String): String? {
        val latch = CountDownLatch(1)
        val resultado = AtomicReference<String?>()
        escenario.onActivity { a -> a.webView.evaluateJavascript(script) { resultado.set(it); latch.countDown() } }
        latch.await(10, TimeUnit.SECONDS)
        val crudo = resultado.get() ?: return null
        if (crudo == "null") return null
        return when (val v = JSONTokener(crudo).nextValue()) {
            is String -> v
            else -> v.toString()
        }
    }

    fun ruta(e: ActivityScenario<MainActivity>): String? = js(e, "location.pathname")

    /** Estado HTTP de una petición síncrona a la API con la sesión actual del WebView. */
    fun estadoApi(e: ActivityScenario<MainActivity>, ruta: String): Int? = js(
        e,
        "(function(){var x=new XMLHttpRequest();x.open('GET',${JSONObject.quote(ruta)},false);" +
            "x.setRequestHeader('Accept','application/json');x.send();return x.status;})()",
    )?.toIntOrNull()

    fun esperarContenido(e: ActivityScenario<MainActivity>, maxMs: Long = 30_000) =
        esperar("contenido cargado", maxMs) { en(e) { it.estado } == MainActivity.Estado.CONTENIDO && js(e, "document.readyState") == "complete" }

    fun cargar(e: ActivityScenario<MainActivity>, rutaRelativa: String) {
        en(e) { it.webView.loadUrl(it.config!!.urlInicial.trimEnd('/') + rutaRelativa) }
        esperar("ruta $rutaRelativa") { ruta(e) == rutaRelativa }
        esperarContenido(e)
        SystemClock.sleep(800) // la SPA termina de pedir sus datos
    }

    fun iniciarSesion(e: ActivityScenario<MainActivity>) {
        esperarContenido(e)
        esperar("formulario de login o sesión activa") {
            ruta(e) == "/" && js(e, "!!document.querySelector('.topbar')") == "true" ||
                js(e, "!!document.querySelector('input[type=email]')") == "true"
        }
        if (js(e, "!!document.querySelector('input[type=email]')") != "true") return
        js(
            e,
            """(function(){
                function poner(el,v){el.value=v;el.dispatchEvent(new Event('input',{bubbles:true}));}
                poner(document.querySelector('input[type=email]'),${JSONObject.quote(usuario)});
                poner(document.querySelector('input[type=password]'),${JSONObject.quote(clave)});
                document.querySelector('button[type=submit]').click();
                return 'ok';})()""",
        )
        esperar("sesión iniciada (dashboard)", 30_000) { ruta(e) == "/" && js(e, "!!document.querySelector('.topbar')") == "true" }
    }

    fun cerrarSesionDesdeLaSpa(e: ActivityScenario<MainActivity>) {
        js(e, "document.querySelector('button.topbar__salir, .topbar__menu-item--salir').click()")
        esperar("volver a /login") { ruta(e) == "/login" }
    }

    fun borrarCookies() {
        val latch = CountDownLatch(1)
        instrumentacion.runOnMainSync {
            CookieManager.getInstance().removeAllCookies { latch.countDown() }
        }
        latch.await(5, TimeUnit.SECONDS)
        instrumentacion.runOnMainSync { CookieManager.getInstance().flush() }
    }

    /**
     * Toque REAL en pantalla sobre el elemento que devuelve [expresionJs]
     * (necesario para abrir el selector de archivos: el navegador exige un gesto del usuario).
     */
    fun tocar(e: ActivityScenario<MainActivity>, expresionJs: String) {
        val datos = js(
            e,
            """(function(){var el=($expresionJs); if(!el) return null; el.scrollIntoView({block:'center'});
                var r=el.getBoundingClientRect(); return JSON.stringify({x:r.left+r.width/2,y:r.top+r.height/2,d:window.devicePixelRatio});})()""",
        ) ?: error("No se encontró el elemento: $expresionJs")
        SystemClock.sleep(400)
        val p = JSONObject(js(e, "(function(){var el=($expresionJs);var r=el.getBoundingClientRect();return JSON.stringify({x:r.left+r.width/2,y:r.top+r.height/2,d:window.devicePixelRatio});})()") ?: datos)
        val origen = en(e) { a -> IntArray(2).also { a.webView.getLocationOnScreen(it) } }
        val x = origen[0] + (p.getDouble("x") * p.getDouble("d")).toInt()
        val y = origen[1] + (p.getDouble("y") * p.getDouble("d")).toInt()
        dispositivo.click(x, y)
    }

    fun shell(comando: String): String {
        val fd = instrumentacion.uiAutomation.executeShellCommand(comando)
        return android.os.ParcelFileDescriptor.AutoCloseInputStream(fd).bufferedReader().readText()
    }
}
