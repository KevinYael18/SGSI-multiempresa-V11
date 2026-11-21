package com.uptex.sgsi.descargas

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class NombreArchivoTest {

    @Test fun `usa el nombre de Content-Disposition`() {
        assertEquals("riesgos.pdf", NombreArchivo.desde("attachment; filename=\"riesgos.pdf\"", null, "application/pdf"))
        assertEquals("bitacora.xlsx", NombreArchivo.desde("attachment; filename=bitacora.xlsx", null, null))
        assertEquals("evidencia-1.pdf", NombreArchivo.desde("inline; filename=evidencia-1.pdf; size=3", null, null))
    }

    @Test fun `filename asterisco RFC 5987 tiene prioridad y decodifica UTF-8`() {
        val cd = "attachment; filename=\"inventario.xlsx\"; filename*=UTF-8''inventario-laboratorio-c%C3%B3mputo.xlsx"
        assertEquals("inventario-laboratorio-cómputo.xlsx", NombreArchivo.desde(cd, null, null))
    }

    @Test fun `sin cabecera usa la ultima parte de la URL`() {
        assertEquals("riesgos.pdf", NombreArchivo.desde(null, "https://s.mx/api/v1/reportes/riesgos.pdf?x=1", null))
        assertEquals("descargar.pdf", NombreArchivo.desde(null, "https://s.mx/api/v1/evidencias/9/descargar", "application/pdf"))
    }

    @Test fun `neutraliza rutas y path traversal`() {
        for (malicioso in listOf("../../data/data/com.uptex.sgsi/x.pdf", "/etc/passwd", "..\\..\\Windows\\a.pdf", "..")) {
            val nombre = NombreArchivo.desde("attachment; filename=\"$malicioso\"", null, "application/pdf")
            assertFalse(nombre, nombre.contains('/'))
            assertFalse(nombre, nombre.contains('\\'))
            assertFalse(nombre, nombre.startsWith("."))
        }
        assertEquals("x.pdf", NombreArchivo.desde("attachment; filename=\"../../x.pdf\"", null, null))
    }

    @Test fun `elimina caracteres de control y reservados`() {
        val nombre = NombreArchivo.desde("attachment; filename=\"a\u0000b\nc<>:|?*.pdf\"", null, null)
        assertEquals("abc______.pdf", nombre)
    }

    @Test fun `agrega extension segun el tipo cuando falta`() {
        assertEquals("reporte.pdf", NombreArchivo.desde("attachment; filename=reporte", null, "application/pdf; charset=binary"))
        assertEquals(
            "datos.xlsx",
            NombreArchivo.desde(null, "https://s.mx/datos", "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"),
        )
    }

    @Test fun `nombre vacio o desconocido usa uno por defecto`() {
        assertEquals("descarga", NombreArchivo.desde(null, null, null))
        assertEquals("descarga.pdf", NombreArchivo.desde("attachment; filename=\"...\"", null, "application/pdf"))
    }

    @Test fun `recorta nombres larguisimos conservando la extension`() {
        val nombre = NombreArchivo.desde("attachment; filename=\"${"a".repeat(500)}.xlsx\"", null, null)
        assertTrue(nombre.length <= 120)
        assertTrue(nombre.endsWith(".xlsx"))
    }

    @Test fun `mime limpio`() {
        assertEquals("application/pdf", NombreArchivo.mimeLimpio("Application/PDF; charset=binary"))
        assertEquals("application/octet-stream", NombreArchivo.mimeLimpio(null))
        assertEquals("application/octet-stream", NombreArchivo.mimeLimpio("basura"))
    }
}
