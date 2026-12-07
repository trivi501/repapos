import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { environment } from '../../../environments/environment';

interface Taller {
  taller: string;
  logo: string | null;
  whatsapp: string | null;
}

interface Mensaje {
  de: 'cliente' | 'taller';
  texto: string;
}

/** Página pública del taller: el cliente pregunta si hay una pieza y el sistema le contesta al momento. */
@Component({
  selector: 'app-piezas',
  imports: [FormsModule],
  template: `
    <main class="consulta-publica">
      @if (noExiste()) {
        <div class="card contenido tarjeta-publica"><h1>Este enlace ya no está activo</h1><p class="tenue">Pide el enlace nuevo al taller.</p></div>
      }
      @if (taller(); as t) {
        <div class="card contenido tarjeta-publica">
          <div class="venta-centro">
            @if (t.logo) {
              <img class="logo-publico" [src]="t.logo" alt="" />
            }
            <h1>{{ t.taller }}</h1>
            <p class="tenue">¿Buscas una pieza? Escribe cuál y el modelo de tu equipo, por ejemplo: <strong>pantalla MOTOROLA G54</strong>.</p>
          </div>
          <div class="chat">
            @for (m of mensajes(); track $index) {
              <div class="globo" [class.mio]="m.de === 'cliente'">{{ m.texto }}</div>
            }
            @if (esperando()) {
              <div class="globo">…</div>
            }
          </div>
          <form class="chat-fila" (ngSubmit)="enviar()">
            <input name="q" type="text" maxlength="300" autocomplete="off" placeholder="¿Tienen pantalla de moto g54?" [(ngModel)]="q" aria-label="Tu pregunta" />
            <button class="btn btn-primary" type="submit" [disabled]="esperando() || !q.trim()">Preguntar</button>
          </form>
          @if (t.whatsapp) {
            <p class="tenue separado venta-centro"><a [href]="'https://wa.me/' + t.whatsapp" target="_blank" rel="noopener">Escríbenos por WhatsApp</a></p>
          }
        </div>
      }
    </main>
  `,
  styles: `
    .chat { display: flex; flex-direction: column; gap: 0.5rem; margin: 1rem 0; min-height: 4rem; }
    .globo { white-space: pre-line; background: var(--tint-neutral); color: var(--color-text); border-radius: 14px 14px 14px 4px; padding: 0.6rem 0.85rem; max-width: 90%; align-self: flex-start; line-height: 1.4; }
    .globo.mio { background: var(--tint-success-strong); color: var(--color-text); border-radius: 14px 14px 4px 14px; align-self: flex-end; }
    .chat-fila { display: flex; gap: 0.5rem; }
    .chat-fila input { flex: 1; min-width: 0; }
  `,
})
export class Piezas implements OnInit {
  private readonly http = inject(HttpClient);
  private readonly route = inject(ActivatedRoute);

  readonly taller = signal<Taller | null>(null);
  readonly noExiste = signal(false);
  readonly mensajes = signal<Mensaje[]>([]);
  readonly esperando = signal(false);
  private token = '';
  q = '';

  ngOnInit(): void {
    this.token = this.route.snapshot.paramMap.get('token') ?? '';
    this.http.get<Taller>(`${environment.apiUrl}/publico/piezas/${this.token}`).subscribe({
      next: (t) => this.taller.set(t),
      error: () => this.noExiste.set(true),
    });
  }

  enviar(): void {
    const q = this.q.trim();
    if (!q) return;
    this.q = '';
    this.mensajes.update((m) => [...m, { de: 'cliente', texto: q }]);
    this.esperando.set(true);
    this.http.get<{ texto: string }>(`${environment.apiUrl}/publico/piezas/${this.token}/preguntar`, { params: { q } }).subscribe({
      next: (r) => this.responder(r.texto.replace(/\*/g, '')),
      error: (e: HttpErrorResponse) =>
        this.responder(e.status === 429 ? 'Vas muy rápido 🙂 Espera un minuto y vuelve a preguntar.' : 'No pudimos revisar ahorita. Intenta de nuevo en un momento.'),
    });
  }

  private responder(texto: string): void {
    this.esperando.set(false);
    this.mensajes.update((m) => [...m, { de: 'taller', texto }]);
  }
}
