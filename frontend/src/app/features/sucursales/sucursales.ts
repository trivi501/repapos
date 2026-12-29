import { HttpErrorResponse } from '@angular/common/http';
import { Component, Injector, OnInit, afterNextRender, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService, textoError } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DialogoService } from '../../core/services/dialogo.service';
import { AppIcono } from '../../shared/icono';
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
  imports: [AppIcono, FormsModule, RouterLink],
  templateUrl: './sucursales.html',
  styles: `
    .encabezado, .lista { max-width: 46rem; }
    .lista { list-style: none; margin: 0 0 1rem; padding: 0; overflow: hidden; }
    li + li { border-top: 1px solid var(--color-border); }
    .fila {
      display: flex; align-items: center; gap: 0.9rem; width: 100%; padding: 0.85rem 1rem;
      border: 0; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer;
    }
    .fila:hover:not(:disabled) { background: var(--sidebar-hover); }
    .fila:focus-visible { outline: 2px solid var(--color-primary); outline-offset: -2px; }
    .fila:disabled { cursor: default; }
    .icono-fila {
      display: grid; place-items: center; flex: none; width: 2.5rem; height: 2.5rem; border-radius: 10px;
      background: var(--ic-fondo, var(--tag-gris)); color: var(--ic, var(--color-text-muted)); font-size: 1.3rem;
    }
    .textos { flex: 1; min-width: 0; display: grid; gap: 0.1rem; }
    .nombre { display: flex; flex-wrap: wrap; align-items: center; gap: 0.25rem 0.5rem; font-weight: 700; overflow-wrap: anywhere; }
    .renglon { font-size: 0.9rem; color: var(--color-text-muted); overflow-wrap: anywhere; }
    .falta { color: var(--color-warning); }
    .editar { flex: none; font-size: 0.9rem; font-weight: 600; color: var(--ic); }
    summary { cursor: pointer; padding: 0.4rem 0; }
    details p { max-width: 65ch; margin: 0.4rem 0; }
    .eliminar { margin-right: auto; }
  `,
})
export class Sucursales implements OnInit {
  private readonly dialogo = inject(DialogoService);
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  readonly auth = inject(AuthService);

  readonly sucursales = signal<Sucursal[]>([]);
  /** Copia de la que se edita, o una nueva con id 0; null = ventana cerrada. */
  readonly editando = signal<Sucursal | null>(null);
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

  abrir(s: Sucursal | null): void {
    this.editando.set(s ? { ...s } : { id: 0, nombre: '', direccion: '', telefono: '', es_almacen: false });
    afterNextRender(() => document.getElementById('s_nombre')?.focus(), { injector: this.injector });
  }

  async guardar(): Promise<void> {
    const e = this.editando();
    if (!e || this.guardando()) return;
    const otra = e.id ? null : sucursalParecida(e, this.sucursales());
    if (otra && !await this.dialogo.confirmar(
      `Ya tienes "${otra.nombre}", que parece la misma. Si solo quieres corregirla, cancela y tócala en la lista.`,
      { titulo: '¿Es otra sucursal?', aceptar: 'Sí, es otra', cancelar: 'Cancelar' },
    )) return;
    this.guardando.set(true);
    const peticion = e.id ? this.api.put<{ message: string }>(`sucursales/${e.id}`, e) : this.api.post<{ message: string }>('sucursales', e);
    peticion.subscribe({
      next: (r) => {
        this.guardando.set(false);
        this.editando.set(null);
        this.alTerminar(r.message);
      },
      error: (x: HttpErrorResponse) => {
        this.guardando.set(false);
        void this.dialogo.alerta(textoError(x, 'No se pudo guardar la sucursal.'));
      },
    });
  }

  async eliminar(s: Sucursal): Promise<void> {
    if (!await this.dialogo.confirmar(`¿Eliminar la sucursal ${s.nombre}?`)) return;
    this.api.delete(`sucursales/${s.id}`).subscribe({
      next: () => {
        this.editando.set(null);
        this.alTerminar('Sucursal eliminada.');
      },
      error: (e: HttpErrorResponse) => void this.dialogo.alerta(textoError(e, 'No se pudo eliminar la sucursal.')),
    });
  }
}
