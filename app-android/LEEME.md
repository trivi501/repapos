# RepaPOS para Android

App de Android (teléfonos y tablets) que abre **https://repapos.tech** dentro de una ventana propia, sin barra
del navegador. Es una app nativa sencilla (Java + WebView, sin librerías extra): todo lo que se cambia en la web
se ve en la app sin volver a compilarla.

La APK ya compilada está en `frontend/public/descargas/RepaPOS.apk` (y en `frontend/dist/.../descargas/`),
así que en producción se descarga en **https://repapos.tech/descargas/RepaPOS.apk**.

## Qué hace además de mostrar la web

| Función | Cómo |
|---|---|
| Guardar la sesión | `localStorage` y cookies se quedan guardados; al cerrar y abrir sigue con la sesión iniciada. El botón Atrás en la primera pantalla manda la app al fondo en vez de cerrarla. |
| Fotos (`zona-fotos`) | Al tocar "agregar fotos" pregunta **Tomar foto con la cámara** o **Elegir de la galería** (varias a la vez). Usa la app de cámara del teléfono, por eso no pide el permiso de cámara. |
| WhatsApp | Los enlaces `wa.me` y `api.whatsapp.com` se abren directo en la app de WhatsApp (o WhatsApp Business) con el número y el texto. Si no está instalado, se abren en el navegador. |
| Imprimir | `window.print()` (tickets, recibos, notas, corte) abre el diálogo de impresión de Android: impresora Wi‑Fi/Bluetooth instalada o **Guardar como PDF**. |
| PDF y descargas | Los PDF que arma la web (y CSV/respaldos) muestran un menú: **Imprimir**, **Compartir** (WhatsApp, correo, Drive…) o **Abrir**. |
| Ventanas nuevas | Lo que la web abre "en otra pestaña" (recibo, ticket del corte) se muestra encima con una barra **Cerrar / Imprimir / Compartir**. |
| Compartir | `navigator.share()` funciona (abre el menú de compartir de Android). |
| Vertical y horizontal | Gira con el teléfono sin recargar la página. |
| Otros enlaces | Teléfono, correo, mapas y páginas de otros dominios se abren en su app. El conector USB (`localhost`) no aplica en el teléfono. |

La web puede saber que está dentro de la app: el *user agent* termina en `RepaPOSAndroid/<versión>` y existe
`window.RepaPOSAndroid`.

## Firma

La APK es **release firmada con la llave propia de RepaPOS** (`firma/repapos.jks`, alias `repapos`; la clave está
en `firma/firma.properties`). Esa carpeta **no se sube al repo** (está en `.gitignore`).

> **Respalda la carpeta `app-android/firma/`** (USB, Drive). Android solo instala una actualización encima de la
> app si viene firmada con la **misma llave**. Si se pierde, habrá que desinstalar la app en cada teléfono e
> instalar la nueva (y se cierra la sesión).

Si `firma/firma.properties` no existe, el script firma con la llave de **depuración** de Android y lo avisa.

## Volver a compilar

### Opción 1 — Script (sin Gradle y sin internet) ✅ la que se usó

Necesita **JDK 17** y el **SDK de Android** con `platforms/android-35` y `build-tools/34.0.0`.
En esta computadora ya están en `C:\androidtools\jdk17` y `C:\androidtools\sdk` (son los valores por omisión;
en otra máquina define `JAVA_HOME` y `ANDROID_HOME`).

1. Si cambias algo, sube la versión en `app/build.gradle` (`versionCode` +1 y `versionName`). Android no instala
   una APK con el mismo `versionCode` o menor encima de la que ya tiene.
2. Doble clic en `app-android\compilar.bat`, o en PowerShell:

   ```powershell
   powershell -ExecutionPolicy Bypass -File app-android\compilar.ps1
   ```

3. Queda en `app-android\build\RepaPOS.apk` y se copia sola a `frontend\public\descargas\RepaPOS.apk` y a
   `frontend\dist\frontend\browser\descargas\RepaPOS.apk`. Haz commit y despliega como siempre.

### Opción 2 — Android Studio / Gradle

`app-android` también es un proyecto Gradle normal (AGP 8.7.3, compileSdk 35). Ábrelo en Android Studio y usa
**Build ▸ Generate Signed Bundle / APK** o `gradle assembleRelease`. La primera vez Gradle **descarga** sus
dependencias de internet. Usa la misma llave (`firma/firma.properties` se lee solo). La APK sale en
`app/build/outputs/apk/release/app-release.apk`.

> En esta PC Gradle falla con `Unable to establish loopback connection` porque la carpeta temporal del usuario
> tiene un espacio en el nombre. Se arregla poniendo `TEMP` y `TMP` en `C:\androidtools\tmp` antes de compilar.

## Probar en el emulador de esta PC

El antivirus **Avast** de esta computadora revisa las conexiones HTTPS y pone su propio certificado, que el
emulador de Android no acepta: ahí la app muestra **"Conexión no segura"**. En un teléfono real (que no pasa
por Avast) abre normal. Para probar en el emulador, desactiva un momento *Escudo web ▸ Análisis HTTPS* de Avast.

## Archivos

```
app-android/
├── compilar.bat / compilar.ps1        compilar la APK sin Gradle
├── app/build.gradle                   versión, paquete (tech.repapos.app), SDK mínimo 24 (Android 7)
├── app/src/main/AndroidManifest.xml
├── app/src/main/java/tech/repapos/app/
│   ├── MainActivity.java              la app: WebView, cámara, WhatsApp, imprimir, PDF, ventanas
│   └── Archivos.java                  comparte fotos y PDF con otras apps sin permisos de almacenamiento
├── app/src/main/res/                  íconos (el mismo dibujo de favicon.svg), colores y tema
└── firma/                             llave de firma (NO se sube; respáldala)
```

Para cambiar la dirección que abre (por ejemplo, un servidor de pruebas) edita `INICIO` y `DOMINIO` en
`MainActivity.java`.

## Instalar en el teléfono o tablet

1. En el teléfono abre **https://repapos.tech/descargas/RepaPOS.apk** con Chrome (o pásale el archivo por
   WhatsApp/USB) y toca **Descargar**.
2. Abre el archivo descargado. Android pedirá permiso para **instalar apps de origen desconocido**: toca
   **Configuración**, activa **Permitir de esta fuente** y regresa.
3. Toca **Instalar**. Si sale **Play Protect**, toca **Más detalles ▸ Instalar de todas formas** (la app no
   está en Play Store, por eso avisa).
4. Abre **RepaPOS**, inicia sesión una vez y listo: la sesión se queda guardada.

Para **actualizar**, instala la APK nueva encima (sin desinstalar): se conservan la sesión y los datos.
