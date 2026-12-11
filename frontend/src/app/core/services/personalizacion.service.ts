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

export interface Personalizacion {
  documentos: Record<'orden' | 'consola' | 'venta', Documento>;
  formularios: { orden: Formulario; consola: Formulario };
  opciones: {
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
        tap((p) => this.datos.set(p)),
        shareReplay(1),
      );
    }
    return this.pedido;
  }

  guardar(p: Pick<Personalizacion, 'documentos' | 'formularios'>): Observable<string> {
    return this.api.put<Personalizacion & { message: string }>('personalizacion', p).pipe(
      tap((r) => {
        this.datos.set(r);
        this.pedido = null;
      }),
      map((r) => r.message),
    );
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
    return this.extras(form)
      .filter((e) => e.obligatorio && (valores[e.clave!] === undefined || valores[e.clave!] === null || valores[e.clave!] === ''))
      .map((e) => `Falta: ${e.etiqueta}.`);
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
