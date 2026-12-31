import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnDestroy, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { AppIcono } from '../../shared/icono';
import { barrasCode128, codigoValido } from '../../shared/codigo-barras';
import { DineroPipe } from '../../shared/ui';
import type { Producto } from './inventario';

interface Renglon {
  producto: Producto;
  piezas: number;
}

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

/** Etiquetas con código de barras, modelo y precio para pegar en las piezas. */
@Component({
  selector: 'app-etiquetas',
  imports: [AppIcono, FormsModule, RouterLink, DineroPipe],
  template: `
    <div class="no-imprimir">
      <div class="encabezado-pagina">
        <h1>Etiquetas de código de barras</h1>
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
        </section>

        <section class="card contenido">
          <h2>2. Cuántas de cada uno</h2>
          @if (renglones().length) {
            <ul class="elegidos">
              @for (r of renglones(); track r.producto.id) {
                <li>
                  <span class="nombre-prod">
                    <b>{{ r.producto.nombre }}</b>
                    @if (!r.producto.codigo) {
                      <small class="debe">Sin código: sale sin barras (ponle uno en Editar).</small>
                    } @else if (!valido(r.producto.codigo)) {
                      <small class="debe">El código lleva acentos o ñ: sale sin barras.</small>
                    } @else {
                      <small class="tenue">{{ r.producto.codigo }}</small>
                    }
                  </span>
                  <input class="input-corto" type="number" min="1" max="500" [attr.aria-label]="'Etiquetas de ' + r.producto.nombre"
                         [ngModel]="r.piezas" (ngModelChange)="cambiarPiezas(r, $event)" />
                  <button class="icono-btn" type="button" (click)="quitar(r)" [attr.aria-label]="'Quitar ' + r.producto.nombre"><app-icono n="x" /></button>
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
          <div class="checks">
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
        <div class="etiqueta" [class.chica]="tamano().alto <= 20">
          @if (conTaller() && taller()) { <div class="etq-taller">{{ taller() }}</div> }
          <div class="etq-nombre">{{ e.producto.nombre }}</div>
          @if (e.barras; as b) {
            <svg class="etq-barras" [attr.viewBox]="'0 0 ' + b.ancho + ' 1'" preserveAspectRatio="none" aria-hidden="true"><path [attr.d]="b.trazo" /></svg>
            <div class="etq-codigo">{{ e.producto.codigo }}</div>
          }
          <div class="etq-precio">
            {{ e.producto.precio | dinero }}
            @if (conLocatario() && e.producto.precio_locatario) { <small>Loc. {{ e.producto.precio_locatario | dinero }}</small> }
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
    .encontrados li, .elegidos li { display: flex; align-items: center; gap: 0.5rem; padding: 0.4rem 0.5rem; border: 1px solid var(--color-border); border-radius: var(--radius-sm); }
    .nombre-prod { flex: 1; min-width: 0; display: grid; }
    .nombre-prod b { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .input-corto { width: 4.5rem; }
    .checks { display: flex; flex-wrap: wrap; gap: 0.4rem 1.2rem; }

    /* ---- etiquetas: medidas reales en mm */
    .hoja-etiquetas { display: flex; flex-wrap: wrap; gap: 4mm; }
    .hoja-etiquetas.en-hoja { display: grid; grid-template-columns: repeat(var(--etq-columnas), var(--etq-ancho)); gap: 0 3mm; }
    .etiqueta {
      box-sizing: border-box; width: var(--etq-ancho); height: var(--etq-alto); padding: 1.2mm 1.8mm; overflow: hidden;
      display: flex; flex-direction: column; align-items: center; justify-content: space-between;
      background: #fff; color: #000; outline: 1px dashed #b8b8b8; font-family: Arial, Helvetica, sans-serif; text-align: center;
    }
    .etq-taller { font-size: 5.5pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; line-height: 1; }
    .etq-nombre {
      width: 100%; font-size: 7pt; font-weight: 700; line-height: 1.1;
      display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
    }
    .etq-barras { display: block; width: 100%; flex: 1 1 auto; min-height: 5mm; max-height: 11mm; fill: #000; }
    .etq-codigo { font-size: 6pt; line-height: 1; letter-spacing: 0.06em; }
    .etq-precio { font-size: 11pt; font-weight: 800; line-height: 1.05; }
    .etq-precio small { display: block; font-size: 6pt; font-weight: 600; }
    .etiqueta.chica .etq-nombre { font-size: 5.5pt; -webkit-line-clamp: 1; }
    .etiqueta.chica .etq-precio { font-size: 8.5pt; }

    @media print {
      .etiqueta { outline: none; break-inside: avoid; }
      .hoja-etiquetas:not(.en-hoja) { display: block; }
      .hoja-etiquetas:not(.en-hoja) .etiqueta { break-after: page; }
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
    const ya = new Set(this.renglones().map((r) => r.producto.id));
    return this.productos()
      .filter((p) => !ya.has(p.id))
      .filter((p) => {
        const todo = plano([p.nombre, p.codigo, p.marca, p.modelos, p.categoria].join(' '));
        return palabras.every((w) => todo.includes(w));
      })
      .slice(0, 40);
  });

  readonly total = computed(() => this.renglones().reduce((s, r) => s + r.piezas, 0));

  /** Una entrada por etiqueta a imprimir, con sus barras ya calculadas. */
  readonly etiquetas = computed(() =>
    this.renglones().flatMap((r) => {
      const barras = codigoValido(r.producto.codigo) ? barrasCode128(r.producto.codigo) : null;
      return Array.from({ length: r.piezas }, () => ({ producto: r.producto, barras }));
    }),
  );

  private estiloPagina?: HTMLStyleElement;

  ngOnInit(): void {
    try {
      const p = JSON.parse(localStorage.getItem(PREFERENCIAS) ?? '{}');
      if (TAMANOS.some((t) => t.clave === p.tamano)) this.tamanoClave.set(p.tamano);
      this.conTaller.set(!!p.taller);
      this.conLocatario.set(!!p.locatario);
    } catch {
      // sin preferencias guardadas
    }
    // ?ids=1,2,3 llega desde el inventario con los productos ya elegidos
    const ids = (this.route.snapshot.queryParamMap.get('ids') ?? '').split(',').map(Number).filter(Boolean);
    this.api.get<{ productos: Producto[] }>('inventario').subscribe({
      next: (d) => {
        this.productos.set(d.productos);
        if (ids.length) this.renglones.set(d.productos.filter((p) => ids.includes(p.id)).map((producto) => ({ producto, piezas: 1 })));
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  ngOnDestroy(): void {
    this.estiloPagina?.remove();
  }

  valido(codigo: string): boolean {
    return codigoValido(codigo);
  }

  agregar(p: Producto): void {
    this.renglones.update((rs) => [...rs, { producto: p, piezas: 1 }]);
  }

  quitar(r: Renglon): void {
    this.renglones.update((rs) => rs.filter((x) => x !== r));
  }

  cambiarPiezas(r: Renglon, n: number): void {
    const piezas = Math.min(500, Math.max(1, Math.floor(Number(n) || 1)));
    this.renglones.update((rs) => rs.map((x) => (x === r ? { ...x, piezas } : x)));
  }

  segunExistencia(): void {
    this.renglones.update((rs) => rs.map((r) => ({ ...r, piezas: Math.min(500, Math.max(1, r.producto.hay)) })));
  }

  guardarPreferencias(): void {
    try {
      localStorage.setItem(PREFERENCIAS, JSON.stringify({ tamano: this.tamanoClave(), taller: this.conTaller(), locatario: this.conLocatario() }));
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
