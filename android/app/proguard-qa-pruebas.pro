# SGSI UPTex — reglas EXTRA solo cuando la variante QA se compila PARA PRUEBAS INSTRUMENTADAS
# (./gradlew … -Psgsi.testBuildType=qa -Psgsi.qa.paraPruebas=true). Nunca en producción ni en
# el APK QA fiel. Motivo: el APK de pruebas comparte bibliotecas con la app (Kotlin, AndroidX,
# androidx.tracing…) y R8 elimina de la app lo que ella no usa → NoClassDefFoundError en el
# ejecutor de pruebas. El código de la app se sigue minimizando, salvo los miembros que leen las pruebas.
-keep class kotlin.** { *; }
-keep class kotlinx.** { *; }
-keep class androidx.** { *; }
-keep class com.google.android.material.** { *; }
-keepclassmembers class com.uptex.sgsi.MainActivity { *; }
-keepclassmembers class com.uptex.sgsi.descargas.** { *; }
-keepclassmembers class com.uptex.sgsi.config.** { *; }
-keepclassmembers class com.uptex.sgsi.web.SincronizadorTema { *; }
-keepclassmembers class com.uptex.sgsi.web.SincronizadorTema$* { *; }
-keepclassmembers enum com.uptex.sgsi.** { *; }
# Las pruebas leen identificadores de vistas (R.id.*) que R8 integra en el código y elimina como clase.
-keep class com.uptex.sgsi.R$* { *; }
