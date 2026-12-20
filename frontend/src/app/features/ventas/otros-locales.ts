import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Observable } from 'rxjs';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DialogoService } from '../../core/services/dialogo.service';
import { TablaTarjetas } from '../../shared/tabla-tarjetas';
import { DineroPipe, FechaPipe, dinero, fechaISO } from '../../shared/ui';

interface Renglon {
  id: number;
  venta_id: number;
  folio: number;
  fecha: string;
  cancelada: boolean;
  nombre: string;
  piezas: number;
  costo: number;
  debe: number;
  pagado_at: string | null;
  de_caja: boolean;
  /** Cobrado y ganancia solo los recibe el dueño. */
  cobrado?: number;
  ganancia?: number;
}

interface Local {
  local: string;
  debe: number;
  productos: Renglon[];
}

interface Datos {
  desde: string;
  hasta: string;
  locales: Local[];
  resumen: { costo: number; debe: number; cobrado?: number; ganancia?: number };
}

/** Productos vendidos que se consiguieron en otro local: qué se debe, pagarlo y cuánto quedó. */
@Component({
  selector: 'app-otros-locales',
  imports: [TablaTarjetas, FormsModule, RouterLink, DineroPipe, FechaPipe],
  templateUrl: './otros-locales.html',
})
export class OtrosLocales implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly dialogo = inject(DialogoService);
  readonly auth = inject(AuthService);

  readonly datos = signal<Datos | null>(null);
  readonly pendientes = signal(true);
  readonly ocupado = signal(false);

  desde = fechaISO(new Date(new Date().getFullYear(), new Date().getMonth(), 1));
  hasta = fechaISO();

  ngOnInit(): void {
    this.ver(true);
  }

  ver(pendientes: boolean): void {
    this.pendientes.set(pendientes);
    this.api.get<Datos>('ventas/otros-locales', { desde: this.desde, hasta: this.hasta, pendientes }).subscribe({
      next: (d) => this.datos.set(d),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  async liquidar(l: Local, productos: Renglon[], forma: 'caja' | 'otro'): Promise<void> {
    const deben = productos.filter((p) => p.debe !== 0);
    const monto = Math.round(deben.reduce((s, p) => s + p.debe, 0) * 100) / 100;
    const pregunta =
      monto < 0
        ? `¿${l.local} ya te regresó ${dinero(-monto)}?`
        : `¿Registrar el pago de ${dinero(monto)} a ${l.local}${forma === 'caja' ? ' con dinero de la caja' : ', sin tocar la caja'}?`;
    if (!(await this.dialogo.confirmar(pregunta))) return;
    this.ejecutar(this.api.post('ventas/otros-locales/liquidar', { ids: deben.map((p) => p.id), forma }));
  }

  async deshacer(p: Renglon): Promise<void> {
    if (!(await this.dialogo.confirmar(`¿Marcar ${p.nombre} como no pagado?`))) return;
    this.ejecutar(this.api.post(`ventas/otros-locales/${p.id}/deshacer`, {}));
  }

  private ejecutar(peticion: Observable<{ message: string }>): void {
    this.ocupado.set(true);
    peticion.subscribe({
      next: (r) => {
        this.ocupado.set(false);
        this.avisos.ok(r.message);
        this.ver(this.pendientes());
      },
      error: (e: HttpErrorResponse) => {
        this.ocupado.set(false);
        this.avisos.fallo(e);
      },
    });
  }
}
