import { TablaTarjetas } from '../../shared/tabla-tarjetas';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DineroPipe, fechaISO } from '../../shared/ui';
import { FilaGrafica, GraficaBarras } from '../../shared/graficas';
import { AppIcono } from '../../shared/icono';
import { BuscarAlEscribir } from '../../shared/buscar-al-escribir';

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
  costo: string;
  precio: string;
  precio_locatario: string | null;
  minimo: number;
  maximo: number;
  hay: number;
}

interface Datos {
  productos: Producto[];
  categorias: string[];
  sucursales: { id: number; nombre: string }[];
  valor: number;
  bajos: number;
}

@Component({
  selector: 'app-inventario',
  imports: [AppIcono, TablaTarjetas, FormsModule, RouterLink, DineroPipe, GraficaBarras, BuscarAlEscribir],
  templateUrl: './inventario.html',
  styles: `
    .etiqueta-calidad { display: inline-block; margin-left: 0.35rem; padding: 0.05rem 0.45rem; border-radius: 999px; font-size: 0.75rem; background: var(--tint-primary); color: var(--color-primary); }
    .mas-vendidos { margin-bottom: 1rem; }
    .mas-vendidos-encabezado { display: flex; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap; align-items: flex-start; margin-bottom: 0.5rem; }
    .mas-vendidos-encabezado h2 { margin: 0; }
    .mas-vendidos-filtros { display: flex; gap: 0.5rem; flex-wrap: wrap; }
    .mas-vendidos-filtros select { padding: 0.45rem 0.6rem; border: 1px solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); color: var(--color-text); font: inherit; }
  `,
})
export class Inventario implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  readonly auth = inject(AuthService);

  readonly datos = signal<Datos | null>(null);
  readonly menu = signal<{ p: Producto; x: number; y: number } | null>(null);

  filtros = { q: '', categoria: '', bajos: false };
  venta: { piezas: number; importe: number | null } = { piezas: 1, importe: null };
  entrada: { piezas: number; importe: number | null; de_caja: boolean } = { piezas: 1, importe: null, de_caja: false };
  ajuste = { piezas: 0 };
  traspaso: { piezas: number; destino: number | null } = { piezas: 1, destino: null };

  /** Gráfica de lo que más sale (por defecto pantallas, últimos 30 días). */
  readonly vendidos = signal<MasVendido[] | null>(null);
  vendidosFiltro = { categoria: 'Pantallas', dias: 30 };

  ngOnInit(): void {
    this.cargar();
    this.cargarVendidos();
  }

  /** Lista para resurtir: lo que ya llegó a su mínimo, para mandarla por WhatsApp o bajarla en Excel. */
  readonly resurtir = signal<{ texto: string; numero: string; productos: number; costo: number } | null>(null);

  abrirResurtir(): void {
    this.api.get<{ texto: string; productos: unknown[]; costo_estimado: number }>('inventario-resurtir').subscribe({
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
    this.api.get<Datos>('inventario', this.filtros).subscribe({
      next: (d) => this.datos.set(d),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  abrirMenu(evento: MouseEvent, p: Producto): void {
    evento.preventDefault();
    this.venta = { piezas: 1, importe: Number(p.precio) };
    this.entrada = { piezas: 1, importe: null, de_caja: false };
    this.ajuste = { piezas: p.hay };
    this.traspaso = { piezas: 1, destino: this.datos()?.sucursales[0]?.id ?? null };
    const x = Math.min(evento.clientX, window.innerWidth - 340);
    const y = Math.min(evento.clientY, window.innerHeight - 330);
    this.menu.set({ p, x: Math.max(8, x), y: Math.max(8, y) });
  }

  mover(p: Producto, tipo: string, datos: object): void {
    this.menu.set(null);
    this.api.post<{ message: string }>(`inventario/${p.id}/movimiento`, { tipo, ...datos }).subscribe({
      next: (r) => {
        this.avisos.ok(r.message);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }
}
