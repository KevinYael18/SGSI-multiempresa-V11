package com.uptex.sgsi.red

import android.content.Context
import android.net.ConnectivityManager
import android.net.Network
import android.net.NetworkCapabilities
import android.os.Handler
import android.os.Looper

/**
 * Conexión a Internet del dispositivo (requiere ACCESS_NETWORK_STATE).
 * Notifica en el hilo principal solo cuando el estado cambia.
 */
class MonitorConexion(contexto: Context, private val alCambiar: (conectado: Boolean) -> Unit) {

    private val gestor = contexto.getSystemService(ConnectivityManager::class.java)
    private val principal = Handler(Looper.getMainLooper())
    private var registrado = false

    @Volatile
    var conectado: Boolean = consultar()
        private set

    private val callback = object : ConnectivityManager.NetworkCallback() {
        override fun onAvailable(network: Network) = actualizar()
        override fun onLost(network: Network) = actualizar()
        override fun onCapabilitiesChanged(network: Network, caps: NetworkCapabilities) = actualizar()
    }

    fun iniciar() {
        if (registrado) return
        runCatching { gestor.registerDefaultNetworkCallback(callback) }.onSuccess { registrado = true }
        actualizar()
    }

    fun detener() {
        if (!registrado) return
        runCatching { gestor.unregisterNetworkCallback(callback) }
        registrado = false
    }

    private fun actualizar() {
        val ahora = consultar()
        principal.post {
            if (ahora != conectado) {
                conectado = ahora
                alCambiar(ahora)
            }
        }
    }

    private fun consultar(): Boolean {
        val red = gestor.activeNetwork ?: return false
        val caps = gestor.getNetworkCapabilities(red) ?: return false
        return caps.hasCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET)
    }
}
