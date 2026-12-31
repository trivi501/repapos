import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnDestroy, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { AppIcono } from '../../shared/icono';
import { barrasCode128, codigoValido } from '../../shared/codigo-barras';
import { trazoQr } from '../../shared/codigo-qr';
import { DineroPipe } from '../../shared/ui';
import type { Producto } from './inventario';

interface Renglon {
  /** El id del producto; negativo si la etiqueta se escribió a mano. */
  id: number;
  producto: Producto | null;
  codigo: string;
  /** Clave interna del taller, si es distinta del código de barras. */
  sku: string;
  nombre: string;
  variante: string;
  precio: number | null;
  piezas: number;
}

type Dato = 'codigo' | 'nombre' | 'variante' | 'precio' | 'sku';

interface Tamano {
  clave: string;
  texto: string;
  /** Rollo: una etiqueta por "hoja" del tamaño de la etiqueta. Carta: varias por hoja. */
  ancho: number;
  alto: number;
  hoja?: { columnas: number };
}

const TAMANOS: Tamano[] = [
  { clave: '50x25', texto: 'Rollo 50 × 25 mm', ancho: 50, alto: 25 },
  { clave: '40x30', texto: 'Rollo 40 × 30 mm', ancho: 40, alto: 30 },
  { clave: '58x40', texto: 'Rollo 58 × 40 mm', ancho: 58, alto: 40 },
  { clave: '30x20', texto: 'Rollo 30 × 20 mm (chica)', ancho: 30, alto: 20 },
  { clave: 'carta', texto: 'Hoja carta (3 × 10, 64 × 25 mm)', ancho: 64, alto: 25, hoja: { columnas: 3 } },
];

const PREFERENCIAS = 'taller_etiquetas';
/** Nombre corto, variante y SKU que se escribieron para cada producto, para no repetirlos la próxima vez. */
const TEXTOS = 'taller_etiquetas_textos';
/** Barra más delgada que una impresora de etiquetas normal deja legible, en mm. */
const BARRA_MINIMA = 0.19;
/** Parte del ancho que toman las barras cuando el precio va a su lado (la misma que en los estilos). */
const PARTE_BARRAS = 0.6;

/** Etiquetas con QR o código de barras, nombre corto, variante y precio para pegar en las piezas. */
@Component({
  selector: 'app-etiquetas',
  imports: [AppIcono, FormsModule, RouterLink, DineroPipe],
  template: `
    <div class="no-imprimir">
      <div class="encabezado-pagina">
        <h1>Etiquetas con QR o código de barras</h1>
        <a class="btn btn-secondary" routerLink="/inventario"><app-icono n="chevron-left" /> Inventario</a>
      </div>

      <div class="rejilla-etiquetas">
        <section class="card contenido">
          <h2>1. Elige los productos</h2>
          <div class="form-field">
            <label for="buscar-etq">Buscar por nombre, modelo o código</label>
            <input id="buscar-etq" autocomplete="off" placeholder="Ej. pantalla A15, batería…" [ngModel]="texto()" (ngModelChange)="texto.set($event)" />
          </div>
          <ul class="encontrados">
            @for (p of encontrados(); track p.id) {
              <li>
                <span class="nombre-prod">
                  <b>{{ p.nombre }}</b>
                  <small class="tenue">{{ p.codigo || 'sin código' }} · {{ p.precio | dinero }} · hay {{ p.hay }}</small>
                </span>
                <button class="btn btn-secondary btn-sm" type="button" (click)="agregar(p)">+ Agregar</button>
              </li>
            } @empty {
              <li class="tenue">{{ texto().trim() ? 'No encontré productos con eso.' : 'Escribe para buscar.' }}</li>
            }
          </ul>
          <button class="btn btn-secondary btn-sm separado" type="button" (click)="agregarAMano()">+ Etiqueta a mano (sin producto)</button>
        </section>

        <section class="card contenido">
          <h2>2. Revisa los textos y cuántas</h2>
          @if (renglones().length) {
            <ul class="elegidos">
              @for (r of renglones(); track r.id) {
                <li class="renglon">
                  <div class="renglon-cabeza">
                    <span class="nombre-prod">
                      <b>{{ r.producto?.nombre ?? 'Etiqueta a mano' }}</b>
                      @if (problema(r); as aviso) { <small class="debe">{{ aviso }}</small> }
                      @else if (r.producto) { <small class="tenue">{{ r.codigo }}</small> }
                    </span>
                    <input class="input-corto" type="number" min="1" max="500" [attr.aria-label]="'Cuántas etiquetas de ' + (r.nombre || 'esta')" title="Cuántas etiquetas"
                           [ngModel]="r.piezas" (ngModelChange)="cambiarPiezas(r, $event)" />
                    <button class="icono-btn" type="button" (click)="quitar(r)" [attr.aria-label]="'Quitar ' + (r.nombre || 'etiqueta')"><app-icono n="x" /></button>
                  </div>
                  <div class="renglon-textos">
                    @if (!r.producto) {
                      <label class="form-field">Código <input maxlength="60" autocomplete="off" [ngModel]="r.codigo" (ngModelChange)="cambiar(r, { codigo: $event.trim() })" /></label>
                    }
                    <label class="form-field">Nombre corto <input maxlength="80" autocomplete="off" [ngModel]="r.nombre" (ngModelChange)="cambiar(r, { nombre: $event })" /></label>
                    <label class="form-field">Variante <input maxlength="40" autocomplete="off" placeholder="Negro, 20W…" [ngModel]="r.variante" (ngModelChange)="cambiar(r, { variante: $event })" /></label>
                    <label class="form-field">SKU (opcional) <input maxlength="40" autocomplete="off" placeholder="CRG-USBC-20W" [ngModel]="r.sku" (ngModelChange)="cambiar(r, { sku: $event })" /></label>
                    @if (!r.producto) {
                      <label class="form-field">Precio <input type="number" min="0" step="0.01" [ngModel]="r.precio" (ngModelChange)="cambiar(r, { precio: $event })" /></label>
                    }
                  </div>
                </li>
              }
            </ul>
            <div class="acciones-fila">
              <button class="btn btn-secondary btn-sm" type="button" (click)="segunExistencia()">Una por pieza en existencia</button>
              <button class="btn btn-secondary btn-sm" type="button" (click)="renglones.set([])">Quitar todos</button>
            </div>
          } @else {
            <p class="ayuda">Agrega productos de la izquierda.</p>
          }

          <h2 class="separado">3. Tamaño y datos</h2>
          <div class="form-field">
            <label for="tamano-etq">Tamaño de la etiqueta</label>
            <select id="tamano-etq" data-sin-busqueda [ngModel]="tamanoClave()" (ngModelChange)="tamanoClave.set($event); guardarPreferencias()">
              @for (t of tamanos; track t.clave) { <option [value]="t.clave">{{ t.texto }}</option> }
            </select>
          </div>
          <fieldset class="tipo">
            <legend>Tipo de código</legend>
            <label class="check-linea"><input type="radio" name="tipo-etq" value="barras" [ngModel]="tipo()" (ngModelChange)="tipo.set($event); guardarPreferencias()" /> Código de barras</label>
            <label class="check-linea"><input type="radio" name="tipo-etq" value="qr" [ngModel]="tipo()" (ngModelChange)="tipo.set($event); guardarPreferencias()" /> QR</label>
          </fieldset>
          <div class="checks">
            @for (d of datos; track d.clave) {
              <label class="check-linea"><input type="checkbox" [ngModel]="ver()[d.clave]" (ngModelChange)="mostrar(d.clave, $event)" /> {{ d.texto }}</label>
            }
            <label class="check-linea"><input type="checkbox" [ngModel]="conTaller()" (ngModelChange)="conTaller.set($event); guardarPreferencias()" /> Nombre del taller</label>
            <label class="check-linea"><input type="checkbox" [ngModel]="conLocatario()" (ngModelChange)="conLocatario.set($event); guardarPreferencias()" /> También precio de locatario</label>
          </div>

          <button class="btn btn-primary btn-grande bloque separado" type="button" [disabled]="!total()" (click)="imprimir()">
            <app-icono n="printer" /> Imprimir {{ total() }} {{ total() === 1 ? 'etiqueta' : 'etiquetas' }}
          </button>
          <p class="ayuda">En la ventana de imprimir elige tu impresora de etiquetas, sin márgenes y a escala 100 %.</p>
        </section>
      </div>

      @if (total()) {
        <h2>Vista previa</h2>
      }
    </div>

    <!-- lo único que sale en la impresión -->
    <div class="hoja-etiquetas" [class.en-hoja]="!!tamano().hoja" [style.--etq-ancho.mm]="tamano().ancho" [style.--etq-alto.mm]="tamano().alto"
         [style.--etq-columnas]="tamano().hoja?.columnas ?? 1">
      @for (e of etiquetas(); track $index) {
        <div class="etiqueta" [class.chica]="tamano().alto <= 20" [class.con-qr]="!!e.qr" [class.al-lado]="e.alLado">
          <div class="etq-textos">
            @if (conTaller() && taller()) { <div class="etq-taller">{{ taller() }}</div> }
            @if (ver().nombre && e.r.nombre) { <div class="etq-nombre">{{ e.r.nombre }}</div> }
            @if (ver().variante && e.r.variante) { <div class="etq-variante">{{ e.r.variante }}</div> }
          </div>
          @if (e.barras || e.qr) {
            <div class="etq-simbolo">
              @if (e.barras; as b) {
                <svg class="etq-barras" [attr.viewBox]="'0 0 ' + b.ancho + ' 1'" preserveAspectRatio="none" aria-hidden="true"><path [attr.d]="b.trazo" /></svg>
              } @else if (e.qr; as q) {
                <svg class="etq-qr" [attr.viewBox]="'0 0 ' + q.lado + ' ' + q.lado" shape-rendering="crispEdges" aria-hidden="true"><path [attr.d]="q.trazo" /></svg>
              }
              @if (ver().codigo) { <div class="etq-codigo">{{ e.r.codigo }}</div> }
            </div>
          }
          <div class="etq-cobro">
            @if (ver().precio && e.r.precio !== null) {
              <div class="etq-precio" [style.font-size.pt]="e.letra">{{ e.r.precio | dinero }}</div>
              @if (conLocatario() && e.r.producto?.precio_locatario; as loc) { <div class="etq-sku">Loc. {{ loc | dinero }}</div> }
            }
            @if (ver().sku && e.r.sku) { <div class="etq-sku">SKU: {{ e.r.sku }}</div> }
          </div>
        </div>
      }
    </div>
  `,
  styles: `
    .encabezado-pagina { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 1rem; }
    .encabezado-pagina h1 { margin: 0; }
    .rejilla-etiquetas { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 1rem; margin-bottom: 1rem; }
    .contenido h2 { margin: 0 0 0.6rem; font-size: 1rem; }
    .separado { margin-top: 1rem !important; }
    .encontrados, .elegidos { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.35rem; max-height: 22rem; overflow-y: auto; }
    .encontrados li { display: flex; align-items: center; gap: 0.5rem; padding: 0.4rem 0.5rem; border: 1px solid var(--color-border); border-radius: var(--radius-sm); }
    .nombre-prod { flex: 1; min-width: 0; display: grid; }
    .nombre-prod b { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .elegidos { max-height: 34rem; margin-bottom: 0.6rem; }
    .elegidos .renglon { display: grid; gap: 0.4rem; padding: 0.5rem; border: 1px solid var(--color-border); border-radius: var(--radius-sm); }
    .renglon-cabeza { display: flex; align-items: center; gap: 0.5rem; }
    .renglon-textos { display: grid; grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr)); gap: 0.4rem; }
    .renglon-textos label { margin: 0; font-size: 0.8rem; min-width: 0; }
    .renglon-textos input { width: 100%; min-width: 0; padding: 0.4rem 0.6rem; }
    .tipo { display: flex; flex-wrap: wrap; gap: 0.4rem 1.2rem; border: 0; margin: 0 0 0.6rem; padding: 0; }
    .tipo legend { padding: 0; margin-bottom: 0.3rem; font-weight: 600; font-size: 0.9rem; }
    .input-corto { width: 4.5rem; }
    .checks { display: flex; flex-wrap: wrap; gap: 0.4rem 1.2rem; }

    /* ---- etiquetas: medidas reales en mm */
    .hoja-etiquetas { display: flex; flex-wrap: wrap; gap: 4mm; }
    .hoja-etiquetas.en-hoja { display: grid; grid-template-columns: repeat(var(--etq-columnas), var(--etq-ancho)); gap: 0 3mm; }
    .etiqueta {
      box-sizing: border-box; width: var(--etq-ancho); height: var(--etq-alto); padding: 1.3mm 1.8mm; overflow: hidden;
      display: grid; grid-template: "textos" auto "simbolo" minmax(0, 1fr) "cobro" auto / minmax(0, 1fr); gap: 0.5mm 1mm;
      background: #fff; color: #000; outline: 1px dashed #b8b8b8; font-family: Arial, Helvetica, sans-serif; text-align: left;
    }
    /* barras a la izquierda, precio y SKU a la derecha */
    .etiqueta.al-lado { grid-template: "textos textos" auto "simbolo cobro" minmax(0, 1fr) / 60% minmax(0, 1fr); }
    /* con QR: el código a la izquierda a todo lo alto, para que salga lo más grande posible */
    .etiqueta.con-qr { grid-template: "simbolo textos" auto "simbolo cobro" auto / 46% minmax(0, 1fr); align-content: center; padding: 1mm 1.5mm; }
    .etq-textos { grid-area: textos; min-width: 0; }
    .etq-simbolo { grid-area: simbolo; min-width: 0; min-height: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.4mm; }
    .con-qr .etq-simbolo { height: calc(var(--etq-alto) - 2mm); }
    .etq-cobro { grid-area: cobro; min-width: 0; display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; column-gap: 1.5mm; }
    .al-lado .etq-cobro, .con-qr .etq-cobro { flex-direction: column; flex-wrap: nowrap; justify-content: center; align-items: flex-start; gap: 0.3mm; }
    .etq-taller { font-size: 5.5pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; line-height: 1.1; }
    .etq-nombre {
      font-size: 8pt; font-weight: 700; line-height: 1.1; text-transform: uppercase; overflow-wrap: anywhere;
      display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
    }
    .etq-variante { font-size: 7pt; line-height: 1.15; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .etq-barras { display: block; width: 100%; flex: 1 1 auto; min-height: 4mm; max-height: 14mm; fill: #000; }
    .etq-qr { display: block; width: 100%; flex: 0 1 auto; min-height: 0; fill: #000; }
    .etq-codigo { flex: none; max-width: 100%; font-size: 6.5pt; line-height: 1; letter-spacing: 0.04em; overflow-wrap: anywhere; text-align: center; }
    .etq-precio { font-weight: 800; line-height: 1.05; white-space: nowrap; }
    .etq-sku { max-width: 100%; font-size: 5.5pt; line-height: 1.1; overflow-wrap: anywhere; }
    .con-qr .etq-codigo { font-size: 5.5pt; letter-spacing: 0; }
    .chica.con-qr .etq-codigo { font-size: 4.5pt; }
    .con-qr .etq-nombre { font-size: 7pt; -webkit-line-clamp: 3; }
    .con-qr .etq-variante { white-space: normal; font-size: 6.5pt; }
    .etiqueta.chica { padding: 1mm 1.3mm; gap: 0.3mm 0.8mm; }
    .chica .etq-nombre { font-size: 6pt; -webkit-line-clamp: 1; }
    .chica.con-qr .etq-nombre { font-size: 5.5pt; -webkit-line-clamp: 2; }
    .chica .etq-variante, .chica .etq-codigo, .chica.con-qr .etq-variante { font-size: 5pt; }
    .chica .etq-sku { font-size: 4.5pt; }

    @media print {
      .etiqueta { outline: none; break-inside: avoid; }
      .hoja-etiquetas:not(.en-hoja) { display: block; }
      .hoja-etiquetas:not(.en-hoja) .etiqueta { break-after: page; }
      .hoja-etiquetas:not(.en-hoja) .etiqueta:last-child { break-after: auto; }
      .hoja-etiquetas.en-hoja .etiqueta { margin-bottom: 0; }
    }
  `,
})
export class Etiquetas implements OnInit, OnDestroy {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly route = inject(ActivatedRoute);
  private readonly auth = inject(AuthService);

  readonly tamanos = TAMANOS;
  readonly datos: { clave: Dato; texto: string }[] = [
    { clave: 'codigo', texto: 'Número escrito abajo del código' },
    { clave: 'nombre', texto: 'Nombre corto' },
    { clave: 'variante', texto: 'Variante (color, capacidad…)' },
    { clave: 'precio', texto: 'Precio de venta' },
    { clave: 'sku', texto: 'SKU' },
  ];
  readonly tipo = signal<'barras' | 'qr'>('barras');
  readonly ver = signal<Record<Dato, boolean>>({ codigo: true, nombre: true, variante: true, precio: true, sku: true });
  readonly productos = signal<Producto[]>([]);
  readonly texto = signal('');
  readonly renglones = signal<Renglon[]>([]);
  readonly tamanoClave = signal('50x25');
  readonly conTaller = signal(false);
  readonly conLocatario = signal(false);
  readonly taller = computed(() => this.auth.usuarioActual()?.taller?.nombre ?? '');
  readonly tamano = computed(() => TAMANOS.find((t) => t.clave === this.tamanoClave()) ?? TAMANOS[0]);

  /** Sin acentos ni mayúsculas, y que estén todas las palabras (en nombre, código, marca o modelos). */
  readonly encontrados = computed(() => {
    const plano = (s: string) => (s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const palabras = plano(this.texto().trim()).split(/\s+/).filter(Boolean);
    if (!palabras.length) return [];
    const ya = new Set(this.renglones().map((r) => r.id));
    return this.productos()
      .filter((p) => !ya.has(p.id))
      .filter((p) => {
        const todo = plano([p.nombre, p.codigo, p.marca, p.modelos, p.categoria].join(' '));
        return palabras.every((w) => todo.includes(w));
      })
      .slice(0, 40);
  });

  readonly total = computed(() => this.renglones().reduce((s, r) => s + r.piezas, 0));

  /** Una entrada por etiqueta a imprimir, con su código ya dibujado. */
  readonly etiquetas = computed(() =>
    this.renglones().flatMap((r) => {
      const qr = this.tipo() === 'qr' && r.codigo ? trazoQr(r.codigo) : null;
      const barras = this.tipo() === 'barras' && codigoValido(r.codigo) ? barrasCode128(r.codigo) : null;
      // un código largo no cabe junto al precio: toma todo el ancho y el precio baja
      const alLado = !!barras && this.grueso(barras.ancho, PARTE_BARRAS) >= BARRA_MINIMA;
      const letra = this.letraPrecio(r.precio, qr ? 0.5 : alLado ? 1 - PARTE_BARRAS : 1);
      return Array.from({ length: r.piezas }, () => ({ r, barras, qr, alLado, letra }));
    }),
  );

  private aMano = 0;
  private textos: Record<string, { nombre?: string; variante?: string; sku?: string }> = {};
  private estiloPagina?: HTMLStyleElement;

  ngOnInit(): void {
    try {
      const p = JSON.parse(localStorage.getItem(PREFERENCIAS) ?? '{}');
      if (TAMANOS.some((t) => t.clave === p.tamano)) this.tamanoClave.set(p.tamano);
      this.conTaller.set(!!p.taller);
      this.conLocatario.set(!!p.locatario);
      if (p.tipo === 'qr') this.tipo.set('qr');
      this.ver.update((v) => ({ ...v, ...p.ver }));
      this.textos = JSON.parse(localStorage.getItem(TEXTOS) ?? '{}') ?? {};
    } catch {
      // sin preferencias guardadas
    }
    // ?ids=1,2,3 llega desde el inventario con los productos ya elegidos
    const ids = (this.route.snapshot.queryParamMap.get('ids') ?? '').split(',').map(Number).filter(Boolean);
    this.api.get<{ productos: Producto[] }>('inventario').subscribe({
      next: (d) => {
        this.productos.set(d.productos);
        if (ids.length) this.renglones.update((rs) => [...d.productos.filter((p) => ids.includes(p.id)).map((p) => this.renglon(p)), ...rs]);
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  ngOnDestroy(): void {
    this.estiloPagina?.remove();
  }

  /** Por qué el código no saldría, o saldría difícil de leer. */
  problema(r: Renglon): string {
    if (!r.codigo) return r.producto ? 'Sin código: sale sin QR ni barras (ponle uno en Editar).' : 'Escribe el código.';
    if (this.tipo() === 'qr') return '';
    if (!codigoValido(r.codigo)) return 'El código lleva acentos o ñ: en barras no sale, usa QR.';
    return this.grueso(barrasCode128(r.codigo).ancho) < BARRA_MINIMA ? 'Código largo para esta etiqueta: las barras salen muy delgadas. Usa QR o una más ancha.' : '';
  }

  /** Cuánto mide la barra más delgada, en mm, si las barras toman esa parte del ancho útil. */
  private grueso(modulos: number, parte = 1): number {
    return ((this.tamano().ancho - 3.6) * parte) / modulos;
  }

  /** Tamaño del precio en puntos: el normal, o menos si es largo ($12,500.00) para que no se corte. */
  private letraPrecio(precio: number | null, parte: number): number {
    const letras = `$${Number(precio ?? 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`.length;
    const cabe = (this.tamano().ancho - 3.6) * parte - 1;
    // cada letra en negritas mide unos 0.22 mm por punto
    return Math.min(this.tamano().alto <= 20 ? 8.5 : 12, Math.floor((cabe / (letras * 0.22)) * 10) / 10);
  }

  private renglon(p: Producto): Renglon {
    const t = this.textos[p.id] ?? {};
    return { id: p.id, producto: p, codigo: (p.codigo ?? '').trim(), sku: t.sku ?? '', nombre: t.nombre || p.nombre, variante: t.variante ?? p.calidad ?? '', precio: Number(p.precio), piezas: 1 };
  }

  agregar(p: Producto): void {
    this.renglones.update((rs) => [...rs, this.renglon(p)]);
  }

  agregarAMano(): void {
    this.renglones.update((rs) => [...rs, { id: --this.aMano, producto: null, codigo: '', sku: '', nombre: '', variante: '', precio: null, piezas: 1 }]);
  }

  cambiar(r: Renglon, c: Partial<Renglon>): void {
    this.renglones.update((rs) => rs.map((x) => (x.id === r.id ? { ...x, ...c } : x)));
    if (!r.producto) return;
    this.textos[r.id] = { nombre: c.nombre ?? r.nombre, variante: c.variante ?? r.variante, sku: c.sku ?? r.sku };
    try {
      localStorage.setItem(TEXTOS, JSON.stringify(this.textos));
    } catch {
      // sin almacenamiento: se vuelven a escribir la próxima vez
    }
  }

  mostrar(d: Dato, si: boolean): void {
    this.ver.update((v) => ({ ...v, [d]: si }));
    this.guardarPreferencias();
  }

  quitar(r: Renglon): void {
    this.renglones.update((rs) => rs.filter((x) => x.id !== r.id));
  }

  cambiarPiezas(r: Renglon, n: number): void {
    const piezas = Math.min(500, Math.max(1, Math.floor(Number(n) || 1)));
    this.renglones.update((rs) => rs.map((x) => (x.id === r.id ? { ...x, piezas } : x)));
  }

  segunExistencia(): void {
    this.renglones.update((rs) => rs.map((r) => ({ ...r, piezas: r.producto ? Math.min(500, Math.max(1, r.producto.hay)) : r.piezas })));
  }

  guardarPreferencias(): void {
    try {
      localStorage.setItem(PREFERENCIAS, JSON.stringify({ tamano: this.tamanoClave(), taller: this.conTaller(), locatario: this.conLocatario(), tipo: this.tipo(), ver: this.ver() }));
    } catch {
      // sin almacenamiento: se usan los de fábrica la próxima vez
    }
  }

  /** La hoja de impresión mide lo que la etiqueta (rollo) o es carta con márgenes chicos. */
  imprimir(): void {
    const t = this.tamano();
    if (!this.estiloPagina) {
      this.estiloPagina = document.createElement('style');
      document.head.appendChild(this.estiloPagina);
    }
    this.estiloPagina.textContent = t.hoja
      ? '@page { size: letter; margin: 12mm 6mm; }'
      : `@page { size: ${t.ancho}mm ${t.alto}mm; margin: 0; }`;
    window.print();
  }
}
