import { Injectable, effect, inject } from '@angular/core';
import { AuthService } from './auth.service';

/** Minutos sin tocar la pantalla para cerrar la sesión si el taller no ha elegido otros (0 = nunca). */
export const MINUTOS_INACTIVIDAD = 30;

/** Con cuántos minutos se cerró la última sesión por inactividad (para el aviso del login). */
export const MINUTOS_CIERRE_KEY = 'taller_minutos_inactividad';

const CLAVE_ACTIVIDAD = 'taller_ultima_actividad';
const EVENTOS = ['pointerdown', 'keydown', 'wheel', 'touchstart', 'scroll'] as const;

/**
 * Cierra la sesión tras los minutos sin actividad que eligió el taller en Configuración (el servidor aplica
 * el mismo límite a los tokens web). La última actividad se guarda en localStorage, así que trabajar
 * en una pestaña mantiene viva la sesión en las demás.
 */
@Injectable({ providedIn: 'root' })
export class InactividadService {
  private readonly auth = inject(AuthService);
  private revision: ReturnType<typeof setInterval> | null = null;
  private ultimoGuardado = 0;

  private minutos(): number {
    return this.auth.usuarioActual()?.inactividad_minutos ?? MINUTOS_INACTIVIDAD;
  }

  private readonly marcar = () => {
    const ahora = Date.now();
    // escribir como mucho cada 15 s: el scroll y el teclado disparan muchísimos eventos
    if (ahora - this.ultimoGuardado < 15_000) return;
    this.ultimoGuardado = ahora;
    localStorage.setItem(CLAVE_ACTIVIDAD, String(ahora));
  };

  private readonly revisar = () => {
    const minutos = this.minutos();
    if (minutos <= 0) return;
    const ultima = Number(localStorage.getItem(CLAVE_ACTIVIDAD)) || Date.now();
    if (Date.now() - ultima >= minutos * 60_000) {
      this.detener();
      localStorage.removeItem(CLAVE_ACTIVIDAD);
      sessionStorage.setItem(MINUTOS_CIERRE_KEY, String(minutos));
      this.auth.limpiarSesion('inactividad');
    }
  };

  constructor() {
    effect(() => (this.auth.estaAutenticado() ? this.iniciar() : this.detener()));
  }

  private iniciar(): void {
    if (this.revision) return;
    // al abrir la app con una sesión vieja (pestaña cerrada hace horas) se revisa antes de marcar actividad
    if (!localStorage.getItem(CLAVE_ACTIVIDAD)) localStorage.setItem(CLAVE_ACTIVIDAD, String(Date.now()));
    this.revisar();
    if (!this.auth.estaAutenticado()) return;
    this.ultimoGuardado = 0;
    this.marcar();
    EVENTOS.forEach((e) => window.addEventListener(e, this.marcar, { passive: true, capture: true }));
    document.addEventListener('visibilitychange', this.revisar);
    this.revision = setInterval(this.revisar, 30_000);
  }

  private detener(): void {
    EVENTOS.forEach((e) => window.removeEventListener(e, this.marcar, { capture: true }));
    document.removeEventListener('visibilitychange', this.revisar);
    if (this.revision) clearInterval(this.revision);
    this.revision = null;
  }
}
