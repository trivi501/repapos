import { Directive, ElementRef, OnDestroy, inject, input, output } from '@angular/core';

/**
 * Busca solo mientras se escribe: avisa (buscar) cuando la persona deja de teclear un momento,
 * sin tener que presionar Enter. Con Enter se sigue buscando al instante (y se cancela el pendiente).
 *
 *   <input buscarAlEscribir (buscar)="filtrar()" (keyup.enter)="filtrar()" />
 */
@Directive({
  selector: 'input[buscarAlEscribir]',
  standalone: true,
  host: {
    '(input)': 'programar()',
    '(keydown.enter)': 'cancelar()',
    '(search)': 'alLimpiar()',
  },
})
export class BuscarAlEscribir implements OnDestroy {
  private readonly el = inject<ElementRef<HTMLInputElement>>(ElementRef);
  /** Milisegundos de pausa antes de buscar. */
  readonly espera = input(350);
  readonly buscar = output<string>();
  private pendiente: ReturnType<typeof setTimeout> | null = null;

  programar(): void {
    this.cancelar();
    this.pendiente = setTimeout(() => {
      this.pendiente = null;
      this.buscar.emit(this.el.nativeElement.value);
    }, this.espera());
  }

  /** La "x" del buscador deja el campo vacío: se busca todo de nuevo sin esperar. */
  alLimpiar(): void {
    if (this.el.nativeElement.value === '') {
      this.cancelar();
      this.buscar.emit('');
    }
  }

  cancelar(): void {
    if (this.pendiente) {
      clearTimeout(this.pendiente);
      this.pendiente = null;
    }
  }

  ngOnDestroy(): void {
    this.cancelar();
  }
}
