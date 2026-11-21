package com.uptex.sgsi.config

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Test

class ServidorConfigTest {

    @Test fun `produccion exige https`() {
        assertNull(ServidorConfig.desde("http://sgsi.ejemplo.edu.mx", esDepuracion = false))
        assertNotNull(ServidorConfig.desde("https://sgsi.ejemplo.edu.mx", esDepuracion = false))
    }

    @Test fun `URL vacia o pendiente no es valida`() {
        assertNull(ServidorConfig.desde("", esDepuracion = false))
        assertNull(ServidorConfig.desde(null, esDepuracion = true))
        assertNull(ServidorConfig.desde("sgsi.ejemplo.edu.mx", esDepuracion = true))
        assertNull(ServidorConfig.desde("ftp://sgsi.ejemplo.edu.mx", esDepuracion = true))
        assertNull(ServidorConfig.desde("https://usuario:clave@sgsi.ejemplo.edu.mx", esDepuracion = false))
    }

    @Test fun `depuracion admite http local`() {
        val c = ServidorConfig.desde("http://localhost:8080", esDepuracion = true)!!
        assertEquals("http://localhost:8080/", c.urlInicial)
        assertEquals(Origen("http", "localhost", 8080), c.origen)
    }

    @Test fun `origen normaliza host y puerto por defecto`() {
        assertEquals(Origen("https", "sgsi.ejemplo.edu.mx", 443), Origen.de("https://SGSI.Ejemplo.edu.mx/"))
        assertEquals(Origen("http", "10.0.2.2", 80), Origen.de("http://10.0.2.2"))
        assertEquals("https://sgsi.ejemplo.edu.mx/", ServidorConfig.desde("https://sgsi.ejemplo.edu.mx///", false)!!.urlInicial)
    }
}
