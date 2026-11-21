package com.uptex.sgsi

import android.app.Activity
import android.app.Instrumentation.ActivityResult
import android.content.Intent
import android.provider.MediaStore
import androidx.test.espresso.Espresso.onView
import androidx.test.espresso.action.ViewActions.click
import androidx.test.espresso.assertion.ViewAssertions.matches
import androidx.test.espresso.intent.Intents
import androidx.test.espresso.intent.Intents.intended
import androidx.test.espresso.intent.Intents.intending
import androidx.test.espresso.intent.matcher.IntentMatchers.hasAction
import androidx.test.espresso.intent.matcher.IntentMatchers.hasData
import androidx.test.espresso.intent.matcher.IntentMatchers.hasExtra
import androidx.test.espresso.intent.matcher.IntentMatchers.hasFlag
import androidx.test.espresso.intent.matcher.IntentMatchers.hasType
import androidx.test.espresso.intent.matcher.IntentMatchers.isInternal
import androidx.test.espresso.matcher.ViewMatchers.isDisplayed
import androidx.test.espresso.matcher.ViewMatchers.withId
import androidx.test.espresso.matcher.ViewMatchers.withSubstring
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.uptex.sgsi.descargas.GestorDescargas
import com.uptex.sgsi.descargas.Motivo
import org.hamcrest.Matchers.allOf
import org.hamcrest.Matchers.not
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import org.junit.runner.RunWith

/** Descargas autenticadas dentro de la app (decisión D2). */
@RunWith(AndroidJUnit4::class)
class DescargasTest {

    @Before fun preparar() {
        U.borrarCookies()
        Intents.init()
        // Ninguna app externa se abre realmente durante las pruebas.
        intending(not(isInternal())).respondWith(ActivityResult(Activity.RESULT_CANCELED, null))
    }

    @After fun liberar() = Intents.release()

    private fun esperarFin(e: androidx.test.core.app.ActivityScenario<MainActivity>) =
        U.esperar("descarga terminada", 30_000) {
            U.en(e) { it.descargas!!.estado } in setOf(GestorDescargas.Estado.COMPLETADA, GestorDescargas.Estado.FALLIDA)
        }

    private fun cabecera(e: androidx.test.core.app.ActivityScenario<MainActivity>, n: Int): String {
        val archivo = U.en(e) { it.descargas!!.ultimoArchivo }!!
        return U.instrumentacion.targetContext.contentResolver.openInputStream(archivo.uri)!!.use {
            String(it.readNBytes(n), Charsets.ISO_8859_1)
        }
    }

    @Test fun reporte_pdf_y_excel_se_descargan_abren_y_comparten() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            U.cargar(e, "/riesgos")

            // ---- PDF (enlace target=_blank de la SPA, tocado como un usuario)
            U.tocar(e, "document.querySelector('a[href$=\"/v1/reportes/riesgos.pdf\"]')")
            esperarFin(e)
            assertEquals(GestorDescargas.Estado.COMPLETADA, U.en(e) { it.descargas!!.estado })
            val pdf = U.en(e) { it.descargas!!.ultimoArchivo }!!
            assertTrue(pdf.nombre, pdf.nombre.endsWith(".pdf"))
            assertEquals("application/pdf", pdf.mime)
            assertTrue(pdf.bytes > 0)
            assertEquals("%PDF", cabecera(e, 4))
            assertEquals("la descarga no navega fuera de la vista", "/riesgos", U.ruta(e))

            // Panel: nombre, tamaño y ubicación.
            onView(withId(R.id.descarga_nombre)).check(matches(withSubstring(".pdf")))
            onView(withId(R.id.descarga_detalle)).check(matches(withSubstring("Descargas/SGSI UPTex")))

            // Ubicación real en MediaStore.
            U.instrumentacion.targetContext.contentResolver.query(
                pdf.uri, arrayOf(MediaStore.Downloads.RELATIVE_PATH, MediaStore.Downloads.IS_PENDING), null, null, null,
            )!!.use {
                assertTrue(it.moveToFirst())
                assertEquals("Download/SGSI UPTex/", it.getString(0))
                assertEquals("archivo publicado (no pendiente)", 0, it.getInt(1))
            }

            // Abrir con la app del sistema (permiso de lectura temporal).
            onView(withId(R.id.descarga_abrir)).perform(click())
            intended(allOf(hasAction(Intent.ACTION_VIEW), hasData(pdf.uri), hasType("application/pdf"), hasFlag(Intent.FLAG_GRANT_READ_URI_PERMISSION)))

            // Compartir con el selector nativo de Android.
            onView(withId(R.id.descarga_compartir)).perform(click())
            intended(
                allOf(
                    hasAction(Intent.ACTION_CHOOSER),
                    hasExtra(
                        org.hamcrest.Matchers.equalTo(Intent.EXTRA_INTENT),
                        allOf(hasAction(Intent.ACTION_SEND), hasType("application/pdf"), hasExtra(Intent.EXTRA_STREAM, pdf.uri)),
                    ),
                ),
            )
            onView(withId(R.id.descarga_cerrar)).perform(click())

            // ---- Excel
            U.tocar(e, "document.querySelector('a[href$=\"/v1/reportes/riesgos.xlsx\"]')")
            esperarFin(e)
            val xlsx = U.en(e) { it.descargas!!.ultimoArchivo }!!
            assertTrue(xlsx.nombre, xlsx.nombre.endsWith(".xlsx"))
            assertEquals("application/vnd.openxmlformats-officedocument.spreadsheetml.sheet", xlsx.mime)
            assertEquals("PK", cabecera(e, 2))
        }
    }

    @Test fun bitacora_en_pdf_con_filtros() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            U.cargar(e, "/bitacora")
            U.tocar(e, "document.querySelector('a[href*=\"/v1/bitacora.pdf\"]')")
            esperarFin(e)
            assertEquals(GestorDescargas.Estado.COMPLETADA, U.en(e) { it.descargas!!.estado })
            assertEquals("%PDF", cabecera(e, 4))
        }
    }

    @Test fun exportacion_de_inventario_usa_el_enlace_directo_de_la_spa() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            U.cargar(e, "/inventario")
            U.tocar(e, "[...document.querySelectorAll('button.boton-descarga')].find(b=>b.textContent.includes('Exportar inventario'))")
            esperarFin(e)
            assertEquals(GestorDescargas.Estado.COMPLETADA, U.en(e) { it.descargas!!.estado })
            val archivo = U.en(e) { it.descargas!!.ultimoArchivo }!!
            assertTrue(archivo.nombre, archivo.nombre.endsWith(".xlsx"))
            assertEquals("PK", cabecera(e, 2))
        }
    }

    @Test fun errores_de_descarga_se_informan_sin_crear_archivos() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            val base = U.en(e) { it.config!!.urlInicial.trimEnd('/') }

            U.en(e) { it.alDescargar("$base/api/v1/evidencias/999999/descargar?descargar=1") }
            esperarFin(e)
            assertEquals(Motivo.NO_ENCONTRADO, U.en(e) { it.descargas!!.ultimoMotivo })
            onView(withId(R.id.descarga_detalle)).check(matches(withSubstring("ya no está disponible")))
            onView(withId(R.id.descarga_abrir)).check(matches(not(isDisplayed())))

            // Sin sesión: el servidor responde 401 y la app lo explica.
            U.cerrarSesionDesdeLaSpa(e)
            U.en(e) { it.alDescargar("$base/api/v1/reportes/riesgos.pdf") }
            esperarFin(e)
            assertEquals(Motivo.SESION_EXPIRADA, U.en(e) { it.descargas!!.ultimoMotivo })
            onView(withId(R.id.descarga_detalle)).check(matches(withSubstring("sesión expiró")))
        }
    }

    @Test fun descargas_de_otros_sitios_no_reciben_la_sesion() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            U.en(e) { it.alDescargar("https://www.example.com/documento.pdf") }
            // Se abre en el navegador del sistema; la app no la descarga con sus cookies.
            intended(allOf(hasAction(Intent.ACTION_VIEW), hasData("https://www.example.com/documento.pdf")))
            assertEquals(GestorDescargas.Estado.INACTIVO, U.en(e) { it.descargas!!.estado })
        }
    }
}
