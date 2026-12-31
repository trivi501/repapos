import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnDestroy, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DialogoService } from '../../core/services/dialogo.service';
import { AppIcono } from '../../shared/icono';
import { DineroPipe } from '../../shared/ui';

type Plan = 'mensual' | 'anual';

interface Pago {
  id: number;
  /** mensual, anual o "3 meses" (anotado a mano). */
  plan: string;
  importe: number;
  moneda: string;
  automatico: boolean;
  hasta: string;
  recibo_url: string | null;
  created_at: string;
}

interface Datos {
  taller: { id: number; nombre: string };
  vigente: boolean;
  estado_texto: string;
  dias_restantes: number | null;
  precio_mensual: number;
  precio_anual: number;
  precio_mensual_usd: number;
  precio_anual_usd: number;
  moneda: string;
  datos_pago: string;
  contacto: string | null;
  /** null = sin pago en línea: se paga como dice `datos_pago`. */
  en_linea: {
    puede_pagar: boolean;
    /** En pesos se paga con Mercado Pago (si no, con Stripe). */
    mercado_pago: boolean;
    dolares: boolean;
    prueba: boolean;
    /** Correo que se propone para pagar en Mercado Pago. */
    correo: string;
    automatico: boolean;
    cobro_fallido: boolean;
    cancela: boolean;
  } | null;
  pagos: Pago[];
  /** Programa de referidos (solo el administrador): su enlace y lo que lleva ganado. */
  referidos: {
    enlace: string;
    codigo: string;
    porcentaje: number;
    talleres: number;
    totales: { moneda: string; ganado: number; pendiente: number }[];
  } | null;
}

@Component({
  selector: 'app-suscripcion',
  imports: [AppIcono, DatePipe, DineroPipe, FormsModule],
  template: `
    @if (d(); as x) {
      <div class="encabezado"><h1>Suscripción de {{ x.taller.nombre }}</h1></div>

      <div aria-live="polite">
        @switch (regreso()) {
          @case ('confirmado') { <div class="alert alert-success">Recibimos tu pago. {{ x.estado_texto }}.</div> }
          @case ('esperando') { <div class="alert alert-info">Estamos esperando la confirmación de tu pago. Con tarjeta suele tardar unos minutos; con OXXO o transferencia, hasta un día hábil. Tu plan se activa solo.</div> }
          @case ('cancelado') { <div class="alert alert-info">No se hizo ningún cobro. Puedes intentarlo cuando quieras.</div> }
        }
      </div>

      <div class="rejilla-2 ancho-5xl alinear-arriba">
        <div class="card contenido">
          <h2>Estado de tu cuenta</h2>
          <p class="muy-grande" [class.a-favor]="x.vigente" [class.debe]="!x.vigente">{{ x.estado_texto }}</p>
          @if (x.vigente && x.dias_restantes !== null) {
            <p class="tenue">{{ x.dias_restantes === 1 ? 'Te queda 1 día.' : 'Te quedan ' + x.dias_restantes + ' días.' }}</p>
          }
          @if (!x.vigente) {
            <p>Tu acceso está pausado. <b>Tus datos siguen guardados</b>: en cuanto se active tu plan, todo vuelve a estar como lo dejaste.</p>
          }
          @if (x.en_linea?.automatico) {
            @if (x.en_linea?.cobro_fallido) {
              <p class="debe"><b>No se pudo cobrar tu tarjeta.</b> Cámbiala o revisa que tenga saldo para no perder el acceso.</p>
            } @else if (x.en_linea?.cancela) {
              <p>Cancelaste el cobro automático: ya no se te cobrará y sigues entrando hasta esa fecha.</p>
            } @else {
              <p>El cobro automático está activo: tu plan se renueva solo.</p>
            }
            @if (x.en_linea?.mercado_pago) {
              <div class="acciones-fila">
                <button type="button" class="btn" [class.btn-primary]="x.en_linea?.cobro_fallido" [class.btn-secondary]="!x.en_linea?.cobro_fallido" [disabled]="abriendo()" (click)="administrar()">Cambiar mi tarjeta</button>
                <button type="button" class="btn btn-secondary" [disabled]="abriendo()" (click)="cancelar()">Cancelar cobro automático</button>
              </div>
            } @else {
              <button type="button" class="btn btn-primary" [disabled]="abriendo()" (click)="administrar()">{{ x.en_linea?.cobro_fallido ? 'Cambiar mi tarjeta' : 'Administrar mi pago' }}</button>
              <p class="ayuda">Ahí cambias tu tarjeta, ves tus recibos o cancelas el cobro automático.</p>
            }
          }
          <p class="ayuda">Número de cuenta: #{{ x.taller.id }}</p>
        </div>

        @if (!x.en_linea?.automatico) {
          <div class="card contenido">
            <h2>Activar o renovar tu plan</h2>
            @if (x.en_linea?.puede_pagar) {
              @if (x.en_linea?.prueba) {
                <div class="alert alert-info">
                  Modo de prueba: no se cobra dinero real.
                  @if (conMercadoPago()) {
                    Antes de pagar, inicia sesión en Mercado Pago con tu cuenta de comprador de prueba en este mismo navegador. Con tu cuenta real lo rechaza.
                  }
                </div>
              }
              @if (x.en_linea?.dolares && x.precio_mensual_usd && x.precio_anual_usd) {
                <div class="monedas" role="group" aria-label="Moneda">
                  <button type="button" class="btn btn-sm" [class.btn-primary]="!usd()" [class.btn-secondary]="usd()" [attr.aria-pressed]="!usd()" (click)="usd.set(false)">Pesos</button>
                  <button type="button" class="btn btn-sm" [class.btn-primary]="usd()" [class.btn-secondary]="!usd()" [attr.aria-pressed]="usd()" (click)="usd.set(true)">Dólares</button>
                </div>
              }
              <div class="rejilla-2 separado-abajo">
                <div class="plan"><span>Mensual</span><strong>{{ precio('mensual') }}</strong>
                  <button type="button" class="btn btn-secondary" [disabled]="abriendo()" (click)="pagar('mensual', true)">Pagar por mes</button>
                </div>
                <div class="plan destacado"><span>Anual</span><strong>{{ precio('anual') }}</strong>
                  <button type="button" class="btn btn-primary" [disabled]="abriendo()" (click)="pagar('anual', true)">Pagar por año</button>
                </div>
              </div>
              @if (conMercadoPago()) {
                <div class="form-field">
                  <label for="correo-pago">{{ x.en_linea?.prueba ? 'Correo del comprador de prueba de Mercado Pago' : 'Correo con el que vas a pagar en Mercado Pago' }}</label>
                  <input id="correo-pago" type="email" autocomplete="email" aria-describedby="ayuda-correo" [ngModel]="correo()" (ngModelChange)="correo.set($event)" />
                  <small class="ayuda" id="ayuda-correo">Para pagar por mes o por año debe ser el mismo de tu cuenta de Mercado Pago; si no, rechaza el pago.</small>
                </div>
              }
              <p class="ayuda">Los planes de arriba se cobran a tu tarjeta y se renuevan solos. Los cancelas cuando quieras desde aquí.</p>
              <button type="button" class="btn btn-secondary unico" [disabled]="abriendo()" (click)="pagar('anual', false)">Pagar un año, sin renovación</button>
              <p class="ayuda">{{ usd() ? 'Con tarjeta.' : 'Con tarjeta, OXXO o transferencia.' }} No se vuelve a cobrar.</p>
              @if (x.contacto) {
                <p class="ayuda">¿Prefieres pagar de otra forma? <a [href]="x.contacto" target="_blank" rel="noopener">Escríbenos por WhatsApp</a>.</p>
              }
              <p class="ayuda seguro"><app-icono n="lock" /> El pago se hace en la página de {{ conMercadoPago() ? 'Mercado Pago' : 'Stripe' }}. RepaPOS no ve ni guarda tu tarjeta.</p>
            } @else {
              <div class="rejilla-2 separado-abajo">
                <div class="plan"><span>Mensual</span><strong>{{ x.precio_mensual | dinero }}</strong>@if (x.precio_mensual_usd) {<span>o {{ x.precio_mensual_usd }} dólares</span>}</div>
                <div class="plan destacado"><span>Anual</span><strong>{{ x.precio_anual | dinero }}</strong>@if (x.precio_anual_usd) {<span>o {{ x.precio_anual_usd }} dólares</span>}</div>
              </div>
              <p class="etiqueta-campo">Cómo pagar:</p>
              <p class="texto-renglones">{{ x.datos_pago }}</p>
              @if (x.contacto) {
                <a class="btn btn-whatsapp" [href]="x.contacto" target="_blank" rel="noopener">Escribir por WhatsApp para activar</a>
              }
              <p class="ayuda">Al confirmar tu pago activamos tu plan y te avisamos.</p>
            }
          </div>
        }
      </div>

      @if (x.pagos.length) {
        <div class="card contenido ancho-5xl pagos">
          <h2>Tus pagos</h2>
          <ul>
            @for (p of x.pagos; track p.id) {
              <li>
                <span><b>{{ p.created_at | date: 'dd/MM/yyyy' }}</b> · Plan {{ p.plan }}<small>{{ p.automatico ? 'Cobro automático' : 'Pago único' }}, hasta el {{ p.hasta.slice(0, 10).split('-').reverse().join('/') }}</small></span>
                <span class="importe">{{ p.importe | dinero }} {{ p.moneda }}
                  @if (p.recibo_url) { <a [href]="p.recibo_url" target="_blank" rel="noopener" [attr.aria-label]="'Recibo del ' + (p.created_at | date: 'dd/MM/yyyy')">Recibo</a> }
                </span>
              </li>
            }
          </ul>
        </div>
      }

      @if (x.referidos; as r) {
        <div class="card contenido ancho-5xl referidos">
          <h2><app-icono n="users" /> Recomienda RepaPOS y gana el {{ r.porcentaje }} %</h2>
          <p>Comparte tu enlace con otros talleres. Si se registran con él, te toca el <b>{{ r.porcentaje }} %</b> de todo lo que paguen de su suscripción, mientras sigan pagando.</p>
          <div class="enlace-ref">
            <input readonly [value]="r.enlace" aria-label="Tu enlace para recomendar" (focus)="$any($event.target).select()" />
            <button class="btn btn-secondary" type="button" (click)="copiar(r.enlace)"><app-icono n="copy" /> Copiar</button>
            <a class="btn btn-primary" target="_blank" rel="noopener" [href]="compartirWhatsapp(r.enlace)"><app-icono n="brand-whatsapp" /> Mandar por WhatsApp</a>
          </div>
          <p class="ayuda">Tu código: <b>{{ r.codigo }}</b></p>
          <div class="cifras-ref">
            <div><span class="tenue">Talleres que trajiste</span><b>{{ r.talleres }}</b></div>
            @for (t of r.totales; track t.moneda) {
              <div><span class="tenue">Ganado ({{ t.moneda }})</span><b>{{ t.ganado | dinero }}</b></div>
              <div><span class="tenue">Por pagarte ({{ t.moneda }})</span><b class="a-favor">{{ t.pendiente | dinero }}</b></div>
            } @empty {
              <div><span class="tenue">Ganado</span><b>{{ 0 | dinero }}</b></div>
            }
          </div>
        </div>
      }
    }
  `,
  styles: `
    .monedas { display: flex; gap: 0.4rem; margin-bottom: 0.75rem; }
    .plan .btn { justify-content: center; width: 100%; margin-top: 0.75rem; }
    .unico { justify-content: center; width: 100%; margin-top: 0.75rem; }
    .contenido .btn { min-height: 2.75rem; }
    .pagos { margin-top: 1rem; }
    .pagos ul { margin: 0; padding: 0; list-style: none; }
    .pagos li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0.25rem 1rem; padding: 0.7rem 0; border-top: 1px solid var(--color-border); }
    .pagos small { display: block; color: var(--color-text-muted); }
    .importe { font-variant-numeric: tabular-nums; }
    .referidos { margin-top: 1rem; }
    .referidos h2 { display: flex; align-items: center; gap: 0.4rem; }
    .enlace-ref { display: flex; flex-wrap: wrap; gap: 0.5rem; }
    .enlace-ref input { flex: 1 1 16rem; min-width: 0; padding: 0.55rem 0.75rem; border: 1px solid var(--color-border); border-radius: var(--radius-sm); background: var(--color-surface); color: inherit; font: inherit; }
    .cifras-ref { display: grid; grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr)); gap: 0.75rem; margin-top: 0.75rem; }
    .cifras-ref div { display: grid; gap: 0.15rem; padding: 0.6rem 0.8rem; border: 1px solid var(--color-border); border-radius: var(--radius-sm); }
    .cifras-ref b { font-size: 1.2rem; }
    .importe a { display: inline-block; padding: 0.35rem 0 0.35rem 0.5rem; }
  `,
})
export class Suscripcion implements OnInit, OnDestroy {
  private readonly api = inject(ApiService);
  private readonly auth = inject(AuthService);
  private readonly avisos = inject(AvisosService);
  private readonly dialogo = inject(DialogoService);
  private readonly route = inject(ActivatedRoute);

  readonly d = signal<Datos | null>(null);
  readonly usd = signal(false);
  readonly abriendo = signal(false);
  readonly correo = signal('');
  readonly conMercadoPago = computed(() => !!this.d()?.en_linea?.mercado_pago && !this.usd());
  /** Cómo volvió de la página de pago (?pago=enviado o cancelado). */
  private readonly vuelta = signal<string | null>(null);
  private reloj?: ReturnType<typeof setTimeout>;

  copiar(texto: string): void {
    navigator.clipboard?.writeText(texto).then(
      () => this.avisos.ok('Enlace copiado.'),
      () => this.avisos.fallo('No se pudo copiar: selecciónalo y cópialo a mano.'),
    );
  }

  compartirWhatsapp(enlace: string): string {
    return 'https://wa.me/?text=' + encodeURIComponent(`Te recomiendo RepaPOS para administrar tu taller (reparaciones, ventas, inventario y caja). Regístrate con mi enlace y pruébalo gratis: ${enlace}`);
  }
  private intentos = 0;

  readonly regreso = computed(() => {
    if (this.vuelta() === 'cancelado') return 'cancelado';
    if (this.vuelta() !== 'enviado') return null;
    return this.pagoReciente() ? 'confirmado' : 'esperando';
  });

  /** El aviso de Stripe ya llegó: hay un pago de los últimos 15 minutos. */
  private readonly pagoReciente = computed(() => {
    const ultimo = this.d()?.pagos[0];
    return !!ultimo && Date.now() - new Date(ultimo.created_at).getTime() < 15 * 60000;
  });

  ngOnInit(): void {
    this.vuelta.set(this.route.snapshot.queryParamMap.get('pago'));
    this.cargar();
    // en la app de Android el pago se abre en el navegador: al volver se actualiza
    document.addEventListener('visibilitychange', this.alVolver);
    // "Atrás" desde la página de pago puede revivir esta pantalla con los botones apagados
    window.addEventListener('pageshow', this.alVolver);
  }

  ngOnDestroy(): void {
    clearTimeout(this.reloj);
    document.removeEventListener('visibilitychange', this.alVolver);
    window.removeEventListener('pageshow', this.alVolver);
  }

  private readonly alVolver = (e: Event) => {
    if (document.visibilityState !== 'visible' || (e.type === 'pageshow' && !(e as PageTransitionEvent).persisted)) return;
    this.abriendo.set(false);
    this.cargar();
  };

  private cargar(): void {
    clearTimeout(this.reloj);
    this.api.get<Datos>('suscripcion', this.vuelta() === 'enviado' ? { revisar: 1 } : {}).subscribe({
      next: (d) => {
        const cambio = d.vigente !== this.auth.usuarioActual()?.taller?.vigente;
        // solo la primera vez, para no borrar lo que esté escribiendo
        if (!this.d()) this.correo.set(d.en_linea?.correo ?? '');
        this.d.set(d);
        // el resto del sistema debe enterarse de que ya puede (o ya no puede) trabajar
        if (cambio) this.auth.refrescar().subscribe({ error: () => undefined });
        if (this.regreso() === 'esperando' && this.intentos++ < 8) this.reloj = setTimeout(() => this.cargar(), 5000);
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  precio(plan: Plan): string {
    const x = this.d()!;
    if (this.usd()) return `${plan === 'anual' ? x.precio_anual_usd : x.precio_mensual_usd} dólares`;
    return new DineroPipe().transform(plan === 'anual' ? x.precio_anual : x.precio_mensual);
  }

  pagar(plan: Plan, automatico: boolean): void {
    const correo = this.correo().trim();
    if (automatico && this.conMercadoPago() && !/^\S+@\S+\.\S+$/.test(correo)) {
      this.avisos.fallo('Escribe el correo con el que vas a pagar en Mercado Pago.');
      document.getElementById('correo-pago')?.focus();
      return;
    }
    this.abrir('suscripcion/pagar', { plan, automatico, moneda: this.usd() ? 'USD' : 'MXN', correo: correo || null });
  }

  async cancelar(): Promise<void> {
    if (!(await this.dialogo.confirmar('¿Cancelar el cobro automático? Conservas lo que ya pagaste y puedes volver a activarlo después.', { aceptar: 'Sí, cancelar el cobro', cancelar: 'Conservarlo' }))) return;
    this.abriendo.set(true);
    this.api.post<{ message: string }>('suscripcion/cancelar', {}).subscribe({
      next: (r) => {
        this.abriendo.set(false);
        this.vuelta.set(null);
        this.avisos.ok(r.message);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => {
        this.abriendo.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  administrar(): void {
    this.abrir('suscripcion/portal', {});
  }

  private abrir(ruta: string, datos: Record<string, unknown>): void {
    this.abriendo.set(true);
    this.api.post<{ url: string }>(ruta, datos).subscribe({
      next: (r) => {
        location.href = r.url;
        // si se abrió fuera (app de Android) esta pantalla sigue aquí
        setTimeout(() => this.abriendo.set(false), 4000);
      },
      error: (e: HttpErrorResponse) => {
        this.abriendo.set(false);
        this.avisos.fallo(e);
      },
    });
  }
}
