package com.uptex.sgsi.web

import android.content.Context
import android.net.Uri
import android.webkit.GeolocationPermissions
import android.webkit.JsResult
import android.webkit.PermissionRequest
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebView
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.uptex.sgsi.R

/**
 * Progreso, selector de archivos, diálogos de JavaScript y permisos web.
 */
class SgsiChromeClient(
    private val contexto: Context,
    private val eventos: Eventos,
) : WebChromeClient() {

    interface Eventos {
        fun alProgreso(porcentaje: Int)
        /** Debe llamar SIEMPRE a [callback] (con null si se cancela) para no bloquear el formulario. */
        fun alElegirArchivos(callback: ValueCallback<Array<Uri>>, params: FileChooserParams)
    }

    override fun onProgressChanged(view: WebView, newProgress: Int) {
        eventos.alProgreso(newProgress)
    }

    override fun onShowFileChooser(
        webView: WebView,
        filePathCallback: ValueCallback<Array<Uri>>,
        fileChooserParams: FileChooserParams,
    ): Boolean {
        eventos.alElegirArchivos(filePathCallback, fileChooserParams)
        return true
    }

    /** window.alert() de la SPA con diálogo nativo. */
    override fun onJsAlert(view: WebView, url: String?, message: String?, result: JsResult): Boolean {
        MaterialAlertDialogBuilder(contexto)
            .setTitle(R.string.app_name)
            .setMessage(message)
            .setPositiveButton(R.string.aceptar) { _, _ -> result.confirm() }
            .setOnCancelListener { result.cancel() }
            .show()
        return true
    }

    /** window.confirm() (p. ej. eliminar en Inventario) con diálogo nativo. */
    override fun onJsConfirm(view: WebView, url: String?, message: String?, result: JsResult): Boolean {
        var respondido = false
        MaterialAlertDialogBuilder(contexto)
            .setTitle(R.string.app_name)
            .setMessage(message)
            .setPositiveButton(R.string.aceptar) { _, _ -> respondido = true; result.confirm() }
            .setNegativeButton(R.string.cancelar) { _, _ -> respondido = true; result.cancel() }
            .setOnDismissListener { if (!respondido) result.cancel() }
            .show()
        return true
    }

    /** Cámara, micrófono, etc. vía getUserMedia: el sistema no los usa → se deniegan. */
    override fun onPermissionRequest(request: PermissionRequest) {
        request.deny()
    }

    override fun onGeolocationPermissionsShowPrompt(origin: String?, callback: GeolocationPermissions.Callback) {
        callback.invoke(origin, false, false)
    }
}
