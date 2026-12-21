import { Directive, ElementRef, effect, inject, input } from '@angular/core';

/** Algo que falta o está mal; `campo` es el id del control que hay que corregir (si se conoce). */
export interface ErrorCampo {
  texto: string;
  campo?: string;
}

/** Lleva la vista y el cursor a un campo (o a un aviso con tabindex="-1"). */
export function irAlCampo(id: string): void {
  const el = document.getElementById(id);
  if (!el) return;
  const suave = !matchMedia('(prefers-reduced-motion: reduce)').matches;
  el.focus({ preventScroll: true });
  el.scrollIntoView({ behavior: suave ? 'smooth' : 'auto', block: 'center' });
}

/**
 * Marca en el formulario los campos con error: borde rojo, el texto debajo del campo y el aviso para lectores de pantalla.
 *
 *   <form [erroresCampo]="errores()">
 */
@Directive({ selector: '[erroresCampo]', standalone: true })
export class ErroresCampo {
  private readonly el = inject<ElementRef<HTMLElement>>(ElementRef);
  readonly erroresCampo = input<ErrorCampo[]>([]);
  private limpiar: (() => void)[] = [];

  constructor() {
    effect(() => {
      const errores = this.erroresCampo();
      this.limpiar.forEach((f) => f());
      this.limpiar = [];
      for (const e of errores) {
        const control = e.campo ? this.el.nativeElement.querySelector<HTMLElement>('#' + CSS.escape(e.campo)) : null;
        if (!control || control.hasAttribute('aria-invalid')) continue;
        const nota = document.createElement('span');
        nota.className = 'form-error';
        nota.id = `error-${e.campo}`;
        nota.textContent = e.texto;
        (control.closest('.form-field') ?? control.parentElement)?.append(nota);
        control.setAttribute('aria-invalid', 'true');
        // conserva la ayuda que ya describía al campo
        const ayuda = control.getAttribute('aria-describedby');
        control.setAttribute('aria-describedby', [nota.id, ayuda].filter(Boolean).join(' '));
        this.limpiar.push(() => {
          nota.remove();
          control.removeAttribute('aria-invalid');
          if (ayuda) control.setAttribute('aria-describedby', ayuda);
          else control.removeAttribute('aria-describedby');
        });
      }
    });
  }
}
