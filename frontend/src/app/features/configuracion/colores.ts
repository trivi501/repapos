import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnDestroy, OnInit, computed, inject, signal } from '@angular/core';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { Colores, PersonalizacionService } from '../../core/services/personalizacion.service';
import { TemaService } from '../../core/services/tema.service';
import { AppIcono } from '../../shared/icono';

/** Grupos de la pantalla, en el orden en que se ven. */
const GRUPOS: { titulo: string; claves: string[] }[] = [
  { titulo: 'General', claves: ['banda', 'primario', 'fondo', 'tarjetas', 'menu', 'borde'] },
  { titulo: 'Texto', claves: ['texto', 'texto_suave', 'peligro', 'exito'] },
  { titulo: 'Tablas', claves: ['tabla_cabeza', 'tabla_cabeza_texto', 'tabla_alterna', 'tabla_linea'] },
];

/** Combinaciones listas: solo cambian lo que traen, lo demás queda de fábrica. */
const COMBINACIONES: { nombre: string; colores: Colores }[] = [
  { nombre: 'De fábrica (índigo)', colores: {} },
  {
    nombre: 'Alto contraste',
    colores: {
      banda: '#111433', primario: '#1f2370', fondo: '#ffffff', tarjetas: '#ffffff', menu: '#f1f2f6', texto: '#0b0d1f',
      texto_suave: '#3c4157', borde: '#9aa0b4', tabla_cabeza: '#111433', tabla_alterna: '#e8eaf2', tabla_linea: '#9aa0b4',
      peligro: '#a3160c', exito: '#0e5e2f',
    },
  },
  {
    nombre: 'Verde taller',
    colores: {
      banda: '#1f5a46', primario: '#1d6b52', fondo: '#edf1ee', tarjetas: '#fafbfa', menu: '#e3ebe6', borde: '#d3ddd7',
      tabla_cabeza: '#1f5a46', tabla_alterna: '#ecf3ef', tabla_linea: '#cbd8d0',
    },
  },
  {
    nombre: 'Gris grafito',
    colores: {
      banda: '#2f3437', primario: '#2f3437', fondo: '#eeefef', tarjetas: '#fbfbfb', menu: '#e4e6e7', texto: '#1f2224',
      borde: '#d6d9db', tabla_cabeza: '#2f3437', tabla_alterna: '#f0f1f2', tabla_linea: '#d0d4d6',
    },
  },
  {
    nombre: 'Azul mar',
    colores: {
      banda: '#14507a', primario: '#1565a0', fondo: '#ebf1f6', tarjetas: '#fafcfd', menu: '#e0eaf2', borde: '#d0dde8',
      tabla_cabeza: '#14507a', tabla_alterna: '#eaf2f8', tabla_linea: '#c9d9e6',
    },
  },
];

/** Ajustes → Colores: cada color de la aplicación se puede cambiar; se ve al momento y se guarda para todo el taller. */
@Component({
  selector: 'app-colores',
  standalone: true,
  imports: [AppIcono],
  template: `
    <p class="ayuda">
      Cambia los colores de la aplicación para todo el taller. Se ven al momento; nada se guarda hasta que presiones
      <b>Guardar colores</b>. Solo cambian el tema claro: el oscuro se queda como está.
    </p>
    @if (temaService.tema() === 'oscuro') {
      <div class="alert alert-error">Estás en el tema oscuro: cambia al claro (menú de tu usuario) para ver los colores que eliges.</div>
    }

    <section class="card bloque">
      <h2>Combinaciones listas</h2>
      <div class="combinaciones">
        @for (c of combinaciones; track c.nombre) {
          <button type="button" class="combinacion" [disabled]="!puedeEditar" (click)="usar(c.colores)">
            <span class="muestras">
              @for (k of ['banda', 'fondo', 'tabla_cabeza', 'primario']; track k) {
                <span [style.background]="c.colores[k] ?? fabrica(k)"></span>
              }
            </span>
            {{ c.nombre }}
          </button>
        }
      </div>
    </section>

    @for (g of grupos; track g.titulo) {
      <section class="card bloque">
        <h2>{{ g.titulo }}</h2>
        <div class="rejilla-colores">
          @for (k of g.claves; track k) {
            <label class="color-campo">
              <input type="color" [value]="valor(k)" [disabled]="!puedeEditar" (input)="cambiar(k, $any($event.target).value)" />
              <span class="color-textos">
                <span>{{ nombre(k) }}</span>
                <small>{{ valor(k) }}{{ cambiado(k) ? '' : ' · de fábrica' }}</small>
              </span>
              @if (cambiado(k) && puedeEditar) {
                <button type="button" class="icono-btn" title="Regresar al de fábrica" aria-label="Regresar al de fábrica" (click)="$event.preventDefault(); cambiar(k, fabrica(k))">
                  <app-icono n="arrow-back-up" />
                </button>
              }
            </label>
          }
        </div>
      </section>
    }

    <!-- cómo se ve una tabla con los colores elegidos -->
    <section class="card bloque">
      <h2>Vista previa de una tabla</h2>
      <div class="tabla-scroll">
        <table>
          <thead><tr><th>#</th><th>Locatario / equipo</th><th class="der">Total</th><th class="der">Saldo</th><th>Estatus</th></tr></thead>
          <tbody>
            <tr><td>693</td><td><b>YAIR</b><br />TECNO SPARK Go 3</td><td class="der">$400.00</td><td class="der">$0.00</td><td><span class="badge badge-success">PAGADO</span></td></tr>
            <tr><td>687</td><td><b>YAIR</b><br />Vivo Y19s</td><td class="der">$250.00</td><td class="der debe">$250.00</td><td><span class="badge badge-danger">DEBE</span></td></tr>
            <tr><td>685</td><td><b>EL MACHIN</b><br />iPhone 14 Pro Max</td><td class="der">$400.00</td><td class="der debe">$400.00</td><td><span class="badge badge-warning">EN TALLER</span></td></tr>
          </tbody>
        </table>
      </div>
    </section>

    @if (puedeEditar) {
      <div class="acciones-fila">
        <button type="button" class="btn btn-primary" [disabled]="guardando() || !hayCambios()" (click)="guardar()">
          {{ guardando() ? 'Guardando…' : 'Guardar colores' }}
        </button>
        <button type="button" class="btn btn-secondary" [disabled]="!hayCambios()" (click)="deshacer()">Deshacer cambios</button>
        <button type="button" class="btn btn-secondary" (click)="usar({})">Todo de fábrica</button>
      </div>
    }
  `,
  styles: `
    .bloque { padding: 1rem 1.1rem; margin-bottom: 1rem; }
    .bloque h2 { margin: 0 0 0.75rem; font-size: 1rem; }
    .combinaciones { display: flex; flex-wrap: wrap; gap: 0.5rem; }
    .combinacion {
      display: inline-flex; align-items: center; gap: 0.6rem; padding: 0.45rem 0.8rem 0.45rem 0.45rem;
      border: 1px solid var(--color-border); border-radius: var(--radius-sm); background: var(--color-surface);
      color: var(--color-text); font: inherit; font-size: 0.85rem; font-weight: 600; cursor: pointer;
    }
    .combinacion:hover:not(:disabled) { border-color: var(--color-primary); }
    .muestras { display: inline-flex; border-radius: 4px; overflow: hidden; border: 1px solid var(--color-border); }
    .muestras span { width: 14px; height: 22px; }
    .rejilla-colores { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 250px), 1fr)); gap: 0.6rem; }
    .color-campo {
      display: flex; align-items: center; gap: 0.7rem; padding: 0.5rem 0.6rem;
      border: 1px solid var(--color-border); border-radius: var(--radius-sm); background: var(--color-surface); cursor: pointer;
    }
    .color-campo input[type='color'] {
      flex-shrink: 0; width: 2.6rem; height: 2.2rem; padding: 0; border: 1px solid var(--color-border-strong);
      border-radius: 6px; background: none; cursor: pointer;
    }
    .color-textos { flex: 1; min-width: 0; display: flex; flex-direction: column; font-size: 0.88rem; font-weight: 600; }
    .color-textos small { font-weight: 400; color: var(--color-text-muted); font-size: 0.75rem; }
  `,
})
export class ColoresApp implements OnInit, OnDestroy {
  private readonly pers = inject(PersonalizacionService);
  private readonly avisos = inject(AvisosService);
  readonly temaService = inject(TemaService);
  readonly puedeEditar = inject(AuthService).tienePermiso('configuracion.editar');

  readonly grupos = GRUPOS;
  readonly combinaciones = COMBINACIONES;
  /** Lo guardado y lo que se está eligiendo (solo lo distinto a fábrica). */
  private readonly guardados = signal<Colores>({});
  readonly elegidos = signal<Colores>({});
  readonly guardando = signal(false);
  private readonly opciones = computed(() => this.pers.datos()?.opciones.colores ?? {});
  readonly hayCambios = computed(() => JSON.stringify(ordenar(this.elegidos())) !== JSON.stringify(ordenar(this.guardados())));

  ngOnInit(): void {
    this.pers.cargar(true).subscribe({
      next: (p) => {
        this.guardados.set({ ...p.colores });
        this.elegidos.set({ ...p.colores });
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  /** Al salir sin guardar, se regresa a lo guardado. */
  ngOnDestroy(): void {
    this.pers.aplicarColores(this.guardados());
  }

  nombre(k: string): string {
    return this.opciones()[k]?.nombre ?? k;
  }

  fabrica(k: string): string {
    return this.opciones()[k]?.fabrica ?? '#000000';
  }

  valor(k: string): string {
    return this.elegidos()[k] ?? this.fabrica(k);
  }

  cambiado(k: string): boolean {
    return k in this.elegidos();
  }

  cambiar(k: string, v: string): void {
    const nuevos = { ...this.elegidos() };
    if (v.toLowerCase() === this.fabrica(k).toLowerCase()) {
      delete nuevos[k];
    } else {
      nuevos[k] = v.toLowerCase();
    }
    this.elegir(nuevos);
  }

  usar(c: Colores): void {
    this.elegir({ ...c });
  }

  deshacer(): void {
    this.elegir({ ...this.guardados() });
  }

  guardar(): void {
    this.guardando.set(true);
    this.pers.guardar({ colores: this.elegidos() }).subscribe({
      next: (m) => {
        const c = this.pers.datos()?.colores ?? {};
        this.guardados.set({ ...c });
        this.elegidos.set({ ...c });
        this.guardando.set(false);
        this.avisos.ok(m);
      },
      error: (e: HttpErrorResponse) => {
        this.guardando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  private elegir(c: Colores): void {
    this.elegidos.set(c);
    this.pers.aplicarColores(c);
  }
}

function ordenar(c: Colores): [string, string][] {
  return Object.entries(c).sort(([a], [b]) => a.localeCompare(b));
}
