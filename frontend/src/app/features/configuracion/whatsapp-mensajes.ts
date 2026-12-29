import { HttpErrorResponse } from '@angular/common/http';
import { Component, ElementRef, OnDestroy, OnInit, computed, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { AppIcono } from '../../shared/icono';

interface Chat {
  telefono: string;
  nombre: string | null;
  ultimo: { texto: string; direccion: 'saliente' | 'entrante'; estado: string; fecha: string };
  sin_leer: number;
}

interface Mensaje {
  id: number;
  direccion: 'saliente' | 'entrante';
  texto: string;
  estado: 'enviado' | 'fallido' | 'recibido';
  error: string | null;
  fecha: string;
  usuario: string | null;
}

interface Conversacion {
  telefono: string;
  nombre: string | null;
  mensajes: Mensaje[];
}

/** Cada cuánto se revisa si llegaron mensajes (solo con la pestaña a la vista). */
const REVISAR_CADA_MS = 8000;

/** Chats de WhatsApp del taller, como en WhatsApp: conversaciones a la izquierda y la plática a la derecha. */
@Component({
  selector: 'app-whatsapp-chats',
  imports: [AppIcono, FormsModule, RouterLink],
  styles: `
    .wa { display: grid; grid-template-columns: minmax(250px, 340px) 1fr; height: calc(100dvh - 20rem); min-height: 420px;
      border: 1px solid var(--color-border); border-radius: var(--radius); overflow: hidden; background: var(--color-surface); }
    .wa-lista { display: flex; flex-direction: column; border-right: 1px solid var(--color-border); min-height: 0; }
    .wa-buscar { display: flex; gap: 0.4rem; padding: 0.6rem; border-bottom: 1px solid var(--color-border); }
    .wa-buscar input { flex: 1; min-width: 0; padding: 0.45rem 0.7rem; border-radius: 999px; border: 1px solid var(--color-border); background: var(--color-bg, #f6f6f6); font: inherit; color: var(--color-text); }
    .wa-chats { overflow-y: auto; flex: 1; }
    .wa-chat { display: flex; gap: 0.65rem; align-items: center; width: 100%; padding: 0.65rem 0.75rem; border: 0; border-bottom: 1px solid var(--color-border);
      background: none; text-align: left; cursor: pointer; font: inherit; color: var(--color-text); }
    .wa-chat:hover { background: color-mix(in srgb, var(--color-text) 4%, transparent); }
    .wa-chat.activo { background: color-mix(in srgb, #25d366 12%, transparent); }
    .wa-avatar { flex: none; width: 2.6rem; height: 2.6rem; border-radius: 50%; display: grid; place-items: center; font-weight: 700;
      background: #dfe5e7; color: #54656f; font-size: 0.95rem; }
    .wa-chat-cuerpo { flex: 1; min-width: 0; }
    .wa-chat-fila { display: flex; justify-content: space-between; gap: 0.5rem; align-items: baseline; }
    .wa-chat-nombre { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .wa-chat-hora { font-size: 0.72rem; color: var(--color-text-muted); white-space: nowrap; }
    .wa-chat-hora.nuevo { color: #1fa855; font-weight: 700; }
    .wa-chat-ultimo { font-size: 0.83rem; color: var(--color-text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .wa-sin-leer { flex: none; min-width: 1.3rem; height: 1.3rem; padding: 0 0.35rem; border-radius: 999px; background: #25d366; color: #fff;
      font-size: 0.72rem; font-weight: 700; display: grid; place-items: center; }
    .wa-pie { padding: 0.5rem 0.75rem; font-size: 0.78rem; border-top: 1px solid var(--color-border); }
    .wa-pie button { background: none; border: 0; padding: 0; color: var(--color-primary); cursor: pointer; font: inherit; }

    .wa-platica { display: flex; flex-direction: column; min-height: 0; min-width: 0; }
    .wa-cabecera { display: flex; gap: 0.65rem; align-items: center; padding: 0.55rem 0.9rem; border-bottom: 1px solid var(--color-border); background: var(--color-surface); }
    .wa-cabecera small { display: block; color: var(--color-text-muted); }
    .wa-volver { display: none; }
    .wa-mensajes { flex: 1; overflow-y: auto; padding: 1rem 6%; display: flex; flex-direction: column; gap: 0.25rem;
      background-color: #efeae2; background-image: radial-gradient(rgba(0,0,0,0.035) 1px, transparent 1px); background-size: 14px 14px; }
    .wa-dia { align-self: center; margin: 0.6rem 0 0.35rem; padding: 0.2rem 0.65rem; border-radius: 7px; background: #fff; color: #54656f;
      font-size: 0.75rem; box-shadow: 0 1px 0.5px rgba(11,20,26,.13); }
    .wa-burbuja { max-width: min(75%, 34rem); padding: 0.4rem 0.55rem 0.3rem; border-radius: 8px; color: #111b21; font-size: 0.9rem;
      box-shadow: 0 1px 0.5px rgba(11,20,26,.13); overflow-wrap: anywhere; }
    .wa-texto { white-space: pre-wrap; }
    .wa-burbuja.entrante { align-self: flex-start; background: #fff; border-top-left-radius: 0; }
    .wa-burbuja.saliente { align-self: flex-end; background: #d9fdd3; border-top-right-radius: 0; }
    .wa-burbuja.fallido { background: #fde2e1; }
    .wa-meta { display: flex; justify-content: flex-end; gap: 0.35rem; align-items: center; margin-top: 0.15rem; font-size: 0.68rem; color: #667781; white-space: nowrap; }
    .wa-palomitas { color: #53bdeb; font-weight: 700; letter-spacing: -0.2em; margin-right: 0.15em; }
    .wa-error { font-size: 0.75rem; color: #b42318; margin-top: 0.2rem; white-space: normal; }
    .wa-error button { margin-left: 0.35rem; }
    .wa-escribir { display: flex; gap: 0.5rem; align-items: flex-end; padding: 0.55rem 0.75rem; background: #f0f2f5; border-top: 1px solid var(--color-border); }
    .wa-escribir textarea { flex: 1; resize: none; max-height: 8rem; padding: 0.55rem 0.8rem; border-radius: 8px; border: 0; font: inherit; color: #111b21; background: #fff; }
    .wa-enviar { flex: none; width: 2.6rem; height: 2.6rem; border-radius: 50%; border: 0; background: #00a884; color: #fff; cursor: pointer; display: grid; place-items: center; font-size: 1.1rem; }
    .wa-enviar:disabled { opacity: 0.5; cursor: default; }
    .wa-vacio { flex: 1; display: grid; place-items: center; text-align: center; color: var(--color-text-muted); padding: 2rem; background: #f0f2f5; }

    @media (max-width: 760px) {
      .wa { grid-template-columns: 1fr; height: calc(100dvh - 14rem); }
      .wa.abierto .wa-lista { display: none; }
      .wa:not(.abierto) .wa-platica { display: none; }
      .wa-volver { display: inline-flex; }
      .wa-mensajes { padding: 0.75rem; }
    }
  `,
  template: `
    @if (estado(); as e) {
      @if (!e.activa) {
        <p class="alert alert-error">
          El envío directo de WhatsApp está apagado: no puedes contestar desde aquí.
          @if (auth.tienePermiso('configuracion.editar')) { <a routerLink="/ajustes/whatsapp-conexion">Actívalo en Conexión</a>. }
        </p>
      } @else if (!e.recibe) {
        <p class="alert alert-info">Con la API oficial de Meta solo se ven los mensajes que manda el sistema. Para ver también los que llegan, vincula el WhatsApp con código QR (Evolution API).</p>
      }
    }

    <div class="wa" [class.abierto]="abierto()">
      <aside class="wa-lista" aria-label="Chats">
        <div class="wa-buscar">
          <input type="search" placeholder="Buscar, o escribe un número nuevo" aria-label="Buscar chat o número nuevo" [(ngModel)]="buscar" (ngModelChange)="filtro.set($event)" />
        </div>
        @if (estado()?.sucursal; as s) {
          <div class="wa-pie tenue">Número propio de <strong>{{ s }}</strong>. Los del general se ven desde otra sucursal.</div>
        }
        <div class="wa-chats">
          @if (numeroNuevo(); as n) {
            <button type="button" class="wa-chat" (click)="abrir(n)">
              <span class="wa-avatar" aria-hidden="true"><app-icono n="plus" /></span>
              <span class="wa-chat-cuerpo"><span class="wa-chat-nombre">Escribirle a {{ bonito(n) }}</span></span>
            </button>
          }
          @for (c of chatsFiltrados(); track c.telefono) {
            <button type="button" class="wa-chat" [class.activo]="c.telefono === abierto()" (click)="abrir(c.telefono)">
              <span class="wa-avatar" aria-hidden="true">{{ iniciales(c) }}</span>
              <span class="wa-chat-cuerpo">
                <span class="wa-chat-fila">
                  <span class="wa-chat-nombre">{{ c.nombre || bonito(c.telefono) }}</span>
                  <span class="wa-chat-hora" [class.nuevo]="c.sin_leer > 0">{{ hora(c.ultimo.fecha, true) }}</span>
                </span>
                <span class="wa-chat-fila">
                  <span class="wa-chat-ultimo">
                    @if (c.ultimo.direccion === 'saliente') {
                      @if (c.ultimo.estado === 'fallido') { <span class="debe">⚠ </span> } @else { <span class="wa-palomitas">✓✓</span> }
                    }
                    {{ c.ultimo.texto }}
                  </span>
                  @if (c.sin_leer > 0) {
                    <span class="wa-sin-leer" [attr.aria-label]="c.sin_leer + ' sin leer'">{{ c.sin_leer }}</span>
                  }
                </span>
              </span>
            </button>
          } @empty {
            <p class="tenue wa-pie">{{ cargando() ? 'Cargando…' : (buscar ? 'Ningún chat con esa búsqueda.' : 'Todavía no hay mensajes.') }}</p>
          }
        </div>
        @if (estado()?.recibe && estado()?.activa && auth.tienePermiso('configuracion.editar')) {
          <div class="wa-pie tenue">¿No aparecen los mensajes que llegan? <button type="button" (click)="recibir()">Volver a conectarlos</button></div>
        }
      </aside>

      <section class="wa-platica" aria-label="Conversación">
        @if (abierto(); as tel) {
          <header class="wa-cabecera">
            <button class="btn btn-secondary btn-sm wa-volver" type="button" (click)="cerrar()" aria-label="Volver a los chats">←</button>
            <span class="wa-avatar" aria-hidden="true">{{ iniciales(conversacion() ?? { telefono: tel, nombre: null }) }}</span>
            <div>
              <strong>{{ conversacion()?.nombre || bonito(tel) }}</strong>
              @if (conversacion()?.nombre) { <small>{{ bonito(tel) }}</small> }
            </div>
          </header>
          <div class="wa-mensajes" #lista>
            @for (m of conversacion()?.mensajes ?? []; track m.id; let i = $index) {
              @if (nuevoDia(i)) {
                <div class="wa-dia">{{ dia(m.fecha) }}</div>
              }
              <div class="wa-burbuja" [class]="'wa-burbuja ' + m.direccion" [class.fallido]="m.estado === 'fallido'">
                <span class="wa-texto">{{ m.texto }}</span>
                <div class="wa-meta">
                  @if (m.direccion === 'saliente' && m.usuario) { <span>{{ m.usuario }} ·</span> }
                  <span>{{ hora(m.fecha) }}</span>
                  @if (m.direccion === 'saliente') {
                    @if (m.estado === 'fallido') { <span title="No se envió">⚠</span> } @else { <span class="wa-palomitas" title="Enviado">✓✓</span> }
                  }
                </div>
                @if (m.estado === 'fallido') {
                  <div class="wa-error">
                    No se envió{{ m.error ? ': ' + m.error : '' }}
                    @if (estado()?.activa) {
                      <button class="btn btn-secondary btn-sm" type="button" (click)="reenviar(m)" [disabled]="enviando()">Reenviar</button>
                    }
                  </div>
                }
              </div>
            } @empty {
              <div class="wa-dia">{{ conversacion() ? 'Escribe el primer mensaje' : 'Cargando…' }}</div>
            }
          </div>
          <form class="wa-escribir" (ngSubmit)="enviar()">
            <textarea rows="1" name="texto" placeholder="Escribe un mensaje" aria-label="Mensaje" [(ngModel)]="texto"
              (keydown.enter)="alEnter($event)" [disabled]="!estado()?.activa"></textarea>
            <button class="wa-enviar" type="submit" aria-label="Enviar" [disabled]="enviando() || !texto.trim() || !estado()?.activa">➤</button>
          </form>
        } @else {
          <div class="wa-vacio">
            <div>
              <app-icono n="brand-whatsapp" />
              <p>Elige un chat para ver la conversación y contestar.<br />Los mensajes salen del WhatsApp {{ estado()?.sucursal ? 'de ' + estado()?.sucursal : 'general del taller' }}.</p>
            </div>
          </div>
        }
      </section>
    </div>
  `,
})
export class WhatsAppChats implements OnInit, OnDestroy {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  readonly auth = inject(AuthService);
  private readonly lista = viewChild<ElementRef<HTMLElement>>('lista');

  readonly chats = signal<Chat[]>([]);
  readonly estado = signal<{ activa: boolean; recibe: boolean; sucursal: string | null } | null>(null);
  readonly cargando = signal(true);
  readonly abierto = signal<string | null>(null);
  readonly conversacion = signal<Conversacion | null>(null);
  readonly enviando = signal(false);
  readonly filtro = signal('');
  buscar = '';
  texto = '';
  private revision: ReturnType<typeof setInterval> | null = null;

  readonly chatsFiltrados = computed(() => {
    const q = this.filtro().trim().toLowerCase();
    const dig = q.replace(/\D/g, '');
    if (!q) return this.chats();
    return this.chats().filter((c) => (c.nombre ?? '').toLowerCase().includes(q) || (dig !== '' && c.telefono.includes(dig)));
  });

  ngOnInit(): void {
    this.cargarChats();
    this.revision = setInterval(() => {
      if (document.hidden) return;
      this.cargarChats();
      if (this.abierto()) this.cargarConversacion(false);
    }, REVISAR_CADA_MS);
  }

  ngOnDestroy(): void {
    if (this.revision) clearInterval(this.revision);
  }

  cargarChats(): void {
    this.api.get<{ chats: Chat[]; activa: boolean; recibe: boolean; sucursal: string | null }>('whatsapp/chats').subscribe({
      next: (r) => {
        this.chats.set(r.chats);
        this.estado.set({ activa: r.activa, recibe: r.recibe, sucursal: r.sucursal });
        this.cargando.set(false);
      },
      error: (e: HttpErrorResponse) => {
        this.cargando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  abrir(telefono: string): void {
    if (this.abierto() !== telefono) {
      this.conversacion.set(null);
      this.texto = '';
    }
    this.abierto.set(telefono);
    this.cargarConversacion(true);
  }

  cerrar(): void {
    this.abierto.set(null);
    this.conversacion.set(null);
  }

  private cargarConversacion(bajar: boolean): void {
    const tel = this.abierto();
    if (!tel) return;
    this.api.get<Conversacion>(`whatsapp/chats/${tel}`).subscribe({
      next: (c) => {
        if (this.abierto() !== tel) return;
        const antes = this.conversacion()?.mensajes.length ?? 0;
        const el = this.lista()?.nativeElement;
        // si estaba hasta abajo (o llegaron mensajes nuevos) se baja; si estaba leyendo arriba, se queda
        const alFondo = !el || el.scrollHeight - el.scrollTop - el.clientHeight < 80;
        this.conversacion.set(c);
        if (bajar || (c.mensajes.length > antes && alFondo)) this.bajar();
        // al abrirlo se marcaron como leídos
        this.chats.update((l) => l.map((x) => (x.telefono === tel ? { ...x, sin_leer: 0 } : x)));
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  private bajar(): void {
    setTimeout(() => {
      const el = this.lista()?.nativeElement;
      if (el) el.scrollTop = el.scrollHeight;
    });
  }

  /** Enter manda; Shift + Enter hace un renglón nuevo. */
  alEnter(e: Event): void {
    const k = e as KeyboardEvent;
    if (k.shiftKey) return;
    k.preventDefault();
    this.enviar();
  }

  enviar(): void {
    const tel = this.abierto();
    const texto = this.texto.trim();
    if (!tel || !texto || this.enviando()) return;
    this.enviando.set(true);
    this.api.post<{ telefono: string }>(`whatsapp/chats/${tel}`, { texto }).subscribe({
      next: (r) => {
        this.enviando.set(false);
        this.texto = '';
        // un número nuevo queda con su clave (con lada)
        if (r.telefono && r.telefono !== tel) this.abierto.set(r.telefono);
        this.cargarConversacion(true);
        this.cargarChats();
      },
      error: (e: HttpErrorResponse) => {
        this.enviando.set(false);
        this.avisos.fallo(e);
        this.cargarConversacion(true);
      },
    });
  }

  reenviar(m: Mensaje): void {
    this.enviando.set(true);
    this.api.post<{ message: string }>(`whatsapp/mensajes/${m.id}/reenviar`, {}).subscribe({
      next: () => {
        this.enviando.set(false);
        this.cargarConversacion(true);
        this.cargarChats();
      },
      error: (e: HttpErrorResponse) => {
        this.enviando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  /** Si en el buscador hay un número de 10 dígitos o más que no tiene chat, se ofrece escribirle. */
  readonly numeroNuevo = computed(() => {
    const dig = this.filtro().replace(/\D/g, '');
    if (dig.length < 10 || dig.length > 15 || dig.length !== this.filtro().replace(/[\s\-()+]/g, '').length) return null;
    const conLada = dig.length === 10 ? '52' + dig : dig;
    return this.chats().some((c) => c.telefono.endsWith(dig.slice(-10))) ? null : conLada;
  });

  recibir(): void {
    this.api.post<{ message: string }>('whatsapp/chats/recibir', {}).subscribe({
      next: (r) => this.avisos.ok(r.message),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  nuevoDia(i: number): boolean {
    const m = this.conversacion()?.mensajes ?? [];
    return i === 0 || new Date(m[i].fecha).toDateString() !== new Date(m[i - 1].fecha).toDateString();
  }

  dia(fecha: string): string {
    const d = new Date(fecha);
    const hoy = new Date();
    const ayer = new Date();
    ayer.setDate(hoy.getDate() - 1);
    if (d.toDateString() === hoy.toDateString()) return 'Hoy';
    if (d.toDateString() === ayer.toDateString()) return 'Ayer';
    return d.toLocaleDateString('es-MX', { day: 'numeric', month: 'long', year: d.getFullYear() === hoy.getFullYear() ? undefined : 'numeric' });
  }

  /** "14:05"; en la lista, si no es de hoy, "ayer" o la fecha corta. */
  hora(fecha: string, enLista = false): string {
    const d = new Date(fecha);
    const hoy = new Date();
    if (!enLista || d.toDateString() === hoy.toDateString()) {
      return d.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
    }
    const ayer = new Date();
    ayer.setDate(hoy.getDate() - 1);
    return d.toDateString() === ayer.toDateString() ? 'Ayer' : d.toLocaleDateString('es-MX', { day: '2-digit', month: '2-digit', year: '2-digit' });
  }

  /** 525512345678 => 55 1234 5678 (sin lada de México). */
  bonito(tel: string): string {
    const diez = tel.length === 12 && tel.startsWith('52') ? tel.slice(2) : tel;
    return diez.length === 10 ? `${diez.slice(0, 2)} ${diez.slice(2, 6)} ${diez.slice(6)}` : `+${tel}`;
  }

  iniciales(c: { nombre: string | null; telefono: string }): string {
    if (!c.nombre) return '#';
    return c.nombre.split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]).join('').toUpperCase();
  }
}
