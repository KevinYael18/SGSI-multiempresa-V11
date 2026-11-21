package com.uptex.sgsi.descargas

import java.net.URI
import java.net.URLDecoder
import java.nio.charset.StandardCharsets
import java.util.Locale

/**
 * Obtiene un nombre de archivo SEGURO a partir de Content-Disposition o de la URL.
 * Elimina rutas (../), separadores, caracteres de control y reservados.
 */
object NombreArchivo {

    private const val MAXIMO = 120
    private const val POR_DEFECTO = "descarga"

    private val EXTENSION_POR_MIME = mapOf(
        "application/pdf" to "pdf",
        "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" to "xlsx",
        "application/vnd.ms-excel" to "xls",
        "application/vnd.openxmlformats-officedocument.wordprocessingml.document" to "docx",
        "application/msword" to "doc",
        "text/csv" to "csv",
        "text/plain" to "txt",
        "image/jpeg" to "jpg",
        "image/png" to "png",
        "image/webp" to "webp",
        "video/mp4" to "mp4",
        "application/json" to "json",
    )

    fun desde(contentDisposition: String?, url: String?, mime: String?): String {
        val crudo = deContentDisposition(contentDisposition) ?: deUrl(url) ?: POR_DEFECTO
        var nombre = sanear(crudo)
        if (nombre.isEmpty()) nombre = POR_DEFECTO
        val extension = EXTENSION_POR_MIME[mime?.substringBefore(';')?.trim()?.lowercase(Locale.ROOT)]
        if (extension != null && !nombre.contains('.')) nombre = "$nombre.$extension"
        return recortar(nombre)
    }

    fun mimeLimpio(contentType: String?): String =
        contentType?.substringBefore(';')?.trim()?.lowercase(Locale.ROOT)?.takeIf { it.contains('/') }
            ?: "application/octet-stream"

    internal fun deContentDisposition(valor: String?): String? {
        if (valor.isNullOrBlank()) return null
        // RFC 6266 / 5987: filename*=UTF-8''nombre%20codificado tiene prioridad.
        Regex("""filename\*\s*=\s*([^';]*)'[^']*'([^;]+)""", RegexOption.IGNORE_CASE).find(valor)?.let { m ->
            val charset = m.groupValues[1].ifBlank { "UTF-8" }
            return runCatching { URLDecoder.decode(m.groupValues[2].trim().replace("+", "%2B"), charset) }.getOrNull()
        }
        Regex("""filename\s*=\s*"((?:[^"\\]|\\.)*)"""", RegexOption.IGNORE_CASE).find(valor)?.let {
            return it.groupValues[1].replace("\\\"", "\"")
        }
        Regex("""filename\s*=\s*([^;]+)""", RegexOption.IGNORE_CASE).find(valor)?.let {
            return it.groupValues[1].trim()
        }
        return null
    }

    internal fun deUrl(url: String?): String? {
        val ruta = runCatching { URI(url ?: return null).rawPath }.getOrNull() ?: return null
        val ultimo = ruta.substringAfterLast('/').ifBlank { return null }
        return runCatching { URLDecoder.decode(ultimo.replace("+", "%2B"), StandardCharsets.UTF_8.name()) }.getOrNull()
    }

    internal fun sanear(nombre: String): String {
        // Solo el último segmento: neutraliza «../», rutas absolutas y separadores de Windows.
        val base = nombre.substringAfterLast('/').substringAfterLast('\\')
        val limpio = buildString {
            for (c in base) {
                when {
                    c.isISOControl() -> Unit
                    c in "<>:\"|?*" -> append('_')
                    else -> append(c)
                }
            }
        }
        return limpio.trim().trim('.', ' ')
    }

    private fun recortar(nombre: String): String {
        if (nombre.length <= MAXIMO) return nombre
        val punto = nombre.lastIndexOf('.')
        val ext = if (punto > 0 && nombre.length - punto <= 10) nombre.substring(punto) else ""
        return nombre.take(MAXIMO - ext.length) + ext
    }
}
