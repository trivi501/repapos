import { inject } from '@angular/core';
import { CanActivateFn, Router, Routes } from '@angular/router';
import { authGuard } from './core/guards/auth.guard';
import { adminGuard, permissionGuard } from './core/guards/permission.guard';
import { AuthService } from './core/services/auth.service';

/** La página de venta es para visitantes: quien ya inició sesión va a su pantalla de trabajo. */
const soloVisitantes: CanActivateFn = () => {
  const auth = inject(AuthService);
  return auth.estaAutenticado() ? inject(Router).parseUrl(auth.rutaInicial()) : true;
};

const conPermiso = (...permisos: string[]) => ({ canActivate: [permissionGuard], data: { permisos } });

export const routes: Routes = [
  // ---- públicas
  {
    path: '',
    pathMatch: 'full',
    canActivate: [soloVisitantes],
    loadComponent: () => import('./features/publico/inicio').then((m) => m.Inicio),
  },
  {
    path: 'login',
    loadComponent: () => import('./features/login/login').then((m) => m.Login),
  },
  {
    path: 'olvide-contrasena',
    loadComponent: () => import('./features/publico/olvide-contrasena').then((m) => m.OlvideContrasena),
  },
  {
    // enlace del correo para poner contraseña nueva
    path: 'restablecer/:token',
    loadComponent: () => import('./features/publico/restablecer-contrasena').then((m) => m.RestablecerContrasena),
  },
  {
    path: 'registro',
    canActivate: [soloVisitantes],
    loadComponent: () => import('./features/publico/registro').then((m) => m.Registro),
  },
  {
    // el cliente llega aquí con el enlace de su comprobante o de WhatsApp
    path: 'orden/:token',
    loadComponent: () => import('./features/publico/orden-estado').then((m) => m.OrdenEstado),
  },
  {
    // el cliente firma de enterado su orden o su recepción de consola (enlace de WhatsApp o en el mostrador)
    path: 'firmar/:tipo/:token',
    loadComponent: () => import('./features/publico/firmar').then((m) => m.Firmar),
  },
  {
    // el cliente pregunta si hay una pieza (autocontestador), sin iniciar sesión
    path: 'piezas/:token',
    loadComponent: () => import('./features/publico/piezas').then((m) => m.Piezas),
  },
  {
    // el cliente consulta su reparación sin iniciar sesión
    path: 'consulta',
    loadComponent: () => import('./features/consulta/consulta').then((m) => m.Consulta),
  },
  {
    path: 'consulta/:folio',
    loadComponent: () => import('./features/consulta/consulta').then((m) => m.Consulta),
  },

  // ---- para imprimir: sin el menú del sistema
  {
    // el comprobante se imprime en ticket de 80 mm; la hoja carta queda como opción
    path: 'reparaciones/:id/recibo',
    canActivate: [authGuard, permissionGuard],
    data: { permisos: ['ordenes.ver'] },
    loadComponent: () => import('./features/reparaciones/recibo-ticket').then((m) => m.ReciboTicket),
  },
  {
    path: 'reparaciones/:id/recibo-hoja',
    canActivate: [authGuard, permissionGuard],
    data: { permisos: ['ordenes.ver'] },
    loadComponent: () => import('./features/reparaciones/recibo').then((m) => m.Recibo),
  },
  {
    path: 'ventas/:id/ticket',
    canActivate: [authGuard, permissionGuard],
    data: { permisos: ['ventas.ver'] },
    loadComponent: () => import('./features/ventas/venta-ticket').then((m) => m.VentaTicket),
  },
  {
    path: 'corte/ticket',
    canActivate: [authGuard, permissionGuard],
    data: { permisos: ['cortes.ver'] },
    loadComponent: () => import('./features/corte/corte-ticket').then((m) => m.CorteTicket),
  },

  // ---- sistema
  {
    path: '',
    loadComponent: () => import('./layout/shell/shell').then((m) => m.Shell),
    canActivate: [authGuard],
    children: [
      { path: 'dashboard', loadComponent: () => import('./features/dashboard/dashboard').then((m) => m.Dashboard) },
      { path: 'bienvenida', loadComponent: () => import('./features/publico/bienvenida').then((m) => m.Bienvenida) },
      { path: 'perfil', loadComponent: () => import('./features/perfil/perfil').then((m) => m.Perfil) },
      { path: 'suscripcion', redirectTo: 'ajustes/suscripcion' },

      // locatarios
      { path: 'telefonos', ...conPermiso('telefonos.ver'), loadComponent: () => import('./features/telefonos/telefonos').then((m) => m.Telefonos) },
      // el alta y la edición ahora son una ventana sobre la lista; las direcciones viejas la abren
      { path: 'telefonos/nuevo', redirectTo: () => inject(Router).createUrlTree(['/telefonos'], { queryParams: { nuevo: 1 } }) },
      {
        path: 'telefonos/:id/editar',
        redirectTo: ({ params }) => inject(Router).createUrlTree(['/telefonos'], { queryParams: { editar: params['id'] } }),
      },
      { path: 'resumen', ...conPermiso('resumen.ver'), loadComponent: () => import('./features/resumen/resumen').then((m) => m.Resumen) },
      { path: 'saldos', ...conPermiso('saldos.ver'), loadComponent: () => import('./features/saldos/saldos').then((m) => m.Saldos) },

      // clientes finales
      { path: 'clientes', ...conPermiso('clientes.ver'), loadComponent: () => import('./features/clientes/clientes').then((m) => m.Clientes) },
      { path: 'equipos', ...conPermiso('equipos.ver'), loadComponent: () => import('./features/equipos/equipos').then((m) => m.Equipos) },
      { path: 'reparaciones', ...conPermiso('ordenes.ver'), loadComponent: () => import('./features/ordenes/ordenes').then((m) => m.Ordenes) },
      { path: 'reparaciones/crear', ...conPermiso('ordenes.crear'), loadComponent: () => import('./features/reparaciones/reparacion-form').then((m) => m.ReparacionForm) },
      { path: 'reparaciones/:id', ...conPermiso('ordenes.ver'), loadComponent: () => import('./features/reparaciones/reparacion-detalle').then((m) => m.ReparacionDetalle) },
      { path: 'reparaciones/:id/editar', ...conPermiso('ordenes.editar', 'ordenes.cambiar_estado'), loadComponent: () => import('./features/reparaciones/reparacion-form').then((m) => m.ReparacionForm) },
      { path: 'ordenes', redirectTo: 'reparaciones' },

      // ventas e inventario
      { path: 'ventas', ...conPermiso('ventas.ver'), loadComponent: () => import('./features/ventas/ventas').then((m) => m.Ventas) },
      { path: 'ventas/nueva', ...conPermiso('ventas.crear'), loadComponent: () => import('./features/ventas/venta-nueva').then((m) => m.VentaNueva) },
      { path: 'ventas/otros-locales', ...conPermiso('salidas.crear'), loadComponent: () => import('./features/ventas/otros-locales').then((m) => m.OtrosLocales) },
      { path: 'ventas/:id', ...conPermiso('ventas.ver'), loadComponent: () => import('./features/ventas/venta-detalle').then((m) => m.VentaDetalle) },
      { path: 'inventario', ...conPermiso('inventario.ver'), loadComponent: () => import('./features/inventario/inventario').then((m) => m.Inventario) },
      { path: 'autocontestador', ...conPermiso('inventario.ver'), loadComponent: () => import('./features/inventario/autocontestador').then((m) => m.Autocontestador) },
      { path: 'inventario/etiquetas', ...conPermiso('inventario.ver'), loadComponent: () => import('./features/inventario/etiquetas').then((m) => m.Etiquetas) },
      { path: 'inventario/importar', ...conPermiso('inventario.crear'), loadComponent: () => import('./features/inventario/importar-inventario').then((m) => m.ImportarInventario) },
      { path: 'inventario/nuevo', ...conPermiso('inventario.crear'), loadComponent: () => import('./features/inventario/producto-form').then((m) => m.ProductoForm) },
      { path: 'inventario/:id/editar', ...conPermiso('inventario.editar'), loadComponent: () => import('./features/inventario/producto-form').then((m) => m.ProductoForm) },
      { path: 'inventario/:id/kardex', ...conPermiso('inventario.ver'), loadComponent: () => import('./features/inventario/kardex').then((m) => m.Kardex) },

      // caja
      { path: 'ganancias', canActivate: [adminGuard], loadComponent: () => import('./features/ganancias/ganancias').then((m) => m.Ganancias) },
      { path: 'corte', ...conPermiso('cortes.ver'), loadComponent: () => import('./features/corte/corte').then((m) => m.Corte) },
      { path: 'caja', ...conPermiso('cortes.guardar'), loadComponent: () => import('./features/corte/caja').then((m) => m.Caja) },
      { path: 'corte/historial', ...conPermiso('cortes.ver'), loadComponent: () => import('./features/corte/corte-historial').then((m) => m.CorteHistorial) },
      { path: 'consolas', ...conPermiso('consolas.ver'), loadComponent: () => import('./features/consolas/consolas').then((m) => m.Consolas) },
      { path: 'salidas',...conPermiso('salidas.ver'), loadComponent: () => import('./features/salidas/salidas').then((m) => m.Salidas) },

      // ajustes: una sola pantalla con pestañas
      {
        path: 'ajustes',
        loadComponent: () => import('./features/ajustes/ajustes').then((m) => m.Ajustes),
        children: [
          { path: '', pathMatch: 'full', loadComponent: () => import('./features/ajustes/ajustes').then((m) => m.AjustesInicio) },
          { path: 'general', ...conPermiso('configuracion.ver'), loadComponent: () => import('./features/configuracion/configuracion').then((m) => m.Configuracion) },
          // la misma pantalla de configuración, una parte por pestaña
          ...['whatsapp-conexion', 'mensajes-locatarios', 'mensajes-clientes', 'descargas'].map((seccion) => ({
            path: seccion, canActivate: [permissionGuard], data: { permisos: ['configuracion.ver'], seccion },
            loadComponent: () => import('./features/configuracion/configuracion').then((m) => m.Configuracion),
          })),
          { path: 'personalizar', ...conPermiso('configuracion.ver'), loadComponent: () => import('./features/configuracion/personalizar').then((m) => m.Personalizar) },
          { path: 'colores', ...conPermiso('configuracion.ver'), loadComponent: () => import('./features/configuracion/colores').then((m) => m.ColoresApp) },
          { path: 'modulos', ...conPermiso('configuracion.ver'), loadComponent: () => import('./features/configuracion/modulos').then((m) => m.Modulos) },
          { path: 'whatsapp', ...conPermiso('configuracion.ver'), loadComponent: () => import('./features/configuracion/whatsapp-mensajes').then((m) => m.WhatsAppChats) },
          { path: 'locatarios', ...conPermiso('configuracion.ver'), loadComponent: () => import('./features/configuracion/whatsapp-locatarios').then((m) => m.WhatsAppLocatarios) },
          { path: 'usuarios', ...conPermiso('usuarios.ver'), loadComponent: () => import('./features/usuarios/usuarios').then((m) => m.Usuarios) },
          { path: 'sucursales', ...conPermiso('sucursales.ver'), loadComponent: () => import('./features/sucursales/sucursales').then((m) => m.Sucursales) },
          { path: 'bitacora', ...conPermiso('bitacora.ver'), loadComponent: () => import('./features/bitacora/bitacora').then((m) => m.Bitacora) },
          { path: 'roles', ...conPermiso('roles.crear'), loadComponent: () => import('./features/roles/roles').then((m) => m.Roles) },
          { path: 'inicio', loadComponent: () => import('./features/ajustes/pantalla-inicio').then((m) => m.PantallaInicio) },
          { path: 'suscripcion', loadComponent: () => import('./features/suscripcion/suscripcion').then((m) => m.Suscripcion) },
        ],
      },
      // direcciones de antes
      { path: 'configuracion', redirectTo: 'ajustes/general' },
      { path: 'personalizar', redirectTo: 'ajustes/personalizar' },
      { path: 'modulos', redirectTo: 'ajustes/modulos' },
      { path: 'whatsapp/mensajes', redirectTo: 'ajustes/whatsapp' },
      { path: 'whatsapp/locatarios', redirectTo: 'ajustes/locatarios' },
      { path: 'usuarios', redirectTo: 'ajustes/usuarios' },
      { path: 'sucursales', redirectTo: 'ajustes/sucursales' },
      { path: 'roles', redirectTo: 'ajustes/roles' },

      // dueño del sistema
      { path: 'admin/errores', ...conPermiso('talleres.administrar'), loadComponent: () => import('./features/admin/errores').then((m) => m.Errores) },
      { path: 'admin/talleres', ...conPermiso('talleres.administrar'), loadComponent: () => import('./features/admin/talleres').then((m) => m.Talleres) },
      { path: 'admin/referidos', ...conPermiso('talleres.administrar'), loadComponent: () => import('./features/admin/referidos').then((m) => m.AdminReferidos) },
    ],
  },
  { path: '**', redirectTo: '' },
];
