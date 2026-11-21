package com.uptex.sgsi.descargas

import android.content.ActivityNotFoundException
import android.content.ClipData
import android.content.ContentValues
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Environment
import android.os.Handler
import android.os.Looper
import android.provider.MediaStore
import android.text.format.Formatter
import android.view.View
import android.webkit.CookieManager
import android.widget.TextView
import com.google.android.material.button.MaterialButton
import com.google.android.material.progressindicator.LinearProgressIndicator
import com.google.android.material.snackbar.Snackbar
import com.uptex.sgsi.R
import com.uptex.sgsi.config.Origen
import java.io.OutputStream
import java.util.concurrent.ExecutorService
import java.util.concurrent.Executors

/**
 * Descargas autenticadas (decisión D2) con panel de progreso, nombre y tamaño,
 * y acciones Abrir / Compartir / Reintentar / Cancelar.
 *
 * Los archivos se guardan en Descargas/SGSI UPTex mediante MediaStore (Android 10+,
 * sin permisos de almacenamiento). La cookie de sesión solo vive en memoria durante
 * la petición y solo se envía al origen autorizado (ver DescargaHttp).
 */
class GestorDescargas(
    private val contexto: Context,
    private val origen: Origen,
    private val panel: View,
    private val userAgent: () -> String,
    /** URL actual del WebView (Referer que exige Sanctum en modo SPA). */
    private val paginaActual: () -> String?,
    /** E5: margen inferior (px) para no tapar la barra de navegación inferior de la SPA. */
    private val margenInferior: () -> Int = { 0 },
) {

    enum class Estado { INACTIVO, DESCARGANDO, COMPLETADA, FALLIDA }

    data class Archivo(val uri: Uri, val nombre: String, val mime: String, val bytes: Long)

    private val principal = Handler(Looper.getMainLooper())
    private val hilo: ExecutorService = Executors.newSingleThreadExecutor()

    private val nombre: TextView = panel.findViewById(R.id.descarga_nombre)
    private val detalle: TextView = panel.findViewById(R.id.descarga_detalle)
    private val barra: LinearProgressIndicator = panel.findViewById(R.id.descarga_progreso)
    private val btnCancelar: MaterialButton = panel.findViewById(R.id.descarga_cancelar)
    private val btnAbrir: MaterialButton = panel.findViewById(R.id.descarga_abrir)
    private val btnCompartir: MaterialButton = panel.findViewById(R.id.descarga_compartir)
    private val btnReintentar: MaterialButton = panel.findViewById(R.id.descarga_reintentar)
    private val btnCerrar: MaterialButton = panel.findViewById(R.id.descarga_cerrar)

    @Volatile private var cancelada = false
    private var ultimaUrl: String? = null

    /** Visibles para las pruebas instrumentadas. */
    @Volatile var estado: Estado = Estado.INACTIVO
        private set
    @Volatile var ultimoArchivo: Archivo? = null
        private set
    @Volatile var ultimoMotivo: Motivo? = null
        private set

    init {
        btnCancelar.setOnClickListener { cancelada = true }
        btnCerrar.setOnClickListener { ocultar() }
        btnReintentar.setOnClickListener { ultimaUrl?.let(::iniciar) }
        btnAbrir.setOnClickListener { ultimoArchivo?.let(::abrir) }
        btnCompartir.setOnClickListener { ultimoArchivo?.let(::compartir) }
    }

    fun iniciar(url: String) {
        if (estado == Estado.DESCARGANDO) {
            Snackbar.make(panel, R.string.descarga_en_curso, Snackbar.LENGTH_SHORT).show()
            return
        }
        ultimaUrl = url
        cancelada = false
        estado = Estado.DESCARGANDO
        ultimoArchivo = null
        ultimoMotivo = null
        mostrarProgreso(contexto.getString(R.string.descarga_preparando), 0, null)

        // Se lee en el hilo principal (CookieManager) y solo vive en esta petición.
        val cookie = CookieManager.getInstance().getCookie(url)
        val ua = userAgent()
        val referer = paginaActual()
        var nombreActual = contexto.getString(R.string.descarga_preparando)
        val destino = DestinoMediaStore(contexto) { nombreActual = it }

        hilo.execute {
            val resultado = DescargaHttp(origen).ejecutar(
                url = url,
                cookie = cookie,
                userAgent = ua,
                destino = destino,
                progreso = { bytes, total -> principal.post { mostrarProgreso(nombreActual, bytes, total) } },
                cancelado = { cancelada },
                referer = referer,
            )
            principal.post {
                when (resultado) {
                    is Resultado.Exito -> {
                        val uri = destino.uri ?: return@post
                        val archivo = Archivo(uri, destino.nombreFinal ?: resultado.meta.nombre, resultado.meta.mime, resultado.bytes)
                        ultimoArchivo = archivo
                        estado = Estado.COMPLETADA
                        mostrarExito(archivo)
                    }
                    is Resultado.Fallo -> {
                        ultimoMotivo = resultado.motivo
                        estado = Estado.FALLIDA
                        if (resultado.motivo == Motivo.CANCELADA) ocultar() else mostrarError(nombreActual, resultado)
                    }
                }
            }
        }
    }

    fun cerrar() {
        cancelada = true
        hilo.shutdownNow()
    }

    // ---------------------------------------------------------------- UI

    /** E5: coloca el panel por encima de la barra inferior de la SPA cuando está presente. */
    private fun posicionar() {
        val params = panel.layoutParams as? android.view.ViewGroup.MarginLayoutParams ?: return
        val margen = margenInferior()
        if (params.bottomMargin != margen) {
            params.bottomMargin = margen
            panel.layoutParams = params
        }
    }

    private fun mostrarProgreso(titulo: String, bytes: Long, total: Long?) {
        posicionar()
        panel.visibility = View.VISIBLE
        nombre.text = titulo
        if (total != null && total > 0) {
            barra.isIndeterminate = false
            barra.setProgressCompat(((bytes * 100) / total).toInt().coerceIn(0, 100), true)
            detalle.text = contexto.getString(R.string.descarga_progreso_de, tamano(bytes), tamano(total))
        } else {
            barra.isIndeterminate = true
            detalle.text = if (bytes > 0) contexto.getString(R.string.descarga_progreso, tamano(bytes)) else ""
        }
        barra.visibility = View.VISIBLE
        botones(cancelar = true)
    }

    private fun mostrarExito(archivo: Archivo) {
        posicionar()
        panel.visibility = View.VISIBLE
        nombre.text = archivo.nombre
        detalle.text = contexto.getString(R.string.descarga_completada, tamano(archivo.bytes))
        barra.visibility = View.GONE
        botones(abrir = true, compartir = true, cerrar = true)
    }

    private fun mostrarError(titulo: String, fallo: Resultado.Fallo) {
        posicionar()
        panel.visibility = View.VISIBLE
        nombre.text = titulo
        detalle.text = contexto.getString(R.string.descarga_error, mensaje(fallo))
        barra.visibility = View.GONE
        val reintentable = fallo.motivo in setOf(Motivo.INTERRUMPIDA, Motivo.ERROR_SERVIDOR, Motivo.SIN_ESPACIO)
        botones(reintentar = reintentable, cerrar = true)
    }

    private fun ocultar() {
        panel.visibility = View.GONE
        if (estado != Estado.DESCARGANDO) estado = Estado.INACTIVO
    }

    private fun botones(
        cancelar: Boolean = false, abrir: Boolean = false, compartir: Boolean = false,
        reintentar: Boolean = false, cerrar: Boolean = false,
    ) {
        btnCancelar.visibility = if (cancelar) View.VISIBLE else View.GONE
        btnAbrir.visibility = if (abrir) View.VISIBLE else View.GONE
        btnCompartir.visibility = if (compartir) View.VISIBLE else View.GONE
        btnReintentar.visibility = if (reintentar) View.VISIBLE else View.GONE
        btnCerrar.visibility = if (cerrar) View.VISIBLE else View.GONE
    }

    private fun tamano(bytes: Long): String = Formatter.formatShortFileSize(contexto, bytes)

    private fun mensaje(fallo: Resultado.Fallo): String = contexto.getString(
        when (fallo.motivo) {
            Motivo.SESION_EXPIRADA -> R.string.descarga_motivo_sesion
            Motivo.SIN_PERMISO -> R.string.descarga_motivo_permiso
            Motivo.NO_ENCONTRADO -> R.string.descarga_motivo_no_encontrado
            Motivo.ERROR_SERVIDOR -> R.string.descarga_motivo_servidor
            Motivo.DEMASIADO_GRANDE -> R.string.descarga_motivo_grande
            Motivo.INTERRUMPIDA -> R.string.descarga_motivo_interrumpida
            Motivo.SIN_ESPACIO -> R.string.descarga_motivo_espacio
            Motivo.URL_NO_AUTORIZADA, Motivo.REDIRECCION_EXTERNA -> R.string.descarga_motivo_no_autorizada
            else -> R.string.descarga_motivo_inesperado
        },
    )

    // ------------------------------------------------- Abrir y compartir

    private fun abrir(archivo: Archivo) {
        val intent = Intent(Intent.ACTION_VIEW)
            .setDataAndType(archivo.uri, archivo.mime)
            .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_ACTIVITY_NEW_TASK)
        try {
            contexto.startActivity(intent)
        } catch (e: ActivityNotFoundException) {
            Snackbar.make(panel, R.string.descarga_sin_app, Snackbar.LENGTH_LONG).show()
        }
    }

    private fun compartir(archivo: Archivo) {
        val enviar = Intent(Intent.ACTION_SEND)
            .setType(archivo.mime)
            .putExtra(Intent.EXTRA_STREAM, archivo.uri)
            .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
        // ClipData garantiza que el permiso de lectura llegue a través del selector.
        enviar.clipData = ClipData.newRawUri(archivo.nombre, archivo.uri)
        val selector = Intent.createChooser(enviar, contexto.getString(R.string.descarga_compartir_titulo))
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        contexto.startActivity(selector)
    }
}

/** Escribe en Descargas/SGSI UPTex; el archivo permanece oculto (IS_PENDING) hasta estar completo. */
private class DestinoMediaStore(
    private val contexto: Context,
    private val alConocerNombre: (String) -> Unit,
) : Destino {

    var uri: Uri? = null
        private set
    var nombreFinal: String? = null
        private set

    override fun abrir(meta: Metadatos): OutputStream {
        alConocerNombre(meta.nombre)
        val valores = ContentValues().apply {
            put(MediaStore.Downloads.DISPLAY_NAME, meta.nombre)
            put(MediaStore.Downloads.MIME_TYPE, meta.mime)
            put(MediaStore.Downloads.RELATIVE_PATH, "${Environment.DIRECTORY_DOWNLOADS}/SGSI UPTex")
            put(MediaStore.Downloads.IS_PENDING, 1)
        }
        val resolver = contexto.contentResolver
        val nuevo = resolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, valores)
            ?: throw java.io.IOException("MediaStore no creó el archivo")
        uri = nuevo
        return resolver.openOutputStream(nuevo) ?: throw java.io.IOException("No se pudo abrir el archivo")
    }

    override fun confirmar() {
        val actual = uri ?: return
        val resolver = contexto.contentResolver
        resolver.update(actual, ContentValues().apply { put(MediaStore.Downloads.IS_PENDING, 0) }, null, null)
        // MediaStore puede renombrar («archivo (1).pdf») si ya existe uno igual.
        resolver.query(actual, arrayOf(MediaStore.Downloads.DISPLAY_NAME), null, null, null)?.use {
            if (it.moveToFirst()) nombreFinal = it.getString(0)
        }
    }

    override fun descartar() {
        uri?.let { contexto.contentResolver.delete(it, null, null) }
        uri = null
    }
}
