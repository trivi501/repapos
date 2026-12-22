import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { AppIcono } from '../icono';

interface Lugar {
  id: number;
  nombre: string;
  es_almacen: boolean;
  hay: number;
  /** Piezas que se van a traer de ahí. */
  traer: number;
}

/**
 * "¿Dónde hay?": en qué otras sucursales y almacenes hay piezas de un producto que aquí falta,
 * con un botón para traerlas a esta sucursal (queda como traspaso en el kárdex de las dos).
 * Se usa en Inventario, en el punto de venta y al agregar refacciones a una reparación.
 */
@Component({
  selector: 'app-donde-hay',
  imports: [FormsModule, AppIcono],
  template: `
    <div class="modal-backdrop" (click)="$event.target === $event.currentTarget ? cerrar.emit() : null">
      <div class="modal donde-hay" role="dialog" aria-modal="true" aria-labelledby="titulo-donde-hay" (keydown.escape)="cerrar.emit()">
        <div class="modal-header">
          <div>
            <h2 id="titulo-donde-hay">¿Dónde hay?</h2>
            <span class="tenue">{{ producto().nombre }} · aquí en {{ auth.sucursalActual()?.nombre }} hay {{ hayAqui() }}</span>
          </div>
          <button class="icono-btn" type="button" (click)="cerrar.emit()" aria-label="Cerrar"><app-icono n="x" /></button>
        </div>
        @if (lugares(); as ls) {
          @if (ls.length) {
            <ul class="lugares">
              @for (l of ls; track l.id) {
                <li>
                  <span class="lugar">
                    <app-icono [n]="l.es_almacen ? 'box' : 'building-store'" />
                    <strong>{{ l.nombre }}</strong>
                    @if (l.es_almacen) { <span class="badge badge-indigo">Almacén</span> }
                  </span>
                  <span class="cuantas"><strong>{{ l.hay }}</strong> {{ l.hay === 1 ? 'pieza' : 'piezas' }}</span>
                  @if (puedeTraer) {
                    <span class="traer">
                      <input type="number" min="1" [max]="l.hay" [(ngModel)]="l.traer" [attr.aria-label]="'Piezas a traer de ' + l.nombre" />
                      <button class="btn btn-primary btn-sm" type="button" [disabled]="trayendo() || l.traer < 1 || l.traer > l.hay" (click)="traer(l)">Traer</button>
                    </span>
                  }
                </li>
              }
            </ul>
            @if (!puedeTraer) {
              <p class="ayuda">Pide a quien maneja el inventario que te las traspase a esta sucursal.</p>
            } @else {
              <p class="ayuda">«Traer» pasa las piezas a esta sucursal ahora mismo y queda como traspaso en el kárdex.</p>
            }
          } @else {
            <div class="empty-state">No hay piezas en ninguna otra sucursal ni almacén.</div>
          }
        } @else {
          <p class="tenue">Buscando…</p>
        }
        <div class="modal-actions">
          <button class="btn btn-secondary" type="button" (click)="cerrar.emit()">Cerrar</button>
        </div>
      </div>
    </div>
  `,
  styles: `
    .donde-hay { max-width: 34rem; }
    .lugares { list-style: none; margin: 0 0 .75rem; padding: 0; display: grid; gap: .5rem; }
    .lugares li { display: flex; align-items: center; gap: .75rem; flex-wrap: wrap; padding: .6rem .75rem; border: 1px solid var(--borde, #e5e7eb); border-radius: .6rem; }
    .lugar { display: inline-flex; align-items: center; gap: .4rem; flex: 1 1 10rem; }
    .cuantas { white-space: nowrap; }
    .traer { display: inline-flex; gap: .4rem; align-items: center; }
    .traer input { width: 4.5rem; }
  `,
})
export class DondeHay implements OnInit {
  readonly auth = inject(AuthService);
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);

  readonly producto = input.required<{ id: number; nombre: string }>();
  /** Lo que hay en esta sucursal. */
  readonly hay = input(0);
  /** Las piezas que se necesitan aquí (para proponer cuántas traer). */
  readonly necesita = input(1);
  readonly cerrar = output<void>();
  /** Se trajeron piezas: avisa cuántas hay ahora aquí. */
  readonly traido = output<number>();

  readonly lugares = signal<Lugar[] | null>(null);
  readonly hayAqui = signal(0);
  readonly trayendo = signal(false);
  readonly puedeTraer = this.auth.tienePermiso('inventario.movimiento');

  ngOnInit(): void {
    this.hayAqui.set(this.hay());
    this.cargar();
  }

  private cargar(): void {
    this.api.get<{ lugares: Omit<Lugar, 'traer'>[] }>(`inventario/${this.producto().id}/donde-hay`).subscribe({
      next: (r) => {
        const faltan = Math.max(1, this.necesita() - this.hayAqui());
        this.lugares.set(r.lugares.map((l) => ({ ...l, traer: Math.min(faltan, l.hay) })));
      },
      error: (e: HttpErrorResponse) => {
        this.avisos.fallo(e);
        this.cerrar.emit();
      },
    });
  }

  traer(l: Lugar): void {
    this.trayendo.set(true);
    this.api.post<{ message: string; hay: number }>(`inventario/${this.producto().id}/traer`, { origen: l.id, piezas: l.traer }).subscribe({
      next: (r) => {
        this.trayendo.set(false);
        this.avisos.ok(r.message);
        this.hayAqui.set(r.hay);
        this.traido.emit(r.hay);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => {
        this.trayendo.set(false);
        this.avisos.fallo(e);
      },
    });
  }
}
