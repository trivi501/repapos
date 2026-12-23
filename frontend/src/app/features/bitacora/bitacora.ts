import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AvisosService } from '../../core/services/avisos.service';
import { BuscarAlEscribir } from '../../shared/buscar-al-escribir';
import { FechaPipe } from '../../shared/ui';

interface Registro {
  id: number;
  fecha: string;
  tipo: string;
  tipo_texto: string;
  descripcion: string;
  usuario: string | null;
  sucursal: string | null;
  ip: string | null;
}

interface Respuesta {
  registros: { data: Registro[]; current_page: number; last_page: number; total: number };
  tipos: { valor: string; texto: string }[];
  usuarios: { id: number; name: string }[];
  sucursales: { id: number; nombre: string }[];
}

/** Bitácora: quién hizo algo delicado (cancelaciones, caja, ajustes, borrados, usuarios...), cuándo y dónde. */
@Component({
  selector: 'app-bitacora',
  imports: [FormsModule, FechaPipe, BuscarAlEscribir],
  template: `
    <h2>Bitácora</h2>
    <p class="ayuda">Quién hizo qué y cuándo, en todas las sucursales: entradas al sistema, ventas canceladas y devoluciones, caja y cortes,
      salidas de dinero, ajustes y traspasos de inventario, cambios de precio o costo, borrados y cambios a usuarios. No se puede editar ni borrar.</p>
    <div class="card filtros">
      <div class="form-field"><label for="b_desde">Desde</label><input id="b_desde" type="date" [(ngModel)]="f.desde" (ngModelChange)="ir(1)" /></div>
      <div class="form-field"><label for="b_hasta">Hasta</label><input id="b_hasta" type="date" [(ngModel)]="f.hasta" (ngModelChange)="ir(1)" /></div>
      <div class="form-field"><label for="b_tipo">Qué</label>
        <select id="b_tipo" [(ngModel)]="f.tipo" (ngModelChange)="ir(1)">
          <option value="">Todo</option>
          @for (t of tipos(); track t.valor) { <option [value]="t.valor">{{ t.texto }}</option> }
        </select>
      </div>
      <div class="form-field"><label for="b_usuario">Quién</label>
        <select id="b_usuario" [(ngModel)]="f.user_id" (ngModelChange)="ir(1)">
          <option value="">Todos</option>
          @for (u of usuarios(); track u.id) { <option [value]="u.id">{{ u.name }}</option> }
        </select>
      </div>
      @if (sucursales().length > 1) {
        <div class="form-field"><label for="b_sucursal">Sucursal</label>
          <select id="b_sucursal" [(ngModel)]="f.sucursal_id" (ngModelChange)="ir(1)">
            <option value="">Todas</option>
            @for (s of sucursales(); track s.id) { <option [value]="s.id">{{ s.nombre }}</option> }
          </select>
        </div>
      }
      <div class="form-field crece"><label for="b_q">Buscar</label>
        <input id="b_q" type="search" placeholder="Folio, producto, nombre…" [(ngModel)]="f.q" buscarAlEscribir (buscar)="ir(1)" (keyup.enter)="ir(1)" />
      </div>
    </div>
    <div class="card tabla-scroll">
      <table>
        <thead><tr><th>Cuándo</th><th>Quién</th><th>Qué</th><th>Detalle</th><th>Sucursal</th></tr></thead>
        <tbody>
          @for (r of registros(); track r.id) {
            <tr>
              <td class="sin-salto">{{ r.fecha | fecha: true }}</td>
              <td>{{ r.usuario ?? '—' }}</td>
              <td class="sin-salto"><span [class]="'badge badge-' + color(r.tipo)">{{ r.tipo_texto }}</span></td>
              <td>{{ r.descripcion }}</td>
              <td class="tenue">{{ r.sucursal ?? '—' }}</td>
            </tr>
          } @empty {
            <tr><td colspan="5"><div class="empty-state">{{ cargando() ? 'Cargando…' : 'No hay nada registrado con esos filtros.' }}</div></td></tr>
          }
        </tbody>
      </table>
      @if (ultima() > 1) {
        <div class="pagination">
          <button class="btn btn-secondary" (click)="ir(pagina() - 1)" [disabled]="pagina() <= 1">Anterior</button>
          <span>Página {{ pagina() }} de {{ ultima() }} · {{ total() }} registros</span>
          <button class="btn btn-secondary" (click)="ir(pagina() + 1)" [disabled]="pagina() >= ultima()">Siguiente</button>
        </div>
      }
    </div>
  `,
})
export class Bitacora implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);

  readonly registros = signal<Registro[]>([]);
  readonly tipos = signal<Respuesta['tipos']>([]);
  readonly usuarios = signal<Respuesta['usuarios']>([]);
  readonly sucursales = signal<Respuesta['sucursales']>([]);
  readonly pagina = signal(1);
  readonly ultima = signal(1);
  readonly total = signal(0);
  readonly cargando = signal(true);
  f = { desde: '', hasta: '', tipo: '', user_id: '', sucursal_id: '', q: '' };

  ngOnInit(): void {
    this.ir(1);
  }

  /** Lo que mueve dinero o borra algo resalta más. */
  color(tipo: string): string {
    if (['venta_cancelada', 'borrado'].includes(tipo)) return 'danger';
    if (['devolucion', 'salida', 'caja', 'sin_conexion'].includes(tipo)) return 'warning';
    if (tipo === 'usuarios') return 'indigo';
    return 'primary';
  }

  ir(pagina: number): void {
    this.cargando.set(true);
    this.api.get<Respuesta>('bitacora', { ...this.f, page: pagina }).subscribe({
      next: (r) => {
        this.registros.set(r.registros.data);
        this.pagina.set(r.registros.current_page);
        this.ultima.set(r.registros.last_page);
        this.total.set(r.registros.total);
        this.tipos.set(r.tipos);
        this.usuarios.set(r.usuarios);
        this.sucursales.set(r.sucursales);
        this.cargando.set(false);
      },
      error: (e: HttpErrorResponse) => {
        this.cargando.set(false);
        this.avisos.fallo(e);
      },
    });
  }
}
