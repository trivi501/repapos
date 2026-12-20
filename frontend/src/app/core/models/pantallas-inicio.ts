export interface PantallaInicio {
  ruta: string;
  etiqueta: string;
  descripcion: string;
  icono: string;
  color: string;
  permisos: string[];
}

/** Pantallas que cada usuario puede elegir para ver primero (las mismas que PerfilController::PANTALLAS). */
export const PANTALLAS_INICIO: PantallaInicio[] = [
  { ruta: 'dashboard', etiqueta: 'Panel', descripcion: 'Resumen del negocio', icono: 'home', color: 'indigo', permisos: [] },
  { ruta: 'ventas/nueva', etiqueta: 'Punto de venta', descripcion: 'Listo para cobrar', icono: 'shopping-cart', color: 'verde', permisos: ['ventas.crear'] },
  { ruta: 'ventas', etiqueta: 'Ventas', descripcion: 'Lo vendido y por cobrar', icono: 'receipt', color: 'verde', permisos: ['ventas.ver'] },
  { ruta: 'inventario', etiqueta: 'Inventario', descripcion: 'Productos y existencias', icono: 'package', color: 'ambar', permisos: ['inventario.ver'] },
  { ruta: 'caja', etiqueta: 'Abrir / cerrar caja', descripcion: 'Fondo y corte del turno', icono: 'cash-register', color: 'ambar', permisos: ['cortes.guardar'] },
  { ruta: 'corte', etiqueta: 'Ver caja', descripcion: 'Entradas y salidas de hoy', icono: 'cash', color: 'verde', permisos: ['cortes.ver'] },
  { ruta: 'reparaciones', etiqueta: 'Reparaciones', descripcion: 'Órdenes del taller', icono: 'tool', color: 'naranja', permisos: ['ordenes.ver'] },
  { ruta: 'telefonos', etiqueta: 'Teléfonos', descripcion: 'Equipos de locatarios', icono: 'device-mobile', color: 'azul', permisos: ['telefonos.ver'] },
];
