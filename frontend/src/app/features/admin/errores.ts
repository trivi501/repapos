import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AvisosService } from '../../core/services/avisos.service';
import { BuscarAlEscribir } from '../../shared/buscar-al-escribir';
import { FechaPipe } from '../../shared/ui';

interface ErrorFila {
  id: number;
  origen: 'web' | 'servidor';
  tipo: string;
  mensaje: string;
  pantalla: string;
  detalle: string;
  navegador: string;
  veces: number;
  talleres: number;
  taller: string | null;
  usuario: string | null;
  primera_vez: string;
  ultima_vez: string;
  resuelto_at: string | null;
}

interface Respuesta {
  errores: { data: ErrorFila[]; current_page: number; last_page: number };
  pendientes: number;
  dias: number;
}

/** Errores de la página web y del servidor en todos los talleres (solo el dueño del sistema). */
@Component({
  selector: 'app-errores',
  imports: [FormsModule, FechaPipe, BuscarAlEscribir],
  styles: `
    .ayuda { margin-bottom: 1rem; }
    .error { padding: 1rem 1.25rem; border-bottom: 1px solid var(--color-border); }
    .error:last-child { border-bottom: 0; }
    .error-cabeza { display: flex; flex-wrap: wrap; gap: 0.5rem 1rem; align-items: flex-start; justify-content: space-between; }
    .error-textos { flex: 1 1 18rem; min-width: 0; }
    .error-mensaje { margin: 0.4rem 0; font-weight: 600; overflow-wrap: anywhere; }
    .error p { margin: 0.2rem 0; overflow-wrap: anywhere; }
    summary { cursor: pointer; padding: 0.5rem 0; }
    pre { max-height: 20rem; overflow: auto; margin: 0; font-size: 0.8rem; white-space: pre-wrap; overflow-wrap: anywhere; }
  `,
  template: `
    <div class="encabezado"><h1>Errores</h1></div>
    <p class="ayuda">Lo que falla en la página web y en el servidor, en todos los talleres. Los repetidos se juntan, y los que dejan de salir se borran a los {{ dias() }} días.</p>
    <div class="card filtros">
      <div class="form-field"><label for="e_estado">Ver</label>
        <select id="e_estado" [(ngModel)]="f.estado" (ngModelChange)="ir(1)">
          <option value="pendientes">Pendientes</option>
          <option value="resueltos">Resueltos</option>
        </select>
      </div>
      <div class="form-field"><label for="e_origen">Dónde</label>
        <select id="e_origen" [(ngModel)]="f.origen" (ngModelChange)="ir(1)">
          <option value="">Todos</option>
          <option value="web">Página web</option>
          <option value="servidor">Servidor</option>
        </select>
      </div>
      <div class="form-field crece"><label for="e_q">Buscar</label>
        <input id="e_q" type="search" placeholder="Mensaje o pantalla…" [(ngModel)]="f.q" buscarAlEscribir (buscar)="ir(1)" (keyup.enter)="ir(1)" />
      </div>
    </div>
    <div class="card">
      @for (e of errores(); track e.id) {
        <article class="error">
          <div class="error-cabeza">
            <div class="error-textos">
              <span [class]="'badge badge-' + (e.origen === 'web' ? 'primary' : 'warning')">{{ e.origen === 'web' ? 'Página web' : 'Servidor' }}</span>
              <p class="error-mensaje">{{ e.mensaje || e.tipo }}</p>
              <p>{{ e.veces }} {{ e.veces === 1 ? 'vez' : 'veces' }}{{ e.talleres ? ', ' + e.talleres + (e.talleres === 1 ? ' taller' : ' talleres') : '' }}. En <code>{{ e.pantalla }}</code></p>
              <p class="tenue">Última vez: {{ e.ultima_vez | fecha: true }}{{ e.usuario ? ', a ' + e.usuario : '' }}{{ e.taller ? ' (' + e.taller + ')' : '' }}{{ e.navegador ? ', con ' + e.navegador : '' }}</p>
            </div>
            <button class="btn btn-secondary btn-sm" type="button" (click)="marcar(e)" [disabled]="guardando() === e.id">{{ e.resuelto_at ? 'Regresar a pendientes' : 'Marcar resuelto' }}</button>
          </div>
          <details>
            <summary>Detalle técnico</summary>
            <p class="tenue">{{ e.tipo }}. Primera vez: {{ e.primera_vez | fecha: true }}</p>
            <pre tabindex="0">{{ e.detalle || 'Sin más información.' }}</pre>
            <button class="btn btn-secondary btn-sm" type="button" (click)="copiar(e)">Copiar para soporte</button>
          </details>
        </article>
      } @empty {
        <div class="empty-state">{{ cargando() ? 'Cargando…' : f.q || f.origen ? 'Ningún error con esos filtros.' : f.estado === 'resueltos' ? 'Todavía no marcas ninguno como resuelto.' : 'Sin errores pendientes.' }}</div>
      }
      @if (ultima() > 1) {
        <div class="pagination">
          <button class="btn btn-secondary" (click)="ir(pagina() - 1)" [disabled]="pagina() <= 1">Anterior</button>
          <span>Página {{ pagina() }} de {{ ultima() }}</span>
          <button class="btn btn-secondary" (click)="ir(pagina() + 1)" [disabled]="pagina() >= ultima()">Siguiente</button>
        </div>
      }
    </div>
  `,
})
export class Errores implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);

  readonly errores = signal<ErrorFila[]>([]);
  readonly pagina = signal(1);
  readonly ultima = signal(1);
  readonly dias = signal(60);
  readonly cargando = signal(true);
  readonly guardando = signal<number | null>(null);
  f = { estado: 'pendientes', origen: '', q: '' };

  ngOnInit(): void {
    this.ir(1);
  }

  ir(pagina: number): void {
    this.api.get<Respuesta>('admin/errores', { ...this.f, page: pagina }).subscribe({
      next: (r) => {
        this.cargando.set(false);
        // al resolver el último de la página final, se muestra la anterior
        if (!r.errores.data.length && pagina > 1) return this.ir(pagina - 1);
        this.errores.set(r.errores.data);
        this.pagina.set(r.errores.current_page);
        this.ultima.set(r.errores.last_page);
        this.dias.set(r.dias);
      },
      error: (e: HttpErrorResponse) => {
        this.cargando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  marcar(e: ErrorFila): void {
    this.guardando.set(e.id);
    this.api.patch<{ message: string }>(`admin/errores/${e.id}`, { resuelto: !e.resuelto_at }).subscribe({
      next: (r) => {
        this.guardando.set(null);
        this.avisos.ok(r.message);
        this.ir(this.pagina());
      },
      error: (x: HttpErrorResponse) => {
        this.guardando.set(null);
        this.avisos.fallo(x);
      },
    });
  }

  async copiar(e: ErrorFila): Promise<void> {
    try {
      await navigator.clipboard.writeText(`${e.tipo}: ${e.mensaje}\nPantalla: ${e.pantalla}\nNavegador: ${e.navegador}\nVeces: ${e.veces}\n\n${e.detalle}`);
      this.avisos.ok('Error copiado.');
    } catch {
      this.avisos.ok('No se pudo copiar: selecciona el texto del detalle.');
    }
  }
}
