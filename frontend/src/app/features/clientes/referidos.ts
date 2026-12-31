import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AvisosService } from '../../core/services/avisos.service';
import { TablaTarjetas } from '../../shared/tabla-tarjetas';

interface Referido {
  id: number;
  nombre: string;
  telefono: string;
  created_at: string;
  reparaciones: number;
  recomendo: { cliente_id: number | null; nombre: string };
}

interface Recomendador {
  cliente_id: number | null;
  nombre: string;
  telefono: string | null;
  total: number;
  ultimo: string | null;
}

/** Clientes que llegaron recomendados: quién recomendó a cada uno y quién recomienda más. */
@Component({
  selector: 'app-referidos',
  imports: [DatePipe, FormsModule, RouterLink, TablaTarjetas],
  template: `
    <div class="encabezado-ref">
      <h1>Referidos</h1>
      <a class="btn btn-secondary" routerLink="/clientes">Clientes</a>
    </div>
    <p class="ayuda">Cada que das de alta un cliente (en Clientes o en una reparación) puedes anotar quién lo recomendó; aquí se juntan.</p>

    <div class="toolbar filtros-ref">
      <div class="form-field">
        <label for="ref-desde">Dados de alta desde</label>
        <input id="ref-desde" type="date" [ngModel]="desde()" (ngModelChange)="desde.set($event); cargar()" />
      </div>
      <div class="form-field">
        <label for="ref-hasta">Hasta</label>
        <input id="ref-hasta" type="date" [ngModel]="hasta()" (ngModelChange)="hasta.set($event); cargar()" />
      </div>
      <div class="form-field crece">
        <label for="ref-buscar">Buscar</label>
        <input id="ref-buscar" placeholder="Cliente o quien lo recomendó" [ngModel]="texto()" (ngModelChange)="texto.set($event)" />
      </div>
    </div>

    <div class="resumen-ref">
      <div class="card dato"><span class="tenue">Clientes recomendados</span><b>{{ referidos().length }}</b></div>
      <div class="card dato"><span class="tenue">Personas que recomiendan</span><b>{{ ranking().length }}</b></div>
      @if (ranking()[0]; as top) {
        <div class="card dato"><span class="tenue">Quien más recomienda</span><b>{{ top.nombre }} <small>({{ top.total }})</small></b></div>
      }
    </div>

    <div class="rejilla-ref">
      <section class="card">
        <h2>Quién recomienda más</h2>
        <div class="tabla-scroll">
          <table tablaTarjetas>
            <thead><tr><th>Recomendó</th><th>Clientes</th><th>Último</th></tr></thead>
            <tbody>
              @for (r of ranking(); track $index) {
                <tr [class.activo]="filtroQuien() === r.nombre" (click)="filtrarPor(r.nombre)" class="clicable">
                  <td>
                    <b>{{ r.nombre }}</b>
                    @if (r.cliente_id) { <small class="tenue"> {{ r.telefono }}</small> } @else { <small class="tenue"> (no es cliente)</small> }
                  </td>
                  <td><b>{{ r.total }}</b></td>
                  <td>{{ r.ultimo | date: 'dd/MM/yy' }}</td>
                </tr>
              } @empty {
                <tr><td colspan="3"><div class="empty-state">{{ cargando() ? 'Cargando…' : 'Aún nadie ha recomendado clientes.' }}</div></td></tr>
              }
            </tbody>
          </table>
        </div>
      </section>

      <section class="card">
        <h2>
          Clientes recomendados
          @if (filtroQuien()) { <button type="button" class="btn btn-secondary btn-sm" (click)="filtroQuien.set('')">Solo de {{ filtroQuien() }} ✕</button> }
        </h2>
        <div class="tabla-scroll">
          <table tablaTarjetas>
            <thead><tr><th>Alta</th><th>Cliente</th><th>Teléfono</th><th>Lo recomendó</th><th>Reparaciones</th></tr></thead>
            <tbody>
              @for (c of visibles(); track c.id) {
                <tr>
                  <td>{{ c.created_at | date: 'dd/MM/yy' }}</td>
                  <td><b>{{ c.nombre }}</b></td>
                  <td>{{ c.telefono }}</td>
                  <td>{{ c.recomendo.nombre }}</td>
                  <td>{{ c.reparaciones }}</td>
                </tr>
              } @empty {
                <tr><td colspan="5"><div class="empty-state">{{ cargando() ? 'Cargando…' : 'No hay clientes recomendados con esos filtros.' }}</div></td></tr>
              }
            </tbody>
          </table>
        </div>
      </section>
    </div>
  `,
  styles: `
    .encabezado-ref { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap; }
    .filtros-ref { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: flex-end; }
    .filtros-ref .crece { flex: 1; min-width: 14rem; }
    .resumen-ref { display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: 0.75rem; margin: 1rem 0; }
    .dato { display: grid; gap: 0.2rem; padding: 0.8rem 1rem; }
    .dato b { font-size: 1.3rem; }
    .rejilla-ref { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.6fr); gap: 1rem; align-items: start; }
    @media (max-width: 1200px) { .rejilla-ref { grid-template-columns: 1fr; } }
    .rejilla-ref > .card { padding: 1rem; }
    .rejilla-ref h2 { display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; font-size: 1rem; margin: 0 0 0.6rem; }
    .clicable { cursor: pointer; }
    tr.activo td { background: color-mix(in srgb, var(--color-primary) 12%, transparent); }
  `,
})
export class Referidos implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);

  readonly referidos = signal<Referido[]>([]);
  readonly ranking = signal<Recomendador[]>([]);
  readonly cargando = signal(false);
  readonly desde = signal('');
  readonly hasta = signal('');
  readonly texto = signal('');
  /** Al tocar a alguien del ranking se ven solo los que recomendó. */
  readonly filtroQuien = signal('');

  readonly visibles = computed(() => {
    const plano = (s: string) => (s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const q = plano(this.texto().trim());
    const quien = this.filtroQuien();
    return this.referidos().filter(
      (c) => (!quien || c.recomendo.nombre === quien) && (!q || plano(`${c.nombre} ${c.telefono} ${c.recomendo.nombre}`).includes(q)),
    );
  });

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.cargando.set(true);
    const filtros: Record<string, string> = {};
    if (this.desde()) filtros['desde'] = this.desde();
    if (this.hasta()) filtros['hasta'] = this.hasta();
    this.api.get<{ referidos: Referido[]; ranking: Recomendador[] }>('clientes-referidos', filtros).subscribe({
      next: (d) => {
        this.referidos.set(d.referidos);
        this.ranking.set(d.ranking);
        this.cargando.set(false);
      },
      error: (e: HttpErrorResponse) => {
        this.cargando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  filtrarPor(nombre: string): void {
    this.filtroQuien.set(this.filtroQuien() === nombre ? '' : nombre);
  }
}
