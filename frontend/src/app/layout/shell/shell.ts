import { Component, ElementRef, HostListener, OnInit, computed, inject, signal, viewChild } from '@angular/core';
import { NavigationStart, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { Subject, debounceTime, distinctUntilChanged, of, switchMap } from 'rxjs';
import { catchError } from 'rxjs/operators';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { TemaService } from '../../core/services/tema.service';
import { AppLogo } from '../../shared/ui';
import { AppIcono } from '../../shared/icono';
import { ESTADOS_ORDEN } from '../../core/models/taller.model';
import { PersonalizacionService } from '../../core/services/personalizacion.service';

interface ItemMenu {
  ruta: string;
  etiqueta: string;
  icono: string;
  /** Color del ícono (clase .ic-<color> en styles.scss). */
  color: string;
  permisos: string[];
  /** Solo si el taller tiene encendido este módulo. */
  modulo?: string;
  /** Solo el administrador del taller. */
  soloAdmin?: boolean;
  /** Se marca activa solo con la ruta exacta (para que /corte no se encienda en /corte/historial). */
  exacta?: boolean;
}

interface GrupoMenu {
  titulo: string;
  items: ItemMenu[];
}

const MENU: GrupoMenu[] = [
  { titulo: '', items: [{ ruta: '/dashboard', etiqueta: 'Panel', icono: 'home', color: 'indigo', permisos: [] }] },
  {
    titulo: 'Locatarios',
    items: [
      { ruta: '/telefonos', etiqueta: 'Teléfonos', icono: 'device-mobile', color: 'azul', permisos: ['telefonos.ver'] },
      { ruta: '/resumen', etiqueta: 'Resumen por locatario', icono: 'chart-bar', color: 'morado', permisos: ['resumen.ver'] },
      { ruta: '/saldos', etiqueta: 'Saldos a favor', icono: 'pig-money', color: 'rosa', permisos: ['saldos.ver'] },
    ],
  },
  {
    titulo: 'Clientes',
    items: [
      { ruta: '/reparaciones', etiqueta: 'Reparaciones', icono: 'tool', color: 'naranja', permisos: ['ordenes.ver'] },
      { ruta: '/consolas', etiqueta: 'Recepción de consolas', icono: 'device-gamepad-2', color: 'morado', permisos: ['consolas.ver'] },
      { ruta: '/clientes', etiqueta: 'Clientes', icono: 'user', color: 'turquesa', permisos: ['clientes.ver'], exacta: true },
      { ruta: '/clientes/referidos', etiqueta: 'Referidos', icono: 'users', color: 'verde', permisos: ['clientes.ver'] },
      { ruta: '/equipos', etiqueta: 'Equipos', icono: 'device-laptop', color: 'azul', permisos: ['equipos.ver'] },
    ],
  },
  {
    titulo: 'Ventas',
    items: [
      { ruta: '/ventas', etiqueta: 'Ventas del día', icono: 'receipt', color: 'verde', permisos: ['ventas.ver'], exacta: true },
      { ruta: '/ventas/otros-locales', etiqueta: 'Pagos a otros locales', icono: 'building-community', color: 'morado', permisos: ['salidas.crear'] },
      { ruta: '/inventario', etiqueta: 'Inventario', icono: 'package', color: 'ambar', permisos: ['inventario.ver'] },
      { ruta: '/autocontestador', etiqueta: 'Autocontestador de piezas', icono: 'robot', color: 'turquesa', permisos: ['inventario.ver'], modulo: 'autocontestador' },
    ],
  },
  {
    titulo: 'Caja',
    items: [
      { ruta: '/corte', etiqueta: 'Ver caja', icono: 'cash', color: 'verde', permisos: ['cortes.ver'], exacta: true },
      { ruta: '/caja', etiqueta: 'Abrir / cerrar caja', icono: 'cash-register', color: 'ambar', permisos: ['cortes.guardar'] },
      { ruta: '/corte/historial', etiqueta: 'Cortes anteriores', icono: 'history', color: 'indigo', permisos: ['cortes.ver'] },
      { ruta: '/ganancias', etiqueta: 'Ganancia por sucursal', icono: 'trending-up', color: 'turquesa', permisos: [], soloAdmin: true },
      { ruta: '/salidas', etiqueta: 'Salidas de dinero', icono: 'cash-banknote-move', color: 'rojo', permisos: ['salidas.ver'] },
    ],
  },
  {
    titulo: '',
    items: [
      { ruta: '/ajustes', etiqueta: 'Ajustes', icono: 'settings', color: 'gris', permisos: [] },
      { ruta: '/admin/talleres', etiqueta: 'Talleres', icono: 'building-community', color: 'indigo', permisos: ['talleres.administrar'] },
      { ruta: '/admin/errores', etiqueta: 'Errores', icono: 'alert-triangle', color: 'rojo', permisos: ['talleres.administrar'] },
    ],
  },
];

/** Botones de la barra de arriba para lo que más se da de alta. */
const RAPIDOS = [
  { ruta: '/telefonos', query: { nuevo: 1 }, etiqueta: 'Teléfono', icono: 'device-mobile', titulo: 'Dar de alta un teléfono de locatario (Alt + T)', permiso: 'telefonos.crear' },
  { ruta: '/reparaciones/crear', query: {}, etiqueta: 'Reparación', icono: 'tool', titulo: 'Nueva orden de reparación', permiso: 'ordenes.crear' },
  { ruta: '/ventas/nueva', query: {}, etiqueta: 'Venta', icono: 'shopping-cart', titulo: 'Nueva venta de mostrador', permiso: 'ventas.crear' },
];

interface Hallazgo {
  id: number;
  titulo: string;
  detalle?: string;
  estado?: string | null;
}

interface Resultados {
  reparaciones: Hallazgo[];
  telefonos: Hallazgo[];
  clientes: Hallazgo[];
  consolas: Hallazgo[];
}

export interface Opcion extends Hallazgo {
  grupo: string;
  ruta: unknown[];
  query?: Record<string, string | number>;
}

@Component({
  selector: 'app-shell',
  standalone: true,
  imports: [RouterOutlet, RouterLink, RouterLinkActive, AppLogo, AppIcono],
  templateUrl: './shell.html',
  styleUrl: './shell.scss',
})
export class Shell implements OnInit {
  readonly auth = inject(AuthService);
  readonly avisos = inject(AvisosService);
  readonly temaService = inject(TemaService);
  private readonly api = inject(ApiService);
  private readonly router = inject(Router);
  private readonly pers = inject(PersonalizacionService);

  readonly menuAbierto = signal(false);
  readonly menuUsuario = signal(false);

  readonly usuario = this.auth.usuarioActual;
  readonly menu = computed(() =>
    MENU.map((g) => ({ titulo: g.titulo, items: g.items.filter((i) => this.auth.tieneAlgunPermiso(i.permisos) && (!i.soloAdmin || this.auth.esAdmin()) && (!i.modulo || (this.usuario()?.modulos ?? []).includes(i.modulo))) })).filter((g) => g.items.length),
  );
  readonly rapidos = computed(() => {
    this.usuario();
    return RAPIDOS.filter((r) => this.auth.tienePermiso(r.permiso));
  });
  readonly taller = computed(() => this.usuario()?.taller);
  readonly inicio = computed(() => this.auth.rutaInicial());
  readonly iniciales = computed(() =>
    (this.usuario()?.name ?? '?').split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]).join('').toUpperCase(),
  );

  // ---- buscador general
  private readonly campoBusqueda = viewChild<ElementRef<HTMLInputElement>>('campoBusqueda');
  private readonly busqueda$ = new Subject<string>();
  readonly texto = signal('');
  readonly buscando = signal(false);
  readonly opciones = signal<Opcion[] | null>(null);
  readonly elegida = signal(0);

  ngOnInit(): void {
    // los colores del taller (Ajustes → Colores) se pintan en cuanto entra
    this.pers.cargar().subscribe({ error: () => undefined });
    // los avisos y menús no deben quedarse abiertos al cambiar de pantalla
    this.router.events.subscribe((e) => {
      if (e instanceof NavigationStart) {
        this.avisos.limpiar();
        this.menuUsuario.set(false);
      }
    });
    // roles y permisos pudieron cambiar desde que inició sesión
    this.auth.refrescar().subscribe();

    this.busqueda$
      .pipe(
        debounceTime(250),
        distinctUntilChanged(),
        switchMap((q) => {
          if (q.trim().length < 2) return of(null);
          this.buscando.set(true);
          return this.api.get<Resultados>('buscar', { q: q.trim() }).pipe(catchError(() => of(null)));
        }),
      )
      .subscribe((r) => {
        this.buscando.set(false);
        if (this.texto().trim().length < 2) return;
        this.opciones.set(r ? this.aplanar(r) : []);
        this.elegida.set(0);
      });
  }

  private aplanar(r: Resultados): Opcion[] {
    return [
      ...r.reparaciones.map((h) => ({ ...h, grupo: 'Reparaciones', ruta: ['/reparaciones', h.id] })),
      ...r.telefonos.map((h) => ({ ...h, grupo: 'Teléfonos de locatarios', ruta: ['/telefonos'], query: { ver: h.id } })),
      ...r.consolas.map((h) => ({ ...h, grupo: 'Consolas', ruta: ['/consolas'], query: { q: this.texto().trim() } })),
      ...r.clientes.map((h) => ({ ...h, grupo: 'Clientes', ruta: ['/clientes'], query: { q: h.titulo } })),
    ];
  }

  escribir(valor: string): void {
    this.texto.set(valor);
    if (valor.trim().length < 2) this.opciones.set(null);
    this.busqueda$.next(valor);
  }

  teclaBusqueda(e: KeyboardEvent): void {
    const lista = this.opciones() ?? [];
    if (e.key === 'ArrowDown' && lista.length) {
      e.preventDefault();
      this.elegida.set((this.elegida() + 1) % lista.length);
    } else if (e.key === 'ArrowUp' && lista.length) {
      e.preventDefault();
      this.elegida.set((this.elegida() - 1 + lista.length) % lista.length);
    } else if (e.key === 'Enter' && lista.length) {
      e.preventDefault();
      this.ir(lista[this.elegida()]);
    } else if (e.key === 'Escape') {
      this.cerrarBusqueda();
      (e.target as HTMLInputElement).blur();
    }
  }

  ir(o: Opcion): void {
    this.router.navigate(o.ruta, { queryParams: o.query });
    this.cerrarBusqueda();
  }

  cerrarBusqueda(): void {
    this.texto.set('');
    this.opciones.set(null);
    this.busqueda$.next('');
    const campo = this.campoBusqueda()?.nativeElement;
    if (campo) campo.value = '';
  }

  /** El primer renglón de cada grupo lleva el título del grupo. */
  iniciaGrupo(i: number): boolean {
    const l = this.opciones() ?? [];
    return i === 0 || l[i - 1].grupo !== l[i].grupo;
  }

  claseEstado(estado?: string | null): string {
    const e = (estado ?? '').toUpperCase().replace(/_/g, ' ');
    if (e.includes('ENTREGAD')) return '';
    if (e.includes('LISTO') || e.includes('TERMINAD')) return 'badge-success';
    if (e.includes('RECHAZ') || e.includes('NO QUED') || e.includes('CANCEL')) return 'badge-danger';
    if (e.includes('RECIBID') || e.includes('EN TALLER') || e.includes('ESPERA')) return 'badge-warning';
    return 'badge-primary';
  }

  textoEstado(estado?: string | null): string {
    const conocido = ESTADOS_ORDEN.find((x) => x.valor === estado);
    if (conocido) return conocido.etiqueta;
    const e = (estado ?? '').replace(/_/g, ' ').toLowerCase();
    return e.charAt(0).toUpperCase() + e.slice(1);
  }

  /**
   * "/" o Ctrl+K enfocan el buscador desde cualquier pantalla (si no se está escribiendo en otro campo).
   * Alt+T abre el alta de teléfono de locatario desde donde sea.
   */
  @HostListener('document:keydown', ['$event'])
  atajo(e: KeyboardEvent): void {
    if (e.altKey && !e.ctrlKey && !e.metaKey && e.key.toLowerCase() === 't' && this.auth.tienePermiso('telefonos.crear')) {
      e.preventDefault();
      this.router.navigate(['/telefonos'], { queryParams: { nuevo: 1 } });
      return;
    }
    const enCampo = (e.target as HTMLElement | null)?.closest('input, textarea, select, [contenteditable="true"]');
    if ((e.key === 'k' && (e.ctrlKey || e.metaKey)) || (e.key === '/' && !enCampo)) {
      e.preventDefault();
      this.campoBusqueda()?.nativeElement.focus();
    }
  }

  @HostListener('document:click', ['$event'])
  clicAfuera(e: MouseEvent): void {
    const t = e.target as HTMLElement;
    if (!t.closest('.buscador-general')) this.opciones.set(null);
    if (!t.closest('.usuario-menu')) this.menuUsuario.set(false);
  }

  respaldo(): void {
    this.menuUsuario.set(false);
    this.api.descargar('respaldo', `respaldo_${new Date().toISOString().slice(0, 10)}.json.gz`);
  }

  cerrarSesion() {
    // la pantalla de entrada vuelve a los colores de fábrica
    this.pers.aplicarColores(null);
    this.auth.logout();
  }
}
