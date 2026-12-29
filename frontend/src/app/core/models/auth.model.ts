export interface TallerActual {
  id: number;
  nombre: string;
  logo_url: string | null;
  vigente: boolean;
  estado_texto: string;
  /** La API de WhatsApp Cloud está activa: los botones de WhatsApp envían directo. */
  whatsapp_api?: boolean;
}

export interface Usuario {
  id: number;
  name: string;
  usuario?: string | null;
  email: string | null;
  roles: string[];
  permissions?: string[];
  es_superadmin?: boolean;
  /** Minutos sin actividad para cerrar la sesión web (0 = nunca); lo elige el taller en Configuración. */
  inactividad_minutos?: number;
  sucursal_id?: number | null;
  /** Pantalla que eligió ver primero al entrar (null = automática). */
  pantalla_inicial?: string | null;
  sucursales?: { id: number; nombre: string; es_almacen?: boolean; /** Su WhatsApp (propio o el general) envía directo. */ whatsapp_api?: boolean }[];
  taller?: TallerActual | null;
  /** Módulos que usa el taller (Configuración > Módulos). */
  modulos?: string[];
}

export interface LoginResponse {
  token: string;
  user: Usuario;
  message?: string;
}
