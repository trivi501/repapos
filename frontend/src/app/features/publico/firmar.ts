import { HttpErrorResponse } from '@angular/common/http';
import { AfterViewChecked, Component, ElementRef, OnInit, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AppIcono } from '../../shared/icono';

interface Nota {
  tipo: 'orden' | 'consola';
  titulo: string;
  taller: string | null;
  logo_url: string | null;
  folio: string;
  cliente: string | null;
  filas: [string, string][];
  terminos: string;
  pdf: string;
  firmado: { fecha: string; nombre: string; imagen: string | null } | null;
}

/**
 * Firma de enterado: el cliente abre el enlace de WhatsApp (o se le pasa la tablet en el mostrador),
 * revisa su nota y firma con el dedo. No necesita cuenta.
 */
@Component({
  selector: 'app-firmar',
  imports: [AppIcono, FormsModule],
  template: `
    <main class="consulta-publica">
      @if (noExiste()) {
        <div class="card contenido tarjeta-publica"><h1>No encontramos esta nota</h1><p class="tenue">Revisa el enlace o pídelo de nuevo al taller.</p></div>
      }
      @if (nota(); as n) {
        <div class="card contenido tarjeta-publica">
          <div class="venta-centro">
            @if (n.logo_url) {
              <img class="logo-publico" [src]="n.logo_url" alt="" />
            }
            <h1>{{ n.taller }}</h1>
            <p class="tenue">{{ n.titulo }} · Folio <strong>{{ n.folio }}</strong></p>
          </div>

          <dl class="nota-datos">
            <dt>Cliente</dt><dd>{{ n.cliente }}</dd>
            @for (f of n.filas; track f[0]) {
              <dt>{{ f[0] }}</dt><dd>{{ f[1] }}</dd>
            }
          </dl>
          <p><a [href]="n.pdf" target="_blank" rel="noopener"><app-icono n="file-text" /> Ver la nota completa en PDF</a></p>

          @if (n.terminos) {
            <details class="terminos">
              <summary>Términos y condiciones</summary>
              <ul>
                @for (t of lineas(n.terminos); track $index) {
                  <li>{{ t }}</li>
                }
              </ul>
            </details>
          }

          @if (n.firmado; as f) {
            <div class="firmado">
              <strong><app-icono n="circle-check" /> Firmado de enterado</strong>
              <span class="tenue">{{ f.nombre }} · {{ f.fecha }}</span>
              @if (f.imagen) {
                <img [src]="f.imagen" alt="Firma" />
              }
            </div>
          } @else {
            <h2>Firma de enterado</h2>
            <p class="tenue">Firma con tu dedo dentro del recuadro.</p>
            <div class="lienzo-caja">
              <canvas
                #lienzo
                (pointerdown)="empezar($event)"
                (pointermove)="trazar($event)"
                (pointerup)="terminar()"
                (pointercancel)="terminar()"
                (pointerleave)="terminar()"
              ></canvas>
              @if (!hayTrazo()) {
                <span class="pista">Firma aquí</span>
              }
            </div>
            <button type="button" class="btn btn-secondary btn-sm" (click)="borrar()">Borrar y volver a firmar</button>

            <div class="form-field separado">
              <label for="nombre">Tu nombre</label>
              <input id="nombre" [(ngModel)]="nombre" autocomplete="name" />
            </div>
            <label class="acepto">
              <input type="checkbox" [(ngModel)]="acepto" />
              Revisé mi nota{{ n.terminos ? ' y acepto los términos y condiciones' : '' }}.
            </label>
            @if (error()) {
              <p class="error">{{ error() }}</p>
            }
            <button type="button" class="btn btn-primary btn-block" [disabled]="enviando()" (click)="enviar(n)">
              {{ enviando() ? 'Guardando…' : 'Firmar de enterado' }}
            </button>
          }
        </div>
      }
    </main>
  `,
  styles: `
    .nota-datos { display: grid; grid-template-columns: max-content 1fr; gap: 0.3rem 0.8rem; margin: 1rem 0; }
    .nota-datos dt { color: var(--color-text); opacity: 0.65; font-size: 0.85rem; }
    .nota-datos dd { margin: 0; font-weight: 500; }
    .terminos { margin: 0.5rem 0 1rem; font-size: 0.85rem; }
    .terminos ul { padding-left: 1.1rem; }
    .lienzo-caja { position: relative; border: 2px dashed var(--color-border); border-radius: var(--radius); background: #fff; margin: 0.5rem 0; }
    canvas { display: block; width: 100%; height: 200px; touch-action: none; cursor: crosshair; }
    .pista { position: absolute; inset: 0; display: grid; place-items: center; color: #9ca3af; pointer-events: none; font-size: 1.1rem; }
    .acepto { display: flex; gap: 0.5rem; align-items: flex-start; margin: 0.75rem 0; }
    .btn-block { width: 100%; }
    .error { color: #dc2626; }
    .firmado { display: flex; flex-direction: column; gap: 0.35rem; align-items: center; padding: 1rem; border-radius: var(--radius); background: var(--tint-success-strong, var(--tint-neutral)); }
    .firmado img { max-width: 100%; max-height: 140px; background: #fff; border-radius: var(--radius); padding: 0.25rem; }
  `,
})
export class Firmar implements OnInit, AfterViewChecked {
  private readonly api = inject(ApiService);
  private readonly route = inject(ActivatedRoute);
  private readonly lienzo = viewChild<ElementRef<HTMLCanvasElement>>('lienzo');

  readonly nota = signal<Nota | null>(null);
  readonly noExiste = signal(false);
  readonly hayTrazo = signal(false);
  readonly enviando = signal(false);
  readonly error = signal('');

  nombre = '';
  acepto = false;

  private ctx: CanvasRenderingContext2D | null = null;
  private dibujando = false;
  private ultimo: { x: number; y: number } | null = null;
  private puntos = 0;

  private get ruta(): string {
    const p = this.route.snapshot.paramMap;
    return `publico/firma/${encodeURIComponent(p.get('tipo') ?? '')}/${encodeURIComponent(p.get('token') ?? '')}`;
  }

  ngOnInit(): void {
    this.api.get<Nota>(this.ruta).subscribe({
      next: (n) => {
        this.nota.set(n);
        this.nombre = n.cliente ?? '';
      },
      error: () => this.noExiste.set(true),
    });
  }

  /** El lienzo aparece cuando llega la nota: se prepara a la resolución de la pantalla para que la firma no salga borrosa. */
  ngAfterViewChecked(): void {
    const c = this.lienzo()?.nativeElement;
    if (!c || this.ctx) return;
    const r = window.devicePixelRatio || 1;
    c.width = Math.round(c.clientWidth * r);
    c.height = Math.round(c.clientHeight * r);
    this.ctx = c.getContext('2d');
    if (!this.ctx) return;
    this.ctx.scale(r, r);
    this.ctx.lineWidth = 2.4;
    this.ctx.lineCap = 'round';
    this.ctx.lineJoin = 'round';
    this.ctx.strokeStyle = '#111';
  }

  lineas(t: string): string[] {
    return t.split('\n').map((l) => l.trim()).filter(Boolean);
  }

  private punto(e: PointerEvent): { x: number; y: number } {
    const r = (e.target as HTMLCanvasElement).getBoundingClientRect();
    return { x: e.clientX - r.left, y: e.clientY - r.top };
  }

  empezar(e: PointerEvent): void {
    if (!this.ctx) return;
    e.preventDefault();
    (e.target as HTMLCanvasElement).setPointerCapture(e.pointerId);
    this.dibujando = true;
    this.ultimo = this.punto(e);
    // un toque solo deja un punto
    this.ctx.beginPath();
    this.ctx.arc(this.ultimo.x, this.ultimo.y, 1.2, 0, Math.PI * 2);
    this.ctx.fillStyle = '#111';
    this.ctx.fill();
  }

  trazar(e: PointerEvent): void {
    if (!this.dibujando || !this.ctx || !this.ultimo) return;
    e.preventDefault();
    const p = this.punto(e);
    this.ctx.beginPath();
    this.ctx.moveTo(this.ultimo.x, this.ultimo.y);
    this.ctx.lineTo(p.x, p.y);
    this.ctx.stroke();
    // cuenta lo que mide el trazo (no los puntos): un dedo manda muchos, un mouse pocos
    this.puntos += Math.hypot(p.x - this.ultimo.x, p.y - this.ultimo.y);
    this.ultimo = p;
    if (this.puntos > 40) this.hayTrazo.set(true);
  }

  terminar(): void {
    this.dibujando = false;
    this.ultimo = null;
  }

  borrar(): void {
    const c = this.lienzo()?.nativeElement;
    if (!c || !this.ctx) return;
    this.ctx.save();
    this.ctx.setTransform(1, 0, 0, 1, 0, 0);
    this.ctx.clearRect(0, 0, c.width, c.height);
    this.ctx.restore();
    this.puntos = 0;
    this.hayTrazo.set(false);
  }

  enviar(n: Nota): void {
    this.error.set('');
    if (!this.hayTrazo()) return this.error.set('Primero firma dentro del recuadro.');
    if (!this.nombre.trim()) return this.error.set('Escribe tu nombre.');
    if (!this.acepto) return this.error.set('Marca la casilla para poder firmar.');
    const firma = this.lienzo()!.nativeElement.toDataURL('image/png');
    this.enviando.set(true);
    this.api.post<Nota>(this.ruta, { firma, nombre: this.nombre.trim(), acepto: true }).subscribe({
      next: (r) => {
        this.enviando.set(false);
        this.nota.set({ ...n, firmado: r.firmado });
        window.scrollTo({ top: 0, behavior: 'smooth' });
      },
      error: (e: HttpErrorResponse) => {
        this.enviando.set(false);
        this.error.set(e.error?.message ?? 'No se pudo guardar la firma. Inténtalo de nuevo.');
      },
    });
  }
}
