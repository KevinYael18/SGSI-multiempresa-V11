package com.uptex.sgsi.web

import com.uptex.sgsi.config.Origen
import java.net.URI
import java.util.Locale

/**
 * Decide qué hacer con cada navegación del WebView. Kotlin puro (probado en JVM).
 *
 *  - INTERNA:  mismo origen autorizado → se carga en el WebView.
 *  - DESCARGA: mismo origen y ruta /api/... → la app la descarga (una sola petición;
 *              ninguna respuesta de la API se muestra como página).
 *  - EXTERNA:  otro sitio http(s) → navegador del sistema, sin las cookies de la app.
 *  - SISTEMA:  mailto: / tel: → app correspondiente del sistema.
 *  - BLOQUEADA: cualquier otra cosa (javascript:, intent:, file:, content:, data:, blob:,
 *               URLs con usuario/contraseña, URLs mal formadas…).
 */
class PoliticaNavegacion(private val autorizado: Origen) {

    enum class Decision { INTERNA, DESCARGA, EXTERNA, SISTEMA, BLOQUEADA }

    fun decidir(url: String?): Decision {
        if (url.isNullOrBlank()) return Decision.BLOQUEADA
        val texto = url.trim()
        val esquema = texto.substringBefore(':', "").lowercase(Locale.ROOT)
        when (esquema) {
            "mailto", "tel" -> return Decision.SISTEMA
            "http", "https" -> Unit
            else -> return Decision.BLOQUEADA
        }
        val uri = runCatching { URI(texto) }.getOrNull() ?: return Decision.BLOQUEADA
        // Credenciales embebidas (https://usuario@host): técnica habitual de suplantación.
        if (uri.rawUserInfo != null) return Decision.BLOQUEADA
        val origen = Origen.de(texto) ?: return Decision.BLOQUEADA
        if (origen != autorizado) return Decision.EXTERNA
        return if (esRutaDeApi(uri.rawPath)) Decision.DESCARGA else Decision.INTERNA
    }

    fun esDelOrigen(url: String?): Boolean = Origen.de(url) == autorizado

    private fun esRutaDeApi(ruta: String?): Boolean {
        val r = ruta ?: return false
        return r == "/api" || r.startsWith("/api/")
    }
}
