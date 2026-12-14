import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DineroPipe } from '../../shared/ui';
import { AppIcono } from '../../shared/icono';

interface Encontrada {
  id: number;
  codigo: string;
  nombre: string;
  calidad: string;
  modelos: string;
  precio: number;
  hay: number;
  puntos: number;
  nivel: 'exacto' | 'parecido';
  sucursales: { nombre: string; cantidad: number }[];
}

interface Respuesta {
  texto: string;
  vago: boolean;
  marca: string | null;
  pieza: string | null;
  modelo: string;
  resultados: Encontrada[];
}

interface Ajustes {
  precio: boolean;
  publico: boolean;
  token: string;
  /** Contesta solo en el WhatsApp vinculado por QR. */
  whatsapp: boolean;
  /** El WhatsApp del taller está vinculado por QR (Evolution) y activo. */
  whatsapp_disponible: boolean;
}

/**
 * "¿Tienen pantalla de moto g54?": escribe (o pega) lo que preguntó el cliente y el sistema contesta
 * si hay en existencia, buscando lo más parecido. También se configura la página pública para clientes.
 */
@Component({
  selector: 'app-autocontestador',
  imports: [AppIcono, FormsModule, RouterLink, DineroPipe],
  templateUrl: './autocontestador.html',
  styles: `
    .burbuja { white-space: pre-line; background: var(--tint-neutral); color: var(--color-text); border-radius: 12px; padding: 0.9rem 1rem; margin: 0.75rem 0; line-height: 1.45; }
    .pregunta-fila { display: flex; gap: 0.5rem; align-items: flex-end; flex-wrap: wrap; }
    .pregunta-fila .form-field { flex: 1 1 18rem; margin: 0; }
    .ejemplos { display: flex; gap: 0.4rem; flex-wrap: wrap; margin-top: 0.5rem; }
    .enlace-publico { word-break: break-all; }
  `,
})
export class Autocontestador implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  readonly auth = inject(AuthService);

  readonly respuesta = signal<Respuesta | null>(null);
  readonly buscando = signal(false);
  readonly ajustes = signal<Ajustes | null>(null);
  readonly ejemplos = ['¿Tienen pantalla de moto g54?', 'pantaya samsung a32', 'batería iphone 11', 'tienen pantallas?'];
  pregunta = '';

  ngOnInit(): void {
    this.api.get<Ajustes>('autocontestador').subscribe({ next: (a) => this.ajustes.set(a), error: () => this.ajustes.set(null) });
  }

  preguntar(texto = this.pregunta): void {
    this.pregunta = texto;
    if (!texto.trim()) return;
    this.buscando.set(true);
    this.api.get<Respuesta>('inventario-buscar', { q: texto }).subscribe({
      next: (r) => {
        this.respuesta.set(r);
        this.buscando.set(false);
      },
      error: (e: HttpErrorResponse) => {
        this.buscando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  copiar(texto: string): void {
    navigator.clipboard.writeText(texto).then(() => this.avisos.ok('Copiado. Pégalo en el chat del cliente.'));
  }

  enlace(token: string): string {
    return `${window.location.origin}/piezas/${token}`;
  }

  guardar(cambios: Partial<Ajustes> & { nuevo_enlace?: boolean }, casilla?: HTMLInputElement): void {
    const a = this.ajustes();
    if (!a) return;
    this.api.put<Ajustes & { message: string }>('autocontestador', { precio: a.precio, publico: a.publico, ...cambios }).subscribe({
      next: (r) => {
        this.ajustes.set({ precio: r.precio, publico: r.publico, token: r.token, whatsapp: r.whatsapp, whatsapp_disponible: r.whatsapp_disponible });
        this.avisos.ok(r.message);
      },
      error: (e: HttpErrorResponse) => {
        if (casilla) casilla.checked = !casilla.checked;   // no se pudo: la casilla regresa a como estaba
        this.avisos.fallo(e);
      },
    });
  }
}
