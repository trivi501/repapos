import { KeyValuePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { Observable } from 'rxjs';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DineroPipe, FechaPipe, dinero } from '../../shared/ui';
import { Venta, metodoTexto } from './ventas';
import { DialogoService } from '../../core/services/dialogo.service';

@Component({
  selector: 'app-venta-detalle',
  imports: [FormsModule, KeyValuePipe, RouterLink, DineroPipe, FechaPipe],
  templateUrl: './venta-detalle.html',
  styles: `td, th { padding-inline: 0.6rem; } td:first-child { max-width: 20rem; white-space: normal; } @media (max-width: 1400px) { td:first-child { max-width: 9.5rem; } } td .input-corto { width: 4rem; }`,
})
export class VentaDetalle implements OnInit {
  private readonly dialogo = inject(DialogoService);
  readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly route = inject(ActivatedRoute);
  readonly auth = inject(AuthService);

  readonly venta = signal<Venta | null>(null);
  readonly activa = computed(() => this.venta()?.estatus !== 'CANCELADA');
  readonly puedeDevolver = computed(() => (this.venta()?.detalles ?? []).some((d) => d.cantidad - d.devuelto > 0));
  /** Productos propios vendidos sin costo capturado (altas exprés): inflan la ganancia. */
  readonly sinCosto = computed(() =>
    (this.venta()?.detalles ?? []).filter((d) => d.costo !== undefined && Number(d.costo) === 0 && !d.local_origen).map((d) => d.nombre).join(', '),
  );
  readonly metodoTexto = metodoTexto;

  piezas: Record<number, number> = {};
  destino = 'efectivo';
  nota = '';
  montoAbono: number | null = null;
  metodoAbono = 'EFECTIVO';

  private get id(): number {
    return Number(this.route.snapshot.paramMap.get('id'));
  }

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.get<Venta>(`ventas/${this.id}`).subscribe({
      next: (v) => {
        this.venta.set(v);
        this.piezas = {};
        this.montoAbono = v.saldo > 0 ? v.saldo : null;
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  private ejecutar(peticion: Observable<{ message: string }>): void {
    peticion.subscribe({
      next: (r) => {
        this.avisos.ok(r.message);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  async devolver(): Promise<void> {
    if (!Object.values(this.piezas).some((n) => n > 0)) {
      this.avisos.fallo('Indica cuántas piezas regresa.');
      return;
    }
    if (!await this.dialogo.confirmar('¿Registrar la devolución? Las piezas propias regresan al inventario; las de otro local, a su local.')) return;
    this.ejecutar(this.api.post(`ventas/${this.id}/devolver`, { piezas: this.piezas, destino: this.destino, nota: this.nota }));
  }

  abonar(): void {
    this.ejecutar(this.api.post(`ventas/${this.id}/abonar`, { monto: this.montoAbono, metodo: this.metodoAbono }));
  }

  async cancelar(): Promise<void> {
    const v = this.venta()!;
    const dinero_ = Number(v.pagado) > 0 ? ` y se restan ${dinero(v.pagado)} de la caja de hoy` : '';
    if (!await this.dialogo.confirmar(`¿Cancelar la venta ${v.folio}? Las piezas propias regresan al inventario${dinero_}.`)) return;
    this.ejecutar(this.api.post(`ventas/${this.id}/cancelar`));
  }
}
