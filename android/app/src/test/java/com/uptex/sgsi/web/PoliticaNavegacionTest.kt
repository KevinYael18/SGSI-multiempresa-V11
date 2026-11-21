package com.uptex.sgsi.web

import com.uptex.sgsi.config.Origen
import com.uptex.sgsi.web.PoliticaNavegacion.Decision
import org.junit.Assert.assertEquals
import org.junit.Test

class PoliticaNavegacionTest {

    private val produccion = PoliticaNavegacion(Origen.de("https://sgsi.ejemplo.edu.mx")!!)
    private val local = PoliticaNavegacion(Origen.de("http://localhost:8080")!!)

    private fun verificar(politica: PoliticaNavegacion, esperado: Decision, vararg urls: String) {
        for (u in urls) assertEquals("URL: $u", esperado, politica.decidir(u))
    }

    @Test fun `vistas del propio origen se cargan en el WebView`() = verificar(
        produccion, Decision.INTERNA,
        "https://sgsi.ejemplo.edu.mx/",
        "https://sgsi.ejemplo.edu.mx/riesgos",
        "https://SGSI.ejemplo.edu.mx/incidentes/abc?x=1#y",
        "https://sgsi.ejemplo.edu.mx:443/login",
        "https://sgsi.ejemplo.edu.mx./activos",
        "https://sgsi.ejemplo.edu.mx/apis-falsas",
    )

    @Test fun `rutas de la API del propio origen se descargan de forma nativa`() = verificar(
        produccion, Decision.DESCARGA,
        "https://sgsi.ejemplo.edu.mx/api/v1/reportes/riesgos.pdf",
        "https://sgsi.ejemplo.edu.mx/api/v1/bitacora.xlsx?desde=2026-01-01",
        "https://sgsi.ejemplo.edu.mx/api/v1/evidencias/12/descargar?descargar=1",
        "https://sgsi.ejemplo.edu.mx/api",
    )

    @Test fun `otros sitios se abren fuera de la app`() = verificar(
        produccion, Decision.EXTERNA,
        "https://www.uptex.edu.mx/",
        "https://sgsi.ejemplo.edu.mx.atacante.com/",
        "https://atacante.com/sgsi.ejemplo.edu.mx",
        "https://ejemplo.edu.mx/",
        "https://x.sgsi.ejemplo.edu.mx/",
        "https://sgsi.ejemplo.edu.mx:8443/",
        "http://sgsi.ejemplo.edu.mx/",   // mismo host pero sin HTTPS: no es el origen autorizado
    )

    @Test fun `correo y telefono van a las apps del sistema`() = verificar(
        produccion, Decision.SISTEMA,
        "mailto:sgsi@uptex.edu.mx",
        "tel:+525555555555",
    )

    @Test fun `esquemas peligrosos y URLs malformadas se bloquean`() = verificar(
        produccion, Decision.BLOQUEADA,
        "javascript:alert(document.cookie)",
        "JaVaScRiPt:alert(1)",
        "intent://scan/#Intent;scheme=zxing;package=com.malicioso;end",
        "file:///data/data/com.uptex.sgsi/app_webview/Cookies",
        "content://com.uptex.sgsi.archivos/camara/x.jpg",
        "data:text/html,<script>alert(1)</script>",
        "blob:https://sgsi.ejemplo.edu.mx/1234",
        "about:blank",
        "ftp://sgsi.ejemplo.edu.mx/",
        "https://usuario:clave@sgsi.ejemplo.edu.mx/",
        "https://sgsi.ejemplo.edu.mx@atacante.com/",
        "https://sgsi ejemplo.edu.mx/",
        "",
        "   ",
    )

    @Test fun `null se bloquea`() = assertEquals(Decision.BLOQUEADA, produccion.decidir(null))

    @Test fun `entorno local respeta el puerto`() {
        verificar(local, Decision.INTERNA, "http://localhost:8080/", "http://LOCALHOST:8080/riesgos")
        verificar(local, Decision.DESCARGA, "http://localhost:8080/api/v1/reportes/activos.xlsx")
        verificar(local, Decision.EXTERNA, "http://localhost:8091/", "http://localhost/", "http://127.0.0.1:8080/")
    }

    @Test fun `esDelOrigen`() {
        assertEquals(true, produccion.esDelOrigen("https://sgsi.ejemplo.edu.mx/x"))
        assertEquals(false, produccion.esDelOrigen("https://otro.mx/"))
        assertEquals(false, produccion.esDelOrigen(null))
    }
}
