package com.uptex.sgsi.web

import com.uptex.sgsi.web.CierreEmergentes.Abierto
import com.uptex.sgsi.web.SincronizadorTema.Tema
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class TemaYEmergentesTest {

    // ---------------------------------------------------------------- E3: tema

    @Test fun `interpreta el tema de la SPA`() {
        assertEquals(Tema.OSCURO, SincronizadorTema.interpretar("\"dark\""))
        assertEquals(Tema.CLARO, SincronizadorTema.interpretar("\"light\""))
        assertEquals(Tema.CLARO, SincronizadorTema.interpretar(" \"light\" "))
    }

    @Test fun `valores inesperados o manipulados se ignoran`() {
        for (v in listOf(null, "null", "", "\"\"", "dark", "\"DARK\"", "\"sepia\"", "\"dark\";alert(1)", "{\"tema\":\"dark\"}")) {
            assertNull(v, SincronizadorTema.interpretar(v))
        }
    }

    @Test fun `el script de tema solo lee un atributo`() {
        val s = SincronizadorTema.SCRIPT_LEER_TEMA
        assertTrue(s.contains("getAttribute('data-theme')"))
        assertFalse(s.contains("="))      // ninguna asignación
        assertFalse(s.contains("fetch") || s.contains("XMLHttpRequest") || s.contains("cookie"))
    }

    // ---------------------------------------------------- E4: ventanas emergentes

    @Test fun `interpreta que esta abierto`() {
        assertEquals(Abierto.MODAL, CierreEmergentes.interpretar("\"modal\""))
        assertEquals(Abierto.MENU_LATERAL, CierreEmergentes.interpretar("\"menu\""))
        assertEquals(Abierto.DESPLEGABLE, CierreEmergentes.interpretar("\"desplegable\""))
        for (v in listOf(null, "null", "\"\"", "\"otra\"", "modal")) assertEquals(v, Abierto.NADA, CierreEmergentes.interpretar(v))
    }

    @Test fun `prioridad modal antes que menu y desplegables`() {
        val s = CierreEmergentes.SCRIPT_DETECTAR
        assertTrue(s.indexOf("aria-modal") < s.indexOf("shell--menu-abierto"))
        assertTrue(s.indexOf("shell--menu-abierto") < s.indexOf("aria-expanded"))
    }

    @Test fun `los scripts no tocan sesion ni red`() {
        for (s in listOf(CierreEmergentes.SCRIPT_DETECTAR, CierreEmergentes.SCRIPT_CERRAR_DESPLEGABLE)) {
            assertFalse(s.contains("cookie") || s.contains("fetch") || s.contains("XMLHttpRequest") || s.contains("localStorage"))
        }
    }
}
