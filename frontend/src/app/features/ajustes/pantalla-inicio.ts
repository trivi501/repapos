import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { Usuario } from '../../core/models/auth.model';
import { PANTALLAS_INICIO } from '../../core/models/pantallas-inicio';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { AppIcono } from '../../shared/icono';

/** Cada usuario elige qué pantalla ve primero al entrar; se guarda al tocarla. */
@Component({
  selector: 'app-pantalla-inicio',
  imports: [AppIcono],
  template: `
    <div class="encabezado"><h1>¿Qué quieres ver primero?</h1></div>
    <p class="tenue">Es la pantalla que se abre al iniciar sesión y al tocar el logo. Solo cambia para ti: cada usuario elige la suya.</p>
    <div class="opciones" role="radiogroup" aria-label="Pantalla de inicio">
      <button type="button" role="radio" class="opcion" [class.elegida]="!elegida()" [attr.aria-checked]="!elegida()" [disabled]="guardando()" (click)="elegir(null)">
        <app-icono n="adjustments-horizontal" class="ic-gris" />
        <span><strong>Automática</strong><small>Según lo que puedes ver</small></span>
        @if (!elegida()) { <app-icono n="check" class="marca" /> }
      </button>
      @for (p of pantallas(); track p.ruta) {
        <button type="button" role="radio" class="opcion" [class.elegida]="elegida() === p.ruta" [attr.aria-checked]="elegida() === p.ruta" [disabled]="guardando()" (click)="elegir(p.ruta)">
          <app-icono [n]="p.icono" [class]="'ic-' + p.color" />
          <span><strong>{{ p.etiqueta }}</strong><small>{{ p.descripcion }}</small></span>
          @if (elegida() === p.ruta) { <app-icono n="check" class="marca" /> }
        </button>
      }
    </div>
  `,
  styles: `
    .opciones { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 250px), 1fr)); gap: 0.75rem; margin-top: 1rem; }
    .opcion { display: flex; align-items: center; gap: 0.8rem; min-height: 4.25rem; padding: 0.8rem 1rem; text-align: left; font: inherit; color: var(--color-text); background: var(--color-surface); border: 1px solid var(--color-border-strong); border-radius: var(--radius); cursor: pointer; }
    .opcion:hover { background: var(--color-surface-hover); }
    .opcion.elegida { border-color: var(--color-accent); box-shadow: inset 0 0 0 1px var(--color-accent); background: var(--tint-primary); }
    .opcion span { flex: 1; min-width: 0; }
    .opcion small { display: block; color: var(--color-text-muted); }
    .opcion app-icono { flex: none; font-size: 1.4rem; color: var(--ic, var(--color-accent)); }
  `,
})
export class PantallaInicio {
  private readonly api = inject(ApiService);
  private readonly auth = inject(AuthService);
  private readonly avisos = inject(AvisosService);

  readonly guardando = signal(false);
  readonly pantallas = computed(() => PANTALLAS_INICIO.filter((p) => this.auth.tieneAlgunPermiso(p.permisos)));
  /** Si ya no puede ver la que eligió, cuenta como automática (es lo que pasa al entrar). */
  readonly elegida = computed(() => this.pantallas().find((p) => p.ruta === this.auth.usuarioActual()?.pantalla_inicial)?.ruta ?? null);

  elegir(pantalla: string | null): void {
    this.guardando.set(true);
    this.api.put<{ message: string; user: Usuario }>('perfil/pantalla-inicial', { pantalla }).subscribe({
      next: (r) => {
        this.guardando.set(false);
        this.auth.actualizarUsuario(r.user);
        this.avisos.ok(r.message);
      },
      error: (e: HttpErrorResponse) => {
        this.guardando.set(false);
        this.avisos.fallo(e);
      },
    });
  }
}
