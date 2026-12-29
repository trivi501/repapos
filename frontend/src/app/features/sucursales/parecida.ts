interface Datos {
  nombre: string;
  telefono: string | null;
}

const plano = (t: string) => t.toLowerCase().normalize('NFD').replace(/[^a-z0-9]/g, '');
/** Últimos 10 dígitos: con o sin lada es el mismo teléfono. */
const digitos = (t: string | null) => (t ?? '').replace(/\D/g, '').slice(-10);

/** Cuántas letras hay que cambiar, quitar o poner para ir de una palabra a otra. */
function distancia(a: string, b: string): number {
  let fila = Array.from({ length: b.length + 1 }, (_, i) => i);
  for (let i = 1; i <= a.length; i++) {
    const nueva = [i];
    for (let j = 1; j <= b.length; j++) nueva[j] = Math.min(fila[j] + 1, nueva[j - 1] + 1, fila[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
    fila = nueva;
  }
  return fila[b.length];
}

/** La sucursal ya guardada que parece ser la misma: igual teléfono, o el nombre con un par de letras de diferencia. */
export function sucursalParecida<T extends Datos>(nueva: Datos, guardadas: T[]): T | null {
  const nombre = plano(nueva.nombre);
  const tel = digitos(nueva.telefono);
  return (
    guardadas.find((s) => {
      if (tel.length === 10 && digitos(s.telefono) === tel) return true;
      const otro = plano(s.nombre);
      if (nombre === otro) return nombre !== '';
      // "Centro 1" y "Centro 2" son distintas a propósito
      if (nombre.replace(/\D/g, '') !== otro.replace(/\D/g, '')) return false;
      return Math.min(nombre.length, otro.length) >= 6 && distancia(nombre, otro) <= 2;
    }) ?? null
  );
}
