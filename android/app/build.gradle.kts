import java.net.URI
import java.util.Properties

plugins {
    alias(libs.plugins.android.application)
}

// -----------------------------------------------------------------------------
// URL del servidor: ÚNICA fuente = android/sgsi-server.properties
// (sobrescribible con sgsi-server.local.properties —ignorado por git— o -P...).
// -----------------------------------------------------------------------------
fun leerPropiedades(nombre: String): Properties = Properties().apply {
    val texto = providers.fileContents(rootProject.layout.projectDirectory.file(nombre)).asText.orNull
    if (texto != null) load(texto.reader())
}

val propiedadesServidor = leerPropiedades("sgsi-server.properties")
val propiedadesLocales = leerPropiedades("sgsi-server.local.properties")

fun urlServidor(clave: String): String =
    (providers.gradleProperty(clave).orNull
        ?: propiedadesLocales.getProperty(clave)
        ?: propiedadesServidor.getProperty(clave)
        ?: "").trim().trimEnd('/')

/** Devuelve el motivo por el que la URL no sirve, o null si es válida. */
fun problemaUrl(url: String, exigirHttps: Boolean): String? {
    if (url.isEmpty()) return "la URL está vacía"
    val uri = runCatching { URI(url) }.getOrNull() ?: return "la URL no es válida: $url"
    val esquema = uri.scheme?.lowercase()
    if (uri.host.isNullOrBlank()) return "la URL no tiene host: $url"
    if (uri.userInfo != null) return "la URL no debe incluir usuario/contraseña"
    if (exigirHttps && esquema != "https") return "producción exige https:// (recibido: $url)"
    if (esquema != "https" && esquema != "http") return "esquema no permitido: $esquema"
    return null
}

val urlDebug = urlServidor("sgsi.server.url.debug")
val urlRelease = urlServidor("sgsi.server.url.release")

problemaUrl(urlDebug, exigirHttps = false)?.let {
    throw GradleException("sgsi.server.url.debug inválida en sgsi-server.properties: $it")
}

// QA usa su propia clave si se define; si no, la misma URL local que debug.
val urlQa = urlServidor("sgsi.server.url.qa").ifEmpty { urlDebug }
problemaUrl(urlQa, exigirHttps = false)?.let {
    throw GradleException("sgsi.server.url.qa inválida: $it")
}

// Firma de release: solo si TÚ creas android/keystore.properties (ignorado por git).
// Nunca se firma producción con claves de prueba.
val propiedadesFirma = leerPropiedades("keystore.properties")

// Multiempresa: APK PROPIA de cada organización (scripts/android/generar-apk-organizacion.sh).
//   -Psgsi.org.slug=<slug>       → abre su portal (/acceso/<slug>) y usa otro paquete
//   -Psgsi.org.recursos=<carpeta> → nombre, textos e iconos de la organización (solo release)
//   -Psgsi.version.code / -Psgsi.version.name
// Sin estas propiedades se compila la app de la instalación (UPTex), igual que antes.
val orgSlug = providers.gradleProperty("sgsi.org.slug").orNull?.trim()?.lowercase()
    ?.takeIf { Regex("^[a-z0-9-]{1,60}$").matches(it) }
val orgRecursos = providers.gradleProperty("sgsi.org.recursos").orNull?.trim()?.takeIf { it.isNotEmpty() }
val sufijoPaqueteOrg = orgSlug?.takeIf { it != "principal" }
    ?.replace(Regex("[^a-z0-9]"), "_")?.let { if (it.first().isLetter()) it else "o$it" }?.take(40)?.let { ".$it" } ?: ""
val portalOrg = orgSlug?.let { "acceso/$it" } ?: ""
// Nombre visible de la app de la organización (lo pasa el script; sin él, el de la instalación).
val nombreOrg = providers.gradleProperty("sgsi.org.nombre").orNull?.trim()?.takeIf { it.isNotEmpty() }?.take(30)

android {
    namespace = "com.uptex.sgsi"
    compileSdk {
        version = release(37)
    }

    defaultConfig {
        applicationId = "com.uptex.sgsi$sufijoPaqueteOrg"
        minSdk = 29
        targetSdk = 37
        versionCode = providers.gradleProperty("sgsi.version.code").orNull?.toIntOrNull() ?: 1
        versionName = providers.gradleProperty("sgsi.version.name").orNull ?: "1.0.0"
        // Ruta inicial (relativa al servidor): el portal de la organización o la raíz.
        buildConfigField("String", "ORG_PORTAL", "\"$portalOrg\"")
        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }

    signingConfigs {
        if (propiedadesFirma.getProperty("storeFile") != null) {
            create("produccion") {
                storeFile = rootProject.file(propiedadesFirma.getProperty("storeFile"))
                storePassword = propiedadesFirma.getProperty("storePassword")
                keyAlias = propiedadesFirma.getProperty("keyAlias")
                keyPassword = propiedadesFirma.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        debug {
            buildConfigField("String", "SERVER_URL", "\"$urlDebug\"")
            // HTTP solo hacia el servidor local de desarrollo (la NSC de debug lo limita a localhost/10.0.2.2).
            buildConfigField("boolean", "PERMITE_HTTP_LOCAL", "true")
            manifestPlaceholders["etiquetaApp"] = "SGSI UPTex"
            versionNameSuffix = "-debug"
        }
        release {
            buildConfigField("String", "SERVER_URL", "\"$urlRelease\"")
            buildConfigField("boolean", "PERMITE_HTTP_LOCAL", "false")
            manifestPlaceholders["etiquetaApp"] = nombreOrg ?: "SGSI UPTex"
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
            signingConfigs.findByName("produccion")?.let { signingConfig = it }
        }
        // QA (E2): MISMAS optimizaciones que producción (R8 + reducción de recursos, no depurable),
        // pero firmada con la clave de DEPURACIÓN, identificador propio y servidor local.
        // NO es distribuible ni sustituye al APK de depuración.
        create("qa") {
            initWith(getByName("release"))
            applicationIdSuffix = ".qa"
            versionNameSuffix = "-qa"
            isDebuggable = false
            signingConfig = signingConfigs.getByName("debug")
            buildConfigField("String", "SERVER_URL", "\"$urlQa\"")
            buildConfigField("boolean", "PERMITE_HTTP_LOCAL", "true")
            manifestPlaceholders["etiquetaApp"] = "SGSI UPTex QA"
            proguardFiles("proguard-qa.pro")
            // Solo para ejecutar la suite instrumentada sobre QA (-Psgsi.qa.paraPruebas=true):
            // excepciones que necesita el ejecutor de pruebas. El APK QA fiel no las lleva.
            if (providers.gradleProperty("sgsi.qa.paraPruebas").orNull == "true") proguardFiles("proguard-qa-pruebas.pro")
            matchingFallbacks += listOf("release")
        }
    }

    // Las pruebas instrumentadas pueden ejecutarse contra QA: -Psgsi.testBuildType=qa
    testBuildType = providers.gradleProperty("sgsi.testBuildType").getOrElse("debug")

    buildFeatures {
        buildConfig = true
    }

    // Recursos de la organización (nombre, textos e iconos): se superponen a los de la
    // instalación SOLO en la versión de producción. La carpeta la genera el script.
    if (orgRecursos != null) {
        sourceSets.getByName("release").res.srcDir(orgRecursos)
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    lint {
        abortOnError = true
        checkReleaseBuilds = true
        // Las advertencias de seguridad se revisan una a una (docs §B); no se silencian en bloque.
    }

    testOptions {
        unitTests.isReturnDefaultValues = true
    }
}

// Producción exige HTTPS: el build de release se detiene si la URL falta o es http.
val validarUrlRelease by tasks.registering {
    val problema = problemaUrl(urlRelease, exigirHttps = true)
    doLast {
        if (problema != null) {
            throw GradleException(
                "No se puede compilar la versión de producción: sgsi.server.url.release — $problema. " +
                    "Configúrala en android/sgsi-server.properties cuando exista el hosting HTTPS.",
            )
        }
    }
}
tasks.matching { it.name == "preReleaseBuild" }.configureEach { dependsOn(validarUrlRelease) }

dependencies {
    implementation(libs.androidx.core.ktx)
    implementation(libs.androidx.appcompat)
    implementation(libs.androidx.activity)
    implementation(libs.androidx.webkit)
    implementation(libs.androidx.core.splashscreen)
    implementation(libs.material)

    testImplementation(libs.junit)

    androidTestImplementation(libs.androidx.test.ext.junit)
    androidTestImplementation(libs.androidx.test.runner)
    androidTestImplementation(libs.androidx.test.rules)
    androidTestImplementation(libs.espresso.core)
    androidTestImplementation(libs.espresso.web)
    androidTestImplementation(libs.espresso.intents)
    androidTestImplementation(libs.uiautomator)
}
