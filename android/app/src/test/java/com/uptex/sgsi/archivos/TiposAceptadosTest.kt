package com.uptex.sgsi.archivos

import org.junit.Assert.assertArrayEquals
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/** Casos tomados de los <input type="file"> reales de la SPA (frontend/src). */
class TiposAceptadosTest {

    @Test fun `foto de perfil solo imagenes`() {
        val t = TiposAceptados.de(arrayOf("image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"))
        assertEquals(listOf("image/jpeg", "image/png", "image/webp"), t.mimes)
        assertTrue(t.admiteImagenes)
        assertFalse(t.admiteDocumentos)
        assertFalse(t.admiteVideo)
    }

    @Test fun `evidencias de incidente imagenes pdf y video`() {
        val t = TiposAceptados.de(arrayOf(".jpg,.jpeg,.png,.pdf,.mp4"))
        assertEquals(listOf("image/jpeg", "image/png", "application/pdf", "video/mp4"), t.mimes)
        assertTrue(t.admiteImagenes)
        assertTrue(t.admiteDocumentos)
        assertTrue(t.admiteVideo)
    }

    @Test fun `documentos office sin imagenes`() {
        val t = TiposAceptados.de(arrayOf(".pdf,.doc,.docx,.xls,.xlsx,.xlsm"))
        assertFalse(t.admiteImagenes)
        assertTrue(t.admiteDocumentos)
        assertEquals(6, t.paraDocumentos.size)
    }

    @Test fun `importacion de inventario incluye csv alternativo`() {
        val t = TiposAceptados.de(arrayOf(".xlsx,.csv"))
        assertTrue("text/comma-separated-values" in t.mimes)
        assertFalse(t.admiteImagenes)
    }

    @Test fun `sin accept admite todo`() {
        val t = TiposAceptados.de(null)
        assertTrue(t.admiteImagenes)
        assertTrue(t.admiteDocumentos)
        assertArrayEquals(arrayOf("*/*"), t.paraDocumentos)
        assertTrue(TiposAceptados.de(arrayOf("")).mimes.isEmpty())
    }

    @Test fun `ignora extensiones desconocidas y normaliza mayusculas`() {
        val t = TiposAceptados.de(arrayOf(" .PDF , .exe, .MD "))
        assertEquals(listOf("application/pdf", "text/markdown"), t.mimes)
    }
}
