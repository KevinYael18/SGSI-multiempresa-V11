package com.uptex.sgsi.archivos

import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.provider.MediaStore
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.FileProvider
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.uptex.sgsi.R
import java.io.File

/**
 * Selector nativo para los <input type="file"> de la SPA (decisión D4):
 *  - Campos con imágenes: «Tomar fotografía» · «Seleccionar desde galería» · (documento) · «Cancelar».
 *  - Campos solo de documentos: selector de documentos del sistema con los tipos del `accept`.
 *
 * Sin permisos: la cámara se usa con la app de cámara del sistema (ACTION_IMAGE_CAPTURE,
 * no requiere CAMERA si la app no lo declara), la galería con el Photo Picker y los
 * documentos con ACTION_OPEN_DOCUMENT.
 *
 * Debe crearse en onCreate (registra los ActivityResultLaunchers).
 */
class SelectorArchivos(private val actividad: AppCompatActivity) {

    private var pendiente: ValueCallback<Array<Uri>>? = null
    private var fotoEnCurso: File? = null

    private val galeriaUna = actividad.registerForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri ->
        entregar(uri?.let { arrayOf(it) })
    }
    private val galeriaVarias = actividad.registerForActivityResult(ActivityResultContracts.PickMultipleVisualMedia()) { uris ->
        entregar(uris.takeIf { it.isNotEmpty() }?.toTypedArray())
    }
    private val documentoUno = actividad.registerForActivityResult(ActivityResultContracts.OpenDocument()) { uri ->
        entregar(uri?.let { arrayOf(it) })
    }
    private val documentosVarios = actividad.registerForActivityResult(ActivityResultContracts.OpenMultipleDocuments()) { uris ->
        entregar(uris.takeIf { it.isNotEmpty() }?.toTypedArray())
    }
    private val camara = actividad.registerForActivityResult(ActivityResultContracts.TakePicture()) { ok ->
        val archivo = fotoEnCurso
        fotoEnCurso = null
        if (ok && archivo != null && archivo.length() > 0) {
            entregar(arrayOf(uriDe(archivo)))
        } else {
            archivo?.delete()
            entregar(null)
        }
    }

    fun abrir(callback: ValueCallback<Array<Uri>>, params: WebChromeClient.FileChooserParams) {
        // Si quedó una selección anterior sin responder, se cierra para no bloquear ese campo.
        pendiente?.onReceiveValue(null)
        pendiente = callback

        val tipos = TiposAceptados.de(params.acceptTypes)
        val varios = params.mode == WebChromeClient.FileChooserParams.MODE_OPEN_MULTIPLE

        if (!tipos.admiteImagenes) {
            lanzarDocumentos(tipos, varios)
            return
        }

        val opciones = mutableListOf<Pair<String, () -> Unit>>()
        if (hayCamara()) opciones += actividad.getString(R.string.selector_tomar_foto) to { lanzarCamara() }
        opciones += actividad.getString(R.string.selector_galeria) to { lanzarGaleria(tipos, varios) }
        if (tipos.admiteDocumentos) opciones += actividad.getString(R.string.selector_documento) to { lanzarDocumentos(tipos, varios) }

        var elegido = false
        MaterialAlertDialogBuilder(actividad)
            .setTitle(R.string.selector_titulo)
            .setItems(opciones.map { it.first }.toTypedArray()) { _, i -> elegido = true; opciones[i].second() }
            .setNegativeButton(R.string.cancelar, null)
            .setOnDismissListener { if (!elegido) entregar(null) }
            .show()
    }

    /** Borra las fotos temporales de sesiones anteriores (solo viven en la caché privada). */
    fun limpiarTemporales() {
        directorioCamara().listFiles()?.forEach { it.delete() }
    }

    private fun lanzarGaleria(tipos: TiposAceptados, varios: Boolean) {
        val tipo = if (tipos.admiteVideo) {
            ActivityResultContracts.PickVisualMedia.ImageAndVideo
        } else {
            ActivityResultContracts.PickVisualMedia.ImageOnly
        }
        val solicitud = PickVisualMediaRequest.Builder().setMediaType(tipo).build()
        if (varios) galeriaVarias.launch(solicitud) else galeriaUna.launch(solicitud)
    }

    private fun lanzarDocumentos(tipos: TiposAceptados, varios: Boolean) {
        try {
            if (varios) documentosVarios.launch(tipos.paraDocumentos) else documentoUno.launch(tipos.paraDocumentos)
        } catch (e: android.content.ActivityNotFoundException) {
            entregar(null)
        }
    }

    private fun lanzarCamara() {
        val archivo = File.createTempFile("foto-", ".jpg", directorioCamara())
        fotoEnCurso = archivo
        try {
            camara.launch(uriDe(archivo))
        } catch (e: android.content.ActivityNotFoundException) {
            archivo.delete()
            fotoEnCurso = null
            entregar(null)
        }
    }

    private fun hayCamara(): Boolean {
        val pm = actividad.packageManager
        if (!pm.hasSystemFeature(PackageManager.FEATURE_CAMERA_ANY)) return false
        return Intent(MediaStore.ACTION_IMAGE_CAPTURE).resolveActivity(pm) != null
    }

    private fun directorioCamara(): File = File(actividad.cacheDir, "camara").apply { mkdirs() }

    private fun uriDe(archivo: File): Uri =
        FileProvider.getUriForFile(actividad, "${actividad.packageName}.archivos", archivo)

    private fun entregar(uris: Array<Uri>?) {
        val callback = pendiente ?: return
        pendiente = null
        callback.onReceiveValue(uris)
    }
}
