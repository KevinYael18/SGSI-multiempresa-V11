package com.uptex.sgsi.descargas

import com.uptex.sgsi.config.Origen
import java.io.IOException
import java.io.InputStream
import java.io.OutputStream
import java.net.HttpURLConnection
import java.net.URI
import java.net.URL

/** Datos conocidos al recibir la respuesta (antes de copiar el contenido). */
data class Metadatos(val nombre: String, val mime: String, val totalBytes: Long?)

/** Dónde se escribe el archivo (MediaStore en Android; memoria en las pruebas). */
interface Destino {
    fun abrir(meta: Metadatos): OutputStream
    /** El archivo quedó completo: hacerlo visible. */
    fun confirmar()
    /** Error o cancelación: no dejar archivos a medias. */
    fun descartar()
}

sealed class Resultado {
    data class Exito(val meta: Metadatos, val bytes: Long) : Resultado()
    data class Fallo(val motivo: Motivo, val codigoHttp: Int? = null) : Resultado()
}

enum class Motivo {
    URL_NO_AUTORIZADA, REDIRECCION_EXTERNA, DEMASIADAS_REDIRECCIONES,
    SESION_EXPIRADA, SIN_PERMISO, NO_ENCONTRADO, ERROR_SERVIDOR, RESPUESTA_INESPERADA,
    DEMASIADO_GRANDE, INTERRUMPIDA, CANCELADA, SIN_ESPACIO,
}

/**
 * Descarga autenticada DENTRO del proceso de la app (decisión D2):
 *  - la cookie de sesión se lee en memoria y se envía SOLO al origen autorizado;
 *  - las redirecciones se siguen a mano y solo dentro de ese origen;
 *  - nunca se escribe la cookie en disco, en logs ni en servicios del sistema.
 */
class DescargaHttp(
    private val autorizado: Origen,
    private val maxBytes: Long = 100L * 1024 * 1024,
    private val tiempoConexionMs: Int = 15_000,
    private val tiempoLecturaMs: Int = 60_000,
    private val abrirConexion: (URL) -> HttpURLConnection = { it.openConnection() as HttpURLConnection },
) {

    /**
     * @param referer página del WebView desde la que se pidió la descarga. Laravel Sanctum
     *   (modo SPA, `statefulApi`) solo carga la sesión si la petición trae Referer/Origin de un
     *   dominio autorizado, igual que hace el navegador. Solo se envía si es del MISMO origen.
     */
    fun ejecutar(
        url: String,
        cookie: String?,
        userAgent: String,
        destino: Destino,
        progreso: (descargados: Long, total: Long?) -> Unit,
        cancelado: () -> Boolean,
        referer: String? = null,
    ): Resultado {
        if (Origen.de(url) != autorizado) return Resultado.Fallo(Motivo.URL_NO_AUTORIZADA)
        val refererSeguro = referer?.takeIf { Origen.de(it) == autorizado } ?: "${autorizado.base()}/"

        var actual = url
        var conexion: HttpURLConnection? = null
        try {
            repeat(MAX_REDIRECCIONES + 1) {
                conexion?.disconnect()
                val c = abrirConexion(URL(actual)).apply {
                    instanceFollowRedirects = false
                    connectTimeout = tiempoConexionMs
                    readTimeout = tiempoLecturaMs
                    useCaches = false
                    setRequestProperty("User-Agent", userAgent)
                    setRequestProperty("Accept", "*/*")
                    setRequestProperty("Referer", refererSeguro)
                    if (!cookie.isNullOrEmpty()) setRequestProperty("Cookie", cookie)
                }
                conexion = c
                if (cancelado()) return Resultado.Fallo(Motivo.CANCELADA)
                val codigo = c.responseCode
                if (codigo in 300..399) {
                    val ubicacion = c.getHeaderField("Location") ?: return Resultado.Fallo(Motivo.RESPUESTA_INESPERADA, codigo)
                    val siguiente = runCatching { URI(actual).resolve(ubicacion).toString() }.getOrNull()
                        ?: return Resultado.Fallo(Motivo.RESPUESTA_INESPERADA, codigo)
                    if (Origen.de(siguiente) != autorizado) return Resultado.Fallo(Motivo.REDIRECCION_EXTERNA, codigo)
                    actual = siguiente
                    return@repeat
                }
                motivoPorCodigo(codigo)?.let { return Resultado.Fallo(it, codigo) }
                return copiar(c, actual, destino, progreso, cancelado)
            }
            return Resultado.Fallo(Motivo.DEMASIADAS_REDIRECCIONES)
        } catch (e: IOException) {
            return Resultado.Fallo(if (cancelado()) Motivo.CANCELADA else Motivo.INTERRUMPIDA)
        } finally {
            conexion?.disconnect()
        }
    }

    private fun copiar(
        c: HttpURLConnection,
        url: String,
        destino: Destino,
        progreso: (Long, Long?) -> Unit,
        cancelado: () -> Boolean,
    ): Resultado {
        val total = c.contentLengthLong.takeIf { it >= 0 }
        if (total != null && total > maxBytes) return Resultado.Fallo(Motivo.DEMASIADO_GRANDE)
        val mime = NombreArchivo.mimeLimpio(c.contentType)
        val meta = Metadatos(NombreArchivo.desde(c.getHeaderField("Content-Disposition"), url, mime), mime, total)

        var abierto = false
        var completo = false
        try {
            var copiados: Long? = null
            c.inputStream.use { entrada ->
                destino.abrir(meta).use { salida ->
                    abierto = true
                    copiados = transferir(entrada, salida, total, progreso, cancelado)
                    salida.flush()
                }
            }
            val bytes = copiados ?: return Resultado.Fallo(Motivo.CANCELADA)
            if (bytes < 0) return Resultado.Fallo(Motivo.DEMASIADO_GRANDE)
            if (total != null && bytes != total) return Resultado.Fallo(Motivo.INTERRUMPIDA)
            // Se confirma con el flujo YA cerrado: el archivo solo se publica completo.
            destino.confirmar()
            completo = true
            return Resultado.Exito(meta, bytes)
        } catch (e: IOException) {
            val sinEspacio = e.message?.contains("ENOSPC") == true || e.message?.contains("No space", ignoreCase = true) == true
            return Resultado.Fallo(
                when {
                    cancelado() -> Motivo.CANCELADA
                    sinEspacio -> Motivo.SIN_ESPACIO
                    else -> Motivo.INTERRUMPIDA
                },
            )
        } finally {
            if (abierto && !completo) runCatching { destino.descartar() }
        }
    }

    /** Bytes copiados; null si se canceló; -1 si superó el máximo. */
    private fun transferir(
        entrada: InputStream,
        salida: OutputStream,
        total: Long?,
        progreso: (Long, Long?) -> Unit,
        cancelado: () -> Boolean,
    ): Long? {
        val buffer = ByteArray(64 * 1024)
        var copiados = 0L
        var ultimoAviso = 0L
        while (true) {
            if (cancelado()) return null
            val leidos = entrada.read(buffer)
            if (leidos < 0) break
            copiados += leidos
            if (copiados > maxBytes) return -1
            salida.write(buffer, 0, leidos)
            if (copiados - ultimoAviso >= 128 * 1024) {
                ultimoAviso = copiados
                progreso(copiados, total)
            }
        }
        progreso(copiados, total)
        return copiados
    }

    private fun motivoPorCodigo(codigo: Int): Motivo? = when (codigo) {
        200 -> null
        401, 419 -> Motivo.SESION_EXPIRADA
        403 -> Motivo.SIN_PERMISO
        404 -> Motivo.NO_ENCONTRADO
        in 500..599 -> Motivo.ERROR_SERVIDOR
        else -> Motivo.RESPUESTA_INESPERADA
    }

    private companion object {
        const val MAX_REDIRECCIONES = 5
    }
}
