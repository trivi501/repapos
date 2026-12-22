import { Component, OnInit, computed, inject } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { filter, map } from 'rxjs';
import { AuthService } from '../../core/services/auth.service';
import { AppIcono } from '../../shared/icono';

interface Pestana {
  ruta: string;
  etiqueta: string;
  permisos: string[];
}

interface Grupo {
  etiqueta: string;
  icono: string;
  pestanas: Pestana[];
}

/** Ajustes agrupados: cada grupo es una pestaña y adentro tiene sus secciones, en el orden en que se muestran. */
export const GRUPOS_AJUSTES: Grupo[] = [
  {
    etiqueta: 'Taller', icono: 'building-store', pestanas: [
      { ruta: 'general', etiqueta: 'Datos y seguridad', permisos: ['configuracion.ver'] },
      { ruta: 'sucursales', etiqueta: 'Sucursales', permisos: ['sucursales.ver'] },
      { ruta: 'modulos', etiqueta: 'Módulos', permisos: ['configuracion.ver'] },
      { ruta: 'suscripcion', etiqueta: 'Suscripción', permisos: [] },
    ],
  },
  {
    etiqueta: 'Usuarios', icono: 'users', pestanas: [
      { ruta: 'usuarios', etiqueta: 'Usuarios', permisos: ['usuarios.ver'] },
      { ruta: 'roles', etiqueta: 'Roles y permisos', permisos: ['roles.crear'] },
      { ruta: 'bitacora', etiqueta: 'Bitácora', permisos: ['bitacora.ver'] },
    ],
  },
  {
    etiqueta: 'WhatsApp', icono: 'brand-whatsapp', pestanas: [
      { ruta: 'whatsapp', etiqueta: 'Chats', permisos: ['configuracion.ver'] },
      { ruta: 'whatsapp-conexion', etiqueta: 'Conexión (envío directo)', permisos: ['configuracion.ver'] },
      { ruta: 'mensajes-locatarios', etiqueta: 'Mensajes a locatarios', permisos: ['configuracion.ver'] },
      { ruta: 'mensajes-clientes', etiqueta: 'Mensajes a clientes', permisos: ['configuracion.ver'] },
      { ruta: 'locatarios', etiqueta: 'Números de locatarios', permisos: ['configuracion.ver'] },
    ],
  },
  {
    etiqueta: 'Documentos y apariencia', icono: 'file-text', pestanas: [
      { ruta: 'personalizar', etiqueta: 'Notas y formularios', permisos: ['configuracion.ver'] },
      { ruta: 'colores', etiqueta: 'Colores', permisos: ['configuracion.ver'] },
    ],
  },
  {
    etiqueta: 'Mi inicio', icono: 'home', pestanas: [
      { ruta: 'inicio', etiqueta: 'Qué ver primero', permisos: [] },
    ],
  },
  {
    etiqueta: 'Descargas', icono: 'download', pestanas: [
      { ruta: 'descargas', etiqueta: 'App Android y conector USB', permisos: ['configuracion.ver'] },
    ],
  },
];

/** Todas las secciones en orden (para abrir la primera que el usuario puede ver). */
export const PESTANAS_AJUSTES: Pestana[] = GRUPOS_AJUSTES.flatMap((g) => g.pestanas);

/** Ajustes del taller en una sola pantalla: arriba los grupos, abajo las secciones del grupo elegido. */
@Component({
  selector: 'app-ajustes',
  standalone: true,
  imports: [RouterOutlet, RouterLink, RouterLinkActive, AppIcono],
  template: `
    <h1>Ajustes</h1>
    <nav class="pestanas-ajustes" aria-label="Grupos de ajustes">
      @for (g of grupos(); track g.etiqueta) {
        <a [routerLink]="g.pestanas[0].ruta" [class.activa]="g === grupoActual()" [attr.aria-current]="g === grupoActual() ? 'page' : null">
          <app-icono [n]="g.icono" />{{ g.etiqueta }}
        </a>
      }
    </nav>
    @if (grupoActual(); as g) {
      @if (g.pestanas.length > 1) {
        <nav class="subpestanas-ajustes" [attr.aria-label]="'Secciones de ' + g.etiqueta">
          @for (p of g.pestanas; track p.ruta) {
            <a [routerLink]="p.ruta" routerLinkActive="activa" ariaCurrentWhenActive="page">{{ p.etiqueta }}</a>
          }
        </nav>
      }
    }
    <div class="ajustes-contenido">
      <router-outlet />
    </div>
  `,
})
export class Ajustes {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  private readonly url = toSignal(
    this.router.events.pipe(filter((e) => e instanceof NavigationEnd), map(() => this.router.url)),
    { initialValue: this.router.url },
  );

  /** Grupos con solo las secciones que el usuario puede ver (sin grupos vacíos). */
  readonly grupos = computed(() => {
    this.auth.usuarioActual();
    return GRUPOS_AJUSTES
      .map((g) => ({ ...g, pestanas: g.pestanas.filter((p) => this.auth.tieneAlgunPermiso(p.permisos)) }))
      .filter((g) => g.pestanas.length);
  });

  readonly grupoActual = computed(() => {
    const seccion = this.url().split('?')[0].split('/')[2] ?? '';
    return this.grupos().find((g) => g.pestanas.some((p) => p.ruta === seccion)) ?? null;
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
