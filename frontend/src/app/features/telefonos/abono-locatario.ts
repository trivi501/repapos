import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DineroPipe, FechaPipe, dinero } from '../../shared/ui';
import { AppIcono } from '../../shared/icono';

interface FilaPlan {
  id: number;
  modelo: string;
  trabajo: string | null;
  entregado: boolean;
  fecha_recibido: string | null;
  debe: number;
  monto: number;
  parcial: boolean;
  queda?: number;
}

interface Plan {
  locatario: { id: number; nombre: string };
  debe_hechos: number;
  trabajos: number;
  en_taller: number;
  plan: FilaPlan[];
  sobrante: number;
}

export interface NotaPago {
  fecha: string;
  locatario: string;
  monto: number;
  metodo: string;
  nota: string;
  plan: FilaPlan[];
  sobrante: number;
  a_favor: number;
  debe: number;
  atendio: string;
  whatsapp: string;
  tiene_whatsapp: boolean;
}

const METODOS = [
  { valor: 'EFECTIVO', texto: 'Efectivo' },
  { valor: 'TRANSFERENCIA', texto: 'Transferencia' },
  { valor: 'TARJETA', texto: 'Tarjeta' },
];

/**
 * Abonar a un locatario un monto que se va descontando de sus trabajos ya hechos (Listos o entregados que deben):
 * primero lo entregado, del más antiguo al más nuevo. Se elige cómo pagó y una nota; al final sale la nota del abono.
 */
@Component({
  selector: 'app-abono-locatario',
  standalone: true,
  imports: [AppIcono, FormsModule, DineroPipe, FechaPipe],
  template: `
    <div class="modal-backdrop" (mousedown)="alPresionarFondo($event)" (click)="alSoltarFondo($event)">
      <div class="modal modal-abono" role="dialog" aria-modal="true" aria-labelledby="titulo-abono" (keydown.escape)="cerrar.emit()">
        <div class="modal-header">
          <h2 id="titulo-abono">{{ nota() ? 'Nota de abono' : 'Abonar a locatario' }}</h2>
          <button class="btn btn-secondary" type="button" (click)="cerrar.emit()" aria-label="Cerrar">✕</button>
        </div>

        @if (nota(); as n) {
          <div class="nota" id="nota-abono">
            <div class="fila"><span>Fecha</span><strong>{{ n.fecha | fecha: true }}</strong></div>
            <div class="fila"><span>Locatario</span><strong>{{ n.locatario }}</strong></div>
            <div class="fila"><span>Abono</span><strong class="grande">{{ n.monto | dinero }}</strong></div>
            <div class="fila"><span>Cómo pagó</span><strong>{{ textoMetodo(n.metodo) }}</strong></div>
            @if (n.nota) {
              <div class="fila"><span>Nota</span><strong>{{ n.nota }}</strong></div>
            }
            <h3>Se aplicó a</h3>
            @if (n.plan.length === 0) {
              <p class="tenue">No tenía trabajos hechos que deber.</p>
            }
            <table class="tabla-compacta">
              <tbody>
                @for (p of n.plan; track p.id) {
                  <tr>
                    <td>#{{ p.id }} {{ p.modelo }}{{ p.trabajo ? ' (' + p.trabajo + ')' : '' }}</td>
                    <td class="der">{{ p.monto | dinero }}</td>
                    <td class="der tenue">{{ (p.queda ?? 0) > 0 ? 'queda ' + dinero(p.queda) : 'liquidado' }}</td>
                  </tr>
                }
                @if (n.sobrante > 0) {
                  <tr><td>A su saldo a favor</td><td class="der">{{ n.sobrante | dinero }}</td><td></td></tr>
                }
              </tbody>
            </table>
            <div class="fila total"><span>Debe en total</span><strong [class.debe]="n.debe > 0">{{ n.debe | dinero }}</strong></div>
            @if (n.a_favor > 0) {
              <div class="fila"><span>Saldo a favor</span><strong class="a-favor">{{ n.a_favor | dinero }}</strong></div>
            }
            <div class="fila tenue"><span>Atendió</span><span>{{ n.atendio }}</span></div>
          </div>
          <div class="modal-actions">
            <button class="btn btn-secondary" type="button" (click)="imprimir(n)"><app-icono n="printer" /> Imprimir nota</button>
            <a class="btn btn-whatsapp" [href]="n.whatsapp" target="_blank" rel="noopener"><app-icono n="brand-whatsapp" /> Mandar nota por WhatsApp</a>
            <button class="btn btn-primary" type="button" (click)="cerrar.emit()">Listo</button>
          </div>
          @if (!n.tiene_whatsapp) {
            <p class="ayuda">No tiene WhatsApp guardado: elegirás el contacto al abrir WhatsApp.</p>
          }
        } @else {
          <div class="rejilla-2">
            <div class="form-field">
              <label for="ab-loc">Locatario *</label>
              <select id="ab-loc" [(ngModel)]="locatarioId" (ngModelChange)="calcular()">
                <option [ngValue]="null">Elige el locatario…</option>
                @for (l of locatarios(); track l.id) {
                  <option [ngValue]="l.id">{{ l.nombre }}</option>
                }
              </select>
            </div>
            <div class="form-field">
              <label for="ab-monto">Monto que abona *</label>
              <input id="ab-monto" type="number" min="0.01" step="0.01" [(ngModel)]="monto" (ngModelChange)="calcular()" (focus)="$any($event.target).select()" />
            </div>
            <div class="form-field">
              <label for="ab-metodo">¿Cómo pagó? *</label>
              <select id="ab-metodo" [(ngModel)]="metodo">
                @for (m of metodos; track m.valor) {
                  <option [value]="m.valor">{{ m.texto }}</option>
                }
              </select>
            </div>
            <div class="form-field">
              <label for="ab-nota">Nota</label>
              <input id="ab-nota" maxlength="150" [(ngModel)]="notaTexto" placeholder="Ej. transferencia BBVA folio 123, pagó su hermano…" />
            </div>
          </div>

          @if (plan(); as p) {
            <div class="resumen-abono">
              <span>Debe de trabajos hechos: <strong [class.debe]="p.debe_hechos > 0">{{ p.debe_hechos | dinero }}</strong> ({{ p.trabajos }} {{ p.trabajos === 1 ? 'trabajo' : 'trabajos' }})</span>
              @if (p.en_taller > 0) {
                <span class="tenue">· {{ p.en_taller | dinero }} más en equipos que siguen en el taller (no se tocan)</span>
              }
              @if (p.debe_hechos > 0 && (monto ?? 0) < p.debe_hechos) {
                <button class="btn btn-secondary btn-sm" type="button" (click)="monto = p.debe_hechos; calcular()">Abonar todo ({{ p.debe_hechos | dinero }})</button>
              }
            </div>
            @if (p.plan.length) {
              <p class="sub">Se descuenta así (primero lo entregado, del más antiguo al más nuevo):</p>
              <table class="tabla-compacta">
                <thead><tr><th>Trabajo</th><th>Recibido</th><th class="der">Debe</th><th class="der">Se abona</th><th class="der">Queda</th></tr></thead>
                <tbody>
                  @for (f of p.plan; track f.id) {
                    <tr>
                      <td>#{{ f.id }} {{ f.modelo }}{{ f.trabajo ? ' (' + f.trabajo + ')' : '' }} {{ f.entregado ? '· entregado' : '· listo' }}</td>
                      <td class="sin-salto">{{ f.fecha_recibido | fecha }}</td>
                      <td class="der">{{ f.debe | dinero }}</td>
                      <td class="der"><strong>{{ f.monto | dinero }}</strong></td>
                      <td class="der">{{ f.parcial ? dinero(f.debe - f.monto) : 'liquidado' }}</td>
                    </tr>
                  }
                </tbody>
              </table>
            }
            @if (p.sobrante > 0) {
              <p class="alert alert-success">Sobran <strong>{{ p.sobrante | dinero }}</strong>: quedan como saldo a favor del locatario.</p>
            }
          }

          <div class="modal-actions">
            <button class="btn btn-secondary" type="button" (click)="cerrar.emit()">Cancelar</button>
            <button class="btn btn-primary" type="button" (click)="abonar()" [disabled]="!locatarioId || !(monto ?? 0) || guardando()">
              {{ guardando() ? 'Guardando…' : 'Abonar ' + dinero(monto ?? 0) }}
            </button>
          </div>
        }
      </div>
    </div>
  `,
  styles: `
    .modal-abono { max-width: 46rem; width: 100%; }
    .resumen-abono { display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; margin: 0.75rem 0 0.25rem; }
    .nota { display: flex; flex-direction: column; gap: 0.3rem; }
    .nota h3 { margin: 0.75rem 0 0.25rem; font-size: 0.95rem; }
    .fila { display: flex; justify-content: space-between; gap: 1rem; }
    .fila.total { border-top: 1px solid var(--color-border); padding-top: 0.4rem; margin-top: 0.4rem; }
    .grande { font-size: 1.15rem; }
  `,
})
export class AbonoLocatario implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);

  /**
   * Se cierra solo si el clic empieza y termina en el fondo (no al soltar fuera después de seleccionar texto).
   * Ojo: no devolver false desde un (mousedown): Angular lo toma como preventDefault y los campos ya no
   * reciben el cursor (por eso no se podía escribir en el monto ni en la nota).
   */
  alPresionarFondo(e: MouseEvent): void {
    this.fondo = e.target === e.currentTarget;
  }

  alSoltarFondo(e: MouseEvent): void {
    if (this.fondo && e.target === e.currentTarget) this.cerrar.emit();
  }

  readonly locatarios = input<{ id: number; nombre: string }[]>([]);
  /** Locatario ya elegido (desde el filtro o el clic derecho). */
  readonly inicial = input<number | null>(null);
  readonly cerrar = output<void>();
  readonly abonado = output<void>();

  readonly metodos = METODOS;
  readonly plan = signal<Plan | null>(null);
  readonly nota = signal<NotaPago | null>(null);
  readonly guardando = signal(false);
  readonly dinero = dinero;

  locatarioId: number | null = null;
  monto: number | null = null;
  metodo = 'EFECTIVO';
  notaTexto = '';
  fondo = false;
  private espera: ReturnType<typeof setTimeout> | null = null;

  ngOnInit(): void {
    this.locatarioId = this.inicial();
    this.calcular();
  }

  textoMetodo(v: string): string {
    return METODOS.find((m) => m.valor === v)?.texto ?? v;
  }

  /** Vista previa de cómo se repartiría (espera a que deje de escribir). */
  calcular(): void {
    if (this.espera) clearTimeout(this.espera);
    if (!this.locatarioId) {
      this.plan.set(null);
      return;
    }
    const id = this.locatarioId;
    this.espera = setTimeout(() => {
      this.api.get<Plan>(`abono-locatario/${id}`, { monto: this.monto ?? 0 }).subscribe({
        next: (p) => {
          if (id !== this.locatarioId) return;
          this.plan.set(p);
          // de entrada sugiere lo que debe de trabajos hechos
          if (this.monto === null && p.debe_hechos > 0) {
            this.monto = p.debe_hechos;
            this.calcular();
          }
        },
        error: (e: HttpErrorResponse) => this.avisos.fallo(e),
      });
    }, 250);
  }

  abonar(): void {
    if (!this.locatarioId || !this.monto || this.monto <= 0 || this.guardando()) return;
    this.guardando.set(true);
    this.api.post<{ message: string; nota_pago: NotaPago }>(`abono-locatario/${this.locatarioId}`, {
      monto: this.monto, metodo: this.metodo, nota: this.notaTexto.trim() || null,
    }).subscribe({
      next: (r) => {
        this.guardando.set(false);
        this.avisos.ok(r.message);
        this.nota.set(r.nota_pago);
        this.abonado.emit();
      },
      error: (e: HttpErrorResponse) => {
        this.guardando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  /** Nota en una ventanita lista para imprimir (ticket de 80 mm o carta). */
  imprimir(n: NotaPago): void {
    const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c] as string);
    const filas = n.plan.map((p) =>
      `<tr><td>#${p.id} ${esc(p.modelo)}${p.trabajo ? ' (' + esc(p.trabajo) + ')' : ''}</td><td class="d">${dinero(p.monto)}</td>` +
      `<td class="d">${(p.queda ?? 0) > 0 ? 'queda ' + dinero(p.queda) : 'liquidado'}</td></tr>`).join('');
    const html = `<!doctype html><html><head><meta charset="utf-8"><title>Nota de abono</title><style>
      body{font-family:system-ui,sans-serif;font-size:13px;max-width:80mm;margin:0 auto;padding:8px;color:#000}
      h1{font-size:16px;text-align:center;margin:0 0 6px} table{width:100%;border-collapse:collapse} td{padding:2px 0;vertical-align:top}
      .d{text-align:right;white-space:nowrap;padding-left:6px} .f{display:flex;justify-content:space-between;gap:8px} hr{border:0;border-top:1px dashed #000}
      @media print{@page{margin:4mm}}</style></head><body>
      <h1>Nota de abono</h1>
      <div class="f"><span>Fecha</span><span>${esc(new Date(n.fecha.replace(' ', 'T')).toLocaleString('es-MX'))}</span></div>
      <div class="f"><span>Locatario</span><b>${esc(n.locatario)}</b></div>
      <div class="f"><span>Abono</span><b>${dinero(n.monto)}</b></div>
      <div class="f"><span>Cómo pagó</span><b>${esc(this.textoMetodo(n.metodo))}</b></div>
      ${n.nota ? `<div class="f"><span>Nota</span><span>${esc(n.nota)}</span></div>` : ''}
      <hr><b>Se aplicó a</b><table>${filas}${n.sobrante > 0 ? `<tr><td>A saldo a favor</td><td class="d">${dinero(n.sobrante)}</td><td></td></tr>` : ''}</table><hr>
      <div class="f"><span>Debe en total</span><b>${dinero(n.debe)}</b></div>
      ${n.a_favor > 0 ? `<div class="f"><span>Saldo a favor</span><b>${dinero(n.a_favor)}</b></div>` : ''}
      <div class="f"><span>Atendió</span><span>${esc(n.atendio)}</span></div>
      <p style="text-align:center;margin-top:10px">¡Gracias!</p>
      <script>window.onload=function(){window.print()}</script></body></html>`;
    const v = window.open('', '_blank', 'width=420,height=640');
    if (!v) {
      this.avisos.fallo('El navegador bloqueó la ventana para imprimir: permite ventanas emergentes en esta página.');
      return;
    }
    v.document.write(html);
    v.document.close();
  }
}
