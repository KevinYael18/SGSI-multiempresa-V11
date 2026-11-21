# SGSI UPTex — reglas de R8 para release.
# La app no usa reflexión, serialización ni puentes JavaScript (@JavascriptInterface),
# así que no requiere reglas -keep adicionales a las de AndroidX/Material.

# No dejar trazas de depuración en release.
-assumenosideeffects class android.util.Log {
    public static int v(...);
    public static int d(...);
    public static int i(...);
}
