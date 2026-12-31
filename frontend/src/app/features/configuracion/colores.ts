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
  // la banda, el color principal y la cabeza de tabla van oscuros: llevan letra blanca encima
  {
    nombre: 'Vino',
    colores: {
      banda: '#5c1a2e', primario: '#7a2340', fondo: '#f4eef0', tarjetas: '#fcfafb', menu: '#ede2e6', borde: '#e0d0d6',
      tabla_cabeza: '#5c1a2e', tabla_alterna: '#f6eef1', tabla_linea: '#dccbd2',
    },
  },
  {
    nombre: 'Terracota',
    colores: {
      banda: '#7a3419', primario: '#a2461f', fondo: '#f6efea', tarjetas: '#fdfaf8', menu: '#efe3db', borde: '#e3d2c6',
      tabla_cabeza: '#7a3419', tabla_alterna: '#f8efe9', tabla_linea: '#dfcabd',
    },
  },
  {
    nombre: 'Morado',
    colores: {
      banda: '#3f2370', primario: '#5b34a0', fondo: '#f1eef7', tarjetas: '#fbfafd', menu: '#e7e1f2', borde: '#d9d0ea',
      tabla_cabeza: '#3f2370', tabla_alterna: '#f2eef9', tabla_linea: '#d4cae6',
    },
  },
  {
    nombre: 'Café',
    colores: {
      banda: '#4a3324', primario: '#6b4a33', fondo: '#f3efeb', tarjetas: '#fcfaf8', menu: '#eae2da', borde: '#ddd1c6',
      tabla_cabeza: '#4a3324', tabla_alterna: '#f5efe9', tabla_linea: '#d8cabd',
    },
  },
  {
    nombre: 'Turquesa',
    colores: {
      banda: '#0f5c5c', primario: '#117373', fondo: '#ebf4f4', tarjetas: '#fafdfd', menu: '#ddeded', borde: '#cbe0e0',
      tabla_cabeza: '#0f5c5c', tabla_alterna: '#e9f4f4', tabla_linea: '#c3dcdc',
    },
  },
  {
    nombre: 'Rosa',
    colores: {
      banda: '#7d1f52', primario: '#a3296b', fondo: '#f8eef3', tarjetas: '#fdfafc', menu: '#f1e0e9', borde: '#e7cfdc',
      tabla_cabeza: '#7d1f52', tabla_alterna: '#faeef4', tabla_linea: '#e3c8d6',
    },
  },
  {
    nombre: 'Rojo',
    colores: {
      banda: '#7f1d1d', primario: '#a52222', fondo: '#f7eeee', tarjetas: '#fdfafa', menu: '#f0e0e0', borde: '#e6cfcf',
      tabla_cabeza: '#7f1d1d', tabla_alterna: '#f9eeee', tabla_linea: '#e0c6c6',
    },
  },
  {
    nombre: 'Oliva',
    colores: {
      banda: '#4a4d1c', primario: '#5f6324', fondo: '#f2f2ea', tarjetas: '#fbfbf7', menu: '#e7e8da', borde: '#d9dbc6',
      tabla_cabeza: '#4a4d1c', tabla_alterna: '#f3f4ea', tabla_linea: '#d3d5bd',
    },
  },
  {
    nombre: 'Azul noche',
    colores: {
      banda: '#0f1a33', primario: '#1e3a6e', fondo: '#eceff5', tarjetas: '#fafbfd', menu: '#e0e5ef', borde: '#cfd6e4',
      tabla_cabeza: '#0f1a33', tabla_alterna: '#edf0f6', tabla_linea: '#c8d0e0',
    },
  },
  {
    nombre: 'Petróleo',
    colores: {
      banda: '#16404d', primario: '#1d5566', fondo: '#ecf1f3', tarjetas: '#fafcfc', menu: '#dfe8eb', borde: '#cddbe0',
      tabla_cabeza: '#16404d', tabla_alterna: '#ebf2f4', tabla_linea: '#c5d5da',
    },
  },
  {
    nombre: 'Bosque',
    colores: {
      banda: '#1b3d22', primario: '#25542f', fondo: '#edf2ee', tarjetas: '#fafcfa', menu: '#e0eae2', borde: '#cfdcd2',
      tabla_cabeza: '#1b3d22', tabla_alterna: '#ecf3ed', tabla_linea: '#c6d6c9',
    },
  },
  {
    nombre: 'Lavanda',
    colores: {
      banda: '#4b3f7a', primario: '#5f4fa0', fondo: '#f3f1fa', tarjetas: '#fcfbfe', menu: '#e9e5f6', borde: '#dcd6ef',
      tabla_cabeza: '#4b3f7a', tabla_alterna: '#f4f1fb', tabla_linea: '#d6cfeb',
    },
  },
  {
    nombre: 'Arena',
    colores: {
      banda: '#5a4a2a', primario: '#7a6235', fondo: '#f6f2e9', tarjetas: '#fdfbf6', menu: '#eee6d6', borde: '#e2d7c1',
      tabla_cabeza: '#5a4a2a', tabla_alterna: '#f7f2e8', tabla_linea: '#dcd0b6',
    },
  },
  {
    nombre: 'Naranja',
    colores: {
      banda: '#8a3b06', primario: '#b34d07', fondo: '#f8f0e9', tarjetas: '#fefbf8', menu: '#f2e3d6', borde: '#e8d3c0',
      tabla_cabeza: '#8a3b06', tabla_alterna: '#faf0e7', tabla_linea: '#e3cbb5',
    },
  },
  {
    nombre: 'Negro elegante',
    colores: {
      banda: '#111111', primario: '#2b2b2b', fondo: '#f2f2f2', tarjetas: '#ffffff', menu: '#e8e8e8', texto: '#141414',
      borde: '#d4d4d4', tabla_cabeza: '#111111', tabla_alterna: '#f4f4f4', tabla_linea: '#cfcfcf',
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
