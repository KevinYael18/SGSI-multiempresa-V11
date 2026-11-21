package com.uptex.sgsi

import android.app.Activity
import android.app.Instrumentation.ActivityResult
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.Color
import android.net.Uri
import android.os.SystemClock
import android.provider.MediaStore
import androidx.core.content.FileProvider
import androidx.test.core.app.ActivityScenario
import androidx.test.espresso.Espresso.onView
import androidx.test.espresso.action.ViewActions.click
import androidx.test.espresso.assertion.ViewAssertions.doesNotExist
import androidx.test.espresso.assertion.ViewAssertions.matches
import androidx.test.espresso.intent.Intents
import androidx.test.espresso.intent.Intents.intended
import androidx.test.espresso.intent.Intents.intending
import androidx.test.espresso.intent.matcher.IntentMatchers.hasAction
import androidx.test.espresso.intent.matcher.IntentMatchers.hasExtra
import androidx.test.espresso.intent.matcher.IntentMatchers.isInternal
import androidx.test.espresso.matcher.RootMatchers.isDialog
import androidx.test.espresso.matcher.ViewMatchers.isDisplayed
import androidx.test.espresso.matcher.ViewMatchers.withText
import androidx.test.ext.junit.runners.AndroidJUnit4
import org.hamcrest.Matchers.allOf
import org.hamcrest.Matchers.hasItemInArray
import org.hamcrest.Matchers.not
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import org.junit.runner.RunWith
import java.io.File

/** Cámara, galería y documentos (decisión D4) con los formularios reales de la SPA. */
@RunWith(AndroidJUnit4::class)
class ArchivosTest {

    private val contexto get() = U.instrumentacion.targetContext

    @Before fun preparar() {
        U.borrarCookies()
        Intents.init()
        intending(not(isInternal())).respondWith(ActivityResult(Activity.RESULT_CANCELED, null))
    }

    @After fun liberar() = Intents.release()

    private fun jpeg(destino: java.io.OutputStream) {
        // 320×240: la SPA exige entre 64×64 y 4096×4096 px (validación original de «Mi perfil»).
        Bitmap.createBitmap(320, 240, Bitmap.Config.ARGB_8888).apply { eraseColor(Color.rgb(10, 122, 61)) }
            .compress(Bitmap.CompressFormat.JPEG, 90, destino)
    }

    private fun abrirSelectorDePerfil(e: ActivityScenario<MainActivity>) {
        U.tocar(e, "[...document.querySelectorAll('button')].find(b => /foto/i.test(b.textContent) && b.offsetParent)")
        onView(withText("Adjuntar")).inRoot(isDialog()).check(matches(isDisplayed()))
    }

    private fun archivosDelInput(e: ActivityScenario<MainActivity>) =
        U.js(e, "(function(){var f=document.querySelector('input[type=file]').files;return f.length?f.length+'|'+f[0].name+'|'+f[0].size:'0'})()")

    /** Lo que ve el usuario: «nombre · tamaño» bajo la vista previa de «Mi perfil». */
    private fun archivoEnVistaPrevia(e: ActivityScenario<MainActivity>): String? =
        U.js(e, "(function(){var i=document.querySelector('.perfil__archivo-info');return i?i.textContent.trim():null})()")

    @Test fun foto_de_perfil_con_la_camara() {
        intending(hasAction(MediaStore.ACTION_IMAGE_CAPTURE)).respondWithFunction { intent ->
            // La «cámara» escribe la foto en la URI de FileProvider que entregó la app.
            @Suppress("DEPRECATION")
            val salida = intent.getParcelableExtra<Uri>(MediaStore.EXTRA_OUTPUT)!!
            contexto.contentResolver.openOutputStream(salida)!!.use(::jpeg)
            ActivityResult(Activity.RESULT_OK, null)
        }
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            U.cargar(e, "/perfil")
            abrirSelectorDePerfil(e)
            // Campo solo de imágenes: cámara y galería, sin «documento».
            onView(withText("Tomar fotografía")).inRoot(isDialog()).check(matches(isDisplayed()))
            onView(withText("Seleccionar desde galería")).inRoot(isDialog()).check(matches(isDisplayed()))
            onView(withText("Cancelar")).inRoot(isDialog()).check(matches(isDisplayed()))
            onView(withText("Seleccionar documento")).check(doesNotExist())

            onView(withText("Tomar fotografía")).inRoot(isDialog()).perform(click())
            U.esperar("la foto llega al formulario (vista previa de la SPA)") { archivoEnVistaPrevia(e)?.contains(".jpg") == true }
            val info = archivoEnVistaPrevia(e)!!
            assertTrue(info, info.startsWith("foto-") && info.contains(" · "))
            intended(allOf(hasAction(MediaStore.ACTION_IMAGE_CAPTURE), hasExtra(org.hamcrest.Matchers.equalTo(MediaStore.EXTRA_OUTPUT), org.hamcrest.Matchers.anything())))
            // La SPA muestra la vista previa con el nombre del archivo (flujo original intacto).
            U.esperar("vista previa en la SPA") { U.js(e, "document.body.innerText.includes('Guardar fotografía')") == "true" }
        }
    }

    @Test fun foto_de_perfil_desde_la_galeria() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            U.cargar(e, "/perfil")
            // La imagen «de la galería» se crea DESPUÉS del arranque: al iniciar, la app borra a
            // propósito los temporales de cámara de sesiones anteriores (SelectorArchivos.limpiarTemporales).
            val imagen = File(File(contexto.cacheDir, "camara").apply { mkdirs() }, "galeria-prueba.jpg")
            imagen.outputStream().use(::jpeg)
            val uri = FileProvider.getUriForFile(contexto, "${contexto.packageName}.archivos", imagen)
            intending(hasAction(MediaStore.ACTION_PICK_IMAGES)).respondWith(ActivityResult(Activity.RESULT_OK, Intent().setData(uri)))
            abrirSelectorDePerfil(e)
            onView(withText("Seleccionar desde galería")).inRoot(isDialog()).perform(click())
            U.esperar("la imagen llega al formulario (vista previa de la SPA)") { archivoEnVistaPrevia(e)?.contains("galeria-prueba.jpg") == true }
            intended(hasAction(MediaStore.ACTION_PICK_IMAGES))
        }
    }

    @Test fun cancelar_no_bloquea_el_campo() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            U.cargar(e, "/perfil")
            abrirSelectorDePerfil(e)
            onView(withText("Cancelar")).inRoot(isDialog()).perform(click())
            SystemClock.sleep(800)
            assertEquals("0", archivosDelInput(e))
            // El campo sigue funcionando: se puede volver a abrir el selector.
            abrirSelectorDePerfil(e)
            onView(withText("Cancelar")).inRoot(isDialog()).perform(click())
        }
    }

    @Test fun evidencia_de_incidente_ofrece_camara_galeria_y_documento() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            U.cargar(e, "/incidentes")
            U.js(e, "[...document.querySelectorAll('button')].find(b=>b.textContent.includes('Reportar incidente')).click(); 'ok'")
            U.esperar("modal de incidente") { U.js(e, "!!document.querySelector('input[type=file]')") == "true" }
            SystemClock.sleep(600)
            U.tocar(e, "document.querySelector('input[type=file]')")
            onView(withText("Tomar fotografía")).inRoot(isDialog()).check(matches(isDisplayed()))
            onView(withText("Seleccionar desde galería")).inRoot(isDialog()).check(matches(isDisplayed()))
            onView(withText("Seleccionar documento")).inRoot(isDialog()).check(matches(isDisplayed()))
            onView(withText("Seleccionar documento")).inRoot(isDialog()).perform(click())
            // Documentos con los tipos del accept (imágenes, PDF y MP4 de la evidencia).
            intended(allOf(hasAction(Intent.ACTION_OPEN_DOCUMENT), hasExtra(org.hamcrest.Matchers.equalTo(Intent.EXTRA_MIME_TYPES), hasItemInArray("application/pdf"))))
        }
    }

    @Test fun documentos_abre_directamente_el_selector_del_sistema() {
        U.lanzar().use { e ->
            U.iniciarSesion(e)
            U.cargar(e, "/documentos")
            U.js(e, "[...document.querySelectorAll('button')].find(b=>b.textContent.includes('Subir documento')).click(); 'ok'")
            U.esperar("modal de documento") { U.js(e, "!!document.querySelector('input[type=file]')") == "true" }
            SystemClock.sleep(600)
            U.tocar(e, "document.querySelector('input[type=file]')")
            SystemClock.sleep(1000)
            // Campo solo de documentos: sin diálogo de cámara/galería.
            onView(withText("Tomar fotografía")).check(doesNotExist())
            intended(
                allOf(
                    hasAction(Intent.ACTION_OPEN_DOCUMENT),
                    hasExtra(org.hamcrest.Matchers.equalTo(Intent.EXTRA_MIME_TYPES), hasItemInArray("application/vnd.openxmlformats-officedocument.spreadsheetml.sheet")),
                ),
            )
        }
    }
}
