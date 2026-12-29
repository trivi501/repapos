import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DineroPipe, fechaISO } from '../../shared/ui';

interface Cuenta {
  vendido: number;
  costo: number;
  ganancia: number;
  /** Trabajos o ventas a los que les falta el costo: inflan la ganancia. */
  sin_costo: number;
}

type Tipo = 'ventas' | 'reparaciones' | 'telefonos';

interface Parte extends Cuenta {
  tipo: Tipo;
  cantidad: number;
}

interface GananciaSucursal extends Cuenta {
  id: number;
  nombre: string;
  partes: Parte[];
}

interface Datos {
  desde: string;
  hasta: string;
  sucursales: GananciaSucursal[];
  total: Cuenta;
}

type Periodo = 'hoy' | 'semana' | 'mes' | 'anterior' | 'fechas';

/** Cuánto dejó cada sucursal del taller. Solo el administrador (el servidor también lo revisa). */
@Component({
  selector: 'app-ganancias',
  imports: [FormsModule, DineroPipe],
  templateUrl: './ganancias.html',
  styles: `
    :host { display: block; max-width: 46rem; }
    .periodo, .fechas { display: flex; flex-wrap: wrap; align-items: center; gap: 0.6rem; }
    .periodo { margin-bottom: 1rem; }
    .segmentado { flex-wrap: wrap; }
    .fechas input { padding: 0.5rem 0.7rem; border: 1px solid var(--color-border-strong); border-radius: var(--radius-sm); background: var(--color-surface-2); color: var(--color-text); font: inherit; font-size: 0.88rem; }
    .lista { padding: 0; overflow: hidden; }
    .local { padding: 0.9rem 1rem; }
    .local + .local { border-top: 1px solid var(--color-border); }
    .linea { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; }
    .linea h2 { margin: 0; min-width: 0; font-size: 1.05rem; overflow-wrap: anywhere; }
    .monto { flex: none; font-size: 1.3rem; font-weight: 700; font-variant-numeric: tabular-nums; }
    .local p { margin: 0.15rem 0 0; font-size: 0.9rem; }
    .total { background: var(--color-surface-2); font-weight: 600; }
    summary { width: fit-content; padding: 0.35rem 0; font-size: 0.88rem; cursor: pointer; }
    td, th { padding: 0.4rem 0.5rem; font-size: 0.85rem; font-variant-numeric: tabular-nums; }
  `,
})
export class Ganancias implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);

  readonly periodos: { valor: Periodo; texto: string }[] = [
    { valor: 'hoy', texto: 'Hoy' },
    { valor: 'semana', texto: '7 días' },
    { valor: 'mes', texto: 'Este mes' },
    { valor: 'anterior', texto: 'Mes pasado' },
    { valor: 'fechas', texto: 'Elegir fechas' },
  ];
  readonly nombres: Record<Tipo, string> = { ventas: 'Ventas', reparaciones: 'Reparaciones', telefonos: 'Teléfonos' };

  readonly periodo = signal<Periodo>('mes');
  readonly datos = signal<Datos | null>(null);
  readonly cargando = signal(false);

  desde = '';
  hasta = '';

  ngOnInit(): void {
    this.elegir('mes');
  }

  elegir(periodo: Periodo): void {
    this.periodo.set(periodo);
    if (periodo === 'fechas') return; // se espera a que toque Ver
    const h = new Date();
    const dia = (mes: number, d: number) => fechaISO(new Date(h.getFullYear(), h.getMonth() + mes, d));
    [this.desde, this.hasta] = {
      hoy: [dia(0, h.getDate()), dia(0, h.getDate())],
      semana: [dia(0, h.getDate() - 6), dia(0, h.getDate())],
      mes: [dia(0, 1), dia(0, h.getDate())],
      anterior: [dia(-1, 1), dia(0, 0)],
    }[periodo];
    this.cargar();
  }

  cargar(): void {
    this.cargando.set(true);
    const pedido = `${this.desde} ${this.hasta}`;
    this.api.get<Datos>('ganancias/sucursales', { desde: this.desde, hasta: this.hasta }).subscribe({
      next: (d) => {
        // si ya eligió otro periodo, esta respuesta llegó tarde
        if (pedido !== `${this.desde} ${this.hasta}` && this.periodo() !== 'fechas') return;
        this.cargando.set(false);
        this.datos.set(d);
      },
      error: (e: HttpErrorResponse) => {
        this.cargando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  avisoSinCosto(s: GananciaSucursal): string {
    const uno: Record<Tipo, string> = { ventas: 'venta', reparaciones: 'reparación', telefonos: 'teléfono' };
    const partes = s.partes.filter((p) => p.sin_costo).map((p) => `${p.sin_costo} ${p.sin_costo === 1 ? uno[p.tipo] : this.nombres[p.tipo].toLowerCase()}`);
    return `Falta el costo en ${partes.join(', ')}: la ganancia real es menor.`;
  }
}
