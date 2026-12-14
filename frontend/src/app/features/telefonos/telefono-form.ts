import { HttpErrorResponse } from '@angular/common/http';
import { AfterViewInit, ChangeDetectorRef, Component, ElementRef, OnInit, inject, input, output, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService, AvisoWhatsapp } from '../../core/services/avisos.service';
import { DineroPipe, FechaPipe, fechaISO } from '../../shared/ui';
import { DetectarUsb, TelefonoUsb, nombreTelefonoUsb } from '../../shared/detectar-usb/detectar-usb';
import { PlantillaServicio, PlantillasServicio } from '../../shared/plantillas-servicio/plantillas-servicio';
import type { Telefono } from './telefonos';
import { MOTIVOS_NO_QUEDO } from '../../shared/motivos-no-quedo';
import { DialogoService } from '../../core/services/dialogo.service';
import { AppIcono } from '../../shared/icono';

const ULTIMO_LOCATARIO = 'taller_ultimo_locatario';

function vacio(locatario = '') {
  return {
    locatario, whatsapp: '', fecha_recibido: fechaISO(), prioridad: 'MEDIA', modelo: '', serie: '', imei: '', pin: '', trabajo: '', notas: '',
    total: 0, costo: null as number | null, pagado: 0, resultado: 'EN TALLER', motivo_no_quedo: '', entregado: false,
  };
}

/** Alta y edición de un teléfono de locatario, en una ventana sobre la lista. */
@Component({
  selector: 'app-telefono-form',
  imports: [AppIcono, FormsModule, DineroPipe, FechaPipe, DetectarUsb, PlantillasServicio],
  templateUrl: './telefono-form.html',
  host: { '(document:keydown.escape)': 'alEscape($event)' },
  styles: `
    .modal-telefono { max-width: 760px; }
  `,
})
export class TelefonoForm implements OnInit, AfterViewInit {
  private readonly dialogo = inject(DialogoService);
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  // la app no usa zone.js: al cambiar `m` desde una respuesta del servidor hay que pedir que se redibuje
  private readonly cdr = inject(ChangeDetectorRef);
  readonly auth = inject(AuthService);

  /** null = alta de un teléfono nuevo. */
  readonly telefonoId = input<number | null>(null);
  /** Abrir directo en la parte de eliminar. */
  readonly irAEliminar = input(false);
  readonly cerrar = output<void>();
  /** Se guardó algo: la lista se tiene que recargar. */
  readonly guardado = output<void>();

  readonly locatarios = signal<{ id: number; nombre: string; whatsapp: string | null }[]>([]);
  readonly guardando = signal(false);
  readonly fechaEntrega = signal<string | null>(null);
  readonly cobros = signal(0);
  readonly errores = signal<string[]>([]);
  private readonly zonaEliminar = viewChild<ElementRef<HTMLElement>>('zonaEliminar');
  private readonly campoLocatario = viewChild<ElementRef<HTMLInputElement>>('campoLocatario');

  m = vacio(sessionStorage.getItem(ULTIMO_LOCATARIO) ?? '');
  destinoCobros = '';
  readonly motivos = MOTIVOS_NO_QUEDO;

  // ---- cerrar la ventana: solo con un clic que empiece y termine en el fondo oscuro.
  // La lista de locatarios (datalist) se dibuja encima del fondo: al elegir un nombre, el clic llegaba al fondo y cerraba.
  private presionoFondo = false;

  alPresionarFondo(e: MouseEvent): void {
    this.presionoFondo = e.target === e.currentTarget;
  }

  alSoltarFondo(e: MouseEvent): void {
    if (this.presionoFondo && e.target === e.currentTarget) this.cerrar.emit();
    this.presionoFondo = false;
  }

  /** Escape cierra la ventana, salvo si se está usando la lista de un campo (Escape solo cierra esa lista). */
  alEscape(e: Event): void {
    const campo = e.target as HTMLElement | null;
    if (campo?.tagName === 'INPUT' && campo.hasAttribute('list')) return;
    if (campo?.tagName === 'SELECT') return;
    this.cerrar.emit();
  }

  /** Veces que este mismo equipo (por serie o IMEI) ya pasó por el taller: para ver si entra en garantía. */
  readonly yaVino = signal<Telefono[]>([]);

  /** Plantilla de servicio (FRP por ISP $250…): llena el trabajo y el monto. */
  usarPlantilla(p: PlantillaServicio): void {
    this.m.trabajo = p.nombre;
    this.m.total = p.precio;
    this.cdr.markForCheck();
  }

  /** Teléfono detectado por USB: modelo con su marca, serie e IMEI; y se busca si ya vino antes. */
  usarTelefono(t: TelefonoUsb): void {
    const nombre = nombreTelefonoUsb(t);
    if (t.modelo && nombre) this.m.modelo = nombre;   // en modo de flasheo no dice el modelo: se deja lo escrito
    if (t.serial) this.m.serie = t.serial;
    if (t.imei) this.m.imei = t.imei;
    this.yaVino.set([]);
    this.cdr.markForCheck();
    const ident = [t.serial, t.imei].filter(Boolean).join(',');
    if (!ident) return;
    this.api.get<{ data: Telefono[] }>('telefonos', { ident, por_pagina: 10 }).subscribe((r) => {
      this.yaVino.set(r.data.filter((x) => x.id !== this.telefonoId()));
      this.cdr.markForCheck();
    });
  }

  /** "hace 12 días" desde que se entregó (o se recibió, si no se ha entregado). */
  diasDesde(fecha: string | null): number {
    return fecha ? Math.floor((Date.now() - new Date(fecha).getTime()) / 86400000) : 0;
  }

  ngOnInit(): void {
    this.api.get<{ locatarios: { id: number; nombre: string; whatsapp: string | null }[] }>('telefonos', { por_pagina: 1 }).subscribe((r) => {
      this.locatarios.set(r.locatarios);
      if (!this.telefonoId()) this.alCambiarLocatario();
      this.cdr.markForCheck();
    });

    const id = this.telefonoId();
    if (id) {
      this.api.get<Telefono>(`telefonos/${id}`).subscribe({
        next: (t) => {
          this.m = {
            locatario: t.locatario?.nombre ?? '', whatsapp: t.locatario?.whatsapp ?? '', fecha_recibido: t.fecha_recibido.slice(0, 10),
            prioridad: t.prioridad, modelo: t.modelo, serie: t.serie ?? '', imei: t.imei ?? '', pin: t.pin ?? '',
            trabajo: t.trabajo, notas: t.notas, total: Number(t.total),
            costo: t.costo != null ? Number(t.costo) : null, pagado: Number(t.pagado), resultado: t.resultado,
            motivo_no_quedo: t.motivo_no_quedo ?? '', entregado: t.entregado,
          };
          this.fechaEntrega.set(t.fecha_entrega);
          this.cobros.set(t.cobros_total ?? 0);
          this.cdr.markForCheck();
          if (this.irAEliminar()) {
            setTimeout(() => this.zonaEliminar()?.nativeElement.scrollIntoView({ behavior: 'smooth' }), 100);
          }
        },
        error: (e: HttpErrorResponse) => {
          this.avisos.fallo(e);
          this.cerrar.emit();
        },
      });
    }
  }

  /** Gasto (créditos, servidor o pieza) y ganancia: solo para el dueño. */
  get verCostos(): boolean {
    return this.auth.tienePermiso('ordenes.ver_costos');
  }

  ganancia(): number {
    const ingreso = this.m.resultado === 'NO QUEDÓ' ? 0 : Number(this.m.total || 0);
    return Math.round((ingreso - Number(this.m.costo || 0)) * 100) / 100;
  }

  ngAfterViewInit(): void {
    if (!this.telefonoId()) this.campoLocatario()?.nativeElement.focus();
  }

  /** Al escribir un locatario conocido se llena su WhatsApp. */
  alCambiarLocatario(): void {
    const l = this.locatarios().find((x) => x.nombre.toLowerCase() === this.m.locatario.trim().toLowerCase());
    if (l) this.m.whatsapp = l.whatsapp ?? '';
  }

  guardar(): void {
    this.errores.set([]);
    this.guardando.set(true);
    const id = this.telefonoId();
    // sin permiso el gasto no se manda: no se debe pisar lo que capturó el dueño
    const datos: Record<string, unknown> = { ...this.m };
    if (!this.verCostos) delete datos['costo'];
    const peticion = id
      ? this.api.put<{ message: string; aviso: AvisoWhatsapp | null }>(`telefonos/${id}`, datos)
      : this.api.post<{ message: string; aviso: AvisoWhatsapp | null }>('telefonos', datos);

    peticion.subscribe({
      next: (r) => {
        this.guardando.set(false);
        this.avisos.ok(r.message, r.aviso);
        this.guardado.emit();
        if (id) {
          this.cerrar.emit();
        } else {
          // la ventana sigue abierta para capturar varios seguidos del mismo locatario
          sessionStorage.setItem(ULTIMO_LOCATARIO, this.m.locatario);
          const { locatario, whatsapp } = this.m;
          this.m = { ...vacio(locatario), whatsapp };
          this.yaVino.set([]);
          this.cdr.markForCheck();
        }
      },
      error: (e: HttpErrorResponse) => {
        this.guardando.set(false);
        const errores = e.error?.errors ? (Object.values(e.error.errors) as string[][]).flat() : [];
        if (errores.length) this.errores.set(errores);
        else this.avisos.fallo(e);
      },
    });
  }

  async limpiar(): Promise<void> {
    if (!await this.dialogo.confirmar('¿Limpiar el formulario?')) return;
    sessionStorage.removeItem(ULTIMO_LOCATARIO);
    this.m = vacio();
    this.errores.set([]);
  }

  async eliminar(): Promise<void> {
    const id = this.telefonoId();
    if (!await this.dialogo.confirmar(`¿Eliminar el teléfono #${id} (${this.m.modelo})? No se puede deshacer.`)) return;
    this.api.delete(`telefonos/${id}`, { cobros: this.destinoCobros }).subscribe({
      next: () => {
        this.avisos.ok(`Teléfono #${id} eliminado.`);
        this.guardado.emit();
        this.cerrar.emit();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }
}
