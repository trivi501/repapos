import { Component, ElementRef, OnInit, afterNextRender, input, output, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ContrasenaNueva } from '../core/models/taller.model';

export const PREGUNTA_RESTABLECER = (quien: string) =>
  `Se le pondrá una contraseña nueva al azar a ${quien}. La actual dejará de servir y se cerrarán sus sesiones abiertas.`;

/** Muestra la contraseña recién puesta (solo se ve esta vez) para copiarla o mandarla por WhatsApp. */
@Component({
  selector: 'app-contrasena-nueva',
  imports: [FormsModule],
  styles: `
    .recuadro-clave { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap; margin: 0.75rem 0 1rem; padding: 0.75rem 1rem;
      border: 1px solid var(--color-border); border-radius: var(--radius); }
    .recuadro-clave code { font-size: 1.25rem; user-select: all; overflow-wrap: anywhere; }
  `,
  template: `
    <div class="modal-backdrop dialogo-fondo no-imprimir">
      <div class="modal modal-dialogo" role="dialog" aria-modal="true" aria-labelledby="clave-titulo" (keydown.escape)="cerrar.emit()">
        <div class="modal-header"><h2 id="clave-titulo">Contraseña nueva de {{ datos().nombre }}</h2></div>
        <p class="ayuda">Entra con {{ datos().acceso }}. Cópiala o mándala ahora: al cerrar ya no se vuelve a mostrar.</p>
        <div class="recuadro-clave">
          <code>{{ datos().password }}</code>
          <button #copiarBoton class="btn btn-secondary btn-sm" type="button" (click)="copiar()">{{ copiada() ? 'Copiada' : 'Copiar' }}</button>
        </div>
        <div class="form-field">
          <label for="clave-numero">WhatsApp de {{ datos().nombre }}</label>
          <input id="clave-numero" type="tel" inputmode="tel" autocomplete="off" placeholder="10 dígitos" [(ngModel)]="numero" />
          <span class="ayuda">Si lo dejas vacío, eliges el contacto en WhatsApp.</span>
        </div>
        <div class="modal-actions">
          <button class="btn btn-secondary" type="button" (click)="cerrar.emit()">Cerrar</button>
          <button class="btn btn-whatsapp" type="button" (click)="enviar()">Enviar por WhatsApp</button>
        </div>
      </div>
    </div>
  `,
})
export class ContrasenaNuevaDialogo implements OnInit {
  readonly datos = input.required<ContrasenaNueva>();
  readonly cerrar = output<void>();
  readonly copiada = signal(false);
  private readonly boton = viewChild<ElementRef<HTMLButtonElement>>('copiarBoton');
  numero = '';

  constructor() {
    afterNextRender(() => this.boton()?.nativeElement.focus());
  }

  ngOnInit(): void {
    this.numero = this.datos().numero ?? '';
  }

  async copiar(): Promise<void> {
    try {
      await navigator.clipboard.writeText(this.datos().password);
      this.copiada.set(true);
    } catch {
      // sin permiso para copiar: un toque en la contraseña la selecciona completa
    }
  }

  /** Siempre abre WhatsApp, aunque el envío directo esté activo: así la contraseña no queda guardada en los chats del sistema. */
  enviar(): void {
    const n = this.numero.replace(/\D/g, '');
    window.open(`https://wa.me/${n.length === 10 ? '52' + n : n}?text=${encodeURIComponent(this.datos().texto)}`, '_blank', 'noopener');
  }
}
