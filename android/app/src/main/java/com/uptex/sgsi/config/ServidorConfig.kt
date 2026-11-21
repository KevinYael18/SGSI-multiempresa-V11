package com.uptex.sgsi.config

import java.net.URI
import java.util.Locale

/**
 * Origen web (esquema + host + puerto). Es la unidad de confianza de la app:
 * solo lo que coincide EXACTAMENTE con el origen autorizado se carga en el WebView.
 */
data class Origen(val esquema: String, val host: String, val puerto: Int) {

    override fun toString(): String = "$esquema://$host:$puerto"

    /** Forma canónica (sin puerto por defecto), como la envía un navegador en Referer/Origin. */
    fun base(): String {
        val porDefecto = (esquema == "https" && puerto == 443) || (esquema == "http" && puerto == 80)
        return if (porDefecto) "$esquema://$host" else "$esquema://$host:$puerto"
    }

    companion object {
        /** null si la URL no es http(s) absoluta con host, o si trae usuario/contraseña. */
        fun de(url: String?): Origen? {
            if (url.isNullOrBlank()) return null
            val uri = runCatching { URI(url.trim()) }.getOrNull() ?: return null
            val esquema = uri.scheme?.lowercase(Locale.ROOT) ?: return null
            if (esquema != "http" && esquema != "https") return null
            val host = uri.host?.lowercase(Locale.ROOT)?.trimEnd('.')
            if (host.isNullOrEmpty()) return null
            if (uri.rawUserInfo != null) return null
            val puerto = when {
                uri.port != -1 -> uri.port
                esquema == "https" -> 443
                else -> 80
            }
            return Origen(esquema, host, puerto)
        }
    }
}

/**
 * URL del servidor tomada de BuildConfig.SERVER_URL (generada desde
 * android/sgsi-server.properties). Producción exige HTTPS.
 */
class ServidorConfig private constructor(val urlInicial: String, val origen: Origen) {

    companion object {
        fun desde(url: String?, esDepuracion: Boolean): ServidorConfig? {
            val origen = Origen.de(url) ?: return null
            if (!esDepuracion && origen.esquema != "https") return null
            return ServidorConfig(url!!.trim().trimEnd('/') + "/", origen)
        }
    }
}
