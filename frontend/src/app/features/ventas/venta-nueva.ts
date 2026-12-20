import { HttpErrorResponse } from '@angular/common/http';
import { Component, ElementRef, OnInit, computed, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DialogoService } from '../../core/services/dialogo.service';
import { DineroPipe, fechaISO } from '../../shared/ui';
import { AppIcono } from '../../shared/icono';

interface ProductoCatalogo {
  id: number;
  nombre: string;
  codigo: string;
  categoria: string;
  precio: number;
  precio_locatario: number;
  existencia: number;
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
}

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
  imports: [AppIcono, FormsModule, RouterLink, DineroPipe],
  templateUrl: './venta-nueva.html',
  styleUrl: './venta-nueva.scss',
})
export class VentaNueva implements OnInit {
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
  /** Captura abierta: algo de otro local o un alta exprés. */
  readonly alta = signal<'externo' | 'express' | null>(null);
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
    // a crédito: solo a locatarios
    ...(this.tipo() === 'LOCATARIO' ? [{ valor: 'CRÉDITO', texto: 'A crédito' }] : []),
  ]);

  readonly visibles = computed(() => this.resultados().slice(0, this.tope()));

  ngOnInit(): void {
    this.cargar();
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
    if (cantidad >= 1) this.carrito.update((c) => c.map((x) => (x === l ? { ...x, cantidad } : x)));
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

  agregar(p: ProductoCatalogo): void {
    this.carrito.update((c) => {
      const ya = c.find((l) => l.producto_id === p.id);
      return ya
        ? c.map((l) => (l === ya ? { ...l, cantidad: l.cantidad + 1 } : l))
        : [...c, { clave: `p${p.id}`, producto_id: p.id, nombre: p.nombre, cantidad: 1, precio: this.precioDe(p) }];
    });
    this.limpiarBusqueda();
  }

  /** Con lector de códigos: Enter agrega el producto con ese código exacto, o el primer resultado. */
  agregarPrimero(): void {
    const q = this.buscar().trim().toLowerCase();
    const exacto = this.productos().find((p) => p.codigo && p.codigo.toLowerCase() === q);
    const p = exacto ?? this.resultados()[0];
    if (q && p) this.agregar(p);
  }

  abrirAlta(cual: 'externo' | 'express'): void {
    // lo que se buscó y no salió ya es el nombre
    this.a = { ...altaVacia(), nombre: this.buscar().trim() };
    this.alta.set(this.alta() === cual ? null : cual);
    if (this.alta()) setTimeout(() => document.getElementById('a_nombre')?.focus());
  }

  altaCompleta(): boolean {
    const a = this.a;
    if (!a.nombre.trim() || !(Number(a.cantidad) >= 1) || a.precio === null || a.precio < 0) return false;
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
    if (this.alta() === 'externo') linea.externo = { local: a.local.trim(), costo: a.costo!, pagado: a.pagado };
    else linea.express = { codigo: a.codigo.trim(), costo: a.costo, piezas: a.piezas ?? a.cantidad };
    this.carrito.update((c) => [...c, linea]);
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

  cambio(): number {
    return this.recibido ? Math.max(0, redondear(Number(this.recibido) - this.total())) : 0;
  }

  falta(): boolean {
    return this.metodo === 'EFECTIVO' && !!this.recibido && Number(this.recibido) < this.total();
  }

  puedeCobrar(): boolean {
    if (this.sinCaja() || !this.carrito().length || this.falta() || this.carrito().some((l) => this.excede(l) || Number(l.cantidad) < 1)) return false;
    return this.tipo() === 'CLIENTE' || !!this.locatario.trim();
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
            : l.express
              ? { express: { ...l.express, nombre: l.nombre } }
              : { producto_id: l.producto_id, bodega: !!l.bodega }),
        })),
        descuento: this.descuento || 0,
        metodo: this.metodo,
        tipo: this.tipo(),
        locatario: this.tipo() === 'LOCATARIO' ? this.locatario : null,
        recibido: this.metodo === 'EFECTIVO' ? this.recibido : null,
        cliente_nombre: this.tipo() === 'CLIENTE' ? this.clienteNombre : null,
        cliente_telefono: this.tipo() === 'CLIENTE' ? this.clienteTelefono || null : null,
      })
      .subscribe({
        next: (r) => this.router.navigate(['/ventas', r.venta.id]).then(() => this.avisos.ok(r.message)),
        error: (e: HttpErrorResponse) => {
          this.guardando.set(false);
          this.avisos.fallo(e);
        },
      });
  }
}
