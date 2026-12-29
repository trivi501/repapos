import { Component, computed, input } from '@angular/core';

export interface RevisionClave {
  /** 0 = no se acepta, 1 = débil, 2 = regular, 3 = segura. */
  nivel: 0 | 1 | 2 | 3;
  texto: string;
}

const COMUNES = /pass(word)?|contrase[nñ]a|clave|qwert|asdf|zxcv|admin|repapos|taller|celular|iloveyou|teamo|mexico|hola/g;
const SECUENCIA = 'abcdefghijklmnopqrstuvwxyz|01234567890|09876543210';

/** Quita acentos y mayúsculas, para comparar. */
const plano = (t: string) => t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

/** Lo que de verdad cuesta adivinar: sin palabras comunes, sin "1234" y sin letras repetidas. */
function resto(clave: string): string {
  let t = plano(clave).replace(COMUNES, '').replace(/(.)\1{2,}/g, '$1');
  for (let i = 0; i + 4 <= SECUENCIA.length; i++) {
    const s = SECUENCIA.slice(i, i + 4);
    if (!s.includes('|')) t = t.split(s).join('');
  }
  return t;
}

/** Dice si una contraseña es segura y, si no, qué le falta. `datos`: nombre, correo o taller, que no deben ir en ella. */
export function revisarClave(clave: string, datos: (string | null | undefined)[] = []): RevisionClave {
  const largo = clave.length;
  if (largo < 8) return { nivel: 0, texto: `Muy corta: ${8 - largo === 1 ? 'falta 1 carácter' : `faltan ${8 - largo} caracteres`} para llegar a 8.` };

  const partes = datos.flatMap((d) => plano((d ?? '').split('@')[0]).split(/[^a-z0-9]+/)).filter((p) => p.length >= 4);
  if (partes.some((p) => plano(clave).includes(p))) return { nivel: 1, texto: 'Débil: lleva tu nombre, correo o taller. Usa otra cosa.' };
  const util = resto(clave);
  if (util.length < 5 || new Set(util).size < 4) return { nivel: 1, texto: 'Débil: es de las primeras que se prueban. Evita "1234", "password" y letras repetidas.' };

  const tipos = [/\p{Ll}/u, /\p{Lu}/u, /\d/, /[^\p{L}\d]/u].filter((r) => r.test(clave)).length;
  if (tipos === 1 && largo < 12) return { nivel: 1, texto: /^\d+$/.test(clave) ? 'Débil: solo lleva números. Agrega letras.' : 'Débil: agrega números u otra palabra.' };
  if (util.length >= 8 && (largo >= 16 || (largo >= 12 && tipos >= 2) || (largo >= 10 && tipos >= 3))) return { nivel: 3, texto: 'Segura.' };
  return { nivel: 2, texto: largo < 12 ? 'Regular: alárgala a 12 caracteres para que sea segura.' : 'Regular: agrega números, mayúsculas u otra palabra.' };
}

/**
 * Va debajo del campo de una contraseña nueva y se actualiza mientras se escribe:
 *   <app-fuerza-clave [clave]="m.password" [datos]="[m.name, m.email]" />
 */
@Component({
  selector: 'app-fuerza-clave',
  styles: `
    :host { display: block; }
    .barras { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4px; margin: 0.5rem 0 0.3rem; }
    .barras span { height: 5px; border-radius: 3px; background: var(--color-border-strong); }
    .n0, .n1 { --tono: var(--color-danger); }
    .n2 { --tono: var(--color-warning); }
    .n3 { --tono: var(--color-success); }
    .barras .llena { background: var(--tono); }
    p { margin: 0; font-size: 0.85rem; color: var(--tono); }
  `,
  template: `
    <div role="status">
      @if (revision(); as r) {
        <div [class]="'n' + r.nivel">
          <div class="barras" aria-hidden="true">
            @for (n of [1, 2, 3]; track n) { <span [class.llena]="r.nivel >= n"></span> }
          </div>
          <p>{{ r.texto }}</p>
        </div>
      }
    </div>
  `,
})
export class FuerzaClave {
  readonly clave = input<string | null | undefined>('');
  readonly datos = input<(string | null | undefined)[]>([]);
  readonly revision = computed(() => (this.clave() ? revisarClave(this.clave()!, this.datos()) : null));
}
