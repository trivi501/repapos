import QRCode from 'qrcode';

/** El QR como trazo SVG en módulos; `lado` incluye 2 de margen por lado (la etiqueta es blanca y pone el resto). */
export function trazoQr(texto: string): { trazo: string; lado: number } {
  const { size, data } = QRCode.create(texto, { errorCorrectionLevel: 'M' }).modules;
  let trazo = '';
  for (let y = 0; y < size; y++) {
    for (let x = 0; x < size; x++) {
      if (!data[y * size + x]) continue;
      let n = 1;
      while (x + n < size && data[y * size + x + n]) n++;
      trazo += `M${x + 2} ${y + 2}h${n}v1h-${n}z`;
      x += n;
    }
  }
  return { trazo, lado: size + 4 };
}
