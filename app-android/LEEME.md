# RepaPOS para Android

App de Android para teléfonos y tablets, **hecha módulo por módulo en Android nativo** (Java; la única librería es ZXing, en `app/libs`, para leer códigos).
Las pantallas nativas usan la **misma API** que la web (`https://repapos.tech/api`, con token), así que los datos
son los mismos. Los módulos que todavía no son nativos se abren en una **vista web dentro de la app**, con la
misma sesión: nunca falta una función.

La APK ya compilada está en `frontend/public/descargas/RepaPOS.apk` (y en `frontend/dist/.../descargas/`).
En producción se descarga en **https://repapos.tech/descargas/RepaPOS.apk**.

## Módulos

| Fase | Módulo | Estado |
|---|---|---|
| 1 | Entrar (login) y Cerrar sesión | ✅ nativo |
| 1 | Inicio: accesos rápidos y resumen de 7 días | ✅ nativo |
| 1 | Reparaciones: lista, buscar, filtrar, ficha, nueva orden | ✅ nativo |
| 1 | Clientes: lista, buscar, ficha, alta, editar, eliminar | ✅ nativo |
| 2 | Ventas: punto de venta, lista, ficha (abono, devolución, cancelar) | ✅ nativo |
| 2 | Inventario: lista, ficha con movimientos, alta y edición | ✅ nativo |
| 2 | Equipos: lista, ficha, alta y edición | ✅ nativo |
| 3 | Corte y caja, Salidas, Teléfonos, Resumen, Saldos, Consolas | ✅ nativo |
| 4 | Ajustes, Perfil, Suscripción | ✅ nativo (lo de diseño sigue en la web) |

### Qué hace cada pantalla nativa

- **Entrar**: usuario o correo, y contraseña (`POST /api/login`). El token queda guardado: al cerrar y abrir la app sigue
  con la sesión. "¿Olvidaste tu contraseña?" abre la página de la web.
- **Inicio**: botones para Nueva reparación, Reparaciones, Clientes y Más módulos. Resumen de los últimos 7 días
  (`GET /api/panel`): en el taller, recibidas, entregadas, cobrado y ventas, las abiertas por estatus y las listas
  para entregar. Solo muestra lo que el usuario tiene permiso de ver.
- **Reparaciones**: búsqueda por folio, cliente, teléfono, modelo o IMEI. Filtros por estatus (Abiertas, Listas,
  Entregadas…). Botón "Cargar más".
- **Ficha de la reparación**:
  - Cambiar estatus, con motivo si "No quedó" o "Rechazado". Respeta los estatus de liberación.
  - Al quedar lista, ofrece avisar al cliente por WhatsApp.
  - Entregar o quitar la entrega, para uno o todos los teléfonos de la orden.
  - Abonar o liquidar en efectivo, tarjeta o transferencia. Para quitar un cobro mal capturado, mantenerlo presionado.
  - Fotos con la cámara o de la galería. Para borrar una, mantenerla presionada.
  - Recibo PDF: imprimir, compartir o abrir.
  - Mandar el ticket o el estatus por WhatsApp, pedir la firma y compartir el enlace de consulta.
  - Llamar o mandar WhatsApp al cliente.
  - "Editar" abre en la app el mismo formulario con todo lleno, más estatus (con motivo si no quedó o se
    rechazó), diagnóstico, solución y costo final. Al guardar ofrece avisar al cliente por WhatsApp.
- **Nueva reparación** (los mismos datos que la web):
  - Cliente registrado (buscador) o nuevo; equipo que ya trajo o uno nuevo, y más teléfonos en la misma orden.
  - Tipo de servicio, fallas comunes de un toque, falla, observaciones, costo estimado, técnico y fecha estimada.
  - Bloqueos de cuenta (operador, FRP, iCloud, MDM, Knox) y PIN, patrón o contraseña.
  - Revisión al recibir (Sí/No) y estado físico por pieza, según el tipo de equipo.
  - Campos propios del taller, notas para el cliente e internas, costos internos (refacción, mano de obra,
    mano externa; con el permiso de ver costos), qué ve el cliente en línea y fotos de cómo llegó.
  - Respeta lo que el taller ocultó u obligó en Personalizar. Al guardar abre la ficha.
- **Clientes**: búsqueda, ficha con llamar, WhatsApp y correo, sus reparaciones y equipos. Desde la ficha se puede
  crear una nueva reparación para ese cliente, editarlo o eliminarlo.
- **Nueva venta** (punto de venta):
  - El catálogo se trae una vez y se busca en el teléfono: "bat g54" encuentra "Batería Moto G54".
  - Con un lector de códigos de barras (Bluetooth o USB), el código + Enter agrega el producto.
  - Cliente final o locatario, con el precio de cada uno. A crédito solo a locatarios.
  - Cantidad con − / +, precio editable (toca el precio), descuento.
  - En efectivo calcula el cambio. Avisa si no alcanza la existencia.
  - **Varias ventas a la vez** (en pestañas desde la 2.9; en la 2.7 y 2.8 era "Apartar"): "＋ Nueva venta" deja abierta la que se ve y
    empieza otra. Las pestañas de arriba traen nombre y total: se tocan para cambiar de venta y con ✕ se cierran sin cobrar.
  - **Producto común** (desde la 2.11): recargas o algo que no está en el inventario, con nombre, precio y costo opcional. Entra a la caja
    y no toca existencias. También sin internet.
  - Al cobrar abre la ficha de la venta.
- **Ventas**: Hoy, Ayer, 7 días, Este mes, rango de fechas, y las de crédito que deben. Resumen: vendido,
  ganancia, por cobrar y por forma de pago. "Hoy" usa el día del servidor.
- **Ficha de la venta**:
  - Ticket PDF para imprimir o compartir, y ticket por WhatsApp.
  - Abonos a ventas a crédito.
  - Devolución por pieza (efectivo o saldo a favor del locatario).
  - Cancelar la venta completa.
- **Inventario**:
  - Búsqueda aproximada del servidor ("moto g54"), filtro por categoría y "En su mínimo".
  - Resumen: productos, en su mínimo y valor al costo.
  - Lista para resurtir, editable y para mandar por WhatsApp.
- **Sin costo y código único** (desde la 2.11): el costo es opcional; sin él queda "Por completar" (marca y filtro en Inventario). Avisa si
  otro producto ya tiene el código de barras y el servidor no deja repetirlo.
- **Escáner** (desde la 2.12, `Escaner.java`): botón 📷 en Inicio, Nueva venta, Inventario, Reparaciones, el código del producto y el IMEI/serie.
  - Lee QR, EAN, UPC, Code 128/39/93, ITF y Data Matrix en el aparato: no necesita internet ni servicios de Google.
  - En la venta sigue abierto y agrega uno tras otro. Desde Inicio, Inventario o Reparaciones abre el producto, la reparación del ticket (QR) o la del IMEI.
  - Pide el permiso de la cámara. Como la app ya lo declara, tomar fotos también lo necesita.
- **Etiquetas** (desde la 2.13): botón en la ficha del producto. Abre la pantalla web de etiquetas (QR o código de barras, código escrito, nombre
  corto, variante y precio) con ese producto ya elegido, y se imprime con las impresoras de Android. Necesita internet.
- **Imagen del producto** (desde la 2.8): en alta y edición, con la cámara o de la galería. Se ve en la lista, la ficha y al vender.
  Pide internet, igual que editar, y **necesita el servidor actualizado con su migración** (`2026_12_29_000002_imagen_de_productos`).
- **Ficha del producto**:
  - Existencia, precios, ganancia por pieza y kardex de la sucursal.
  - Vender rápido, dar entrada (con o sin salida de caja), ajustar a lo contado y traspasar a otra sucursal.
  - Editar y eliminar.
- **Equipos**: búsqueda por marca, modelo o IMEI. Ficha con el dueño y sus reparaciones, editar y eliminar.
  Para dar de alta un equipo nuevo se elige primero el cliente.
- **Corte y caja**: abrir la caja con su fondo y cerrarla contando el efectivo (diferencia, retiro y fondo que
  queda). Por día y por turno: cuadre (fondo + efectivo − salidas), cobros por área y por empleado, ganancia
  (solo el dueño), lista de cobros y salidas, y el corte por WhatsApp.
- **Salidas**: por fechas (hoy, ayer, 7 días, mes o rango), agregar, editar y eliminar con categoría.
- **Teléfonos (locatarios)**: filtros por estado y búsqueda, resumen, cuenta del locatario por WhatsApp, alta y
  edición, y botones rápidos: listo, no quedó (con motivo), entregado, abono y liquidar, con aviso por WhatsApp.
- **Resumen de locatarios**: lo que debe cada uno, saldo a favor, su cuenta por WhatsApp y **abono a cuenta**
  (se reparte entre sus trabajos hechos; lo que sobra queda a favor).
- **Saldos a favor**: depósito, usar el saldo en sus teléfonos, devolver en efectivo y borrar movimientos.
- **Consolas**: recibir y editar, nota en PDF, WhatsApp, firma del cliente (pedirla o firmar ahí) y entrega.
- **Ajustes**: mensajes y datos del taller (nombre, lada, avisos a locatarios y textos para clientes), WhatsApp de
  cada locatario, usuarios (alta, edición con roles y sucursal, baja), sucursales y suscripción. Notas y
  formularios, colores, roles y permisos, módulos y la configuración completa siguen en la vista web.
- **Mi perfil**: nombre, usuario, correo y cambio de contraseña.
- **Menú ☰**: módulos nativos, cambio de sucursal (si hay varias), los módulos de la web y Cerrar sesión.

Funciona en vertical y horizontal sin perder la pantalla. En tablets y en horizontal el contenido queda centrado
(máximo 820 dp de ancho). Los botones y pantallas respetan los permisos del usuario, igual que la web.

### Vista web (módulos que aún no son nativos)

`MainActivity` abre la ruta pedida (por ejemplo `/ventas`) en un WebView. Antes guarda el token en el
`localStorage` de repapos.tech, igual que la web al entrar, así que no se pide la sesión otra vez. Atrás regresa a
la app nativa. La vista web conserva lo que ya tenía la versión 1:
- cámara y galería para subir fotos;
- WhatsApp directo;
- `window.print()` con el diálogo de Android;
- los PDF y CSV que arma la web, con un menú para imprimir, compartir o abrir;
- las ventanas nuevas con una barra para cerrar, imprimir o compartir;
- `navigator.share()`.

### Cambio en la API para la app

`POST /api/fotos` ahora acepta `orden_id` en lugar de `lote`, para subir fotos directo a una orden ya guardada.
Pide el permiso `ordenes.editar` y solo funciona con órdenes del mismo taller. La prueba es
`test_la_app_sube_fotos_directo_a_una_orden_guardada_solo_del_mismo_taller`.

## Firma

La APK es **release, firmada con la llave propia de RepaPOS** (`firma/repapos.jks`, alias `repapos`). La clave
está en `firma/firma.properties`. Esa carpeta **no se sube al repo**, porque está en `.gitignore`.

> **Respalda la carpeta `app-android/firma/`** en una USB o en Drive. Android solo instala una actualización
> encima de la app si viene firmada con la **misma llave**. Si se pierde, habrá que desinstalar la app en cada
> teléfono e instalar la nueva, y se cierra la sesión.

Si `firma/firma.properties` no existe, el script firma con la llave de **depuración** de Android, lo avisa y **no** copia la APK a la web.

**Llave nueva desde la 2.7** (29/12/2026): la de las versiones 1.0 a 2.6 se perdió. Quien tenga una de esas debe subir sus cambios
pendientes (☰ ▸ Copia y cambios por subir), desinstalar la app, instalar la 2.7 y entrar otra vez. De ahí en adelante se actualiza encima.
Huella SHA-256 del certificado nuevo: `72964ff35d8cbb0bc496bdb03f5b876119836c1749453bd09e1de68e8ef239ae`.

## Sin internet (desde la 2.5)

- La tablet guarda una **copia cifrada** (`copia.db`, llave en el almacén de Android) de lo que ese usuario puede ver en su
  sucursal. El servidor no manda costos ni ganancias a quien no tiene permiso, ni PIN o patrón a nadie. Vale 7 días sin
  conectarse y se borra al cerrar sesión.
- **Sin internet se puede**: consultar, crear clientes, reparaciones y teléfonos de locatarios, cambiar estatus, entregar,
  abonar, vender y tomar fotos. Las órdenes, teléfonos y ventas llevan un folio provisional `SC-<tablet>-0001`, que se conserva.
- **Solo con internet**: abrir o cerrar caja, cancelar, devolver, borrar, editar fichas, inventario, saldos a favor, abono a
  cuenta de un locatario, usuarios, ajustes, PDF y ver fotos anteriores.
- Al volver la señal sube solo y en orden. Cada cambio lleva una clave única (`X-Operacion`): si se repite, el servidor
  devuelve la misma respuesta y no lo duplica. Lo rechazado queda en **Copia y cambios por subir ▸ Por corregir**. Un cobro
  espera si no hay caja abierta.
- Archivos: `Copia` (base local y cola), `Cifrado`, `Fuera` (consultas), `Captura` (cambios), `Sincro` (sube y baja) y
  `PPorSubir` (pantalla). En el servidor: `OperacionUnica`, `SinConexion` y `CopiaLocalController`.
- **Necesita el servidor actualizado con su migración** (`2026_12_23_000001_trabajo_sin_conexion`) antes de repartir la APK.

## Aviso de versión nueva (desde la 2.8)

`compilar.ps1` escribe `descargas/version.json` junto a la APK, con el código, el nombre y lo que diga `novedades.txt`: **cámbialo en cada
versión**. La app lo lee al ver Inicio o regresar a ella (cada 5 minutos como mucho; la 2.8 y la 2.9, cada 6 horas) y desde ☰ ▸
"Buscar actualización". Si hay una más nueva deja el aviso en Inicio y lo recuerda una vez al día. La 2.7 y anteriores no avisan:
esa actualización se hace a mano.

## Varias ventas abiertas (desde la 2.7)

`Apartadas` las guarda cifradas en el aparato, por usuario, taller y sucursal. No son ventas todavía: no van al servidor ni a la cola
de cambios por subir, y funcionan igual sin internet. Siguen al cerrar la app. Al cerrar sesión se avisa y se borran; si la sesión la
termina el servidor, se quedan y solo las vuelve a ver ese mismo usuario. No se comparten con las que quedan abiertas en la web.

## Marcas y modelos ya ingresados (desde la 2.6)

Al escribir la marca o el modelo (reparación, equipo o teléfono de locatario) salen los que ya se han recibido, con cuántas
veces. Se busca en marca y modelo a la vez, y al elegir se llenan los dos. `Historial` junta las variantes («Moto G54», «MOTO
G 54») y `Modelos` lo saca de la copia de la tablet, así que también funciona sin internet y no pide nada nuevo al servidor.

## Volver a compilar

### Opción 1: el script, sin Gradle y sin internet (✅ la que se usó)

Necesita **JDK 17 o 21** y el **SDK de Android** con `platforms/android-35` y `build-tools/34.0.0` (con JDK 21, también la 35 o más nueva).
Los busca en `C:\androidtools\jdk17` y `C:\androidtools\sdk`; si no están, usa el JDK de `%USERPROFILE%\.jdks` y el SDK de Android Studio.
En otra máquina, define `JAVA_HOME` y `ANDROID_HOME`.

1. Si cambias algo, sube la versión en `app/build.gradle`: `versionCode` +1 y un `versionName` nuevo, y escribe qué trae en `novedades.txt`. Android
   no instala una APK con el mismo `versionCode`, o uno menor, encima de la que ya tiene. La versión actual es
   **2.13 (código 15)**.
2. Doble clic en `app-android\compilar.bat`, o en PowerShell:

   ```powershell
   powershell -ExecutionPolicy Bypass -File app-android\compilar.ps1
   ```

3. La APK queda en `app-android\build\RepaPOS.apk` y se copia sola a `frontend\public\descargas\RepaPOS.apk` y a
   `frontend\dist\frontend\browser\descargas\RepaPOS.apk`. Haz commit y despliega como siempre.

### Opción 2: Android Studio o Gradle

`app-android` también es un proyecto Gradle normal (AGP 8.7.3, compileSdk 35). Ábrelo en Android Studio y usa
**Build ▸ Generate Signed Bundle / APK**, o corre `gradle assembleRelease`. La primera vez, Gradle **descarga**
sus dependencias de internet. Usa la misma llave, porque lee `firma/firma.properties` solo. La APK sale en
`app/build/outputs/apk/release/app-release.apk`.

> En esta PC, Gradle falla con `Unable to establish loopback connection` porque la carpeta temporal del usuario
> tiene un espacio en el nombre. Se arregla poniendo `TEMP` y `TMP` en `C:\androidtools\tmp` antes de compilar.

## Probar en el emulador de esta PC

El antivirus **Avast** de esta computadora revisa las conexiones HTTPS y pone su propio certificado, que el
emulador de Android no acepta. Por eso ahí la app no conecta con repapos.tech. En un teléfono real abre normal,
porque no pasa por Avast.

Para probar las pantallas nativas contra el backend local:
1. Copia `app-android` a otra carpeta.
2. Cambia `SERVIDOR` en `Api.java` a `http://10.0.2.2:8000` y `usesCleartextTraffic` a `true` en el manifiesto.
3. Compila esa copia.
4. Arranca `php artisan serve --host=127.0.0.1 --port=8000`. Desde el emulador, `10.0.2.2` es esta PC.

El conector USB de RepaPOS usa otra versión de `adb` y reinicia el servidor de adb cada rato, así que los comandos
de adb hacia el emulador a veces fallan con "device offline". Basta con repetirlos.

## Archivos

```
app-android/
├── compilar.bat / compilar.ps1        compilar la APK sin Gradle
├── app/build.gradle                   versión, paquete (tech.repapos.app), SDK mínimo 24 (Android 7)
├── app/src/main/AndroidManifest.xml   App = pantalla de inicio; MainActivity = vista web
├── app/src/main/java/tech/repapos/app/
│   ├── App.java                       actividad principal: barra, menú, pila de pantallas, fotos
│   ├── Pantalla.java                  base de cada pantalla nativa
│   ├── PLogin / PInicio               entrar e inicio
│   ├── PReparaciones / PReparacion    lista y ficha de reparaciones
│   ├── PNuevaReparacion               nueva orden
│   ├── PClientes / PCliente / PClienteForm   clientes
│   ├── PNuevaVenta / PVentas / PVenta  punto de venta, lista y ficha de ventas
│   ├── Apartadas.java                 las otras ventas abiertas, cifradas en el aparato
│   ├── PInventario / PProducto / PProductoForm   inventario
│   ├── PEquipos / PEquipo / PEquipoForm   equipos
│   ├── PCorte / PSalidas               corte del día, caja y salidas
│   ├── PTelefonos / PTelefono / PTelefonoForm   teléfonos de locatarios
│   ├── PResumen / PSaldos              resumen, abono a cuenta y saldos a favor
│   ├── PConsolas / PConsola / PConsolaForm   recepción de consolas
│   ├── PAjustes / PConfiguracion / PWhatsLocatarios   ajustes, mensajes y WhatsApp de locatarios
│   ├── PUsuarios / PSucursales         usuarios y sucursales
│   ├── PPerfil / PSuscripcion          mi perfil y suscripción
│   ├── Dialogos.java                  diálogos compartidos: buscar cliente, pedir número, forma de pago, filas
│   ├── Api.java                       conexión con la API (token, errores, subir fotos, PDF)
│   ├── Sesion.java                    token, usuario, permisos y sucursal guardados
│   ├── Ui.java                        colores, botones, tarjetas, formatos de dinero y fecha
│   ├── Imagenes.java                  miniaturas de las fotos
│   ├── Sistema.java                   WhatsApp, enlaces, imprimir/compartir/abrir archivos
│   ├── MainActivity.java              vista web para los módulos que aún no son nativos
│   └── Archivos.java                  comparte fotos y PDF con otras apps sin permisos de almacenamiento
├── app/src/main/res/                  íconos (el mismo dibujo de favicon.svg), colores y tema
└── firma/                             llave de firma (NO se sube; respáldala)
```

Para cambiar el servidor, edita `SERVIDOR` en `Api.java` (pantallas nativas) e `INICIO` y `DOMINIO` en
`MainActivity.java` (vista web).

### Agregar un módulo nativo (fases siguientes)

1. Crea `PAlgo.java`, que extienda `Pantalla`: `titulo()`, `crear()` (arma la vista con `Ui`) y, si hace falta,
   `accion()` / `alAccion()` para el botón de arriba y `alVolver()` para recargar.
2. Pide los datos con `Api.get/post/put/delete`, igual que el servicio de Angular del mismo módulo.
3. Ábrelo con `app.abrir(new PAlgo())`. En `App.java`, cambia su renglón del arreglo `WEB` por un renglón nativo
   en el menú.

## Instalar en el teléfono o tablet

1. En el teléfono o tablet, abre **https://repapos.tech/apk** con Chrome (descarga directa; el archivo también
   está en https://repapos.tech/descargas/RepaPOS.apk).
   También puedes pasarle el archivo por WhatsApp o USB.
2. Abre el archivo descargado. Android pedirá permiso para **instalar apps de origen desconocido**: toca
   **Configuración**, activa **Permitir de esta fuente** y regresa.
3. Toca **Instalar**. Si sale **Play Protect**, toca **Más detalles ▸ Instalar de todas formas**. Avisa porque la
   app no está en Play Store.
4. Abre **RepaPOS** y entra con tu usuario o correo y contraseña de repapos.tech. La sesión se queda guardada.

Para **actualizar** (por ejemplo, de la 2.12 a la 2.13; de la 2.6 a la 2.7 hay que desinstalar antes, ver Firma), instala la APK nueva encima, sin desinstalar. Desde la 1.0, la 2.x pide
entrar una vez, porque la sesión nativa es nueva.
