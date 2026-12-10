import { HttpErrorResponse } from '@angular/common/http';
import { Component, HostListener, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DialogoService } from '../../core/services/dialogo.service';
import { TablaTarjetas } from '../../shared/tabla-tarjetas';
import { DineroPipe, FechaPipe } from '../../shared/ui';

export interface Recepcion {
  id: number;
  folio: number;
  cliente: string;
  telefono: string | null;
  servicio: string;
  modelo_color: string | null;
  serie: string | null;
  monto: string;
  anticipo: string;
  resta: number;
  recibio: string | null;
  entrega_con: string | null;
  observaciones: string | null;
  fecha_entrega: string | null;
  garantia: string | null;
  entregado_at: string | null;
  entrego: string | null;
  created_at: string;
  pdf_publico: string;
  whatsapp: string;
  firma: string;
  whatsapp_firma: string;
  firmado_at: string | null;
  firma_nombre: string | null;
  firma_imagen: string | null;
}

function vacia() {
  return {
    cliente: '', telefono: '', servicio: '', modelo_color: '', serie: '',
    monto: null as number | null, anticipo: null as number | null, recibio: '',
    entrega_con: '', observaciones: '', fecha_entrega: '', garantia: '30 días',
  };
}

/** Lo que más se deja con la consola: un clic lo agrega a "Se entrega con". */
const ACCESORIOS = ['Control', 'Cable de corriente', 'Cable HDMI', 'Cargador', 'Caja', 'Base', 'Disco / memoria', 'Juego'];

@Component({
  selector: 'app-consolas',
  imports: [TablaTarjetas, FormsModule, DineroPipe, FechaPipe],
  templateUrl: './consolas.html',
  styles: `
    .chips { display: flex; flex-wrap: wrap; gap: 0.35rem; margin-top: 0.35rem; }
    .chip { padding: 0.2rem 0.6rem; border-radius: 999px; border: 1px solid var(--color-border); background: var(--color-surface); color: var(--color-text); font: inherit; font-size: 0.8rem; cursor: pointer; }
    .chip.puesto { background: var(--tint-primary); color: var(--color-primary); border-color: var(--color-primary); }
    .recien { display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; justify-content: space-between; background: var(--tint-success-strong, var(--tint-neutral)); }
    .recien strong { font-size: 1.05rem; }
    .entregada { color: var(--color-text); opacity: 0.7; }
    .folio { font-weight: 700; }
    textarea { width: 100%; }
  `,
})
export class Consolas implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly dialogo = inject(DialogoService);
  readonly auth = inject(AuthService);

  readonly lista = signal<Recepcion[]>([]);
  readonly editando = signal<number | null>(null);
  /** La que se acaba de guardar: para imprimir su nota o mandarla por WhatsApp en ese momento. */
  readonly recien = signal<Recepcion | null>(null);
  readonly accesorios = ACCESORIOS;

  m = vacia();
  filtros = { q: '', estado: 'pendientes' };
  pie = '';
  verPie = false;

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.get<{ data: Recepcion[]; pie: string }>('consolas', this.filtros).subscribe({
      next: (r) => {
        this.lista.set(r.data);
        this.pie = r.pie;
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  folio(r: Recepcion): string {
    return String(r.folio).padStart(4, '0');
  }

  tieneAccesorio(a: string): boolean {
    return this.m.entrega_con.split('\n').some((l) => l.trim().toLowerCase() === a.toLowerCase());
  }

  alternarAccesorio(a: string): void {
    const lineas = this.m.entrega_con.split('\n').map((l) => l.trim()).filter(Boolean);
    const i = lineas.findIndex((l) => l.toLowerCase() === a.toLowerCase());
    if (i >= 0) lineas.splice(i, 1);
    else lineas.push(a);
    this.m.entrega_con = lineas.join('\n');
  }

  editar(r: Recepcion): void {
    this.m = {
      cliente: r.cliente, telefono: r.telefono ?? '', servicio: r.servicio, modelo_color: r.modelo_color ?? '', serie: r.serie ?? '',
      monto: Number(r.monto) || null, anticipo: Number(r.anticipo) || null, recibio: r.recibio ?? '',
      entrega_con: r.entrega_con ?? '', observaciones: r.observaciones ?? '', fecha_entrega: r.fecha_entrega ?? '', garantia: r.garantia ?? '',
    };
    this.editando.set(r.id);
    this.recien.set(null);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  cancelar(): void {
    this.m = vacia();
    this.editando.set(null);
  }

  guardar(): void {
    const id = this.editando();
    const datos = { ...this.m, fecha_entrega: this.m.fecha_entrega || null };
    const peticion = id
      ? this.api.put<{ message: string; recepcion: Recepcion }>(`consolas/${id}`, datos)
      : this.api.post<{ message: string; recepcion: Recepcion }>('consolas', datos);
    peticion.subscribe({
      next: (r) => {
        this.avisos.ok(r.message);
        this.recien.set(r.recepcion);
        this.cancelar();
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  pdf(r: Recepcion): void {
    this.api.abrirPdf(`consolas/${r.id}/pdf`).catch(() => this.avisos.fallo('No se pudo abrir la nota.'));
  }

  async entregar(r: Recepcion, entregada: boolean): Promise<void> {
    if (entregada && !(await this.dialogo.confirmar(`¿Marcar como entregada la consola de ${r.cliente} (folio ${this.folio(r)})?`))) return;
    this.api.post<{ message: string; recepcion: Recepcion }>(`consolas/${r.id}/entregar`, { entregada }).subscribe({
      next: (x) => {
        this.avisos.ok(x.message);
        if (entregada) this.recien.set(x.recepcion);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  async eliminar(r: Recepcion): Promise<void> {
    if (!(await this.dialogo.confirmar(`¿Eliminar la recepción folio ${this.folio(r)} de ${r.cliente}?`))) return;
    this.api.delete(`consolas/${r.id}`).subscribe({
      next: () => {
        this.avisos.ok('Recepción eliminada.');
        if (this.recien()?.id === r.id) this.recien.set(null);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  /** Al volver de la pestaña donde firmó el cliente, se actualiza la lista. */
  @HostListener('window:focus')
  alVolver(): void {
    if (this.lista().some((r) => !r.firmado_at) || (this.recien() && !this.recien()!.firmado_at)) {
      this.cargar();
      const r = this.recien();
      if (r) this.api.get<Recepcion>(`consolas/${r.id}`).subscribe({ next: (x) => this.recien.set(x) });
    }
  }

  async quitarFirma(r: Recepcion): Promise<void> {
    if (!(await this.dialogo.confirmar(`¿Quitar la firma de ${r.cliente}? Podrá volver a firmar con el mismo enlace.`))) return;
    this.api.delete<{ message: string }>(`consolas/${r.id}/firma`).subscribe({
      next: (x) => {
        this.avisos.ok(x.message);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  guardarPie(): void {
    this.api.put<{ message: string }>('consolas-pie', { pie: this.pie }).subscribe({
      next: (r) => {
        this.avisos.ok(r.message);
        this.verPie = false;
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }
}
