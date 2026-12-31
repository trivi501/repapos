/**
 * Código de barras Code 128 (el que leen todos los lectores de mostrador), sin librerías.
 * Solo números → juego C, de dos en dos (más angosto); si son nones, el último va en juego B.
 * Lo demás → juego B (letras, números y signos).
 */

// anchos barra/espacio de cada símbolo (0–105) y el de alto (106)
const PATRONES = [
  '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
  '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
  '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
  '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
  '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
  '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
  '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
  '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
  '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
  '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
  '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
];
const INICIO_B = 104;
const INICIO_C = 105;
const PASA_A_B = 100;
const ALTO = 106;

/** Se puede codificar: letras, números y signos comunes (sin acentos ni ñ). */
export function codigoValido(texto: string): boolean {
  return !!texto && /^[\x20-\x7e]+$/.test(texto);
}

/** Valores de los símbolos, con el de inicio y la suma de verificación (sin el de alto). */
function simbolos(texto: string): number[] {
  const enB = (t: string) => [...t].map((c) => c.charCodeAt(0) - 32);
  const soloNumeros = /^\d{4,}$/.test(texto);
  const valores = soloNumeros
    ? [INICIO_C, ...(texto.match(/\d\d/g) ?? []).map(Number), ...(texto.length % 2 ? [PASA_A_B, ...enB(texto.slice(-1))] : [])]
    : [INICIO_B, ...enB(texto)];
  const suma = valores.reduce((s, v, i) => s + v * (i === 0 ? 1 : i), 0);
  return [...valores, suma % 103];
}

/** Las barras como trazo SVG ("M x 0 h w v 1 h -w z" por barra), en módulos; `ancho` incluye 10 de margen a cada lado. */
export function barrasCode128(texto: string): { trazo: string; ancho: number } {
  const anchos = [...simbolos(texto), ALTO].map((v) => PATRONES[v]).join('');
  let x = 10;
  let trazo = '';
  [...anchos].forEach((w, i) => {
    const n = Number(w);
    if (i % 2 === 0) trazo += `M${x} 0h${n}v1h-${n}z`;
    x += n;
  });
  return { trazo, ancho: x + 10 };
}

/** Solo para pruebas: la secuencia de anchos (barra, espacio, barra…). */
export function anchosCode128(texto: string): string {
  return [...simbolos(texto), ALTO].map((v) => PATRONES[v]).join('');
}
