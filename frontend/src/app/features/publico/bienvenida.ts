import { Component, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { Usuario } from '../../core/models/auth.model';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AppIcono } from '../../shared/icono';

interface Comienzo {
  titulo: string;
  texto: string;
  icono: string;
  color: string;
  /** Pantalla que queda como la de inicio (Ajustes › Pantalla de inicio). */
  pantalla: string;
  /** A dónde se va ahora mismo. */
  destino: string;
  permiso: string;
}

const COMIENZOS: Comienzo[] = [
  { titulo: 'Recibir un equipo', texto: 'De un cliente tuyo: anotas la falla y el costo, y le das su comprobante.', icono: 'tool', color: 'naranja', pantalla: 'reparaciones', destino: '/reparaciones/crear', permiso: 'ordenes.crear' },
  { titulo: 'Vender en mostrador', texto: 'Fundas, cargadores, refacciones: cobras y sale el ticket.', icono: 'shopping-cart', color: 'verde', pantalla: 'ventas/nueva', destino: '/ventas/nueva', permiso: 'ventas.crear' },
  { titulo: 'Reparar para otros locales', texto: 'Los locatarios te mandan equipos y llevas la cuenta de lo que debe cada uno.', icono: 'building-store', color: 'azul', pantalla: 'telefonos', destino: '/telefonos', permiso: 'telefonos.ver' },
];

/** Lo primero que ve quien acaba de crear su cuenta: por dónde empezar. */
@Component({
  selector: 'app-bienvenida',
  imports: [AppIcono],
  template: `
    <div class="bienvenida">
      <h1>¿Qué quieres hacer primero?</h1>
      <p class="tenue">Lo que elijas será tu pantalla al entrar. Todo lo demás sigue en el menú y puedes cambiarla en Ajustes.</p>
      <div class="comienzos">
        @for (c of comienzos(); track c.destino) {
          <button type="button" class="comienzo" [disabled]="abriendo()" (click)="empezar(c)">
            <app-icono [n]="c.icono" [class]="'ic-' + c.color" />
            <span><strong>{{ c.titulo }}</strong><small>{{ c.texto }}</small></span>
            <app-icono n="chevron-right" class="flecha" />
          </button>
        }
      </div>
      <button type="button" class="btn btn-secondary" [disabled]="abriendo()" (click)="router.navigateByUrl('/dashboard')">Prefiero ver el sistema primero</button>
    </div>
  `,
  styles: `
    .bienvenida { max-width: 40rem; margin: clamp(0.5rem, 5vh, 3rem) auto 0; }
    h1 { margin: 0 0 0.4rem; text-wrap: balance; }
    .comienzos { display: grid; gap: 0.75rem; margin: 1.5rem 0; }
    .comienzo { display: flex; align-items: center; gap: 1rem; width: 100%; min-height: 5.25rem; padding: 1rem 1.15rem; text-align: left; font: inherit; color: var(--color-text); background: var(--color-surface); border: 1px solid var(--color-border-strong); border-radius: var(--radius); cursor: pointer; }
    .comienzo:hover { background: var(--color-surface-hover); border-color: var(--color-accent); }
    .comienzo span { flex: 1; min-width: 0; }
    .comienzo strong { font-size: 1.1rem; }
    .comienzo small { display: block; margin-top: 0.15rem; font-size: 0.9rem; color: var(--color-text-muted); }
    .comienzo app-icono { flex: none; font-size: 1.75rem; color: var(--ic, var(--color-accent)); }
    .comienzo .flecha { font-size: 1.1rem; color: var(--color-text-muted); }
    .bienvenida > .btn { min-height: 2.75rem; }
  `,
})
export class Bienvenida {
  private readonly api = inject(ApiService);
  private readonly auth = inject(AuthService);
  readonly router = inject(Router);

  readonly abriendo = signal(false);
  readonly comienzos = computed(() => COMIENZOS.filter((c) => this.auth.tienePermiso(c.permiso)));

  empezar(c: Comienzo): void {
    this.abriendo.set(true);
    this.api.put<{ user: Usuario }>('perfil/pantalla-inicial', { pantalla: c.pantalla }).subscribe({
      next: (r) => {
        this.auth.actualizarUsuario(r.user);
        this.router.navigateByUrl(c.destino);
      },
      // si no se pudo guardar la preferencia, de todos modos se empieza
      error: () => this.router.navigateByUrl(c.destino),
    });
  }
}
