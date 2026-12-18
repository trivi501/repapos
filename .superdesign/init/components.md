# Shared UI components

Stack: Angular 22 standalone components (signals, @if/@for control flow), SCSS per component + global `frontend/src/styles.scss` (vanilla CSS custom properties, no Tailwind, no UI library). Backend Laravel 12 API. Spanish (es-MX) UI.

### `frontend/src/app/shared/ui.ts`

```ts
import { Component, Pipe, PipeTransform, computed, input } from '@angular/core';

/** 1234.5 -> "$1,234.50" */
export function dinero(valor: number | string | null | undefined): string {
  const n = Number(valor ?? 0);
  const texto = Math.abs(n).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  return (n < 0 ? '-$' : '$') + texto;
}

@Pipe({ name: 'dinero' })
export class DineroPipe implements PipeTransform {
  transform(valor: number | string | null | undefined): string {
    return dinero(valor);
  }
}

/** ISO o "AAAA-MM-DD" -> "dd/mm/aaaa" y, si se pide, la hora local. */
export function fecha(valor: string | null | undefined, conHora = false): string {
  if (!valor) return '';
  // una fecha sin hora no debe moverse de día por la zona horaria
  const d = /^\d{4}-\d{2}-\d{2}$/.test(valor) ? new Date(`${valor}T12:00:00`) : new Date(valor);
  if (isNaN(d.getTime())) return '';
  const pad = (n: number) => String(n).padStart(2, '0');
  const dia = `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`;
  return conHora ? `${dia} ${pad(d.getHours())}:${pad(d.getMinutes())}` : dia;
}

@Pipe({ name: 'fecha' })
export class FechaPipe implements PipeTransform {
  transform(valor: string | null | undefined, conHora = false): string {
    return fecha(valor, conHora);
  }
}

/** AAAA-MM-DD de hoy (u otro día) en la hora local. */
export function fechaISO(d = new Date()): string {
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

/** Valor para un <input type="datetime-local">. */
export function fechaHoraLocal(d = new Date()): string {
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${fechaISO(d)}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

/** Logo de RepaPOS. "auto" toma los colores del tema; "oscuro" es para fondos siempre oscuros, como el menú. */
@Component({
  selector: 'app-logo',
  template: `
    <span class="app-logo" [class.sobre-oscuro]="fondo() === 'oscuro'" [class]="'app-logo-' + tamano()">
      <svg class="app-logo-icono" viewBox="118 84 276 310" aria-hidden="true">
        <rect x="136" y="100" width="154" height="256" rx="36" fill="none" class="tinta" stroke-width="22" />
        <g class="tinta" stroke-width="15" stroke-linecap="round">
          <line x1="192" y1="128" x2="234" y2="128" />
          <line x1="171" y1="187" x2="254" y2="187" />
          <line x1="171" y1="222" x2="232" y2="222" />
          <line x1="171" y1="258" x2="208" y2="258" />
        </g>
        <g fill="none" class="naranja" stroke-width="26" stroke-linecap="round">
          <path d="M362 250 A50 50 0 1 1 286 250" />
          <line x1="314" y1="292" x2="232" y2="376" />
          <line x1="314" y1="292" x2="314" y2="266" />
        </g>
      </svg>
      <span class="app-logo-texto">
        <span class="app-logo-nombre">Repa<span class="app-logo-pos">POS</span></span>
        @if (eslogan()) {
          <span class="app-logo-lema">Punto de venta para talleres de celulares</span>
        }
      </span>
    </span>
  `,
})
export class AppLogo {
  readonly fondo = input<'auto' | 'oscuro'>('auto');
  readonly tamano = input<'sm' | 'md' | 'lg'>('md');
  readonly eslogan = input(false);
}

const COLORES: Record<string, string> = {
  ALTA: 'badge-danger',
  MEDIA: 'badge-warning',
  PAGADO: 'badge-success',
  DEBE: 'badge-danger',
  'EN TALLER': 'badge-warning',
  LISTO: 'badge-success',
  'NO QUEDÓ': 'badge-danger',
  // liberaciones
  RECIBIDO: 'badge-warning',
  'EN PROCESO': 'badge-primary',
  RECHAZADO: 'badge-danger',
  ENTREGADO: '',
  DIAGNÓSTICO: 'badge-primary',
  'EN REPARACIÓN': 'badge-primary',
  'ESPERA REFACCIÓN': 'badge-warning',
  CANCELADO: 'badge-danger',
  CANCELADA: 'badge-danger',
  DEPÓSITO: 'badge-success',
  APLICADO: 'badge-primary',
  DEVUELTO: 'badge-warning',
  // pagar con saldo a favor
  LIQUIDA: 'badge-success',
  ABONO: 'badge-warning',
};

/** Etiqueta de color para un estatus. */
@Component({
  selector: 'app-estatus',
  template: `<span class="badge" [class]="clase()">{{ valor() }}</span>`,
})
export class Estatus {
  readonly valor = input.required<string>();
  readonly clase = computed(() => COLORES[this.valor()] ?? '');
}

/** Dibuja un patrón de solo lectura en la ficha de la orden. */
@Component({
  selector: 'app-patron-vista',
  template: `
    <svg viewBox="0 0 180 180" width="140" height="140" class="patron-vista" role="img" [attr.aria-label]="'Patrón ' + valor()">
      <polyline [attr.points]="trazo()" fill="none" stroke="currentColor" stroke-width="6" stroke-linecap="round" stroke-linejoin="round" />
      @for (n of puntos; track n) {
        <circle [attr.cx]="x(n)" [attr.cy]="y(n)" r="13" [class.usado]="orden(n) > 0" />
        @if (orden(n) > 0) {
          <text [attr.x]="x(n)" [attr.y]="y(n) + 4" text-anchor="middle" font-size="11" font-weight="700">{{ orden(n) }}</text>
        }
      }
    </svg>
  `,
})
export class PatronVista {
  readonly valor = input.required<string>();
  readonly puntos = [1, 2, 3, 4, 5, 6, 7, 8, 9];
  private readonly secuencia = computed(() => this.valor().split('-').map(Number));
  readonly trazo = computed(() => this.secuencia().map((n) => `${this.x(n)},${this.y(n)}`).join(' '));
  x(n: number) {
    return 30 + ((n - 1) % 3) * 60;
  }
  y(n: number) {
    return 30 + Math.floor((n - 1) / 3) * 60;
  }
  orden(n: number) {
    return this.secuencia().indexOf(n) + 1;
  }
}

```

### `frontend/src/app/shared/icono.ts`

```ts
import { ChangeDetectionStrategy, Component, ElementRef, effect, inject, input } from '@angular/core';
import { ICONOS } from './iconos';

/**
 * Ícono de línea: <app-icono n="printer" />. Toma el color y el tamaño del texto que lo rodea.
 * Los dibujos son constantes propias (iconos.ts), por eso se pintan directo y no pasan por el sanitizador.
 */
@Component({
  selector: 'app-icono',
  standalone: true,
  template: '',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { class: 'icono', 'aria-hidden': 'true' },
})
export class AppIcono {
  readonly n = input.required<string>();
  private readonly el = inject(ElementRef<HTMLElement>);

  constructor() {
    effect(() => {
      const cuerpo = ICONOS[this.n()] ?? '';
      this.el.nativeElement.innerHTML =
        `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">${cuerpo}</svg>`;
    });
  }
}

```

### `frontend/src/app/shared/graficas.ts`

```ts
import { Component, ElementRef, OnDestroy, afterNextRender, computed, inject, input, signal } from '@angular/core';
import { dinero, fecha } from './ui';

export interface SerieGrafica {
  nombre: string;
  /** Lugar en la paleta (--serie-1, --serie-2): sigue a lo que representa, no a su posición. */
  color: 1 | 2;
  valores: number[];
}

export interface FilaGrafica {
  nombre: string;
  valor: number;
  /** Parte del valor que se pinta encima, con el otro color (p. ej. cuántas de las recibidas ya se entregaron). */
  parte?: number;
}

const ALTO = 220;
const MARGEN = { arriba: 12, derecha: 14, abajo: 26 };

/** Límites y marcas redondas del eje vertical. */
function escala(valores: number[], enteros: boolean) {
  const minimo = Math.min(0, ...valores);
  const maximo = Math.max(0, ...valores);
  const rango = maximo - minimo || 1;
  const magnitud = 10 ** Math.floor(Math.log10(rango / 4));
  const opcion = [1, 2, 5, 10].map((m) => m * magnitud).find((p) => (rango / p) <= 4) ?? 10 * magnitud;
  const paso = enteros ? Math.max(1, Math.ceil(opcion)) : opcion;
  const desde = Math.floor(minimo / paso) * paso;
  const hasta = Math.max(Math.ceil(maximo / paso) * paso, desde + paso);
  const marcas: number[] = [];
  for (let v = desde; v <= hasta + paso / 2; v += paso) marcas.push(v);
  return { desde, hasta, marcas };
}

function textoEje(valor: number, tope: number, moneda: boolean): string {
  const signo = valor < 0 ? '-' : '';
  const n = Math.abs(valor);
  const cifra = tope >= 10000 ? `${(n / 1000).toLocaleString('es-MX')}K` : n.toLocaleString('es-MX');
  return `${signo}${moneda ? '$' : ''}${cifra}`;
}

/** Cambio en el tiempo, un punto por día. Sigue al puntero y a las flechas del teclado, y se puede ver como tabla. */
@Component({
  selector: 'app-grafica-lineas',
  template: `
    <div
      class="grafica-lineas"
      tabindex="0"
      role="img"
      [attr.aria-label]="descripcion()"
      (pointermove)="seguir($event)"
      (pointerdown)="seguir($event)"
      (pointerleave)="indice.set(null)"
      (focus)="indice.set(fechas().length - 1)"
      (blur)="indice.set(null)"
      (keydown)="tecla($event)"
    >
      @if (dibujo(); as g) {
        <svg [attr.width]="g.ancho" [attr.height]="alto" aria-hidden="true">
          @for (m of g.marcas; track m.valor) {
            <line class="rejilla" [class.base]="m.valor === 0" [attr.x1]="g.izquierda" [attr.x2]="g.ancho - margen.derecha" [attr.y1]="m.y" [attr.y2]="m.y" />
            <text class="eje" [attr.x]="g.izquierda - 8" [attr.y]="m.y + 4" text-anchor="end">{{ m.texto }}</text>
          }
          @for (e of g.etiquetas; track e.x) {
            <text class="eje" [attr.x]="e.x" [attr.y]="alto - 6" [attr.text-anchor]="e.ancla">{{ e.texto }}</text>
          }
          @for (t of g.trazos; track t.color) {
            @if (t.area) {
              <path [attr.d]="t.area" [attr.fill]="'var(--serie-' + t.color + ')'" fill-opacity="0.1" />
            }
            <path class="linea" [attr.d]="t.linea" [attr.stroke]="'var(--serie-' + t.color + ')'" />
          }
          @if (indice() === null) {
            @for (t of g.trazos; track t.color) {
              <circle class="punto" [attr.cx]="t.fin.x" [attr.cy]="t.fin.y" r="4" [attr.fill]="'var(--serie-' + t.color + ')'" />
            }
          } @else {
            <line class="guia" [attr.x1]="g.xs[indice()!]" [attr.x2]="g.xs[indice()!]" [attr.y1]="margen.arriba" [attr.y2]="alto - margen.abajo" />
            @for (t of g.trazos; track t.color) {
              <circle class="punto" [attr.cx]="g.xs[indice()!]" [attr.cy]="t.ys[indice()!]" r="4" [attr.fill]="'var(--serie-' + t.color + ')'" />
            }
          }
        </svg>
        @if (indice() !== null) {
          <div class="grafica-globo" [class.al-reves]="g.xs[indice()!] > g.ancho / 2" [style.left.px]="g.xs[indice()!]">
            <div class="grafica-globo-fecha">{{ textoFecha(fechas()[indice()!]) }}</div>
            @for (s of series(); track s.nombre) {
              <div class="grafica-globo-fila">
                <span class="clave" [style.background]="'var(--serie-' + s.color + ')'"></span>
                <strong>{{ texto(s.valores[indice()!]) }}</strong>
                <span>{{ s.nombre }}</span>
              </div>
            }
          </div>
        }
      }
    </div>

    @if (series().length > 1) {
      <ul class="grafica-leyenda">
        @for (s of series(); track s.nombre) {
          <li><span class="clave" [style.background]="'var(--serie-' + s.color + ')'"></span>{{ s.nombre }}</li>
        }
      </ul>
    }

    <details class="grafica-tabla">
      <summary>Ver como tabla</summary>
      <div class="grafica-tabla-marco">
        <table>
          <thead>
            <tr>
              <th>Día</th>
              @for (s of series(); track s.nombre) {
                <th class="der">{{ s.nombre }}</th>
              }
            </tr>
          </thead>
          <tbody>
            @for (f of fechas(); track f; let i = $index) {
              <tr>
                <td>{{ textoFecha(f) }}</td>
                @for (s of series(); track s.nombre) {
                  <td class="der">{{ texto(s.valores[i]) }}</td>
                }
              </tr>
            }
          </tbody>
        </table>
      </div>
    </details>
  `,
})
export class GraficaLineas implements OnDestroy {
  readonly fechas = input.required<string[]>();
  readonly series = input.required<SerieGrafica[]>();
  readonly descripcion = input.required<string>();
  readonly moneda = input(false);

  readonly alto = ALTO;
  readonly margen = MARGEN;
  readonly indice = signal<number | null>(null);

  private readonly host = inject<ElementRef<HTMLElement>>(ElementRef);
  private readonly ancho = signal(0);
  private observador?: ResizeObserver;

  constructor() {
    afterNextRender(() => {
      this.observador = new ResizeObserver((e) => this.ancho.set(Math.floor(e[0].contentRect.width)));
      this.observador.observe(this.host.nativeElement);
    });
  }

  ngOnDestroy(): void {
    this.observador?.disconnect();
  }

  readonly dibujo = computed(() => {
    const ancho = this.ancho();
    const fechas = this.fechas();
    const series = this.series();
    if (ancho < 80 || fechas.length < 2) return null;

    const { desde, hasta, marcas } = escala(series.flatMap((s) => s.valores), !this.moneda());
    const textos = marcas.map((m) => textoEje(m, hasta, this.moneda()));
    const izquierda = Math.max(...textos.map((t) => t.length)) * 7 + 12;
    const util = ancho - izquierda - MARGEN.derecha;
    const xs = fechas.map((_, i) => izquierda + (i * util) / (fechas.length - 1));
    const y = (v: number) => MARGEN.arriba + ((hasta - v) * (ALTO - MARGEN.arriba - MARGEN.abajo)) / (hasta - desde);

    const trazos = series.map((s) => {
      const ys = s.valores.map(y);
      const linea = ys.map((v, i) => `${i ? 'L' : 'M'}${xs[i].toFixed(1)} ${v.toFixed(1)}`).join('');
      return {
        color: s.color,
        ys,
        linea,
        // con dos líneas, el relleno ensuciaría la lectura
        area: series.length === 1 ? `${linea}L${xs[xs.length - 1].toFixed(1)} ${y(0).toFixed(1)}L${xs[0].toFixed(1)} ${y(0).toFixed(1)}Z` : null,
        fin: { x: xs[xs.length - 1], y: ys[ys.length - 1] },
      };
    });

    const medio = Math.floor((fechas.length - 1) / 2);
    const etiquetas = [
      { x: xs[0], texto: this.diaCorto(fechas[0]), ancla: 'start' },
      { x: xs[medio], texto: this.diaCorto(fechas[medio]), ancla: 'middle' },
      { x: xs[xs.length - 1], texto: this.diaCorto(fechas[fechas.length - 1]), ancla: 'end' },
    ];

    return { ancho, izquierda, xs, trazos, etiquetas, marcas: marcas.map((valor, i) => ({ valor, y: y(valor), texto: textos[i] })) };
  });

  seguir(evento: PointerEvent): void {
    const g = this.dibujo();
    if (!g) return;
    const x = evento.clientX - (evento.currentTarget as HTMLElement).getBoundingClientRect().left;
    const paso = (g.xs[g.xs.length - 1] - g.xs[0]) / (g.xs.length - 1);
    this.indice.set(Math.max(0, Math.min(g.xs.length - 1, Math.round((x - g.xs[0]) / paso))));
  }

  tecla(evento: KeyboardEvent): void {
    const cambio = evento.key === 'ArrowRight' ? 1 : evento.key === 'ArrowLeft' ? -1 : 0;
    if (!cambio) return;
    evento.preventDefault();
    const ultimo = this.fechas().length - 1;
    this.indice.set(Math.max(0, Math.min(ultimo, (this.indice() ?? ultimo) + cambio)));
  }

  texto(valor: number): string {
    return this.moneda() ? dinero(valor) : valor.toLocaleString('es-MX');
  }

  textoFecha(valor: string): string {
    return fecha(valor);
  }

  private diaCorto(valor: string): string {
    return fecha(valor).slice(0, 5);
  }
}

const ALTO_COLUMNAS = 170;
const MARGEN_COLUMNAS = { arriba: 10, derecha: 8, abajo: 24 };
const COLUMNA_MAX = 24;   // nunca más gruesa: lo que sobra de la banda es aire
const SEPARACION = 2;     // espacio del color del fondo entre columnas que se tocan

/** Un día, o una semana cuando el periodo es largo. */
interface GrupoColumnas {
  desde: string;
  hasta: string;
  valores: number[];
}

/**
 * Columnas por día (o por semana si el periodo pasa de 31 días), con una o dos series lado a lado.
 * Se lee mejor que una línea cuando hay días sin movimiento. Globo al pasar el puntero, flechas del teclado y tabla.
 */
@Component({
  selector: 'app-grafica-columnas',
  template: `
    <div
      class="grafica-columnas"
      tabindex="0"
      role="img"
      [attr.aria-label]="descripcion()"
      (pointermove)="seguir($event)"
      (pointerdown)="seguir($event)"
      (pointerleave)="indice.set(null)"
      (focus)="indice.set(grupos().length - 1)"
      (blur)="indice.set(null)"
      (keydown)="tecla($event)"
    >
      @if (dibujo(); as g) {
        <svg [attr.width]="g.ancho" [attr.height]="alto" aria-hidden="true">
          @for (m of g.marcas; track m.valor) {
            <line class="rejilla" [class.base]="m.valor === 0" [attr.x1]="g.izquierda" [attr.x2]="g.ancho - margen.derecha" [attr.y1]="m.y" [attr.y2]="m.y" />
            <text class="eje" [attr.x]="g.izquierda - 8" [attr.y]="m.y + 4" text-anchor="end">{{ m.texto }}</text>
          }
          @if (indice() !== null) {
            <rect class="banda" [attr.x]="g.izquierda + indice()! * g.banda" [attr.y]="margen.arriba" [attr.width]="g.banda" [attr.height]="alto - margen.arriba - margen.abajo" rx="4" />
          }
          @for (c of g.columnas; track c.clave) {
            <path class="columna" [attr.d]="c.d" [attr.fill]="'var(--serie-' + c.color + ')'" />
          }
          @for (e of g.etiquetas; track e.x) {
            <text class="eje" [attr.x]="e.x" [attr.y]="alto - 6" [attr.text-anchor]="e.ancla">{{ e.texto }}</text>
          }
        </svg>
        @if (indice() !== null) {
          @let grupo = grupos()[indice()!];
          @let centro = g.izquierda + (indice()! + 0.5) * g.banda;
          <div class="grafica-globo" [class.al-reves]="centro > g.ancho / 2" [style.left.px]="centro">
            <div class="grafica-globo-fecha">{{ textoGrupo(grupo) }}</div>
            @for (s of series(); track s.nombre; let i = $index) {
              <div class="grafica-globo-fila">
                <span class="clave cuadro" [style.background]="'var(--serie-' + s.color + ')'"></span>
                <strong>{{ texto(grupo.valores[i]) }}</strong>
                <span>{{ s.nombre }}</span>
              </div>
            }
          </div>
        }
      }
    </div>

    @if (series().length > 1) {
      <ul class="grafica-leyenda">
        @for (s of series(); track s.nombre) {
          <li><span class="clave cuadro" [style.background]="'var(--serie-' + s.color + ')'"></span>{{ s.nombre }}</li>
        }
      </ul>
    }

    <details class="grafica-tabla">
      <summary>Ver como tabla</summary>
      <div class="grafica-tabla-marco">
        <table>
          <thead>
            <tr>
              <th>{{ porSemana() ? 'Semana' : 'Día' }}</th>
              @for (s of series(); track s.nombre) {
                <th class="der">{{ s.nombre }}</th>
              }
            </tr>
          </thead>
          <tbody>
            @for (gr of grupos(); track gr.desde) {
              <tr>
                <td>{{ textoGrupo(gr) }}</td>
                @for (v of gr.valores; track $index) {
                  <td class="der">{{ texto(v) }}</td>
                }
              </tr>
            }
          </tbody>
        </table>
      </div>
    </details>
  `,
})
export class GraficaColumnas implements OnDestroy {
  readonly fechas = input.required<string[]>();
  readonly series = input.required<SerieGrafica[]>();
  readonly descripcion = input.required<string>();
  readonly moneda = input(false);

  readonly alto = ALTO_COLUMNAS;
  readonly margen = MARGEN_COLUMNAS;
  readonly indice = signal<number | null>(null);

  private readonly host = inject<ElementRef<HTMLElement>>(ElementRef);
  private readonly ancho = signal(0);
  private observador?: ResizeObserver;

  constructor() {
    afterNextRender(() => {
      this.observador = new ResizeObserver((e) => this.ancho.set(Math.floor(e[0].contentRect.width)));
      this.observador.observe(this.host.nativeElement);
    });
  }

  ngOnDestroy(): void {
    this.observador?.disconnect();
  }

  /** Más de 31 días: se suman por semana para que las columnas no queden como rayitas. */
  readonly porSemana = computed(() => this.fechas().length > 31);

  readonly grupos = computed<GrupoColumnas[]>(() => {
    const fechas = this.fechas();
    const series = this.series();
    const tam = this.porSemana() ? 7 : 1;
    const grupos: GrupoColumnas[] = [];
    for (let i = 0; i < fechas.length; i += tam) {
      const fin = Math.min(i + tam, fechas.length) - 1;
      grupos.push({
        desde: fechas[i],
        hasta: fechas[fin],
        valores: series.map((s) => s.valores.slice(i, fin + 1).reduce((a, b) => a + b, 0)),
      });
    }
    return grupos;
  });

  readonly dibujo = computed(() => {
    const ancho = this.ancho();
    const grupos = this.grupos();
    const k = this.series().length;
    if (ancho < 80 || !grupos.length || !k) return null;

    const { desde, hasta, marcas } = escala(grupos.flatMap((g) => g.valores), !this.moneda());
    const textos = marcas.map((m) => textoEje(m, hasta, this.moneda()));
    const izquierda = Math.max(...textos.map((t) => t.length)) * 7 + 12;
    const util = ancho - izquierda - MARGEN_COLUMNAS.derecha;
    const banda = util / grupos.length;
    const y = (v: number) => MARGEN_COLUMNAS.arriba + ((hasta - v) * (ALTO_COLUMNAS - MARGEN_COLUMNAS.arriba - MARGEN_COLUMNAS.abajo)) / (hasta - desde);
    const base = y(0);

    // grosor: hasta 24 px por columna, y siempre aire entre un día y otro
    const grueso = Math.max(1, Math.min(COLUMNA_MAX, (banda * 0.7 - SEPARACION * (k - 1)) / k));
    const grupoAncho = grueso * k + SEPARACION * (k - 1);

    const columnas: { clave: string; color: number; d: string }[] = [];
    grupos.forEach((g, i) => {
      const inicio = izquierda + i * banda + (banda - grupoAncho) / 2;
      g.valores.forEach((v, j) => {
        if (!v) return;
        const x = inicio + j * (grueso + SEPARACION);
        const tope = y(v);
        const alto = Math.abs(base - tope);
        const r = Math.min(4, grueso / 2, alto);
        // esquina redondeada en la punta del dato, cuadrada en la base
        const d = v > 0
          ? `M${x} ${base}V${tope + r}Q${x} ${tope} ${x + r} ${tope}H${x + grueso - r}Q${x + grueso} ${tope} ${x + grueso} ${tope + r}V${base}Z`
          : `M${x} ${base}V${tope - r}Q${x} ${tope} ${x + r} ${tope}H${x + grueso - r}Q${x + grueso} ${tope} ${x + grueso} ${tope - r}V${base}Z`;
        columnas.push({ clave: `${i}-${j}`, color: this.series()[j].color, d });
      });
    });

    const centro = (i: number) => izquierda + (i + 0.5) * banda;
    const ultimo = grupos.length - 1;
    const medio = Math.floor(ultimo / 2);
    const etiquetas = (ultimo === 0 ? [0] : ultimo === 1 ? [0, 1] : [0, medio, ultimo]).map((i, n, todos) => ({
      x: n === 0 ? Math.max(izquierda, centro(i) - 14) : n === todos.length - 1 && todos.length > 1 ? Math.min(ancho - MARGEN_COLUMNAS.derecha, centro(i) + 14) : centro(i),
      texto: this.diaCorto(grupos[i].desde),
      ancla: n === 0 ? 'start' : n === todos.length - 1 && todos.length > 1 ? 'end' : 'middle',
    }));

    return { ancho, izquierda, banda, columnas, etiquetas, marcas: marcas.map((valor, i) => ({ valor, y: y(valor), texto: textos[i] })) };
  });

  seguir(evento: PointerEvent): void {
    const g = this.dibujo();
    if (!g) return;
    const x = evento.clientX - (evento.currentTarget as HTMLElement).getBoundingClientRect().left;
    const i = Math.floor((x - g.izquierda) / g.banda);
    this.indice.set(i >= 0 && i < this.grupos().length ? i : null);
  }

  tecla(evento: KeyboardEvent): void {
    const cambio = evento.key === 'ArrowRight' ? 1 : evento.key === 'ArrowLeft' ? -1 : 0;
    if (!cambio) return;
    evento.preventDefault();
    const ultimo = this.grupos().length - 1;
    this.indice.set(Math.max(0, Math.min(ultimo, (this.indice() ?? ultimo) + cambio)));
  }

  texto(valor: number): string {
    return this.moneda() ? dinero(valor) : valor.toLocaleString('es-MX');
  }

  textoGrupo(g: GrupoColumnas): string {
    return g.desde === g.hasta ? fecha(g.desde) : `Semana del ${this.diaCorto(g.desde)} al ${fecha(g.hasta)}`;
  }

  private diaCorto(valor: string): string {
    return fecha(valor).slice(0, 5);
  }
}

/** Comparar y ordenar: nombre y valor siempre a la vista, y la barra para ver la proporción. */
@Component({
  selector: 'app-grafica-barras',
  template: `
    <ul class="grafica-barras">
      @for (f of filas(); track f.nombre) {
        <li>
          <div class="grafica-barras-texto">
            <span class="nombre" [title]="f.nombre">{{ f.nombre }}</span>
            <strong>
              {{ texto(f.valor) }}
              @if (f.parte !== undefined && etiquetaParte()) {
                <small class="grafica-barras-parte">· {{ texto(f.parte) }} {{ etiquetaParte() }}</small>
              }
            </strong>
          </div>
          <div class="grafica-barras-pista" [class.con-parte]="f.parte !== undefined">
            <div class="grafica-barra" [style.width.%]="ancho(f.valor)"></div>
            @if (f.parte !== undefined) {
              <div class="grafica-barra grafica-barra-parte" [style.width.%]="ancho(f.parte)"></div>
            }
          </div>
        </li>
      }
    </ul>
  `,
})
export class GraficaBarras {
  readonly filas = input.required<FilaGrafica[]>();
  readonly moneda = input(false);
  /** Nombre de la parte de cada valor que se pinta encima (p. ej. "entregadas" de las recibidas). */
  readonly etiquetaParte = input('');

  private readonly maximo = computed(() => Math.max(1, ...this.filas().map((f) => f.valor)));

  ancho(valor: number): number {
    return (Math.max(0, valor) / this.maximo()) * 100;
  }

  texto(valor: number): string {
    return this.moneda() ? dinero(valor) : valor.toLocaleString('es-MX');
  }
}

```

### `frontend/src/app/shared/tabla-tarjetas.ts`

```ts
import { Directive, ElementRef, OnDestroy, afterNextRender, inject } from '@angular/core';

/**
 * En celular, cada renglón de la tabla se ve como una tarjeta: "Etiqueta: valor" uno debajo del otro.
 * Copia el texto de cada encabezado (th) a la celda de su columna como data-label, y lo vuelve a hacer
 * cuando cambian los renglones. El acomodo lo hace el CSS de .tabla-tarjetas (styles.scss).
 *
 *   <table tablaTarjetas> ... </table>
 *
 * Un encabezado vacío (la columna de acciones) no pone etiqueta: esa celda se muestra sola, a lo ancho.
 */
@Directive({
  selector: 'table[tablaTarjetas]',
  host: { class: 'tabla-tarjetas' },
})
export class TablaTarjetas implements OnDestroy {
  private readonly tabla = inject<ElementRef<HTMLTableElement>>(ElementRef).nativeElement;
  private observador?: MutationObserver;

  constructor() {
    afterNextRender(() => {
      this.etiquetar();
      this.observador = new MutationObserver(() => this.etiquetar());
      this.observador.observe(this.tabla, { childList: true, subtree: true, characterData: true });
    });
  }

  ngOnDestroy(): void {
    this.observador?.disconnect();
  }

  private etiquetar(): void {
    const encabezados = [...this.tabla.querySelectorAll<HTMLTableCellElement>('thead tr:last-child th')];
    // la columna real de cada encabezado, contando los que ocupan varias (colspan)
    const porColumna: string[] = [];
    for (const th of encabezados) {
      const texto = (th.textContent ?? '').replace(/\s+/g, ' ').trim();
      for (let i = 0; i < (th.colSpan || 1); i++) porColumna.push(texto);
    }
    for (const fila of this.tabla.querySelectorAll<HTMLTableRowElement>('tbody tr, tfoot tr')) {
      let columna = 0;
      for (const celda of fila.cells) {
        // una celda que ocupa todo (mensaje de "sin datos") no lleva etiqueta
        const etiqueta = celda.colSpan > 1 ? '' : (porColumna[columna] ?? '');
        if (celda.getAttribute('data-label') !== etiqueta) celda.setAttribute('data-label', etiqueta);
        // sin texto ni botones: en la tarjeta no se muestra ese renglón
        const vacia = !(celda.textContent ?? '').trim() && !celda.querySelector('button, a, input, select, img, svg');
        if (vacia !== celda.hasAttribute('data-vacia')) celda.toggleAttribute('data-vacia', vacia);
        columna += celda.colSpan || 1;
      }
    }
  }
}

```

### `frontend/src/app/shared/dialogo/dialogo.ts`

```ts
import { Component, ElementRef, effect, inject, viewChild } from '@angular/core';
import { AvisosService } from '../../core/services/avisos.service';
import { DialogoService } from '../../core/services/dialogo.service';
import { WhatsAppService } from '../../core/services/whatsapp.service';

/** Ventanas modales de confirmación/aviso y la de "¿Avisar por WhatsApp?". Va una sola vez en la raíz. */
@Component({
  selector: 'app-dialogo',
  template: `
    @if (dialogo.abierto(); as d) {
      <div class="modal-backdrop dialogo-fondo no-imprimir" (click)="$event.target === $event.currentTarget ? d.responder(false) : null">
        <div class="modal modal-dialogo" role="alertdialog" aria-modal="true" aria-labelledby="dialogo-titulo" aria-describedby="dialogo-texto"
             (keydown.escape)="d.responder(false)">
          <div class="modal-header">
            <h2 id="dialogo-titulo">{{ d.titulo }}</h2>
          </div>
          <p id="dialogo-texto" class="dialogo-texto">{{ d.mensaje }}</p>
          <div class="modal-actions">
            @if (d.cancelar) {
              <button class="btn btn-secondary" type="button" (click)="d.responder(false)">{{ d.cancelar }}</button>
            }
            <button #aceptar class="btn" [class.btn-danger]="d.peligro" [class.btn-primary]="!d.peligro" type="button"
                    (click)="d.responder(true)">{{ d.aceptar }}</button>
          </div>
        </div>
      </div>
    } @else if (avisos.whatsapp(); as w) {
      <div class="modal-backdrop dialogo-fondo no-imprimir" (click)="$event.target === $event.currentTarget ? avisos.whatsapp.set(null) : null">
        <div class="modal modal-dialogo" role="dialog" aria-modal="true" aria-labelledby="whatsapp-titulo" (keydown.escape)="avisos.whatsapp.set(null)">
          <div class="modal-header">
            <h2 id="whatsapp-titulo">¿Avisar por WhatsApp?</h2>
          </div>
          <p class="dialogo-texto">{{ w.texto }}</p>
          @if (w.sin_numero) {
            <p class="ayuda">No tiene número guardado: elegirás el contacto en WhatsApp.</p>
          }
          <div class="modal-actions">
            <button class="btn btn-secondary" type="button" (click)="avisos.whatsapp.set(null)">Ahora no</button>
            <button #aceptar class="btn btn-whatsapp" type="button" (click)="enviar(w.url)">Enviar WhatsApp</button>
          </div>
        </div>
      </div>
    }
  `,
})
export class Dialogo {
  readonly dialogo = inject(DialogoService);
  readonly avisos = inject(AvisosService);
  private readonly whatsapp = inject(WhatsAppService);
  private readonly boton = viewChild<ElementRef<HTMLButtonElement>>('aceptar');

  constructor() {
    // al abrir, el foco va al botón principal (Enter acepta, Esc cancela)
    effect(() => {
      const b = this.boton();
      if (b) setTimeout(() => b.nativeElement.focus());
    });
  }

  enviar(url: string): void {
    this.avisos.whatsapp.set(null);
    this.whatsapp.abrir(url);
  }
}

```

