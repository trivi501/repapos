import { TablaTarjetas } from '../../shared/tabla-tarjetas';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DineroPipe, dinero, fechaISO } from '../../shared/ui';
import { FilaGrafica, GraficaBarras } from '../../shared/graficas';
import { AppIcono } from '../../shared/icono';
import { BuscarAlEscribir } from '../../shared/buscar-al-escribir';
import { DondeHay } from '../../shared/donde-hay/donde-hay';

interface MasVendido {
  id: number;
  nombre: string;
  calidad: string;
  mostrador: number;
  reparaciones: number;
  total: number;
}

export interface Producto {
  id: number;
  codigo: string;
  nombre: string;
  categoria: string;
  departamento: string;
  marca: string;
  modelos: string;
  calidad: string;
  /** Solo lo recibe quien ve costos. */
  costo?: string;
  precio: string;
  precio_locatario: string | null;
  minimo: number;
  maximo: number;
  hay: number;
  /** Piezas en las otras sucursales y almacenes. */
  en_otras?: number;
  por_completar?: boolean;
  imagen_url?: string | null;
}

interface Datos {
  productos: Producto[];
  categorias: string[];
  sucursales: { id: number; nombre: string; es_almacen?: boolean }[];
  valor?: number;
  bajos: number;
  por_completar: number;
}

type Estado = 'todos' | 'bajos' | 'agotados' | 'completar' | 'repetidos';
type Orden = 'nombre' | 'precio' | 'margen' | 'hay';
type Movimiento = 'entrada' | 'ajuste' | 'venta' | 'traspaso';

/** Renglones que se pintan de una vez. */
const POR_TANDA = 60;

@Component({
  selector: 'app-inventario',
  imports: [AppIcono, TablaTarjetas, FormsModule, RouterLink, DineroPipe, GraficaBarras, BuscarAlEscribir, DondeHay],
  templateUrl: './inventario.html',
  styleUrl: './inventario.scss',
})
export class Inventario implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  readonly auth = inject(AuthService);

  readonly datos = signal<Datos | null>(null);
  /** Producto abierto en el panel de movimientos, y qué se le va a hacer. */
  readonly panel = signal<Producto | null>(null);
  readonly movimiento = signal<Movimiento>('entrada');
  readonly guardando = signal(false);
  readonly dinero = dinero;
  /** Producto del que se ve en qué otras sucursales y almacenes hay. */
  readonly dondeHay = signal<Producto | null>(null);

  /** Se trajeron piezas de otra sucursal: se actualiza el renglón sin recargar todo. */
  traido(p: Producto, hay: number): void {
    const antes = p.hay;
    this.datos.update((d) => d && {
      ...d,
      productos: d.productos.map((x) => (x.id === p.id ? { ...x, hay, en_otras: Math.max(0, (x.en_otras ?? 0) - (hay - antes)) } : x)),
    });
    this.dondeHay.set(this.datos()?.productos.find((x) => x.id === p.id) ?? null);
  }

  readonly texto = signal('');
  readonly categoria = signal('');
  readonly estado = signal<Estado>('todos');
  readonly orden = signal<{ campo: Orden; desc: boolean } | null>(null);
  readonly tope = signal(POR_TANDA);
  /** Lo que encontró el buscador del servidor, de lo más a lo menos parecido (null = sin buscar). */
  private readonly encontrados = signal<number[] | null>(null);

  venta: { piezas: number; importe: number | null } = { piezas: 1, importe: null };
  entrada: { piezas: number; importe: number | null; de_caja: boolean } = { piezas: 1, importe: null, de_caja: false };
  ajuste = { piezas: 0 };
  traspaso: { piezas: number; destino: number | null } = { piezas: 1, destino: null };

  private readonly todos = computed(() => this.datos()?.productos ?? []);
  readonly piezas = computed(() => this.todos().reduce((t, p) => t + Math.max(0, p.hay), 0));
  private readonly codigos = computed(() => {
    const n = new Map<string, number>();
    for (const p of this.todos()) {
      const c = (p.codigo ?? '').trim().toLowerCase();
      if (c) n.set(c, (n.get(c) ?? 0) + 1);
    }
    return n;
  });

  codigoRepetido(p: Producto): boolean {
    return (this.codigos().get((p.codigo ?? '').trim().toLowerCase()) ?? 0) > 1;
  }

  readonly cuentas = computed<Record<Estado, number>>(() => ({
    todos: this.todos().length,
    bajos: this.todos().filter((p) => this.nivel(p) === 'bajo').length,
    agotados: this.todos().filter((p) => this.nivel(p) === 'agotado').length,
    completar: this.todos().filter((p) => p.por_completar).length,
    repetidos: this.todos().filter((p) => this.codigoRepetido(p)).length,
  }));
  readonly estados = computed<{ valor: Estado; texto: string }[]>(() => [
    { valor: 'todos', texto: 'Todos' },
    { valor: 'bajos', texto: 'Por agotarse' },
    { valor: 'agotados', texto: 'Agotados' },
    { valor: 'completar', texto: 'Por completar' },
    // solo aparece mientras haya que corregir
    ...(this.cuentas().repetidos || this.estado() === 'repetidos' ? [{ valor: 'repetidos' as const, texto: 'Código repetido' }] : []),
  ]);
  /** Lo que se vendería todo lo que hay a precio de cliente final. */
  readonly valorVenta = computed(() => this.todos().reduce((t, p) => t + Math.max(0, p.hay) * Number(p.precio), 0));

  readonly filtrados = computed(() => {
    const [ids, categoria, estado, orden] = [this.encontrados(), this.categoria(), this.estado(), this.orden()];
    const lugar = ids && new Map(ids.map((id, i) => [id, i]));
    const lista = this.todos().filter((p) =>
      (!lugar || lugar.has(p.id))
      && (!categoria || p.categoria === categoria)
      && (estado === 'todos' || (estado === 'completar' ? p.por_completar : estado === 'repetidos' ? this.codigoRepetido(p) : this.nivel(p) === (estado === 'bajos' ? 'bajo' : 'agotado'))),
    );
    if (orden) {
      const valor = (p: Producto) => (orden.campo === 'margen' ? (this.margen(p) ?? -Infinity) : orden.campo === 'nombre' ? p.nombre : Number(p[orden.campo] ?? 0));
      const signo = orden.desc ? -1 : 1;
      lista.sort((a, b) => {
        const [x, y] = [valor(a), valor(b)];
        return signo * (typeof x === 'string' ? x.localeCompare(String(y)) : x === y ? 0 : x < Number(y) ? -1 : 1);
      });
    } else if (lugar) {
      lista.sort((a, b) => lugar.get(a.id)! - lugar.get(b.id)!);
    }
    return lista;
  });
  readonly visibles = computed(() => this.filtrados().slice(0, this.tope()));

  /** Gráfica de lo que más sale (por defecto pantallas, últimos 30 días). */
  readonly vendidos = signal<MasVendido[] | null>(null);
  vendidosFiltro = { categoria: 'Pantallas', dias: 30 };

  ngOnInit(): void {
    this.cargar();
    this.cargarVendidos();
  }

  /** Lista para resurtir: lo que ya llegó a su mínimo, para mandarla por WhatsApp o bajarla en Excel. */
  readonly resurtir = signal<{ texto: string; numero: string; productos: number; costo?: number } | null>(null);

  abrirResurtir(): void {
    this.api.get<{ texto: string; productos: unknown[]; costo_estimado?: number }>('inventario-resurtir').subscribe({
      next: (r) =>
        r.productos.length
          ? this.resurtir.set({ texto: r.texto, numero: '', productos: r.productos.length, costo: r.costo_estimado })
          : this.avisos.ok('No hay productos en su mínimo: no hay nada que resurtir.'),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  enlaceResurtir(r: { texto: string; numero: string }): string {
    const numero = r.numero.replace(/\D/g, '');
    return `https://wa.me/${numero.length === 10 ? '52' + numero : numero}?text=${encodeURIComponent(r.texto)}`;
  }

  exportarResurtir(): void {
    this.api.descargar('inventario-resurtir/exportar', `resurtir_${fechaISO()}.xlsx`).catch(() => this.avisos.fallo('No se pudo descargar la lista.'));
  }

  cargarVendidos(): void {
    this.api.get<{ productos: MasVendido[] }>('inventario-mas-vendidos', this.vendidosFiltro).subscribe({
      next: (r) => this.vendidos.set(r.productos),
      error: () => this.vendidos.set([]),
    });
  }

  filasVendidos(lista: MasVendido[]): FilaGrafica[] {
    return lista.map((v) => ({ nombre: v.nombre + (v.calidad ? ' (' + v.calidad + ')' : ''), valor: v.total }));
  }

  cargar(): void {
    this.api.get<Datos>('inventario').subscribe({
      next: (d) => this.datos.set(d),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  /** El servidor busca por parecido ("moto g54" = "MOTOROLA G54"); aquí solo se usan los que encontró. */
  buscar(): void {
    const q = this.texto().trim();
    this.tope.set(POR_TANDA);
    if (!q) return this.encontrados.set(null);
    this.api.get<Datos>('inventario', { q }).subscribe({
      next: (d) => {
        // si mientras tanto siguió escribiendo, manda la búsqueda más nueva
        if (this.texto().trim() === q) this.encontrados.set(d.productos.map((p) => p.id));
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  verEstado(estado: Estado): void {
    this.estado.set(estado);
    this.tope.set(POR_TANDA);
  }

  quitarFiltros(): void {
    this.texto.set('');
    this.categoria.set('');
    this.estado.set('todos');
    this.encontrados.set(null);
  }

  mostrarMas(): void {
    this.tope.update((t) => t + POR_TANDA);
  }

  /** Primer clic ordena, el segundo al revés y el tercero vuelve al orden normal. */
  ordenar(campo: Orden): void {
    const o = this.orden();
    this.orden.set(o?.campo !== campo ? { campo, desc: false } : o.desc ? null : { campo, desc: true });
  }

  ariaOrden(campo: Orden): 'ascending' | 'descending' | 'none' {
    const o = this.orden();
    return o?.campo !== campo ? 'none' : o.desc ? 'descending' : 'ascending';
  }

  flecha(campo: Orden): string {
    const o = this.orden();
    return o?.campo !== campo ? '' : o.desc ? '↓' : '↑';
  }

  nivel(p: Producto): 'agotado' | 'bajo' | 'bien' {
    return p.hay <= 0 ? 'agotado' : p.minimo > 0 && p.hay <= p.minimo ? 'bajo' : 'bien';
  }

  /** Porcentaje de la barra: contra el máximo, o contra el doble del mínimo; null si no tiene ninguno. */
  lleno(p: Producto): number | null {
    const meta = p.maximo || p.minimo * 2;
    return meta ? Math.min(100, Math.max(0, (p.hay / meta) * 100)) : null;
  }

  /** Qué parte del precio queda de ganancia; null si no se sabe el costo. */
  margen(p: Producto): number | null {
    const [costo, precio] = [Number(p.costo ?? 0), Number(p.precio)];
    return costo > 0 && precio > 0 ? Math.round(((precio - costo) / precio) * 100) : null;
  }

  detalle(p: Producto): string {
    return [p.codigo, p.categoria, p.marca, p.modelos].filter(Boolean).join(' · ');
  }

  abrirPanel(p: Producto, evento?: Event): void {
    evento?.preventDefault();
    if (!this.auth.tienePermiso('inventario.movimiento')) return;
    this.venta = { piezas: 1, importe: Number(p.precio) };
    this.entrada = { piezas: 1, importe: null, de_caja: false };
    this.ajuste = { piezas: p.hay };
    this.traspaso = { piezas: 1, destino: this.datos()?.sucursales[0]?.id ?? null };
    this.movimiento.set('entrada');
    this.panel.set(p);
  }

  /** Cómo queda la existencia con lo que se lleva capturado. */
  quedarian(p: Producto): number {
    const m = this.movimiento();
    if (m === 'ajuste') return Number(this.ajuste.piezas);
    if (m === 'entrada') return p.hay + Number(this.entrada.piezas);
    return p.hay - Number(m === 'venta' ? this.venta.piezas : this.traspaso.piezas);
  }

  puedeMover(): boolean {
    const m = this.movimiento();
    if (m === 'ajuste') return this.ajuste.piezas !== null && this.ajuste.piezas >= 0;
    return Number(this[m].piezas) >= 1 && (m !== 'traspaso' || this.traspaso.destino !== null);
  }

  mover(p: Producto): void {
    const tipo = this.movimiento();
    this.guardando.set(true);
    this.api.post<{ message: string }>(`inventario/${p.id}/movimiento`, { tipo, ...this[tipo] }).subscribe({
      next: (r) => {
        this.guardando.set(false);
        this.panel.set(null);
        this.avisos.ok(r.message);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => {
        this.guardando.set(false);
        this.panel.set(null);
        this.avisos.fallo(e);
      },
    });
  }
}
