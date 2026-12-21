import { Injectable, inject, signal } from '@angular/core';
import { Observable, map, of, shareReplay, tap } from 'rxjs';
import { ApiService } from './api.service';

export type EstadoCampo = 'visible' | 'obligatorio' | 'oculto';
export type TipoExtra = 'texto' | 'numero' | 'si_no' | 'lista' | 'fecha';

export interface CampoExtra {
  clave?: string;
  etiqueta: string;
  tipo: TipoExtra;
  opciones: string[];
  obligatorio: boolean;
  en_pdf: boolean;
}

export interface Documento {
  color: string;
  titulo: string;
  encabezado: string;
  pie: string;
  papel: string;
  mostrar: Record<string, boolean>;
  diseno: string;
  letra: string;
  tamano: number;
  margen: string;
  logo_pos: string;
  logo_tam: string;
  clausulas: string;
  texto: string;
  etiquetas: Record<string, string>;
  bloques: string[];
}

export interface Formulario {
  campos: Record<string, EstadoCampo>;
  extras: CampoExtra[];
  /** Revisión SÍ/NO por tipo de equipo (celular, tablet, laptop, otro). */
  revisiones?: Record<string, { clave: string; texto: string }[]>;
  /** Partes del estado físico por tipo de equipo. */
  fisicos?: Record<string, { clave: string; texto: string }[]>;
  accesorios?: string[];
}

/** Colores de la aplicación que el taller cambió (clave => #rrggbb); lo que no viene queda de fábrica. */
export type Colores = Record<string, string>;

/** Qué variables de styles.scss pinta cada color que el taller puede cambiar. */
export const VARIABLES_COLOR: Record<string, string[]> = {
  banda: ['--banda'],
  primario: ['--color-primary', '--color-primary-dark', '--color-accent', '--tag-indigo-t'],
  fondo: ['--color-bg'],
  tarjetas: ['--color-surface', '--color-surface-2'],
  menu: ['--sidebar-bg'],
  texto: ['--color-text', '--sidebar-text'],
  texto_suave: ['--color-text-muted'],
  borde: ['--color-border', '--sidebar-border'],
  tabla_cabeza: ['--tabla-cabeza'],
  tabla_cabeza_texto: ['--tabla-cabeza-texto'],
  tabla_alterna: ['--tabla-alterna'],
  tabla_linea: ['--tabla-linea'],
  peligro: ['--color-danger'],
  exito: ['--color-success'],
};

export interface Personalizacion {
  documentos: Record<'orden' | 'consola' | 'venta', Documento>;
  formularios: { orden: Formulario; consola: Formulario };
  colores: Colores;
  opciones: {
    colores: Record<string, { nombre: string; fabrica: string }>;
    documentos: Record<string, { nombre: string; secciones: Record<string, string>; papeles: Record<string, string> }>;
    campos: Record<string, Record<string, { nombre: string; obligable: boolean }>>;
    tipos_extra: Record<TipoExtra, string>;
    letras: Record<string, string>;
    disenos: Record<string, string>;
    tipos_equipo: Record<string, string>;
    tamanos: Record<string, string>;
    margenes: Record<string, string>;
    logo_pos: Record<string, string>;
    logo_tam: Record<string, string>;
    bloques: Record<string, Record<string, string>>;
    etiquetas: Record<string, Record<string, string>>;
  };
}

/**
 * Cómo quiere el taller sus documentos y qué piden sus formularios.
 * Se pide una vez y la usan el formulario de reparaciones, la ficha, el comprobante y las consolas.
 */
@Injectable({ providedIn: 'root' })
export class PersonalizacionService {
  private readonly api = inject(ApiService);
  readonly datos = signal<Personalizacion | null>(null);
  private pedido: Observable<Personalizacion> | null = null;

  cargar(forzar = false): Observable<Personalizacion> {
    const ya = this.datos();
    if (ya && !forzar) return of(ya);
    if (!this.pedido || forzar) {
      this.pedido = this.api.get<Personalizacion>('personalizacion').pipe(
        tap((p) => {
          this.datos.set(p);
          this.aplicarColores(p.colores);
        }),
        shareReplay(1),
      );
    }
    return this.pedido;
  }

  guardar(p: Partial<Pick<Personalizacion, 'documentos' | 'formularios' | 'colores'>>): Observable<string> {
    return this.api.put<Personalizacion & { message: string }>('personalizacion', p).pipe(
      tap((r) => {
        this.datos.set(r);
        this.pedido = null;
        this.aplicarColores(r.colores);
      }),
      map((r) => r.message),
    );
  }

  /**
   * Pinta los colores del taller encima del tema claro (el oscuro se queda como está).
   * También sirve para la vista previa mientras se eligen.
   */
  aplicarColores(c: Colores | null | undefined): void {
    let estilo = document.getElementById('colores-taller');
    const reglas = Object.entries(c ?? {})
      .filter(([k, v]) => VARIABLES_COLOR[k] && /^#[0-9a-fA-F]{6}$/.test(v))
      // --taller-<clave> dice qué cambió el taller: las pantallas con colores propios (el Panel) lo usan en vez de los suyos
      .flatMap(([k, v]) => [...VARIABLES_COLOR[k].map((nombre) => `${nombre}: ${v};`), `--taller-${k}: ${v};`]);
    const css = reglas.length ? `:root:not([data-theme='dark']) { ${reglas.join(' ')} }` : '';
    try {
      // para pintarlos desde el arranque la próxima vez (ver index.html)
      if (css) localStorage.setItem('taller_colores', css);
      else localStorage.removeItem('taller_colores');
    } catch {
      // sin almacenamiento: se pintan al llegar del servidor
    }
    if (!css) {
      estilo?.remove();
      return;
    }
    if (!estilo) {
      estilo = document.createElement('style');
      estilo.id = 'colores-taller';
      document.head.appendChild(estilo);
    }
    estilo.textContent = css;
  }

  /** Estado de un campo de un formulario (visible si todavía no carga). */
  estado(form: 'orden' | 'consola', campo: string): EstadoCampo {
    return this.datos()?.formularios[form].campos[campo] ?? 'visible';
  }

  ve(form: 'orden' | 'consola', campo: string): boolean {
    return this.estado(form, campo) !== 'oculto';
  }

  pide(form: 'orden' | 'consola', campo: string): boolean {
    return this.estado(form, campo) === 'obligatorio';
  }

  extras(form: 'orden' | 'consola'): CampoExtra[] {
    return this.datos()?.formularios[form].extras ?? [];
  }

  /** Lo que falta de los campos propios obligatorios (para avisar antes de mandar). */
  faltanExtras(form: 'orden' | 'consola', valores: Record<string, unknown>): string[] {
    return this.extrasSinLlenar(form, valores).map((e) => `Falta: ${e.etiqueta}.`);
  }

  extrasSinLlenar(form: 'orden' | 'consola', valores: Record<string, unknown>): CampoExtra[] {
    return this.extras(form).filter(
      (e) => e.obligatorio && (valores[e.clave!] === undefined || valores[e.clave!] === null || valores[e.clave!] === ''),
    );
  }

  /** Valor para mostrar (Sí/No, fecha dd/mm/aaaa). */
  static mostrar(e: CampoExtra, v: unknown): string {
    if (v === undefined || v === null || v === '') return '';
    if (e.tipo === 'si_no') return v ? 'Sí' : 'No';
    if (e.tipo === 'fecha' && typeof v === 'string') {
      const [a, m, d] = v.split('-');
      return d ? `${d}/${m}/${a}` : v;
    }
    return String(v);
  }
}
