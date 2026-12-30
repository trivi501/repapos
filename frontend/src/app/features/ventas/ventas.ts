import { TablaTarjetas } from '../../shared/tabla-tarjetas';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { FilaGrafica, GraficaBarras, GraficaColumnas, SerieGrafica } from '../../shared/graficas';
import { AppIcono } from '../../shared/icono';
import { DineroPipe, FechaPipe, fechaISO } from '../../shared/ui';

export interface DetalleVenta {
  id: number;
  producto_id: number | null;
  nombre: string;
  cantidad: number;
  devuelto: number;
  precio: string;
  importe: string;
  local_origen?: string | null;
  local_pagado?: boolean;
  /** Solo lo recibe quien ve costos. */
  costo?: string;
}

export interface Venta {
  id: number;
  folio: number;
  folio_provisional?: string | null;
  tipo: string;
  estatus: string;
  metodo: string;
  cliente_nombre: string;
  cliente_telefono: string;
  subtotal: string;
  descuento: string;
  total: string;
  pagado: string;
  devuelto: string;
  recibido: string | null;
  neto: number;
  saldo: number;
  cambio: number;
  /** Pago mixto: cuánto entró con cada forma. */
  desglose?: Record<string, number>;
  ganancia?: number;
  locatario_id: number | null;
  created_at: string;
  user?: { name: string } | null;
  detalles: DetalleVenta[];
  pagos?: { id: number; fecha: string; concepto: string; metodo: string; monto: string }[];
  whatsapp?: string | null;
  pdf_publico?: string;
}

interface Datos {
  ventas: Venta[];
  desde: string;
  hasta: string;
  resumen: { ventas: number; total: number; por_cobrar: number; ganancia?: number; cliente: number; locatario: number; metodos: Record<string, number> };
}

export function metodoTexto(m: string): string {
  return m === 'CRÉDITO' ? 'A crédito' : m.charAt(0) + m.slice(1).toLowerCase();
}

type Periodo = 'hoy' | 'ayer' | 'semana' | 'mes' | 'fechas' | 'credito';

const PERIODOS: { valor: Periodo; texto: string }[] = [
  { valor: 'hoy', texto: 'Hoy' },
  { valor: 'ayer', texto: 'Ayer' },
  { valor: 'semana', texto: '7 días' },
  { valor: 'mes', texto: 'Este mes' },
  { valor: 'fechas', texto: 'Elegir fechas' },
  { valor: 'credito', texto: 'Por cobrar' },
];

/** Renglones que se pintan de una vez (un mes puede traer miles de ventas). */
const POR_TANDA = 50;

@Component({
  selector: 'app-ventas',
  imports: [AppIcono, GraficaBarras, GraficaColumnas, TablaTarjetas, FormsModule, RouterLink, DineroPipe, FechaPipe],
  templateUrl: './ventas.html',
  styles: `
    /* de 4 en fila; si no caben, de 2 en 2 (con 3, la última ocupa todo el renglón) */
    .cifras { grid-template-columns: repeat(auto-fit, minmax(min(100%, 185px), 1fr)); margin-bottom: 1rem; }
    @media (max-width: 1080px) { .cifras { grid-template-columns: repeat(2, minmax(0, 1fr)); } .cifra:last-child:nth-child(odd) { grid-column: 1 / -1; } }
    .periodo { display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem; margin-bottom: 1rem; }
    .segmentado { flex-wrap: wrap; }
    .fechas { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; }
    .paneles { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); gap: 1rem; margin-bottom: 1rem; }
    .paneles .ancho { grid-column: 1 / -1; }
    .paneles h2 { margin-bottom: 0.75rem; }
    .herramientas { display: flex; flex-wrap: wrap; align-items: center; gap: 0.6rem; padding: 0.75rem 1rem; border-bottom: 1px solid var(--color-border); }
    .herramientas h2 { margin: 0 auto 0 0; font-size: 1rem; }
    .herramientas input, .herramientas select, .fechas input { padding: 0.5rem 0.7rem; border: 1px solid var(--color-border-strong); border-radius: var(--radius-sm); background: var(--color-surface-2); color: var(--color-text); font: inherit; font-size: 0.88rem; }
    .herramientas input { min-width: min(100%, 15rem); }
    .productos { display: block; max-width: 11.5rem; white-space: normal; }
    td, th { padding-inline: 0.7rem; }
    .mas { padding: 0.75rem; text-align: center; border-top: 1px solid var(--color-border); }
    @media (max-width: 640px) { .herramientas > * { width: 100%; } .productos { max-width: none; } }
  `,
})
export class Ventas implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  readonly auth = inject(AuthService);

  readonly periodos = PERIODOS;
  readonly periodo = signal<Periodo>('hoy');
  readonly datos = signal<Datos | null>(null);
  readonly cargando = signal(false);
  readonly metodoTexto = metodoTexto;

  readonly texto = signal('');
  readonly metodo = signal('');
  readonly estado = signal('');
  readonly tope = signal(POR_TANDA);

  desde = fechaISO();
  hasta = fechaISO();

  private readonly activas = computed(() => (this.datos()?.ventas ?? []).filter((v) => v.estatus !== 'CANCELADA'));

  readonly filtradas = computed(() => {
    const q = this.texto().trim().toLowerCase();
    const [metodo, estado] = [this.metodo(), this.estado()];
    return (this.datos()?.ventas ?? []).filter((v) =>
      (!metodo || v.metodo === metodo)
      && (!estado || (estado === 'cancelada' ? v.estatus === 'CANCELADA' : estado === 'debe' ? v.saldo > 0 : +v.devuelto > 0))
      && (!q || String(v.folio) === q || [v.cliente_nombre, v.cliente_telefono, v.user?.name, ...v.detalles.map((d) => d.nombre)].some((t) => (t ?? '').toLowerCase().includes(q))),
    );
  });
  readonly visibles = computed(() => this.filtradas().slice(0, this.tope()));

  readonly promedio = computed(() => {
    const r = this.datos()?.resumen;
    return r?.ventas ? r.total / r.ventas : 0;
  });
  /** Qué parte de lo vendido queda de ganancia; null si no hay ventas o no puede verla. */
  readonly margen = computed(() => {
    const r = this.datos()?.resumen;
    return r && r.ganancia !== undefined && r.total > 0 ? Math.round((r.ganancia / r.total) * 100) : null;
  });

  /** Lo más vendido del periodo, por piezas que sí se quedaron con el cliente. */
  readonly masVendidos = computed<FilaGrafica[]>(() => {
    const piezas = new Map<string, number>();
    for (const v of this.activas()) for (const d of v.detalles) piezas.set(d.nombre, (piezas.get(d.nombre) ?? 0) + d.cantidad - d.devuelto);
    return [...piezas].map(([nombre, valor]) => ({ nombre, valor })).filter((f) => f.valor > 0).sort((a, b) => b.valor - a.valor).slice(0, 5);
  });

  readonly formasDePago = computed<FilaGrafica[]>(() =>
    Object.entries(this.datos()?.resumen.metodos ?? {})
      .filter(([, monto]) => monto > 0)
      .map(([m, valor]) => ({ nombre: metodoTexto(m), valor }))
      .sort((a, b) => b.valor - a.valor),
  );

  /** Vendido por día, con los días sin ventas en cero. Solo si el periodo abarca varios días. */
  readonly porDia = computed<{ fechas: string[]; series: SerieGrafica[] } | null>(() => {
    const d = this.datos();
    if (!d || this.periodo() === 'credito' || d.desde === d.hasta) return null;
    const fechas: string[] = [];
    for (const f = new Date(`${d.desde}T12:00:00`); fechaISO(f) <= d.hasta; f.setDate(f.getDate() + 1)) fechas.push(fechaISO(f));
    const total = new Map(fechas.map((f) => [f, 0]));
    for (const v of this.activas()) {
      const dia = fechaISO(new Date(v.created_at));
      total.set(dia, (total.get(dia) ?? 0) + v.neto);
    }
    return { fechas, series: [{ nombre: 'Vendido', color: 1, valores: fechas.map((f) => total.get(f) ?? 0) }] };
  });

  ngOnInit(): void {
    this.cargar();
  }

  elegir(periodo: Periodo): void {
    this.periodo.set(periodo);
    const h = new Date();
    const dia = (atras: number) => fechaISO(new Date(h.getFullYear(), h.getMonth(), h.getDate() - atras));
    if (periodo === 'hoy') this.desde = this.hasta = dia(0);
    else if (periodo === 'ayer') this.desde = this.hasta = dia(1);
    else if (periodo === 'semana') [this.desde, this.hasta] = [dia(6), dia(0)];
    else if (periodo === 'mes') [this.desde, this.hasta] = [fechaISO(new Date(h.getFullYear(), h.getMonth(), 1)), dia(0)];
    // con "Elegir fechas" se espera a que toque Ver
    if (periodo !== 'fechas') this.cargar();
  }

  cargar(): void {
    this.cargando.set(true);
    this.api.get<Datos>('ventas', { desde: this.desde, hasta: this.hasta, credito: this.periodo() === 'credito' }).subscribe({
      next: (d) => {
        this.cargando.set(false);
        this.tope.set(POR_TANDA);
        this.datos.set(d);
        if (this.periodo() === 'fechas') [this.desde, this.hasta] = [d.desde, d.hasta];
      },
      error: (e: HttpErrorResponse) => {
        this.cargando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  quitarFiltros(): void {
    this.texto.set('');
    this.metodo.set('');
    this.estado.set('');
  }

  mostrarMas(): void {
    this.tope.update((t) => t + POR_TANDA);
  }

  productos(v: Venta): string {
    return v.detalles.map((d) => `${d.cantidad} x ${d.nombre}`).join(', ');
  }
}
