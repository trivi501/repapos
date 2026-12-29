import { HttpErrorResponse } from '@angular/common/http';
import { Component, Injector, OnInit, afterNextRender, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DialogoService } from '../../core/services/dialogo.service';
import { sucursalParecida } from './parecida';

interface Sucursal {
  id: number;
  nombre: string;
  direccion: string;
  telefono: string;
  es_almacen: boolean;
}

@Component({
  selector: 'app-sucursales',
  imports: [FormsModule, RouterLink],
  templateUrl: './sucursales.html',
  styles: `
    .sucursal { margin-bottom: 1rem; }
    .campos { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 2fr) minmax(0, 1fr); gap: 0 1rem; }
    .acciones { display: flex; justify-content: flex-end; gap: 0.6rem; margin-top: 1rem; }
    @media (max-width: 760px) { .campos { grid-template-columns: minmax(0, 1fr); } }
  `,
})
export class Sucursales implements OnInit {
  private readonly dialogo = inject(DialogoService);
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  readonly auth = inject(AuthService);

  readonly sucursales = signal<Sucursal[]>([]);
  /** La que se está agregando; null = formulario cerrado. */
  readonly nueva = signal<Omit<Sucursal, 'id'> | null>(null);
  readonly guardando = signal(false);
  readonly puedeEditar = this.auth.tienePermiso('sucursales.editar');
  private readonly injector = inject(Injector);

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

  abrirNueva(): void {
    this.nueva.set({ nombre: '', direccion: '', telefono: '', es_almacen: false });
    afterNextRender(() => document.getElementById('s_nombre')?.focus(), { injector: this.injector });
  }

  async crear(): Promise<void> {
    const n = this.nueva();
    if (!n || this.guardando()) return;
    const otra = sucursalParecida(n, this.sucursales());
    if (otra && !await this.dialogo.confirmar(
      `Ya tienes "${otra.nombre}", que parece la misma. Si solo quieres corregirla, cancela y cámbiala en su cuadro.`,
      { titulo: '¿Es otra sucursal?', aceptar: 'Sí, es otra', cancelar: 'Cancelar' },
    )) return;
    this.guardando.set(true);
    this.api.post<{ message: string }>('sucursales', n).subscribe({
      next: (r) => {
        this.guardando.set(false);
        this.nueva.set(null);
        this.alTerminar(r.message);
      },
      error: (e: HttpErrorResponse) => {
        this.guardando.set(false);
        this.avisos.fallo(e);
      },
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
