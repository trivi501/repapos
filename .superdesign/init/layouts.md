# Layouts

Stack: Angular 22 standalone components (signals, @if/@for control flow), SCSS per component + global `frontend/src/styles.scss` (vanilla CSS custom properties, no Tailwind, no UI library). Backend Laravel 12 API. Spanish (es-MX) UI.

`shell` = authenticated app shell: sidebar menu by permission, top bar with branch selector, theme toggle, user menu; renders <router-outlet>. Public pages (landing `/`) render without the shell, with their own floating pill nav + footer.

### `frontend/src/app/layout/shell/shell.ts`

```ts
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
      { ruta: '/clientes', etiqueta: 'Clientes', icono: 'user', color: 'turquesa', permisos: ['clientes.ver'] },
      { ruta: '/equipos', etiqueta: 'Equipos', icono: 'device-laptop', color: 'azul', permisos: ['equipos.ver'] },
    ],
  },
  {
    titulo: 'Ventas',
    items: [
      { ruta: '/ventas', etiqueta: 'Ventas del día', icono: 'receipt', color: 'verde', permisos: ['ventas.ver'], exacta: true },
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
      { ruta: '/salidas', etiqueta: 'Salidas de dinero', icono: 'cash-banknote-move', color: 'rojo', permisos: ['salidas.ver'] },
    ],
  },
  {
    titulo: '',
    items: [
      { ruta: '/ajustes', etiqueta: 'Ajustes', icono: 'settings', color: 'gris', permisos: [] },
      { ruta: '/admin/talleres', etiqueta: 'Talleres', icono: 'building-community', color: 'indigo', permisos: ['talleres.administrar'] },
    ],
  },
];

/** Botones de la barra de arriba para lo que más se da de alta. */
const RAPIDOS = [
  { ruta: '/telefonos', query: { nuevo: 1 }, etiqueta: 'Teléfono', icono: 'device-mobile', titulo: 'Dar de alta un teléfono de locatario', permiso: 'telefonos.crear' },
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
    MENU.map((g) => ({ titulo: g.titulo, items: g.items.filter((i) => this.auth.tieneAlgunPermiso(i.permisos) && (!i.modulo || (this.usuario()?.modulos ?? []).includes(i.modulo))) })).filter((g) => g.items.length),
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

  /** "/" o Ctrl+K enfocan el buscador desde cualquier pantalla (si no se está escribiendo en otro campo). */
  @HostListener('document:keydown', ['$event'])
  atajo(e: KeyboardEvent): void {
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

```

### `frontend/src/app/layout/shell/shell.html`

```html
<div class="shell">
  <!-- banda de arriba: marca del taller, buscador, altas rápidas y el usuario -->
  <header class="banda no-imprimir">
    <button class="banda-boton boton-menu" type="button" (click)="menuAbierto.set(!menuAbierto())" [attr.aria-expanded]="menuAbierto()" aria-label="Abrir menú">
      <app-icono n="menu-2" />
    </button>

    <a class="banda-marca" [routerLink]="inicio()" [title]="taller()?.nombre">
      @if (taller()?.logo_url; as logo) {
        <img class="banda-logo" [src]="logo" alt="" />
      } @else {
        <app-logo fondo="oscuro" tamano="sm" />
      }
      <span class="banda-nombre">{{ taller()?.nombre }}</span>
    </a>

    <div class="buscador-general" role="search">
      <label class="sr-only" for="buscador-general">Buscar folio, cliente, IMEI o serie</label>
      <app-icono n="search" class="buscador-lupa" />
      <input
        #campoBusqueda
        id="buscador-general"
        type="search"
        autocomplete="off"
        placeholder="Buscar folio, cliente, IMEI o serie"
        role="combobox"
        aria-controls="buscador-resultados"
        [attr.aria-expanded]="opciones() !== null"
        [attr.aria-activedescendant]="opciones()?.length ? 'hallazgo-' + elegida() : null"
        (input)="escribir($any($event.target).value)"
        (keydown)="teclaBusqueda($event)"
        (focus)="escribir($any($event.target).value)"
      />
      <kbd class="buscador-atajo" aria-hidden="true">/</kbd>

      @if (opciones(); as lista) {
        <div class="buscador-resultados" id="buscador-resultados" role="listbox" aria-label="Resultados">
          @for (o of lista; track o.grupo + o.id; let i = $index) {
            @if (iniciaGrupo(i)) {
              <div class="buscador-grupo" role="presentation">{{ o.grupo }}</div>
            }
            <button
              type="button"
              class="buscador-opcion"
              role="option"
              [id]="'hallazgo-' + i"
              [attr.aria-selected]="i === elegida()"
              [class.elegida]="i === elegida()"
              (mouseenter)="elegida.set(i)"
              (click)="ir(o)"
            >
              <span class="buscador-textos">
                <strong>{{ o.titulo }}</strong>
                @if (o.detalle) {
                  <small>{{ o.detalle }}</small>
                }
              </span>
              @if (o.estado) {
                <span class="badge" [class]="claseEstado(o.estado)">{{ textoEstado(o.estado) }}</span>
              }
            </button>
          } @empty {
            <p class="buscador-vacio">
              @if (buscando()) { Buscando… } @else { No encontré nada con «{{ texto() }}». Prueba con el folio, el teléfono del cliente o los últimos dígitos del IMEI. }
            </p>
          }
        </div>
      }
    </div>

    <nav class="rapidos" aria-label="Altas rápidas">
      @for (r of rapidos(); track r.ruta) {
        <a class="banda-boton rapido" [routerLink]="r.ruta" [queryParams]="r.query" [title]="r.titulo" [attr.aria-label]="r.titulo">
          <app-icono n="plus" class="rapido-mas" /><app-icono [n]="r.icono" class="rapido-icono" /><span class="texto-boton">{{ r.etiqueta }}</span>
        </a>
      }
    </nav>

    <div class="usuario-menu">
      <button class="banda-boton usuario-boton" type="button" (click)="menuUsuario.set(!menuUsuario())" [attr.aria-expanded]="menuUsuario()" aria-haspopup="menu">
        <span class="avatar" aria-hidden="true">{{ iniciales() }}</span>
        <span class="usuario-textos">
          <strong>{{ usuario()?.name }}</strong>
          <small>{{ auth.sucursalActual()?.nombre ?? usuario()?.roles?.join(', ') }}</small>
        </span>
        <app-icono n="chevron-down" class="usuario-flecha" />
      </button>

      @if (menuUsuario()) {
        <div class="usuario-panel" role="menu">
          <div class="usuario-cabeza">
            <strong>{{ usuario()?.name }}</strong>
            <small>{{ usuario()?.roles?.join(', ') }}</small>
          </div>
          @if (auth.sucursalesElegibles().length) {
            <label class="usuario-sucursal">
              <span><app-icono n="map-pin" /> Sucursal en la que trabajas</span>
              <select [value]="auth.sucursalActual()?.id" (change)="auth.cambiarSucursal(+$any($event.target).value)">
                @for (s of auth.sucursalesElegibles(); track s.id) {
                  <option [value]="s.id" [selected]="s.id === auth.sucursalActual()?.id">{{ s.nombre }}</option>
                }
              </select>
            </label>
          }
          <a class="menu-item" role="menuitem" routerLink="/perfil"><app-icono n="user" /> Mi perfil y contraseña</a>
          <a class="menu-item" role="menuitem" href="/apk" target="_blank" rel="noopener"><app-icono n="device-mobile" /> Descargar app Android</a>
          @if (auth.tienePermiso('respaldo.descargar')) {
            <button class="menu-item" role="menuitem" type="button" (click)="respaldo()"><app-icono n="database-export" /> Descargar respaldo</button>
          }
          <button class="menu-item" role="menuitem" type="button" (click)="temaService.alternar()">
            <app-icono [n]="temaService.tema() === 'oscuro' ? 'sun' : 'moon'" /> {{ temaService.tema() === 'oscuro' ? 'Tema claro' : 'Tema oscuro' }}
          </button>
          <div class="menu-linea" role="separator"></div>
          <button class="menu-item" role="menuitem" type="button" (click)="cerrarSesion()"><app-icono n="logout" /> Cerrar sesión</button>
        </div>
      }
    </div>
  </header>

  <div class="cuerpo">
    @if (menuAbierto()) {
      <div class="sidebar-fondo" (click)="menuAbierto.set(false)" aria-hidden="true"></div>
    }
    <aside class="sidebar no-imprimir" [class.abierta]="menuAbierto()">
      <nav class="sidebar-nav" (click)="menuAbierto.set(false)" aria-label="Menú principal">
        @for (grupo of menu(); track $index) {
          <div class="sidebar-seccion">
            @if (grupo.titulo) {
              <div class="sidebar-grupo">{{ grupo.titulo }}</div>
            }
            @for (item of grupo.items; track item.ruta) {
              <a [routerLink]="item.ruta" routerLinkActive="active" ariaCurrentWhenActive="page" [routerLinkActiveOptions]="{ exact: !!item.exacta }" class="sidebar-link">
                <span class="sidebar-icon" [class]="'ic-' + item.color"><app-icono [n]="item.icono" /></span>
                {{ item.etiqueta }}
              </a>
            }
          </div>
        }
        <!-- descarga directa de la app de Android (página /apk, fuera de Angular) -->
        <div class="sidebar-seccion">
          <a href="/apk" target="_blank" rel="noopener" class="sidebar-link">
            <span class="sidebar-icon ic-verde"><app-icono n="device-mobile" /></span>
            Descargar app Android
          </a>
        </div>
      </nav>
    </aside>

    <main class="page">
      @if (avisos.exito(); as msg) {
        <div class="alert alert-success aviso-cerrable no-imprimir" role="status">
          <span>{{ msg }}</span>
          <button class="cerrar" (click)="avisos.limpiar()" aria-label="Cerrar aviso"><app-icono n="x" /></button>
        </div>
      }
      @if (avisos.error(); as msg) {
        <div class="alert alert-error aviso-cerrable no-imprimir" role="alert">
          <span>{{ msg }}</span>
          <button class="cerrar" (click)="avisos.limpiar()" aria-label="Cerrar aviso"><app-icono n="x" /></button>
        </div>
      }
      <router-outlet />
    </main>
  </div>
</div>

```

### `frontend/src/app/layout/shell/shell.scss`

```scss
.shell {
  display: flex;
  flex-direction: column;
  min-height: 100vh;
}

/* ---- banda índigo de arriba */
.banda {
  position: sticky;
  top: 0;
  z-index: 30;
  display: flex;
  align-items: center;
  gap: 0.75rem;
  height: 60px;
  padding: 0 1rem 0 1.1rem;
  background: var(--banda);
  color: var(--banda-texto);
}

.banda-boton {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  height: 38px;
  padding: 0 0.8rem;
  border: 1px solid transparent;
  border-radius: var(--radius-sm);
  background: transparent;
  color: inherit;
  font: inherit;
  font-size: 0.9rem;
  font-weight: 600;
  cursor: pointer;

  &:hover {
    background: var(--banda-suave);
    text-decoration: none;
  }

  .icono {
    width: 1.25em;
    height: 1.25em;
  }
}

.boton-menu {
  display: none;
  padding: 0 0.55rem;
}

.banda-marca {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  width: calc(var(--sidebar-width) - 1.85rem);
  flex-shrink: 0;
  min-width: 0;
  color: inherit;

  &:hover {
    text-decoration: none;
  }
}

/* El logo de un taller puede ser cuadrado o muy ancho */
.banda-logo {
  height: 40px;
  width: auto;
  max-width: 120px;
  object-fit: contain;
  border-radius: 6px;
  background: #fff;
  padding: 3px;
}

.banda-nombre {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 0.85rem;
  font-weight: 600;
  opacity: 0.85;
}

/* ---- buscador general */
.buscador-general {
  position: relative;
  flex: 1;
  min-width: 9rem;
  max-width: 520px;

  input {
    width: 100%;
    height: 38px;
    padding: 0 2.2rem 0 2.35rem;
    border: 1px solid transparent;
    border-radius: var(--radius-sm);
    background: var(--banda-suave);
    color: var(--banda-texto);
    font: inherit;
    font-size: 0.92rem;

    &::placeholder {
      color: var(--banda-texto);
      opacity: 0.7;
    }

    &:focus {
      outline: none;
      background: var(--color-surface);
      color: var(--color-text);
      border-color: var(--color-accent);

      &::placeholder {
        color: var(--color-text-muted);
      }
    }
  }

  &:focus-within .buscador-lupa {
    color: var(--color-text-muted);
  }

  &:focus-within .buscador-atajo {
    display: none;
  }
}

.buscador-lupa {
  position: absolute;
  left: 0.7rem;
  top: 50%;
  transform: translateY(-50%);
  pointer-events: none;
  opacity: 0.85;
}

.buscador-atajo {
  position: absolute;
  right: 0.6rem;
  top: 50%;
  transform: translateY(-50%);
  min-width: 1.3rem;
  padding: 0 0.3rem;
  border: 1px solid var(--banda-suave);
  border-radius: 4px;
  font: inherit;
  font-size: 0.75rem;
  text-align: center;
  opacity: 0.75;
}

.buscador-resultados {
  position: absolute;
  top: calc(100% + 6px);
  left: 0;
  right: 0;
  max-height: min(70vh, 520px);
  overflow-y: auto;
  padding: 0.35rem;
  background: var(--color-surface);
  color: var(--color-text);
  border: 1px solid var(--color-border);
  border-radius: var(--radius);
  box-shadow: var(--shadow-flotante);
}

.buscador-grupo {
  padding: 0.55rem 0.65rem 0.25rem;
  font-size: 0.75rem;
  font-weight: 700;
  color: var(--color-text-muted);
}

.buscador-opcion {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  width: 100%;
  padding: 0.5rem 0.65rem;
  border: 0;
  border-radius: var(--radius-sm);
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: left;
  cursor: pointer;

  &.elegida {
    background: var(--tint-primary);
  }
}

.buscador-textos {
  display: flex;
  flex-direction: column;
  min-width: 0;

  strong,
  small {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  strong {
    font-size: 0.9rem;
  }

  small {
    color: var(--color-text-muted);
    font-size: 0.8rem;
  }
}

.buscador-vacio {
  margin: 0;
  padding: 0.75rem;
  font-size: 0.88rem;
  color: var(--color-text-muted);
}

/* ---- altas rápidas: blancas sobre la banda para que se vean primero */
.rapidos {
  display: flex;
  flex-shrink: 0;
  gap: 0.4rem;
  margin-left: auto;
}

/* en pantallas angostas cada botón rápido muestra su propio ícono en lugar de "+ Texto" */
.rapido-icono {
  display: none;
}

.rapido {
  background: var(--color-surface);
  color: var(--color-primary);
  border-color: transparent;

  &:hover {
    background: var(--tint-primary);
  }
}

:host-context([data-theme='dark']) .rapido {
  background: var(--color-primary);
  color: #fff;
}

/* ---- usuario */
.usuario-menu {
  position: relative;
}

.usuario-boton {
  padding: 0 0.5rem 0 0.35rem;
  gap: 0.55rem;
}

.avatar {
  display: inline-grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 50%;
  background: var(--banda-suave);
  font-size: 0.78rem;
  font-weight: 700;
  letter-spacing: 0.02em;
}

.usuario-textos {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  line-height: 1.15;
  max-width: 11rem;

  strong,
  small {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  strong {
    font-size: 0.85rem;
  }

  small {
    font-size: 0.72rem;
    font-weight: 500;
    opacity: 0.8;
  }
}

.usuario-panel {
  position: absolute;
  right: 0;
  top: calc(100% + 6px);
  width: 260px;
  padding: 0.35rem;
  background: var(--color-surface);
  color: var(--color-text);
  border: 1px solid var(--color-border);
  border-radius: var(--radius);
  box-shadow: var(--shadow-flotante);

  .menu-item .icono {
    color: var(--color-text-muted);
  }
}

.usuario-cabeza {
  display: flex;
  flex-direction: column;
  padding: 0.5rem 0.65rem 0.6rem;
  border-bottom: 1px solid var(--color-border);
  margin-bottom: 0.3rem;

  small {
    color: var(--color-text-muted);
  }
}

.usuario-sucursal {
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
  padding: 0.35rem 0.65rem 0.6rem;
  font-size: 0.8rem;
  color: var(--color-text-muted);

  select {
    border: 1px solid var(--color-border-strong);
    border-radius: var(--radius-sm);
    padding: 0.4rem 0.5rem;
    background: var(--color-surface-2);
    color: var(--color-text);
    font: inherit;
    font-size: 0.88rem;
  }
}

/* ---- cuerpo: menú lateral blanco + página */
.cuerpo {
  flex: 1;
  display: flex;
  min-height: 0;
}

.sidebar {
  position: sticky;
  top: 60px;
  align-self: flex-start;
  width: var(--sidebar-width);
  height: calc(100vh - 60px);
  flex-shrink: 0;
  background: var(--sidebar-bg);
  border-right: 1px solid var(--sidebar-border);
  overflow-y: auto;
  scrollbar-width: thin;
  scrollbar-color: var(--color-border-strong) transparent;
  padding: 0.85rem 0.7rem 1.5rem;
}

.sidebar-nav {
  display: flex;
  flex-direction: column;
}

.sidebar-seccion {
  display: flex;
  flex-direction: column;
  gap: 1px;
  padding: 0.35rem 0;

  & + & {
    border-top: 1px solid var(--sidebar-border);
  }
}

.sidebar-grupo {
  padding: 0.45rem 0.75rem 0.2rem;
  font-size: 0.75rem;
  font-weight: 700;
  color: var(--color-text-muted);
}

.sidebar-link {
  position: relative;
  display: flex;
  align-items: center;
  gap: 0.65rem;
  padding: 0.3rem 0.6rem;
  border-radius: var(--radius-sm);
  color: var(--sidebar-text);
  font-size: 0.9rem;
  font-weight: 500;

  &:hover {
    background: var(--sidebar-hover);
    color: var(--color-text);
  }

  /* la sección abierta lleva la muesca índigo, como la pestaña de un fólder */
  /* la abierta toma el color de las tarjetas: se ve como la pestaña de un fólder */
  &.active {
    background: var(--color-surface);
    box-shadow: 0 1px 2px rgba(26, 29, 59, 0.06);
    color: var(--tag-indigo-t);
    font-weight: 700;

    &::before {
      content: '';
      position: absolute;
      left: -0.7rem;
      top: 0.35rem;
      bottom: 0.35rem;
      width: 4px;
      border-radius: 0 3px 3px 0;
      background: var(--color-primary);
    }

    .sidebar-icon {
      background: var(--ic);
      color: var(--color-surface);
    }
  }
}

/* cada sección con su color: cuadrito tenue y el trazo del ícono en el tono fuerte */
.sidebar-icon {
  display: grid;
  place-items: center;
  flex-shrink: 0;
  width: 1.85rem;
  height: 1.85rem;
  border-radius: 8px;
  background: var(--ic-fondo, var(--tag-gris));
  color: var(--ic, var(--color-text-muted));
  font-size: 1.05rem;
}

.sidebar-fondo {
  display: none;
}

.page {
  flex: 1;
  min-width: 0;
  padding: 1.75rem 2rem 3rem;
}

/* ---- tablet y celular: el menú lateral se abre con un botón */
@media (max-width: 1100px) {
  .usuario-textos {
    display: none;
  }

  .banda-marca {
    width: auto;
  }

  .banda-nombre {
    display: none;
  }
}

@media (max-width: 900px) {
  .boton-menu {
    display: inline-flex;
  }

  .sidebar {
    position: fixed;
    top: 60px;
    left: 0;
    bottom: 0;
    height: auto;
    z-index: 40;
    transform: translateX(-100%);
    transition: transform 0.2s ease;
    box-shadow: var(--shadow-flotante);
  }

  .sidebar.abierta {
    transform: none;
  }

  .sidebar-fondo {
    display: block;
    position: fixed;
    inset: 60px 0 0;
    z-index: 35;
    background: var(--overlay);
  }

  .page {
    padding: 1rem;
  }

  .texto-boton,
  .rapido-mas {
    display: none;
  }

  .rapido-icono {
    display: inline-block;
    font-size: 1.15rem;
  }

  .rapido {
    padding: 0 0.6rem;
  }
}

@media (max-width: 640px) {
  .banda {
    gap: 0.35rem;
    padding: 0 0.5rem;
  }

  .banda-marca {
    display: none;
  }

  .buscador-atajo,
  .usuario-flecha {
    display: none;
  }

  .rapido {
    padding: 0 0.5rem;
  }

  .buscador-general input::placeholder {
    font-size: 0.85rem;
  }

  .buscador-resultados {
    position: fixed;
    top: 64px;
    left: 0.5rem;
    right: 0.5rem;
  }

  .page {
    padding: 0.75rem;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sidebar {
    transition: none;
  }
}

@media print {
  .banda,
  .sidebar {
    display: none;
  }

  .page {
    padding: 0;
  }
}

```

