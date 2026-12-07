import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { AuthService } from '../../core/services/auth.service';
import { ApiService } from '../../core/services/api.service';
import { AvisosService } from '../../core/services/avisos.service';

interface Modulo {
  clave: string;
  nombre: string;
  descripcion: string;
  activo: boolean;
}

/** Elegir qué módulos usa el taller: los apagados desaparecen del menú (sus datos no se borran). */
@Component({
  selector: 'app-modulos',
  template: `
    <div class="encabezado"><h1>Módulos del sistema</h1></div>
    <div class="card contenido ancho-3xl">
      <p class="tenue">Activa solo lo que usa tu taller. Lo que apagues desaparece del menú para todos tus usuarios; la información no se borra y puedes volver a activarlo cuando quieras.</p>
      @for (m of modulos(); track m.clave) {
        <label class="check-linea modulo">
          <input type="checkbox" [checked]="m.activo" [disabled]="!puedeEditar || (m.clave === 'autocontestador' && !activo('inventario'))" (change)="cambiar(m, $any($event.target).checked)" />
          <span><strong>{{ m.nombre }}</strong><br /><small class="tenue">{{ m.descripcion }}</small></span>
        </label>
      }
      @if (puedeEditar) {
        <button class="btn btn-primary separado" type="button" [disabled]="guardando()" (click)="guardar()">Guardar</button>
      }
    </div>
  `,
  styles: `.modulo { align-items: flex-start; padding: 0.6rem 0; border-bottom: 1px solid var(--color-borde, #e5e7eb); } .modulo input { margin-top: 0.3rem; }`,
})
export class Modulos implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly auth = inject(AuthService);

  readonly modulos = signal<Modulo[]>([]);
  readonly guardando = signal(false);
  readonly puedeEditar = this.auth.tienePermiso('configuracion.editar');

  ngOnInit(): void {
    this.api.get<Modulo[]>('modulos').subscribe({ next: (m) => this.modulos.set(m), error: (e: HttpErrorResponse) => this.avisos.fallo(e) });
  }

  activo(clave: string): boolean {
    return this.modulos().some((m) => m.clave === clave && m.activo);
  }

  cambiar(m: Modulo, activo: boolean): void {
    this.modulos.update((lista) =>
      lista.map((x) => (x.clave === m.clave ? { ...x, activo } : m.clave === 'inventario' && !activo && x.clave === 'autocontestador' ? { ...x, activo: false } : x)),
    );
  }

  guardar(): void {
    this.guardando.set(true);
    const activos = this.modulos().filter((m) => m.activo).map((m) => m.clave);
    this.api.put<{ message: string }>('modulos', { activos }).subscribe({
      next: (r) => {
        this.guardando.set(false);
        this.avisos.ok(r.message);
        this.auth.refrescar().subscribe();   // el menú se actualiza sin volver a entrar
      },
      error: (e: HttpErrorResponse) => {
        this.guardando.set(false);
        this.avisos.fallo(e);
      },
    });
  }
}
