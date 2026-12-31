import { Component, DestroyRef, inject, input, model, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { Subject, debounceTime, distinctUntilChanged, of, switchMap } from 'rxjs';
import { Cliente } from '../core/models/taller.model';
import { ApiService } from '../core/services/api.service';

/** Quién recomendó al cliente: otro cliente del taller (id) o solo un nombre escrito. */
export interface Recomendacion {
  referido_por_id: number | null;
  referido_por_nombre: string | null;
  /** Para mostrar el nombre del cliente elegido. */
  nombre?: string;
}

export const SIN_RECOMENDACION: Recomendacion = { referido_por_id: null, referido_por_nombre: null };

/**
 * Campo "¿Quién lo recomendó?": se busca entre los clientes (lista igual que las de los filtros);
 * si no está dado de alta, se queda lo escrito como nombre.
 */
@Component({
  selector: 'app-quien-recomendo',
  imports: [FormsModule],
  template: `
    <div class="form-field combo-recomendo">
      <label [for]="idCampo()">¿Quién lo recomendó?</label>
      @if (valor().referido_por_id) {
        <div class="elegido">
          <span>{{ valor().nombre }}</span>
          <button type="button" class="enlace" (click)="quitar()">Cambiar</button>
        </div>
      } @else {
        <input [id]="idCampo()" autocomplete="off" placeholder="Busca un cliente o escribe un nombre"
               [ngModel]="valor().referido_por_nombre ?? ''" (ngModelChange)="escribir($event)"
               (focus)="abierta.set(true)" (blur)="abierta.set(false)" (keydown)="tecla($event)" />
        @if (abierta() && resultados().length) {
          <div class="select-buscable panel-recomendo" role="listbox">
            <div class="select-buscable-lista">
              @for (c of resultados(); track c.id; let i = $index) {
                <div class="select-buscable-item" role="option" [class.marcado]="i === marcado()" [attr.aria-selected]="i === marcado()"
                     (mousedown)="$event.preventDefault(); elegir(c)">
                  {{ c.nombre }} {{ c.apellido }} <small class="tenue">{{ c.telefono }}</small>
                </div>
              }
            </div>
          </div>
        }
        @if (valor().referido_por_nombre) {
          <small class="ayuda">No es cliente: se guarda solo el nombre.</small>
        }
      }
    </div>
  `,
  styles: `
    .combo-recomendo { position: relative; }
    .panel-recomendo { position: absolute; top: 100%; left: 0; right: 0; z-index: 20; margin-top: 0.25rem; }
    .elegido { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; padding: 0.5rem 0.7rem;
      border: 1px solid var(--color-border); border-radius: var(--radius-sm); background: var(--color-surface-2); font-weight: 600; }
  `,
})
export class QuienRecomendo {
  private readonly api = inject(ApiService);
  private readonly destroyRef = inject(DestroyRef);

  readonly valor = model<Recomendacion>({ ...SIN_RECOMENDACION });
  /** El propio cliente que se edita: no se puede recomendar a sí mismo. */
  readonly excluir = input<number | null>(null);
  readonly idCampo = input('referido_por');

  readonly abierta = signal(false);
  readonly resultados = signal<Cliente[]>([]);
  readonly marcado = signal(0);
  private readonly busqueda = new Subject<string>();

  constructor() {
    this.busqueda
      .pipe(
        debounceTime(250),
        distinctUntilChanged(),
        switchMap((q) => (q.trim().length < 2 ? of({ data: [] as Cliente[] }) : this.api.get<{ data: Cliente[] }>('clientes', { buscar: q.trim(), por_pagina: 8 }))),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe({ next: (r) => { this.resultados.set(r.data.filter((c) => c.id !== this.excluir())); this.marcado.set(0); }, error: () => this.resultados.set([]) });
  }

  escribir(texto: string): void {
    this.valor.set({ referido_por_id: null, referido_por_nombre: texto || null });
    this.abierta.set(true);
    this.busqueda.next(texto);
  }

  elegir(c: Cliente): void {
    this.valor.set({ referido_por_id: c.id, referido_por_nombre: null, nombre: [c.nombre, c.apellido].filter(Boolean).join(' ') });
    this.abierta.set(false);
    this.resultados.set([]);
  }

  quitar(): void {
    this.valor.set({ ...SIN_RECOMENDACION });
    this.busqueda.next('');
  }

  tecla(e: KeyboardEvent): void {
    const lista = this.resultados();
    if (!this.abierta() || !lista.length) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      this.marcado.set(Math.min(Math.max(this.marcado() + (e.key === 'ArrowDown' ? 1 : -1), 0), lista.length - 1));
    } else if (e.key === 'Enter') {
      e.preventDefault();
      this.elegir(lista[this.marcado()]);
    } else if (e.key === 'Escape') {
      e.stopPropagation();
      this.abierta.set(false);
    }
  }
}
