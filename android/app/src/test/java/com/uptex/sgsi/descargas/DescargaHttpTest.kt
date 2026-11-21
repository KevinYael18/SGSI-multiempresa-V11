package com.uptex.sgsi.descargas

import com.sun.net.httpserver.HttpExchange
import com.sun.net.httpserver.HttpServer
import com.uptex.sgsi.config.Origen
import org.junit.After
import org.junit.Assert.assertArrayEquals
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import java.io.ByteArrayOutputStream
import java.io.OutputStream
import java.net.InetSocketAddress

/** Descargas contra un servidor HTTP real en 127.0.0.1 (sin Android). */
class DescargaHttpTest {

    private lateinit var servidor: HttpServer
    private lateinit var base: String
    private val cookiesRecibidas = mutableListOf<String?>()
    private val referersRecibidos = mutableListOf<String?>()
    private val pdf = ByteArray(300_000) { (it % 251).toByte() }.also { "%PDF".toByteArray().copyInto(it) }

    private class DestinoMemoria : Destino {
        val bytes = ByteArrayOutputStream()
        var meta: Metadatos? = null
        var confirmado = false
        var descartado = false
        override fun abrir(meta: Metadatos): OutputStream { this.meta = meta; return bytes }
        override fun confirmar() { confirmado = true }
        override fun descartar() { descartado = true }
    }

    @Before fun iniciar() {
        servidor = HttpServer.create(InetSocketAddress("127.0.0.1", 0), 0)
        fun responder(ruta: String, manejador: (HttpExchange) -> Unit) = servidor.createContext(ruta) { ex ->
            cookiesRecibidas += ex.requestHeaders.getFirst("Cookie")
            referersRecibidos += ex.requestHeaders.getFirst("Referer")
            manejador(ex)
            ex.close()
        }
        responder("/api/v1/reportes/riesgos.pdf") { ex ->
            ex.responseHeaders.add("Content-Type", "application/pdf")
            ex.responseHeaders.add("Content-Disposition", "attachment; filename=\"riesgos.pdf\"")
            ex.sendResponseHeaders(200, pdf.size.toLong())
            ex.responseBody.write(pdf)
        }
        responder("/api/v1/sin-sesion.pdf") { it.sendResponseHeaders(401, -1) }
        responder("/api/v1/prohibido.pdf") { it.sendResponseHeaders(403, -1) }
        responder("/api/v1/no-existe.pdf") { it.sendResponseHeaders(404, -1) }
        responder("/api/v1/falla.pdf") { it.sendResponseHeaders(500, -1) }
        responder("/api/v1/redirige-interno") { ex ->
            ex.responseHeaders.add("Location", "/api/v1/reportes/riesgos.pdf")
            ex.sendResponseHeaders(302, -1)
        }
        responder("/api/v1/redirige-externo") { ex ->
            ex.responseHeaders.add("Location", "https://atacante.example/robar")
            ex.sendResponseHeaders(302, -1)
        }
        responder("/api/v1/bucle") { ex ->
            ex.responseHeaders.add("Location", "/api/v1/bucle")
            ex.sendResponseHeaders(302, -1)
        }
        responder("/api/v1/cortada.pdf") { ex ->
            // Anuncia 300 000 bytes y corta la conexión a la mitad (descarga interrumpida).
            ex.responseHeaders.add("Content-Type", "application/pdf")
            ex.sendResponseHeaders(200, pdf.size.toLong())
            ex.responseBody.write(pdf, 0, 150_000)
            ex.responseBody.flush()
        }
        responder("/api/v1/enorme.bin") { ex ->
            // Anuncia 50 MB; se envían cabeceras y un primer bloque para que el cliente las reciba.
            ex.sendResponseHeaders(200, 50_000_000)
            ex.responseBody.write(ByteArray(1024))
            ex.responseBody.flush()
        }
        servidor.start()
        base = "http://127.0.0.1:${servidor.address.port}"
    }

    @After fun detener() = servidor.stop(0)

    private fun descargar(
        ruta: String,
        destino: Destino = DestinoMemoria(),
        maxBytes: Long = 10_000_000,
        cancelado: () -> Boolean = { false },
        progreso: (Long, Long?) -> Unit = { _, _ -> },
        url: String = base + ruta,
    ): Resultado = DescargaHttp(Origen.de(base)!!, maxBytes = maxBytes, tiempoLecturaMs = 3_000)
        .ejecutar(url, "laravel-session=SECRETA", "UA-prueba", destino, progreso, cancelado)

    @Test fun `descarga completa con nombre tipo tamano y progreso`() {
        val destino = DestinoMemoria()
        var ultimo = 0L
        val r = descargar("/api/v1/reportes/riesgos.pdf", destino, progreso = { b, total -> ultimo = b; assertEquals(pdf.size.toLong(), total) })
        assertTrue(r is Resultado.Exito)
        r as Resultado.Exito
        assertEquals("riesgos.pdf", r.meta.nombre)
        assertEquals("application/pdf", r.meta.mime)
        assertEquals(pdf.size.toLong(), r.bytes)
        assertEquals(pdf.size.toLong(), ultimo)
        assertArrayEquals(pdf, destino.bytes.toByteArray())
        assertTrue(destino.confirmado)
        assertEquals("laravel-session=SECRETA", cookiesRecibidas.single())
    }

    /**
     * Regresión (hallazgo en el emulador): Sanctum en modo SPA solo carga la sesión si la
     * petición trae Referer/Origin de un dominio autorizado. Sin él respondía 401.
     */
    @Test fun `envia el Referer de la pagina actual del mismo origen`() {
        val origen = Origen.de(base)!!
        DescargaHttp(origen).ejecutar(base + "/api/v1/reportes/riesgos.pdf", "c=1", "UA", DestinoMemoria(), { _, _ -> }, { false }, referer = "$base/riesgos")
        assertEquals("$base/riesgos", referersRecibidos.last())
    }

    @Test fun `un Referer de otro origen se reemplaza por el origen autorizado`() {
        val origen = Origen.de(base)!!
        DescargaHttp(origen).ejecutar(base + "/api/v1/reportes/riesgos.pdf", "c=1", "UA", DestinoMemoria(), { _, _ -> }, { false }, referer = "https://atacante.example/x")
        assertEquals("$base/", referersRecibidos.last())
        DescargaHttp(origen).ejecutar(base + "/api/v1/reportes/riesgos.pdf", "c=1", "UA", DestinoMemoria(), { _, _ -> }, { false }, referer = null)
        assertEquals("$base/", referersRecibidos.last())
    }

    @Test fun `forma canonica del origen omite el puerto por defecto`() {
        assertEquals("https://sgsi.ejemplo.edu.mx", Origen.de("https://sgsi.ejemplo.edu.mx:443/x")!!.base())
        assertEquals("http://localhost:8080", Origen.de("http://localhost:8080")!!.base())
    }

    @Test fun `codigos de error se clasifican sin crear archivos`() {
        val casos = mapOf(
            "/api/v1/sin-sesion.pdf" to Motivo.SESION_EXPIRADA,
            "/api/v1/prohibido.pdf" to Motivo.SIN_PERMISO,
            "/api/v1/no-existe.pdf" to Motivo.NO_ENCONTRADO,
            "/api/v1/falla.pdf" to Motivo.ERROR_SERVIDOR,
        )
        for ((ruta, motivo) in casos) {
            val destino = DestinoMemoria()
            val r = descargar(ruta, destino) as Resultado.Fallo
            assertEquals(ruta, motivo, r.motivo)
            assertNull(ruta, destino.meta)
        }
    }

    @Test fun `sigue redirecciones solo dentro del origen`() {
        assertTrue(descargar("/api/v1/redirige-interno") is Resultado.Exito)
        assertEquals(Motivo.REDIRECCION_EXTERNA, (descargar("/api/v1/redirige-externo") as Resultado.Fallo).motivo)
        assertEquals(Motivo.DEMASIADAS_REDIRECCIONES, (descargar("/api/v1/bucle") as Resultado.Fallo).motivo)
    }

    @Test fun `nunca envia la cookie a otro origen`() {
        val r = descargar("", url = "http://127.0.0.1:1/api/v1/x.pdf")
        assertEquals(Motivo.URL_NO_AUTORIZADA, (r as Resultado.Fallo).motivo)
        assertTrue(cookiesRecibidas.isEmpty())
    }

    @Test fun `descarga interrumpida descarta el archivo parcial`() {
        val destino = DestinoMemoria()
        val r = descargar("/api/v1/cortada.pdf", destino)
        assertEquals(Motivo.INTERRUMPIDA, (r as Resultado.Fallo).motivo)
        assertTrue(destino.descartado)
        assertTrue(!destino.confirmado)
    }

    @Test fun `cancelacion descarta el archivo parcial`() {
        val destino = DestinoMemoria()
        var llamadas = 0
        val r = descargar("/api/v1/reportes/riesgos.pdf", destino, cancelado = { ++llamadas > 2 })
        assertEquals(Motivo.CANCELADA, (r as Resultado.Fallo).motivo)
        assertTrue(destino.descartado)
    }

    @Test fun `rechaza archivos que superan el maximo antes de escribir`() {
        val destino = DestinoMemoria()
        val r = descargar("/api/v1/enorme.bin", destino, maxBytes = 1_000_000)
        assertEquals(Motivo.DEMASIADO_GRANDE, (r as Resultado.Fallo).motivo)
        assertNull(destino.meta)
    }
}
