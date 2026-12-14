import { ChangeDetectionStrategy, Component, ElementRef, effect, inject, input } from '@angular/core';
import { ICONOS } from './iconos';

/**
 * Ícono de línea: <app-icono n="printer" />. Toma el color y el tamaño del texto que lo rodea.
 * Los dibujos son constantes propias (iconos.ts), por eso se pintan directo y no pasan por el sanitizador.
 */
@Component({
  selector: 'app-icono',
  standalone: true,
  template: '',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { class: 'icono', 'aria-hidden': 'true' },
})
export class AppIcono {
  readonly n = input.required<string>();
  private readonly el = inject(ElementRef<HTMLElement>);

  constructor() {
    effect(() => {
      const cuerpo = ICONOS[this.n()] ?? '';
      this.el.nativeElement.innerHTML =
        `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">${cuerpo}</svg>`;
    });
  }
}
