package com.uptex.sgsi.archivos

import java.util.Locale

/**
 * Traduce el atributo `accept` de un <input type="file"> de la SPA a tipos MIME
 * para los selectores nativos. Kotlin puro (probado en JVM).
 */
data class TiposAceptados(val mimes: List<String>) {

    /** El campo admite imágenes → se ofrece «Tomar fotografía» y «Galería». */
    val admiteImagenes: Boolean get() = mimes.isEmpty() || mimes.any { it.startsWith("image/") }
    val admiteVideo: Boolean get() = mimes.any { it.startsWith("video/") }
    /** El campo admite además documentos (PDF, Office…) → se ofrece «Seleccionar archivo». */
    val admiteDocumentos: Boolean get() = mimes.isEmpty() || mimes.any { !it.startsWith("image/") && !it.startsWith("video/") }

    /** Tipos para ACTION_OPEN_DOCUMENT (cualquier tipo si el campo no restringe). */
    val paraDocumentos: Array<String> get() = if (mimes.isEmpty()) arrayOf("*/*") else mimes.toTypedArray()

    companion object {
        private val POR_EXTENSION = mapOf(
            "jpg" to "image/jpeg", "jpeg" to "image/jpeg", "png" to "image/png", "webp" to "image/webp",
            "gif" to "image/gif", "heic" to "image/heic", "heif" to "image/heif",
            "pdf" to "application/pdf",
            "doc" to "application/msword",
            "docx" to "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
            "xls" to "application/vnd.ms-excel",
            "xlsx" to "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
            "xlsm" to "application/vnd.ms-excel.sheet.macroEnabled.12",
            "csv" to "text/csv", "txt" to "text/plain", "md" to "text/markdown",
            "mp4" to "video/mp4",
        )

        fun de(accept: Array<String>?): TiposAceptados {
            val mimes = linkedSetOf<String>()
            accept.orEmpty()
                .flatMap { it.split(',') }
                .map { it.trim().lowercase(Locale.ROOT) }
                .filter { it.isNotEmpty() }
                .forEach { tipo ->
                    when {
                        tipo.startsWith(".") -> POR_EXTENSION[tipo.drop(1)]?.let(mimes::add)
                        tipo.contains('/') -> mimes.add(tipo)
                    }
                }
            // Algunos proveedores reportan CSV/Markdown como text/plain o comma-separated-values.
            if ("text/csv" in mimes) mimes.add("text/comma-separated-values")
            return TiposAceptados(mimes.toList())
        }
    }
}
