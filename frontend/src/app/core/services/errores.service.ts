import { HttpErrorResponse } from '@angular/common/http';
import { ErrorHandler, Injectable } from '@angular/core';
import { environment } from '../../../environments/environment';

interface Aviso {
  tipo: string;
  mensaje: string;
  pantalla: string;
  detalle: string;
}

const PENDIENTES_KEY = 'repapos_errores_pendientes';
const MAX_PENDIENTES = 20;
/** Un error que se repite sin parar solo se avisa una vez por minuto. */
const REPETIR_CADA_MS = 60_000;
/** Ruido que no es de la página: extensiones del navegador y avisos sin información. */
const IGNORAR = /ResizeObserver loop|^Script error\.?$|(chrome|moz|safari-web)-extension:\/\//;

/**
 * Manda los errores de la página al servidor, para verlos en Errores (panel del dueño del sistema).
 * Nunca lanza nada. Sin internet, quedan guardados en el equipo y salen al volver la conexión.
 */
class ReporteErrores {
  private readonly vistos = new Map<string, number>();
  private enviando = false;

  constructor() {
    window.addEventListener('online', () => void this.enviar());
    void this.enviar();
  }

  avisar(tipo: string, mensaje: string, detalle = ''): void {
    try {
      if (!mensaje || IGNORAR.test(mensaje) || IGNORAR.test(detalle)) return;
      const clave = tipo + mensaje + location.pathname;
      const ahora = Date.now();
      if (ahora - (this.vistos.get(clave) ?? 0) < REPETIR_CADA_MS) return;
      this.vistos.set(clave, ahora);
      const aviso = { tipo: tipo.slice(0, 120), mensaje: mensaje.slice(0, 2000), pantalla: location.pathname.slice(0, 500), detalle: detalle.slice(0, 8000) };
      this.guardar([...this.pendientes(), aviso].slice(-MAX_PENDIENTES));
      void this.enviar();
    } catch {
      // avisar de un error no debe causar otro
    }
  }

  private pendientes(): Aviso[] {
    try {
      const l = JSON.parse(localStorage.getItem(PENDIENTES_KEY) ?? '[]');
      return Array.isArray(l) ? l : [];
    } catch {
      return [];
    }
  }

  private guardar(l: Aviso[]): void {
    if (l.length) localStorage.setItem(PENDIENTES_KEY, JSON.stringify(l));
    else localStorage.removeItem(PENDIENTES_KEY);
  }

  /** Con fetch y no con HttpClient: así un fallo aquí no vuelve a pasar por el manejo de errores. */
  private async enviar(): Promise<void> {
    if (this.enviando) return;
    this.enviando = true;
    try {
      for (let a = this.pendientes()[0]; a; a = this.pendientes()[0]) {
        const token = localStorage.getItem('taller_token');
        const r = await fetch(`${environment.apiUrl}/errores`, {
          method: 'POST',
          keepalive: true,
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
          body: JSON.stringify(a),
        });
        // si el servidor está caído o pide esperar, se intenta después; si lo rechazó, no tiene caso repetir
        if (r.status === 429 || r.status >= 500) return;
        this.guardar(this.pendientes().slice(1));
      }
    } catch {
      // sin conexión: se manda al volver
    } finally {
      this.enviando = false;
    }
  }
}

export const reporteErrores = new ReporteErrores();

/** Todo lo que falla en la página y nadie atendió: sigue saliendo en la consola y además se avisa. */
@Injectable()
export class ManejadorErrores implements ErrorHandler {
  handleError(error: unknown): void {
    console.error(error);
    const e = ((error as { rejection?: unknown })?.rejection ?? error) as unknown;
    if (e instanceof HttpErrorResponse) {
      // sin conexión, sesión vencida, suscripción vencida o fallo del servidor (ese ya lo guarda él)
      if (![0, 401, 402].includes(e.status) && e.status < 500) {
        reporteErrores.avisar('Respuesta sin atender', `${e.status} en ${new URL(e.url ?? '/', location.origin).pathname.replace(/\/\d+/g, '/{id}')}`);
      }
      return;
    }
    if (e instanceof Error) reporteErrores.avisar(e.name, e.message || 'Sin mensaje', e.stack ?? '');
    else reporteErrores.avisar('Error', String(e));
  }
}
