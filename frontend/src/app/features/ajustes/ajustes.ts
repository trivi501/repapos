import { Component, OnInit, computed, inject } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { AuthService } from '../../core/services/auth.service';
import { AppIcono } from '../../shared/icono';

interface Pestana {
  ruta: string;
  etiqueta: string;
  icono: string;
  permisos: string[];
}

/** Todas las pestañas de Ajustes, en el orden en que se muestran. */
export const PESTANAS_AJUSTES: Pestana[] = [
  { ruta: 'general', etiqueta: 'Configuración', icono: 'settings', permisos: ['configuracion.ver'] },
  { ruta: 'personalizar', etiqueta: 'Notas y formularios', icono: 'file-text', permisos: ['configuracion.ver'] },
  { ruta: 'colores', etiqueta: 'Colores', icono: 'palette', permisos: ['configuracion.ver'] },
  { ruta: 'whatsapp', etiqueta: 'Mensajes de WhatsApp', icono: 'message-circle', permisos: ['configuracion.ver'] },
  { ruta: 'locatarios', etiqueta: 'WhatsApp de locatarios', icono: 'address-book', permisos: ['configuracion.ver'] },
  { ruta: 'usuarios', etiqueta: 'Usuarios', icono: 'users', permisos: ['usuarios.ver'] },
  { ruta: 'roles', etiqueta: 'Roles y permisos', icono: 'shield-lock', permisos: ['roles.crear'] },
  { ruta: 'sucursales', etiqueta: 'Sucursales', icono: 'building-store', permisos: ['sucursales.ver'] },
  { ruta: 'modulos', etiqueta: 'Módulos', icono: 'puzzle', permisos: ['configuracion.ver'] },
  { ruta: 'suscripcion', etiqueta: 'Suscripción', icono: 'credit-card', permisos: [] },
];

/** Ajustes del taller en una sola pantalla: cada sección es una pestaña. */
@Component({
  selector: 'app-ajustes',
  standalone: true,
  imports: [RouterOutlet, RouterLink, RouterLinkActive, AppIcono],
  template: `
    <h1>Ajustes</h1>
    <nav class="pestanas-ajustes" aria-label="Secciones de ajustes">
      @for (p of pestanas(); track p.ruta) {
        <a [routerLink]="p.ruta" routerLinkActive="activa" ariaCurrentWhenActive="page"><app-icono [n]="p.icono" />{{ p.etiqueta }}</a>
      }
    </nav>
    <div class="ajustes-contenido">
      <router-outlet />
    </div>
  `,
})
export class Ajustes {
  private readonly auth = inject(AuthService);
  readonly pestanas = computed(() => {
    this.auth.usuarioActual();
    return PESTANAS_AJUSTES.filter((p) => this.auth.tieneAlgunPermiso(p.permisos));
  });
}

/** /ajustes sin pestaña: abre la primera que el usuario puede ver. */
@Component({ selector: 'app-ajustes-inicio', standalone: true, template: '' })
export class AjustesInicio implements OnInit {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  ngOnInit(): void {
    const primera = PESTANAS_AJUSTES.find((p) => this.auth.tieneAlgunPermiso(p.permisos));
    this.router.navigate(['/ajustes', primera?.ruta ?? 'suscripcion'], { replaceUrl: true });
  }
}
