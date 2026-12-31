import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DialogoService } from '../../core/services/dialogo.service';
import { TablaTarjetas } from '../../shared/tabla-tarjetas';
import { DineroPipe } from '../../shared/ui';

interface Totales {
  moneda: string;
  ganado: number;
  pagado: number;
  pendiente: number;
}

interface Recomendador {
  id: number;
  nombre: string;
  whatsapp: string | null;
  codigo: string;
  porcentaje: number;
  porcentaje_especial: boolean;
  referidos: { id: number; nombre: string; estado: string; estado_texto: string; vigente: boolean; created_at: string }[];
  totales: Totales[];
}

interface Comision {
  id: number;
  fecha: string;
  pago_de: string;
  plan: string;
  importe: number;
  moneda: string;
  para_id: number;
  para: string;
  porcentaje: number;
  comision: number;
  pagada_at: string | null;
}

interface Datos {
  porcentaje: number;
  totales: Totales[];
  recomendadores: Recomendador[];
  comisiones: Comision[];
}

/** Panel del dueño: talleres que recomiendan RepaPOS, a quién trajeron y cuánto se les debe de comisión. */
@Component({
  selector: 'app-admin-referidos',
  imports: [DatePipe, DineroPipe, FormsModule, RouterLink, TablaTarjetas],
  template: `
    <div class="encabezado">
      <h1>Referidos y comisiones</h1>
      <a class="btn btn-secondary" routerLink="/admin/talleres">Talleres</a>
    </div>
    <p class="ayuda">
      Cada taller tiene su enlace para recomendar (lo ve en su pantalla de Suscripción). Quien se registra con él queda como su referido,
      y de cada pago del referido, en línea o anotado a mano al activarlo, se le aparta su porcentaje.
    </p>

    @if (d(); as x) {
      <div class="tarjetas cuatro">
        <div class="card dato">
          <span>Porcentaje general</span>
          <form class="grupo-en-linea" (ngSubmit)="guardarPorcentaje()">
            <input class="chico" type="number" min="0" max="100" step="any" name="pct" aria-label="Porcentaje general" [(ngModel)]="porcentaje" />
            <span>%</span>
            <button class="btn btn-primary btn-sm" type="submit" [disabled]="porcentaje === x.porcentaje">Guardar</button>
          </form>
        </div>
        <div class="card dato"><span>Talleres que recomiendan</span><strong>{{ x.recomendadores.length }}</strong></div>
        @for (t of x.totales; track t.moneda) {
          <div class="card dato"><span>Comisiones generadas ({{ t.moneda }})</span><strong>{{ t.ganado | dinero }}</strong></div>
          <div class="card dato"><span>Por pagar ({{ t.moneda }})</span><strong [class.debe]="t.pendiente > 0">{{ t.pendiente | dinero }}</strong></div>
        } @empty {
          <div class="card dato"><span>Por pagar</span><strong>{{ 0 | dinero }}</strong></div>
        }
      </div>

      <h2>Quién recomienda</h2>
      <div class="card tabla-scroll">
        <table tablaTarjetas>
          <thead><tr><th>Taller</th><th>%</th><th>Talleres que trajo</th><th>Generado</th><th>Pagado</th><th>Por pagar</th><th></th></tr></thead>
          <tbody>
            @for (r of x.recomendadores; track r.id) {
              <tr>
                <td>
                  <strong>{{ r.nombre }}</strong>
                  <div class="tenue"><small>Código {{ r.codigo }}</small></div>
                  @if (r.whatsapp) { <a [href]="'https://wa.me/' + r.whatsapp" target="_blank" rel="noopener"><small>WhatsApp {{ r.whatsapp }}</small></a> }
                </td>
                <td class="sin-salto">{{ r.porcentaje }} %@if (r.porcentaje_especial) { <small class="tenue"> especial</small> }</td>
                <td>
                  @for (h of r.referidos; track h.id) {
                    <div><span class="badge" [class.badge-success]="h.vigente && h.estado === 'activo'" [class.badge-warning]="h.vigente && h.estado === 'prueba'" [class.badge-danger]="!h.vigente">{{ h.nombre }}</span>
                      <small class="tenue"> {{ h.estado_texto }}</small></div>
                  } @empty { <span class="tenue">—</span> }
                </td>
                <td class="sin-salto">@for (t of r.totales; track t.moneda) { <div>{{ t.ganado | dinero }} {{ t.moneda }}</div> } @empty { — }</td>
                <td class="sin-salto">@for (t of r.totales; track t.moneda) { <div>{{ t.pagado | dinero }} {{ t.moneda }}</div> } @empty { — }</td>
                <td class="sin-salto">@for (t of r.totales; track t.moneda) { <div><b [class.debe]="t.pendiente > 0">{{ t.pendiente | dinero }} {{ t.moneda }}</b></div> } @empty { — }</td>
                <td>
                  @if (pendiente(r) > 0) {
                    <button class="btn btn-primary btn-sm" type="button" (click)="pagar(r)">Ya le pagué</button>
                  }
                </td>
              </tr>
            } @empty {
              <tr><td colspan="7"><div class="empty-state">Todavía nadie ha recomendado talleres.</div></td></tr>
            }
          </tbody>
        </table>
      </div>

      <h2>Comisiones por pago</h2>
      <div class="filtros-com form-field">
        <select aria-label="Filtrar comisiones" data-sin-busqueda [ngModel]="filtro()" (ngModelChange)="filtro.set($event)">
          <option value="todas">Todas</option>
          <option value="pendientes">Por pagar</option>
          <option value="pagadas">Pagadas</option>
        </select>
      </div>
      <div class="card tabla-scroll">
        <table tablaTarjetas>
          <thead><tr><th>Fecha</th><th>Pagó</th><th>Plan</th><th>Importe</th><th>Comisión para</th><th>%</th><th>Comisión</th><th>Estado</th></tr></thead>
          <tbody>
            @for (c of comisiones(); track c.id) {
              <tr>
                <td class="sin-salto">{{ c.fecha | date: 'dd/MM/yy' }}</td>
                <td>{{ c.pago_de }}</td>
                <td>{{ c.plan }}</td>
                <td class="sin-salto">{{ c.importe | dinero }} {{ c.moneda }}</td>
                <td>{{ c.para }}</td>
                <td>{{ c.porcentaje }} %</td>
                <td class="sin-salto"><b>{{ c.comision | dinero }}</b></td>
                <td>
                  @if (c.pagada_at) { <span class="badge badge-success">Pagada {{ c.pagada_at | date: 'dd/MM/yy' }}</span> }
                  @else { <span class="badge badge-warning">Por pagar</span> }
                </td>
              </tr>
            } @empty {
              <tr><td colspan="8"><div class="empty-state">Sin comisiones.</div></td></tr>
            }
          </tbody>
        </table>
      </div>
    }
  `,
  styles: `
    h2 { font-size: 1.05rem; margin: 1.25rem 0 0.5rem; }
    .filtros-com { margin-bottom: 0.5rem; max-width: 14rem; }
    .dato form { margin-top: 0.25rem; display: flex; align-items: center; gap: 0.4rem; }
    .dato form input { width: 5.5rem; flex: none; }
  `,
})
export class AdminReferidos implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly dialogo = inject(DialogoService);

  readonly d = signal<Datos | null>(null);
  readonly filtro = signal<'todas' | 'pendientes' | 'pagadas'>('todas');
  porcentaje = 0;

  readonly comisiones = computed(() => {
    const f = this.filtro();
    return (this.d()?.comisiones ?? []).filter((c) => f === 'todas' || (f === 'pagadas') === !!c.pagada_at);
  });

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.get<Datos>('admin/referidos').subscribe({
      next: (d) => {
        this.d.set(d);
        this.porcentaje = d.porcentaje;
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  pendiente(r: Recomendador): number {
    return r.totales.reduce((s, t) => s + t.pendiente, 0);
  }

  guardarPorcentaje(): void {
    this.api.patch<{ message: string }>('admin/referidos/porcentaje', { porcentaje: Number(this.porcentaje) }).subscribe({
      next: (r) => {
        this.avisos.ok(r.message);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  async pagar(r: Recomendador): Promise<void> {
    const texto = r.totales.filter((t) => t.pendiente > 0).map((t) => `$${t.pendiente.toFixed(2)} ${t.moneda}`).join(' y ');
    if (!(await this.dialogo.confirmar(`¿Ya le pagaste ${texto} a ${r.nombre}? Sus comisiones pendientes quedan como pagadas.`, { titulo: 'Pagar comisiones', aceptar: 'Sí, ya le pagué' }))) return;
    this.api.post<{ message: string }>(`admin/referidos/${r.id}/pagar`).subscribe({
      next: (res) => {
        this.avisos.ok(res.message);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }
}
