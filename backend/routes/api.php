<?php

use App\Http\Controllers\Admin\TallerController;
use App\Http\Controllers\AbonoLocatarioController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AutocontestadorController;
use App\Http\Controllers\BitacoraController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\ConsultaController;
use App\Http\Controllers\CorteController;
use App\Http\Controllers\EquipoController;
use App\Http\Controllers\FotoOrdenController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\ModuloController;
use App\Http\Controllers\OrdenRefaccionController;
use App\Http\Controllers\OrdenReparacionController;
use App\Http\Controllers\OtrosLocalesController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\ImportarInventarioController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\ResumenController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SaldoFavorController;
use App\Http\Controllers\SalidaController;
use App\Http\Controllers\PlantillaServicioController;
use App\Http\Controllers\SucursalController;
use App\Http\Controllers\SuscripcionController;
use App\Http\Controllers\FirmaController;
use App\Http\Controllers\PersonalizacionController;
use App\Http\Controllers\RecepcionConsolaController;
use App\Http\Controllers\TelefonoController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VentaController;
use App\Http\Controllers\WhatsAppApiController;
use App\Http\Controllers\WhatsAppChatController;
use App\Http\Controllers\WhatsAppEntranteController;
use App\Support\Respaldo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/registro', [RegistroController::class, 'store'])->middleware('throttle:5,1');
// "¿Olvidaste tu contraseña?" (además, el mismo correo solo puede pedir un enlace por minuto)
Route::post('/password/olvide', [\App\Http\Controllers\PasswordResetController::class, 'enviarEnlace'])->middleware('throttle:5,1');
Route::post('/password/restablecer', [\App\Http\Controllers\PasswordResetController::class, 'restablecer'])->middleware('throttle:10,1');
// Stripe avisa aquí de los pagos de suscripción (se valida su firma)
Route::post('stripe/webhook', \App\Http\Controllers\StripeWebhookController::class);
// Mercado Pago avisa aquí de los pagos de suscripción (el pago se consulta con ellos antes de abonarlo)
Route::post('mercadopago/aviso', \App\Http\Controllers\MercadoPagoAvisoController::class)->name('mercadopago.aviso')->middleware('throttle:240,1');
// la página web avisa aquí de sus errores (pantalla "Errores" del dueño del sistema)
Route::post('errores', \App\Http\Controllers\ErrorWebController::class)->middleware('throttle:30,1');
Route::get('/producto', [RegistroController::class, 'producto']);

// Consulta pública del cliente: por folio (sección 08) o con el enlace de su comprobante.
Route::get('consulta/{folio}', [ConsultaController::class, 'show'])->middleware('throttle:20,1');
Route::get('publico/orden/{token}', [ConsultaController::class, 'porToken'])->middleware('throttle:30,1');
// autocontestador de piezas: página pública del taller (enlace con código largo)
Route::get('publico/piezas/{token}', [AutocontestadorController::class, 'publico'])->middleware('throttle:30,1');
Route::get('publico/piezas/{token}/preguntar', [AutocontestadorController::class, 'preguntar'])->middleware('throttle:30,1');
// Evolution API avisa aquí de los mensajes que llegan al WhatsApp del taller (autocontestador de piezas)
Route::post('whatsapp/evolution/{token}', [WhatsAppEntranteController::class, 'evolution'])->name('whatsapp.evolution')->middleware('throttle:240,1');
Route::get('logo/{taller}', [ConfiguracionController::class, 'logo'])->name('taller.logo');
// PDF que se mandan por WhatsApp (el enlace lleva un código largo imposible de adivinar)
Route::get('orden/{token}/pdf', [OrdenReparacionController::class, 'pdfPublico'])->name('orden.pdf')->middleware('throttle:30,1');
Route::get('venta/{token}/pdf', [VentaController::class, 'pdfPublico'])->name('venta.pdf')->middleware('throttle:30,1');
// firma de enterado del cliente (enlace de WhatsApp o en el mostrador)
Route::get('publico/firma/{tipo}/{token}', [FirmaController::class, 'show'])->middleware('throttle:30,1');
Route::post('publico/firma/{tipo}/{token}', [FirmaController::class, 'guardar'])->middleware('throttle:10,1');
Route::get('consola/{token}/pdf', [RecepcionConsolaController::class, 'pdfPublico'])->name('consola.pdf')->middleware('throttle:30,1');

// Subida de fotos desde el celular mediante QR: enlaces firmados y temporales, sin sesión.
Route::middleware('signed:relative')->group(function () {
    Route::get('movil/fotos/{lote}/{categoria}', [FotoOrdenController::class, 'vistaMovil'])->name('fotos.movil');
    Route::post('movil/fotos/{lote}/{categoria}', [FotoOrdenController::class, 'subirMovil'])
        ->middleware('throttle:60,1')
        ->name('fotos.movil.subir');
});

Route::middleware('auth:sanctum')->group(function () {
    // siempre accesibles, aunque la suscripción esté vencida
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/perfil', [PerfilController::class, 'update']);
    Route::put('/perfil/pantalla-inicial', [PerfilController::class, 'pantallaInicial']);
    Route::get('/suscripcion', [SuscripcionController::class, 'show']);
    Route::post('/suscripcion/pagar', [SuscripcionController::class, 'pagar'])->middleware('throttle:10,1');
    Route::post('/suscripcion/cancelar', [SuscripcionController::class, 'cancelar'])->middleware('throttle:10,1');
    Route::post('/suscripcion/portal', [SuscripcionController::class, 'portal'])->middleware('throttle:10,1');

    // dueño del sistema
    Route::middleware('permission:talleres.administrar')->prefix('admin')->group(function () {
        Route::get('errores', [\App\Http\Controllers\Admin\ErrorController::class, 'index']);
        Route::patch('errores/{error}', [\App\Http\Controllers\Admin\ErrorController::class, 'update']);
        Route::get('talleres', [TallerController::class, 'index']);
        Route::post('talleres', [TallerController::class, 'store'])->middleware('throttle:20,1');
        Route::patch('talleres/{taller}', [TallerController::class, 'update']);
        Route::get('referidos', [\App\Http\Controllers\Admin\ReferidoController::class, 'index']);
        Route::patch('referidos/porcentaje', [\App\Http\Controllers\Admin\ReferidoController::class, 'porcentaje']);
        Route::post('referidos/{taller}/pagar', [\App\Http\Controllers\Admin\ReferidoController::class, 'pagar']);
        Route::post('talleres/{taller}/usuarios/{user}/restablecer', [TallerController::class, 'restablecer'])->middleware('throttle:20,1');
    });

    Route::middleware(['suscripcion', 'operacion'])->group(function () {
        // copia para trabajar sin internet en la app de Android: cada parte pide el permiso de su pantalla
        foreach (\App\Http\Controllers\CopiaLocalController::RECURSOS as $recurso => $permiso) {
            Route::get("copia/$recurso", \App\Http\Controllers\CopiaLocalController::class)->defaults('recurso', $recurso)->middleware("permission:{$permiso}");
        }
        // sin middleware de permiso: entrega solo las gráficas que el usuario puede ver
        Route::get('panel', [PanelController::class, 'index']);
        // buscador general de la barra de arriba (cada grupo revisa su propio permiso)
        Route::get('buscar', \App\Http\Controllers\BuscarController::class)->middleware('throttle:120,1');

        Route::get('clientes',[ClienteController::class, 'index'])->middleware('permission:clientes.ver');
        Route::get('clientes/{cliente}', [ClienteController::class, 'show'])->middleware('permission:clientes.ver');
        Route::post('clientes', [ClienteController::class, 'store'])->middleware('permission:clientes.crear');
        Route::put('clientes/{cliente}', [ClienteController::class, 'update'])->middleware('permission:clientes.editar');
        Route::delete('clientes/{cliente}', [ClienteController::class, 'destroy'])->middleware('permission:clientes.eliminar');

        Route::get('equipos', [EquipoController::class, 'index'])->middleware('permission:equipos.ver');
        Route::get('equipos/{equipo}', [EquipoController::class, 'show'])->middleware('permission:equipos.ver');
        Route::post('equipos', [EquipoController::class, 'store'])->middleware('permission:equipos.crear');
        Route::put('equipos/{equipo}', [EquipoController::class, 'update'])->middleware('permission:equipos.editar');
        Route::delete('equipos/{equipo}', [EquipoController::class, 'destroy'])->middleware('permission:equipos.eliminar');

        Route::get('fotos', [FotoOrdenController::class, 'index'])->middleware('permission:ordenes.ver');
        Route::post('fotos', [FotoOrdenController::class, 'store'])->middleware('permission:ordenes.crear|ordenes.editar');
        Route::delete('fotos/{foto}', [FotoOrdenController::class, 'destroy'])->middleware('permission:ordenes.crear|ordenes.editar');
        Route::get('fotos-enlace-movil', [FotoOrdenController::class, 'enlaceMovil'])->middleware('permission:ordenes.crear|ordenes.editar');

        // plantillas de servicios (FRP por ISP $250…) para los teléfonos de locatarios
        Route::middleware('permission:telefonos.crear|telefonos.editar')->group(function () {
            Route::get('plantillas-servicio', [PlantillaServicioController::class, 'index']);
            Route::post('plantillas-servicio', [PlantillaServicioController::class, 'store']);
            Route::delete('plantillas-servicio/{plantilla}', [PlantillaServicioController::class, 'destroy']);
        });
        Route::get('ordenes-tecnicos', [OrdenReparacionController::class, 'tecnicos'])->middleware('permission:ordenes.ver');
        Route::get('ordenes', [OrdenReparacionController::class, 'index'])->middleware('permission:ordenes.ver');
        Route::get('ordenes/{orden}', [OrdenReparacionController::class, 'show'])->middleware('permission:ordenes.ver');
        Route::get('ordenes/{orden}/recibo', [OrdenReparacionController::class, 'recibo'])->middleware('permission:ordenes.ver');
        Route::delete('ordenes/{orden}/firma', [FirmaController::class, 'quitarOrden'])->middleware('permission:ordenes.editar');
        Route::get('ordenes/{orden}/pdf', [OrdenReparacionController::class, 'pdf'])->middleware('permission:ordenes.ver');
        Route::post('ordenes', [OrdenReparacionController::class, 'store'])->middleware('permission:ordenes.crear');
        Route::post('ordenes/{orden}/accion', [OrdenReparacionController::class, 'accion'])->middleware('permission:ordenes.editar|ordenes.cambiar_estado|ordenes.cobrar');
        Route::put('ordenes/{orden}', [OrdenReparacionController::class, 'update'])->middleware('permission:ordenes.editar|ordenes.cambiar_estado');
        Route::delete('ordenes/{orden}', [OrdenReparacionController::class, 'destroy'])->middleware('permission:ordenes.eliminar');
        // refacciones de cada reparación (del inventario o compradas fuera)
        Route::get('ordenes-refacciones/productos', [OrdenRefaccionController::class, 'productos'])->middleware('permission:ordenes.editar');
        Route::post('ordenes/{orden}/refacciones', [OrdenRefaccionController::class, 'store'])->middleware('permission:ordenes.editar');
        Route::delete('ordenes/{orden}/refacciones/{refaccion}', [OrdenRefaccionController::class, 'destroy'])->middleware('permission:ordenes.editar');

        // teléfonos de locatarios
        Route::get('telefonos/exportar', [TelefonoController::class, 'exportar'])->middleware('permission:telefonos.ver');
        Route::get('telefonos', [TelefonoController::class, 'index'])->middleware('permission:telefonos.ver');
        Route::get('telefonos/{telefono}', [TelefonoController::class, 'show'])->middleware('permission:telefonos.ver');
        Route::post('telefonos', [TelefonoController::class, 'store'])->middleware('permission:telefonos.crear');
        Route::post('telefonos/liquidar', [TelefonoController::class, 'liquidarVarios'])->middleware('permission:telefonos.cobrar');
        Route::post('telefonos/{telefono}/accion', [TelefonoController::class, 'accion'])->middleware('permission:telefonos.editar|telefonos.cobrar');
        // abonar a un locatario un monto que se descuenta de sus trabajos ya hechos
        Route::get('abono-locatario/{locatario}', [AbonoLocatarioController::class, 'plan'])->middleware('permission:telefonos.cobrar');
        Route::post('abono-locatario/{locatario}', [AbonoLocatarioController::class, 'abonar'])->middleware('permission:telefonos.cobrar');
        Route::put('telefonos/{telefono}', [TelefonoController::class, 'update'])->middleware('permission:telefonos.editar');
        Route::delete('telefonos/{telefono}', [TelefonoController::class, 'destroy'])->middleware('permission:telefonos.eliminar');

        Route::get('resumen', [ResumenController::class, 'index'])->middleware('permission:resumen.ver');

        Route::get('saldos', [SaldoFavorController::class, 'index'])->middleware('permission:saldos.ver');
        Route::middleware('permission:saldos.gestionar')->group(function () {
            Route::post('saldos/deposito', [SaldoFavorController::class, 'deposito']);
            Route::post('saldos/{locatario}/aplicar', [SaldoFavorController::class, 'aplicar']);
            Route::post('saldos/{locatario}/devolver', [SaldoFavorController::class, 'devolver']);
            Route::delete('saldos/movimiento/{credito}', [SaldoFavorController::class, 'eliminar']);
        });

        // inventario
        Route::get('inventario-resurtir', [InventarioController::class, 'resurtir'])->middleware('permission:inventario.ver');
        Route::get('inventario-resurtir/exportar', [InventarioController::class, 'exportarResurtir'])->middleware('permission:inventario.ver');
        Route::get('inventario-mas-vendidos', [InventarioController::class, 'masVendidos'])->middleware('permission:inventario.ver');
        Route::get('inventario-buscar', [InventarioController::class, 'buscar'])->middleware('permission:inventario.ver');
        Route::get('inventario-codigo', [InventarioController::class, 'codigo'])->middleware('permission:inventario.crear|inventario.editar');
        // importar desde Excel: da de alta, edita y ajusta existencias, así que pide los tres permisos
        Route::middleware(['permission:inventario.crear', 'permission:inventario.editar', 'permission:inventario.movimiento'])->group(function () {
            Route::post('inventario-importar/vista-previa', [ImportarInventarioController::class, 'vistaPrevia']);
            Route::post('inventario-importar', [ImportarInventarioController::class, 'importar']);
        });
        // personalizar documentos y formularios (los formularios la leen con cualquier permiso)
        Route::get('personalizacion', [PersonalizacionController::class, 'show']);
        Route::put('personalizacion', [PersonalizacionController::class, 'update'])->middleware('permission:configuracion.editar');
        Route::post('personalizacion/vista-previa/{doc}', [PersonalizacionController::class, 'vistaPrevia'])->middleware('permission:configuracion.editar');

        Route::get('autocontestador', [AutocontestadorController::class, 'show'])->middleware('permission:inventario.ver');
        Route::put('autocontestador', [AutocontestadorController::class, 'update'])->middleware('permission:configuracion.editar');
        Route::get('inventario', [InventarioController::class, 'index'])->middleware('permission:inventario.ver');
        Route::get('inventario/{inventario}', [InventarioController::class, 'show'])->middleware('permission:inventario.ver');
        Route::get('inventario/{producto}/kardex', [InventarioController::class, 'kardex'])->middleware('permission:inventario.ver');
        Route::post('inventario', [InventarioController::class, 'store'])->middleware('permission:inventario.crear');
        Route::post('inventario/{producto}/movimiento', [InventarioController::class, 'movimiento'])->middleware('permission:inventario.movimiento');
        // si aquí no hay: en qué otras sucursales o almacenes sí, y traerlas (desde inventario, punto de venta o reparación)
        Route::get('inventario/{producto}/donde-hay', [InventarioController::class, 'dondeHay'])->middleware('permission:inventario.ver|ventas.crear|ordenes.editar');
        Route::post('inventario/{producto}/traer', [InventarioController::class, 'traer'])->middleware('permission:inventario.movimiento');
        Route::put('inventario/{inventario}', [InventarioController::class, 'update'])->middleware('permission:inventario.editar');
        Route::post('inventario/{producto}/imagen', [InventarioController::class, 'ponerImagen'])->middleware('permission:inventario.crear|inventario.editar');
        Route::delete('inventario/{producto}/imagen', [InventarioController::class, 'quitarImagen'])->middleware('permission:inventario.editar');
        Route::delete('inventario/{inventario}', [InventarioController::class, 'destroy'])->middleware('permission:inventario.eliminar');

        // punto de venta
        Route::get('ventas', [VentaController::class, 'index'])->middleware('permission:ventas.ver');
        Route::get('ventas/catalogo', [VentaController::class, 'catalogo'])->middleware('permission:ventas.crear');
        // productos conseguidos en otro local: qué se debe y pagos
        Route::middleware('permission:salidas.crear')->group(function () {
            Route::get('ventas/otros-locales', [OtrosLocalesController::class, 'index']);
            Route::post('ventas/otros-locales/liquidar', [OtrosLocalesController::class, 'liquidar']);
            Route::post('ventas/otros-locales/{detalle}/deshacer', [OtrosLocalesController::class, 'deshacer'])->whereNumber('detalle');
        });
        Route::get('ventas/{venta}', [VentaController::class, 'show'])->middleware('permission:ventas.ver');
        Route::get('ventas/{venta}/ticket', [VentaController::class, 'ticket'])->middleware('permission:ventas.ver');
        Route::get('ventas/{venta}/pdf', [VentaController::class, 'pdf'])->middleware('permission:ventas.ver');
        Route::post('ventas', [VentaController::class, 'store'])->middleware('permission:ventas.crear');
        Route::post('ventas/{venta}/abonar', [VentaController::class, 'abonar'])->middleware('permission:ventas.cobrar');
        Route::post('ventas/{venta}/devolver', [VentaController::class, 'devolver'])->middleware('permission:ventas.devolver');
        Route::post('ventas/{venta}/cancelar', [VentaController::class, 'cancelar'])->middleware('permission:ventas.cancelar');

        // caja
        // recepción de consolas
        Route::get('consolas', [RecepcionConsolaController::class, 'index'])->middleware('permission:consolas.ver');
        Route::post('consolas', [RecepcionConsolaController::class, 'store'])->middleware('permission:consolas.crear');
        Route::put('consolas-pie', [RecepcionConsolaController::class, 'pie'])->middleware('permission:consolas.editar');
        Route::get('consolas/{consola}', [RecepcionConsolaController::class, 'show'])->middleware('permission:consolas.ver');
        Route::put('consolas/{consola}', [RecepcionConsolaController::class, 'update'])->middleware('permission:consolas.editar');
        Route::post('consolas/{consola}/entregar', [RecepcionConsolaController::class, 'entregar'])->middleware('permission:consolas.editar');
        Route::delete('consolas/{consola}/firma', [FirmaController::class, 'quitarConsola'])->middleware('permission:consolas.editar');
        Route::get('consolas/{consola}/pdf', [RecepcionConsolaController::class, 'pdf'])->middleware('permission:consolas.ver');
        Route::delete('consolas/{consola}', [RecepcionConsolaController::class, 'destroy'])->middleware('permission:consolas.eliminar');

        Route::get('salidas', [SalidaController::class, 'index'])->middleware('permission:salidas.ver');
        Route::post('salidas', [SalidaController::class, 'store'])->middleware('permission:salidas.crear');
        Route::put('salidas/{salida}', [SalidaController::class, 'update'])->middleware('permission:salidas.editar');
        Route::delete('salidas/{salida}', [SalidaController::class, 'destroy'])->middleware('permission:salidas.eliminar');

        // solo el rol Administrador (lo revisa el controlador): no se puede dar a otros roles
        Route::get('ganancias/sucursales', [\App\Http\Controllers\GananciaSucursalController::class, 'index']);

        Route::get('cortes', [CorteController::class, 'index'])->middleware('permission:cortes.ver');
        Route::get('cortes/historial', [CorteController::class, 'historial'])->middleware('permission:cortes.ver');
        Route::get('cortes/resumen', [CorteController::class, 'resumen'])->middleware('permission:cortes.ver');
        Route::get('cortes/exportar', [CorteController::class, 'exportar'])->middleware('permission:cortes.ver');
        Route::post('cortes', [CorteController::class, 'store'])->middleware('permission:cortes.guardar');
        // abrir y cerrar caja (con el fondo contado al abrir)
        Route::post('cortes/abrir', [CorteController::class, 'abrir'])->middleware('permission:cortes.guardar');
        Route::post('cortes/cerrar', [CorteController::class, 'cerrar'])->middleware('permission:cortes.guardar');

        Route::get('configuracion', [ConfiguracionController::class, 'edit'])->middleware('permission:configuracion.ver');
        Route::post('configuracion', [ConfiguracionController::class, 'update'])->middleware('permission:configuracion.editar');
        // qué módulos usa el taller (los apagados se ocultan del menú)
        Route::get('modulos', [ModuloController::class, 'index'])->middleware('permission:configuracion.ver');
        Route::put('modulos', [ModuloController::class, 'update'])->middleware('permission:configuracion.editar');
        Route::get('whatsapp/locatarios', [ConfiguracionController::class, 'whatsappLocatarios'])->middleware('permission:configuracion.ver');
        Route::put('whatsapp/locatarios', [ConfiguracionController::class, 'guardarWhatsappLocatarios'])->middleware('permission:configuracion.editar');

        // API de WhatsApp Cloud (Meta)
        Route::get('whatsapp-api', [WhatsAppApiController::class, 'show'])->middleware('permission:configuracion.ver');
        Route::put('whatsapp-api', [WhatsAppApiController::class, 'update'])->middleware('permission:configuracion.editar');
        Route::post('whatsapp-api/probar', [WhatsAppApiController::class, 'probar'])->middleware('permission:configuracion.ver');
        Route::get('whatsapp-api/evolution/estado', [WhatsAppApiController::class, 'evolutionEstado'])->middleware('permission:configuracion.ver');
        Route::post('whatsapp-api/evolution/conectar', [WhatsAppApiController::class, 'evolutionConectar'])->middleware('permission:configuracion.editar');
        Route::post('whatsapp-api/evolution/desconectar', [WhatsAppApiController::class, 'evolutionDesconectar'])->middleware('permission:configuracion.editar');
        Route::post('whatsapp/enviar', [WhatsAppApiController::class, 'enviar'])->middleware('throttle:30,1');
        Route::get('whatsapp/mensajes', [WhatsAppApiController::class, 'mensajes'])->middleware('permission:configuracion.ver');
        Route::post('whatsapp/mensajes/{mensaje}/reenviar', [WhatsAppApiController::class, 'reenviar'])->middleware(['permission:configuracion.ver', 'throttle:30,1']);
        // chats: conversaciones con lo que llega y lo que se manda, y responder desde ahí
        Route::get('whatsapp/chats', [WhatsAppChatController::class, 'index'])->middleware('permission:configuracion.ver');
        Route::post('whatsapp/chats/recibir', [WhatsAppChatController::class, 'recibir'])->middleware('permission:configuracion.editar');
        Route::get('whatsapp/chats/{telefono}', [WhatsAppChatController::class, 'show'])->middleware('permission:configuracion.ver')->where('telefono', '\d{8,20}');
        Route::post('whatsapp/chats/{telefono}', [WhatsAppChatController::class, 'responder'])->middleware(['permission:configuracion.ver', 'throttle:60,1'])->where('telefono', '\d{8,20}');

        // administrador de cada taller
        Route::get('sucursales', [SucursalController::class, 'index'])->middleware('permission:ordenes.ver|sucursales.ver');
        Route::post('sucursales', [SucursalController::class, 'store'])->middleware('permission:sucursales.crear');
        Route::put('sucursales/{sucursal}', [SucursalController::class, 'update'])->middleware('permission:sucursales.editar');
        Route::delete('sucursales/{sucursal}', [SucursalController::class, 'destroy'])->middleware('permission:sucursales.eliminar');

        Route::get('usuarios', [UserController::class, 'index'])->middleware('permission:usuarios.ver');
        Route::get('usuarios/{user}', [UserController::class, 'show'])->middleware('permission:usuarios.ver');
        Route::post('usuarios', [UserController::class, 'store'])->middleware('permission:usuarios.crear');
        Route::put('usuarios/{user}', [UserController::class, 'update'])->middleware('permission:usuarios.editar');
        Route::post('usuarios/{user}/restablecer', [UserController::class, 'restablecer'])->middleware(['permission:usuarios.editar', 'throttle:20,1']);
        Route::delete('usuarios/{user}', [UserController::class, 'destroy'])->middleware('permission:usuarios.eliminar');

        Route::get('roles', [RoleController::class, 'index'])->middleware('permission:roles.ver');
        Route::get('roles/{role}', [RoleController::class, 'show'])->middleware('permission:roles.ver');
        Route::post('roles', [RoleController::class, 'store'])->middleware('permission:roles.crear');
        Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.editar');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.eliminar');
        Route::get('permisos', [PermissionController::class, 'index'])->middleware('permission:roles.ver');

        Route::get('bitacora', [BitacoraController::class, 'index'])->middleware('permission:bitacora.ver');
        Route::get('respaldo', fn (Request $r) => response()->download(Respaldo::crear($r->user()->taller_id))->deleteFileAfterSend())
            ->middleware('permission:respaldo.descargar');
    });
});
