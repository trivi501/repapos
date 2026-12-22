import { TablaTarjetas } from '../../shared/tabla-tarjetas';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DialogoService } from '../../core/services/dialogo.service';

interface Sucursal {
  id: number;
  nombre: string;
  direccion: string;
  telefono: string;
  es_almacen: boolean;
}

@Component({
  selector: 'app-sucursales',
  imports: [TablaTarjetas, FormsModule, RouterLink],
  templateUrl: './sucursales.html',
  styles: `
    /* en pantalla ancha todo en una línea; en angosta se acomoda en dos */
    .fila-sucursal { flex-wrap: nowrap; }
    @media (max-width: 1280px) { .fila-sucursal { flex-wrap: wrap; max-width: 36rem; } }
    .chip-almacen {
      display: inline-flex; align-items: center; gap: 0.4rem; white-space: nowrap;
      padding: 0.4rem 0.7rem; border: 1px solid var(--color-border); border-radius: var(--radius);
      font-size: 0.85rem; cursor: pointer; color: var(--color-text-muted, inherit);
    }
    .chip-almacen.activo { border-color: var(--color-primary); color: var(--color-primary); font-weight: 600; }
    .chip-almacen input { margin: 0; }
  `,
})
export class Sucursales implements OnInit {
  private readonly dialogo = inject(DialogoService);
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  readonly auth = inject(AuthService);

  readonly sucursales = signal<Sucursal[]>([]);
  nueva = { nombre: '', direccion: '', telefono: '', es_almacen: false };

  ngOnInit(): void {
    this.cargar();
  }

  private cargar(): void {
    this.api.get<Sucursal[]>('sucursales').subscribe({
      next: (s) => this.sucursales.set(s),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  /** El selector de sucursal del menú también debe enterarse del cambio. */
  private alTerminar(mensaje: string): void {
    this.avisos.ok(mensaje);
    this.auth.refrescar().subscribe();
    this.cargar();
  }

  crear(): void {
    this.api.post<{ message: string }>('sucursales', this.nueva).subscribe({
      next: (r) => {
        this.nueva = { nombre: '', direccion: '', telefono: '', es_almacen: false };
        this.alTerminar(r.message);
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  guardar(s: Sucursal): void {
    this.api.put<{ message: string }>(`sucursales/${s.id}`, s).subscribe({
      next: (r) => this.alTerminar(r.message),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  async eliminar(s: Sucursal): Promise<void> {
    if (!await this.dialogo.confirmar(`¿Eliminar la sucursal ${s.nombre}?`)) return;
    this.api.delete(`sucursales/${s.id}`).subscribe({
      next: () => this.alTerminar('Sucursal eliminada.'),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }
}
