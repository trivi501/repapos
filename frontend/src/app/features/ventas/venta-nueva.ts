import { HttpErrorResponse } from '@angular/common/http';
import { Component, ElementRef, HostListener, OnDestroy, OnInit, computed, inject, signal, viewChild } from '@angular/core';
import { NgTemplateOutlet } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DialogoService } from '../../core/services/dialogo.service';
import { DineroPipe, fechaISO } from '../../shared/ui';
import { AppIcono } from '../../shared/icono';
import { DondeHay } from '../../shared/donde-hay/donde-hay';

interface ProductoCatalogo {
  id: number;
  nombre: string;
  codigo: string;
  categoria: string;
  precio: number;
  precio_locatario: number;
  existencia: number;
  /** Piezas en las otras sucursales y almacenes. */
  en_otras?: number;
  imagen_url?: string | null;
}

/** Producto conseguido en otro local; pagado: '' = se le debe. */
interface Externo {
  local: string;
  costo: number;
  pagado: '' | 'caja' | 'otro';
}

/** Alta exprés: no estaba en el inventario y se da de alta al venderlo. */
interface Express {
  codigo: string;
  costo: number | null;
  piezas: number;
}

/** Producto común: solo para esta venta, no toca el inventario (recargas, algo suelto). */
interface Comun {
  costo: number | null;
}

interface Linea {
  clave: string;
  producto_id: number | null;
  nombre: string;
  cantidad: number;
  precio: number;
  /** El sistema no lo tenía contado, pero sí estaba en bodega. */
  bodega?: boolean;
  express?: Express;
  externo?: Externo;
  comun?: Comun;
}

/** Venta abierta que no es la que se está viendo; se guarda en el navegador. */
interface VentaApartada {
  id: string;
  nombre: string;
  guardada: string;
  carrito: Linea[];
  tipo: 'CLIENTE' | 'LOCATARIO';
  locatario: string;
  descuento: number;
  clienteNombre: string;
  clienteTelefono: string;
}

/** Teclas del punto de venta (la ayuda se arma con esta misma lista). */
export const TECLAS: { tecla: string; que: string }[] = [
  { tecla: 'F2', que: 'Buscar producto' },
  { tecla: '3*código', que: 'Agregar varias piezas' },
  { tecla: '↑ ↓', que: 'Elegir renglón' },
  { tecla: '+ −', que: 'Piezas del renglón' },
  { tecla: 'Supr', que: 'Quitar renglón' },
  { tecla: 'F4', que: 'Pagó con (efectivo)' },
  { tecla: 'F8', que: 'Pago mixto' },
  { tecla: 'F6', que: 'Otra venta nueva' },
  { tecla: 'F7', que: 'Cambiar de venta' },
  { tecla: 'F12', que: 'Cobrar' },
];

function altaVacia() {
  return {
    nombre: '', cantidad: 1, precio: null as number | null, costo: null as number | null,
    local: '', pagado: '' as Externo['pagado'], codigo: '', piezas: null as number | null,
  };
}

/** Tarjetas de producto que se pintan de una vez. */
const POR_TANDA = 48;

const redondear = (n: number) => Math.round(n * 100) / 100;

/** Punto de venta: el catálogo se trae una vez y se busca sin volver al servidor. */
@Component({
  selector: 'app-venta-nueva',
  imports: [AppIcono, FormsModule, NgTemplateOutlet, RouterLink, DineroPipe, DondeHay],
  templateUrl: './venta-nueva.html',
  styleUrl: './venta-nueva.scss',
})
export class VentaNueva implements OnInit, OnDestroy {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly dialogo = inject(DialogoService);
  private readonly router = inject(Router);
  readonly auth = inject(AuthService);

  private readonly productos = signal<ProductoCatalogo[]>([]);
  readonly locatarios = signal<string[]>([]);
  readonly catalogoVacio = signal(false);
  readonly tipo = signal<'CLIENTE' | 'LOCATARIO'>('CLIENTE');
  readonly buscar = signal('');
  readonly carrito = signal<Linea[]>([]);
  readonly guardando = signal(false);
  /** Locales a los que ya se les ha comprado, para elegirlos de la lista. */
  readonly locales = signal<string[]>([]);
  /** Captura abierta: algo de otro local, un alta exprés o un producto común. */
  readonly alta = signal<'externo' | 'express' | 'comun' | null>(null);
  private consecutivo = 0;
  a = altaVacia();
  /** Por qué no se puede vender (caja cerrada o abierta desde otro día); null = sí se puede. */
  readonly sinCaja = signal<string | null>(null);

  locatario = '';
  descuento = 0;
  metodo = 'EFECTIVO';
  recibido: number | null = null;
  clienteNombre = '';
  clienteTelefono = '';
  /** Pago mixto: lo que va con tarjeta y transferencia; el resto es efectivo. */
  tarjeta: number | null = null;
  transferencia: number | null = null;

  readonly teclas = TECLAS;
  /** Renglón elegido con las flechas (o el último que se agregó). */
  readonly elegida = signal<string | null>(null);
  /** Las otras ventas abiertas, en el orden de sus pestañas. */
  readonly apartadas = signal<VentaApartada[]>([]);
  /** Qué pestaña ocupa la venta que se ve, para que no cambien de lugar al pasar de una a otra. */
  readonly lugar = signal(0);
  /** "Cliente 2": lo conserva mientras no se escriba un nombre. */
  private apodo = '';
  private readonly claveApartadas = `repapos.ventas-apartadas.${this.auth.sucursalActual()?.id ?? 0}`;
  private cobrada = false;
  private salio = false;

  private readonly campo = viewChild<ElementRef<HTMLInputElement>>('campo');
  readonly categoria = signal('');
  readonly tope = signal(POR_TANDA);
  readonly categorias = computed(() => [...new Set(this.productos().map((p) => p.categoria).filter(Boolean))].sort((a, b) => a.localeCompare(b)));

  // ---- abrir la caja sin salir de la venta
  /** Se quedó abierta de otro día: hay que cerrarla en su pantalla. */
  readonly cajaPorCerrar = signal(false);
  readonly abriendo = signal(false);
  fondo: number | null = null;

  readonly resultados = computed(() => {
    const q = this.buscar().trim().toLowerCase();
    const categoria = this.categoria();
    return this.productos()
      // al buscar se busca en todo, aunque haya una categoría elegida
      .filter((p) => (q ? p.nombre.toLowerCase().includes(q) || p.codigo.toLowerCase().includes(q) : !categoria || p.categoria === categoria));
  });

  readonly formas = computed(() => [
    { valor: 'EFECTIVO', texto: 'Efectivo' },
    { valor: 'TARJETA', texto: 'Tarjeta' },
    { valor: 'TRANSFERENCIA', texto: 'Transferencia' },
    { valor: 'MIXTO', texto: 'Mixto' },
    // a crédito: solo a locatarios
    ...(this.tipo() === 'LOCATARIO' ? [{ valor: 'CRÉDITO', texto: 'A crédito' }] : []),
  ]);

  readonly visibles = computed(() => this.resultados().slice(0, this.tope()));

  ngOnInit(): void {
    this.cargar();
    this.apartadas.set(this.leerApartadas());
    this.lugar.set(this.apartadas().length);
  }

  /** Al salir o recargar sin cobrar, la venta queda abierta. */
  ngOnDestroy(): void {
    this.salio = true;
    this.dejarAbierta();
  }

  @HostListener('window:pagehide')
  dejarAbierta(): void {
    if (!this.cobrada && !this.guardando()) this.apartar(false);
  }

  /** Otra ventana del navegador abrió, retomó o borró una venta. */
  @HostListener('window:storage', ['$event'])
  cambioEnOtraVentana(e: StorageEvent): void {
    if (e.key !== this.claveApartadas) return;
    this.apartadas.set(this.leerApartadas());
    this.lugar.update((n) => Math.min(n, this.apartadas().length));
  }

  private cargar(): void {
    this.api.get<{ productos: ProductoCatalogo[]; locatarios: string[]; locales: string[]; sin_caja: string | null; caja_por_cerrar: boolean }>('ventas/catalogo').subscribe({
      next: (r) => {
        this.sinCaja.set(r.sin_caja);
        this.cajaPorCerrar.set(r.caja_por_cerrar);
        if (r.sin_caja && !r.caja_por_cerrar && this.auth.tienePermiso('cortes.ver')) this.sugerirFondo();
        this.productos.set(r.productos);
        this.locatarios.set(r.locatarios);
        this.locales.set(r.locales);
        this.catalogoVacio.set(r.productos.length === 0);
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  /** El último corte dejó este fondo: se propone para no tener que recordarlo. */
  private sugerirFondo(): void {
    this.api.get<{ fondo_sugerido: number }>('cortes', { fecha: fechaISO() }).subscribe({
      next: (r) => (this.fondo ??= r.fondo_sugerido),
      error: () => undefined,
    });
  }

  abrirCaja(): void {
    this.abriendo.set(true);
    this.api.post<{ message: string }>('cortes/abrir', { fondo: this.fondo ?? 0 }).subscribe({
      next: (r) => {
        this.abriendo.set(false);
        this.avisos.ok(r.message);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => {
        this.abriendo.set(false);
        this.avisos.fallo(e);
        // si alguien más ya la abrió, con esto se quita el aviso
        this.cargar();
      },
    });
  }

  elegirCategoria(c: string): void {
    this.categoria.set(c);
    this.tope.set(POR_TANDA);
    this.limpiarBusqueda();
  }

  /** Vacía también el campo: si se teclea muy rápido (lector de códigos) el valor anterior se quedaba escrito. */
  private limpiarBusqueda(): void {
    this.buscar.set('');
    const campo = this.campo()?.nativeElement;
    if (campo) campo.value = '';
  }

  mostrarMas(): void {
    this.tope.update((t) => t + POR_TANDA);
  }

  piezasDe(p: ProductoCatalogo): number {
    return this.carrito().find((l) => l.producto_id === p.id)?.cantidad ?? 0;
  }

  piezas(): number {
    return this.carrito().reduce((s, l) => s + Number(l.cantidad), 0);
  }

  cambiarCantidad(l: Linea, mas: number): void {
    const cantidad = Number(l.cantidad) + mas;
    if (mas > 0 && cantidad > this.maximo(l)) return this.sinMas(l.nombre, this.maximo(l), l.producto_id);
    if (cantidad >= 1) this.carrito.update((c) => c.map((x) => (x === l ? { ...x, cantidad } : x)));
  }

  /** Lo más que se puede vender de un renglón: lo que hay en stock de esta sucursal (o las piezas del alta exprés). */
  maximo(l: Linea): number {
    if (l.producto_id === null) return l.express ? l.express.piezas : Infinity;
    return l.bodega ? Infinity : this.existencia(l.producto_id);
  }

  /** Al escribir la cantidad no se deja pasar de lo que hay. */
  ajustarCantidad(l: Linea, campo?: HTMLInputElement): void {
    const tope = this.maximo(l);
    if (Number(l.cantidad) > tope) {
      l.cantidad = tope;
      // el número ya era ese: ngModel no repinta la casilla, se pone a mano
      if (campo) campo.value = String(tope);
      this.sinMas(l.nombre, tope, l.producto_id);
    }
  }

  /** No hay más piezas: se avisa y, si hay en otras sucursales, se ofrece ver dónde. */
  private sinMas(nombre: string, hay: number, id: number | null): void {
    this.avisos.fallo(hay > 0 ? `Solo hay ${hay} de ${nombre} en stock.` : `No hay ${nombre} en stock.`);
    if (id !== null && this.enOtras(id) > 0) this.dondeHay.set({ producto: { id, nombre }, necesita: hay + 1 });
  }

  async vaciar(): Promise<void> {
    if (await this.dialogo.confirmar('¿Quitar todos los productos de esta venta?')) this.carrito.set([]);
  }

  irAlCobro(): void {
    document.getElementById('cobro')?.scrollIntoView({ behavior: 'smooth' });
  }

  precioDe(p: ProductoCatalogo): number {
    return this.tipo() === 'LOCATARIO' ? p.precio_locatario : p.precio;
  }

  cambiarTipo(tipo: 'CLIENTE' | 'LOCATARIO'): void {
    this.tipo.set(tipo);
    if (tipo === 'CLIENTE' && this.metodo === 'CRÉDITO') this.metodo = 'EFECTIVO';
    // cada renglón toma el precio del nuevo tipo de venta
    this.carrito.update((c) =>
      c.map((l) => {
        const p = this.productos().find((x) => x.id === l.producto_id);
        return p ? { ...l, precio: this.precioDe(p) } : l;
      }),
    );
  }

  agregar(p: ProductoCatalogo, piezas = 1): void {
    // no se agrega más de lo que hay en stock
    const ya = this.carrito().find((l) => l.producto_id === p.id);
    const libres = (ya ? this.maximo(ya) : p.existencia) - (ya ? Number(ya.cantidad) : 0);
    if (libres <= 0) {
      this.sinMas(p.nombre, ya ? this.maximo(ya) : p.existencia, p.id);
      this.limpiarBusqueda();
      return;
    }
    if (piezas > libres) {
      this.sinMas(p.nombre, ya ? this.maximo(ya) : p.existencia, p.id);
      piezas = libres;
    }
    this.carrito.update((c) => {
      const ya = c.find((l) => l.producto_id === p.id);
      return ya
        ? c.map((l) => (l === ya ? { ...l, cantidad: Number(l.cantidad) + piezas } : l))
        : [...c, { clave: `p${p.id}`, producto_id: p.id, nombre: p.nombre, cantidad: piezas, precio: this.precioDe(p) }];
    });
    this.elegida.set(`p${p.id}`);
    this.limpiarBusqueda();
  }

  /**
   * Con lector de códigos: Enter agrega el producto con ese código exacto, o el primer resultado.
   * "3*código" agrega 3 piezas de golpe.
   */
  agregarPrimero(): void {
    const texto = this.buscar().trim();
    const varias = /^(\d{1,4})\s*\*\s*(.+)$/.exec(texto);
    const piezas = varias ? Number(varias[1]) : 1;
    const q = (varias ? varias[2] : texto).toLowerCase();
    if (!q || piezas < 1) return;
    const mismos = this.productos().filter((p) => p.codigo && p.codigo.trim().toLowerCase() === q);
    if (mismos.length > 1) {
      // no se adivina cuál: quedan a la vista para tocar el correcto
      if (varias) this.buscar.set(varias[2]);
      this.avisos.fallo(`${mismos.length} productos tienen el código ${varias ? varias[2] : texto}. Toca el correcto y corrige el código en Inventario.`);
      return;
    }
    const exacto = mismos[0];
    const p = exacto ?? this.productos().find((x) => x.nombre.toLowerCase().includes(q) || x.codigo.toLowerCase().includes(q));
    if (p) this.agregar(p, piezas);
    else if (varias) this.avisos.fallo(`No encontré «${varias[2]}» en tu inventario.`);
  }

  abrirAlta(cual: 'externo' | 'express' | 'comun'): void {
    // lo que se buscó y no salió ya es el nombre
    this.a = { ...altaVacia(), nombre: this.buscar().trim() };
    this.alta.set(this.alta() === cual ? null : cual);
    if (this.alta()) setTimeout(() => document.getElementById('a_nombre')?.focus());
  }

  altaCompleta(): boolean {
    const a = this.a;
    if (!a.nombre.trim() || !(Number(a.cantidad) >= 1) || a.precio === null || a.precio < 0) return false;
    if (this.alta() === 'comun') return a.costo === null || a.costo >= 0;
    return this.alta() === 'externo' ? !!a.local.trim() && a.costo !== null && a.costo >= 0 : a.piezas === null || a.piezas >= a.cantidad;
  }

  /** Lo que queda de ganancia con lo que se lleva capturado. */
  quedaria(): number {
    return redondear(Number(this.a.cantidad) * (Number(this.a.precio) - Number(this.a.costo)));
  }

  agregarAlta(): void {
    if (!this.altaCompleta()) return;
    const a = this.a;
    const linea: Linea = { clave: `n${++this.consecutivo}`, producto_id: null, nombre: a.nombre.trim(), cantidad: a.cantidad, precio: a.precio! };
    if (this.alta() === 'comun') linea.comun = { costo: a.costo };
    else if (this.alta() === 'externo') linea.externo = { local: a.local.trim(), costo: a.costo!, pagado: a.pagado };
    else linea.express = { codigo: a.codigo.trim(), costo: a.costo, piezas: a.piezas ?? a.cantidad };
    this.carrito.update((c) => [...c, linea]);
    this.elegida.set(linea.clave);
    this.alta.set(null);
    this.limpiarBusqueda();
  }

  quitar(l: Linea): void {
    this.carrito.update((c) => c.filter((x) => x !== l));
  }

  hay(l: Linea): number {
    return l.express ? l.express.piezas : this.existencia(l.producto_id ?? 0);
  }

  /** Dice que las piezas que faltan sí están en bodega: entran al inventario al cobrar. */
  marcarBodega(l: Linea, si: boolean): void {
    this.carrito.update((c) => c.map((x) => (x === l ? { ...x, bodega: si } : x)));
  }

  existencia(id: number): number {
    return this.productos().find((p) => p.id === id)?.existencia ?? 0;
  }

  /** Piezas en las otras sucursales y almacenes. */
  enOtras(id: number | null): number {
    return id === null ? 0 : (this.productos().find((p) => p.id === id)?.en_otras ?? 0);
  }

  /** Renglón del que se ve en qué otras sucursales y almacenes hay. */
  readonly dondeHay = signal<{ producto: { id: number; nombre: string }; necesita: number } | null>(null);

  verDondeHay(l: Linea): void {
    if (l.producto_id !== null) this.dondeHay.set({ producto: { id: l.producto_id, nombre: l.nombre }, necesita: Number(l.cantidad) });
  }

  /** Se trajeron piezas a esta sucursal: ya alcanzan para venderlas. */
  traido(id: number, hay: number): void {
    this.productos.update((ps) => ps.map((p) => (p.id === id ? { ...p, en_otras: Math.max(0, (p.en_otras ?? 0) - (hay - p.existencia)), existencia: hay } : p)));
  }

  excede(l: Linea): boolean {
    if (l.producto_id === null) return !!l.express && Number(l.cantidad) > l.express.piezas;
    return !l.bodega && Number(l.cantidad) > this.existencia(l.producto_id);
  }

  // Son métodos y no computed: cantidad, precio y descuento cambian con ngModel, fuera de los signals.
  subtotal(): number {
    return redondear(this.carrito().reduce((s, l) => s + Number(l.cantidad) * Number(l.precio), 0));
  }

  total(): number {
    return redondear(Math.max(0, this.subtotal() - Number(this.descuento || 0)));
  }

  /** Lo que se paga en efectivo: todo, o en mixto lo que no va con tarjeta ni transferencia. */
  efectivo(): number {
    if (this.metodo === 'MIXTO') return redondear(this.total() - Number(this.tarjeta || 0) - Number(this.transferencia || 0));
    return this.metodo === 'EFECTIVO' ? this.total() : 0;
  }

  cambio(): number {
    return this.recibido ? Math.max(0, redondear(Number(this.recibido) - this.efectivo())) : 0;
  }

  falta(): boolean {
    return (this.metodo === 'EFECTIVO' || this.metodo === 'MIXTO') && !!this.recibido && Number(this.recibido) < this.efectivo();
  }

  /** Por qué el pago mixto no cuadra; null = está bien. */
  problemaMixto(): string | null {
    if (this.metodo !== 'MIXTO') return null;
    if (this.efectivo() < 0) return 'La tarjeta y la transferencia suman más que el total.';
    const formas = [this.efectivo(), Number(this.tarjeta || 0), Number(this.transferencia || 0)].filter((m) => m > 0).length;
    return formas < 2 ? 'Escribe cuánto paga con tarjeta o transferencia; lo demás es efectivo.' : null;
  }

  /** Por qué todavía no se puede cobrar; null = ya se puede. */
  porQueNoCobrar(): string | null {
    if (this.sinCaja()) return this.sinCaja();
    if (!this.carrito().length) return 'Agrega al menos un producto.';
    if (this.carrito().some((l) => this.excede(l) || Number(l.cantidad) < 1)) return 'Hay un producto sin piezas suficientes.';
    if (this.tipo() === 'LOCATARIO' && !this.locatario.trim()) return 'Elige a qué locatario se le vende.';
    if (this.falta()) return 'El efectivo no alcanza.';
    return this.problemaMixto();
  }

  puedeCobrar(): boolean {
    return this.porQueNoCobrar() === null;
  }

  elegirMetodo(m: string): void {
    this.metodo = m;
    if (m === 'MIXTO') setTimeout(() => document.getElementById('mixto-tarjeta')?.focus());
  }

  // ---- teclas rápidas

  @HostListener('document:keydown', ['$event'])
  alPresionar(e: KeyboardEvent): void {
    // con una ventana abierta (alta exprés o una confirmación) las teclas son de esa ventana
    if (this.alta() || this.dialogo.abierto() || this.guardando()) return;
    const t = e.target as HTMLElement | null;
    const enBuscador = t?.id === 'buscar';
    const escribiendo = !!t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable);
    // las teclas de renglón funcionan fuera de los campos, o en el buscador cuando está vacío
    const libre = !escribiendo || (enBuscador && !this.buscar().trim());
    const accion: Record<string, () => void> = {
      F2: () => this.enfocarBuscador(),
      F4: () => {
        if (this.metodo !== 'MIXTO') this.metodo = 'EFECTIVO';
        setTimeout(() => (document.getElementById('recibido') as HTMLInputElement | null)?.select());
      },
      F6: () => this.apartar(),
      F7: () => this.siguienteApartada(),
      F8: () => this.elegirMetodo(this.metodo === 'MIXTO' ? 'EFECTIVO' : 'MIXTO'),
      F12: () => this.cobrarConTecla(),
      ...(e.ctrlKey ? { Enter: () => this.cobrarConTecla() } : {}),
      Escape: () => (enBuscador && this.buscar() ? this.limpiarBusqueda() : this.enfocarBuscador()),
      ...(libre && this.carrito().length
        ? {
            ArrowDown: () => this.moverElegida(1),
            ArrowUp: () => this.moverElegida(-1),
            Delete: () => this.quitarElegida(),
            '+': () => this.sumarElegida(1),
            '-': () => this.sumarElegida(-1),
          }
        : {}),
    };
    const hacer = accion[e.key];
    if (!hacer) return;
    e.preventDefault();
    hacer();
  }

  enfocarBuscador(): void {
    const campo = this.campo()?.nativeElement;
    campo?.focus();
    campo?.select();
  }

  private lineaElegida(): Linea | undefined {
    const c = this.carrito();
    return c.find((l) => l.clave === this.elegida()) ?? c[c.length - 1];
  }

  private moverElegida(paso: number): void {
    const c = this.carrito();
    const i = c.indexOf(this.lineaElegida()!);
    this.elegida.set(c[Math.min(c.length - 1, Math.max(0, i + paso))].clave);
  }

  private quitarElegida(): void {
    const l = this.lineaElegida();
    if (!l) return;
    const c = this.carrito();
    const i = c.indexOf(l);
    this.quitar(l);
    // queda elegido el de abajo (o el de arriba si era el último)
    this.elegida.set((c[i + 1] ?? c[i - 1])?.clave ?? null);
  }

  private sumarElegida(mas: number): void {
    const l = this.lineaElegida();
    if (l) {
      this.cambiarCantidad(l, mas);
      this.elegida.set(l.clave);
    }
  }

  private cobrarConTecla(): void {
    const motivo = this.porQueNoCobrar();
    if (motivo) this.avisos.fallo(motivo);
    else this.cobrar();
  }

  // ---- varias ventas abiertas (atender a otro mientras tanto)

  private leerApartadas(): VentaApartada[] {
    try {
      const v = JSON.parse(localStorage.getItem(this.claveApartadas) ?? '[]');
      return Array.isArray(v) ? v : [];
    } catch {
      return [];
    }
  }

  private guardarApartadas(lista: VentaApartada[]): void {
    this.apartadas.set(lista);
    try {
      if (lista.length) localStorage.setItem(this.claveApartadas, JSON.stringify(lista));
      else localStorage.removeItem(this.claveApartadas);
    } catch {
      // sin espacio en el navegador: siguen en memoria mientras no se recargue
    }
  }

  /** Cómo se llama la venta que se ve: el cliente o locatario, o "Cliente 2". */
  nombreVenta(): string {
    const nombre = (this.tipo() === 'LOCATARIO' ? this.locatario : this.clienteNombre).trim();
    if (nombre) return nombre;
    const usados = new Set(this.apartadas().map((a) => a.nombre));
    if (this.apodo && !usados.has(this.apodo)) return this.apodo;
    let n = 1;
    while (usados.has(`Cliente ${n}`)) n++;
    return `Cliente ${n}`;
  }

  /** Deja abierta la venta que se ve y pone el ticket en blanco para el siguiente cliente. */
  apartar(avisar = true): void {
    if (!this.carrito().length) {
      if (avisar) this.avisos.fallo('Esta venta todavía está vacía: úsala para el siguiente cliente.');
      return;
    }
    const a: VentaApartada = {
      id: `${Date.now()}${Math.random().toString(36).slice(2, 6)}`, nombre: this.nombreVenta(), guardada: new Date().toISOString(),
      carrito: this.carrito(), tipo: this.tipo(), locatario: this.locatario, descuento: Number(this.descuento || 0),
      clienteNombre: this.clienteNombre, clienteTelefono: this.clienteTelefono,
    };
    const i = this.lugar();
    this.guardarApartadas([...this.apartadas().slice(0, i), a, ...this.apartadas().slice(i)]);
    this.lugar.set(this.apartadas().length);
    this.ventaEnBlanco();
    if (avisar) this.enfocarBuscador();
  }

  /** Pasa a otra venta abierta; la que se veía queda en su pestaña. */
  retomar(a: VentaApartada): void {
    if (this.guardando()) return;
    this.apartar(false);
    this.ventaEnBlanco();
    this.lugar.set(this.apartadas().findIndex((x) => x.id === a.id));
    this.guardarApartadas(this.apartadas().filter((x) => x.id !== a.id));
    if (/^Cliente \d+$/.test(a.nombre)) this.apodo = a.nombre;
    this.tipo.set(a.tipo);
    this.locatario = a.locatario;
    this.descuento = a.descuento;
    this.clienteNombre = a.clienteNombre;
    this.clienteTelefono = a.clienteTelefono;
    // el consecutivo sigue después de las claves que trae, para que no se repitan
    for (const l of a.carrito) this.consecutivo = Math.max(this.consecutivo, Number(l.clave.slice(1)) || 0);
    this.carrito.set(a.carrito);
    this.elegida.set(a.carrito[a.carrito.length - 1]?.clave ?? null);
    this.enfocarBuscador();
  }

  private siguienteApartada(): void {
    // la pestaña que sigue; después de la última, la primera
    const a = this.apartadas()[this.lugar()] ?? this.apartadas()[0];
    if (a) this.retomar(a);
    else this.avisos.fallo('No hay otra venta abierta.');
  }

  async descartar(a: VentaApartada): Promise<void> {
    if (await this.dialogo.confirmar(`¿Cerrar la venta de ${a.nombre} sin cobrarla?`)) {
      if (this.apartadas().findIndex((x) => x.id === a.id) < this.lugar()) this.lugar.update((n) => n - 1);
      this.guardarApartadas(this.apartadas().filter((x) => x.id !== a.id));
    }
  }

  totalDe(a: VentaApartada): number {
    return redondear(Math.max(0, a.carrito.reduce((s, l) => s + Number(l.cantidad) * Number(l.precio), 0) - a.descuento));
  }

  private ventaEnBlanco(): void {
    this.apodo = '';
    this.carrito.set([]);
    this.elegida.set(null);
    this.tipo.set('CLIENTE');
    this.locatario = '';
    this.descuento = 0;
    this.metodo = 'EFECTIVO';
    this.recibido = null;
    this.tarjeta = null;
    this.transferencia = null;
    this.clienteNombre = '';
    this.clienteTelefono = '';
  }

  cobrar(): void {
    this.guardando.set(true);
    this.api
      .post<{ message: string; venta: { id: number } }>('ventas', {
        lineas: this.carrito().map((l) => ({
          cantidad: l.cantidad,
          precio: l.precio,
          ...(l.externo
            ? { externo: { ...l.externo, nombre: l.nombre, pagado: l.externo.pagado || null } }
            : l.comun
              ? { comun: { ...l.comun, nombre: l.nombre } }
            : l.express
              ? { express: { ...l.express, nombre: l.nombre } }
              : { producto_id: l.producto_id, bodega: !!l.bodega }),
        })),
        descuento: this.descuento || 0,
        metodo: this.metodo,
        tipo: this.tipo(),
        locatario: this.tipo() === 'LOCATARIO' ? this.locatario : null,
        recibido: this.metodo === 'EFECTIVO' || (this.metodo === 'MIXTO' && this.efectivo() > 0) ? this.recibido : null,
        ...(this.metodo === 'MIXTO'
          ? {
              pagos: [
                { metodo: 'EFECTIVO', monto: this.efectivo() },
                { metodo: 'TARJETA', monto: Number(this.tarjeta || 0) },
                { metodo: 'TRANSFERENCIA', monto: Number(this.transferencia || 0) },
              ].filter((p) => p.monto > 0),
            }
          : {}),
        cliente_nombre: this.tipo() === 'CLIENTE' ? this.clienteNombre : null,
        cliente_telefono: this.tipo() === 'CLIENTE' ? this.clienteTelefono || null : null,
      })
      .subscribe({
        next: (r) => {
          this.cobrada = true;
          this.router.navigate(['/ventas', r.venta.id]).then(() => this.avisos.ok(r.message));
        },
        error: (e: HttpErrorResponse) => {
          this.guardando.set(false);
          this.avisos.fallo(e);
          // se fue de la pantalla mientras se cobraba y no se pudo: que no se pierda
          if (this.salio) this.apartar(false);
        },
      });
  }
}
