import { HttpErrorResponse } from '@angular/common/http';
import { AfterViewInit, ChangeDetectorRef, Component, ElementRef, OnInit, computed, inject, input, output, signal, viewChild } from '@angular/core';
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
import { ErrorCampo, ErroresCampo, irAlCampo } from '../../shared/errores-campo';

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
  imports: [AppIcono, FormsModule, DineroPipe, FechaPipe, DetectarUsb, PlantillasServicio, ErroresCampo],
  templateUrl: './telefono-form.html',
  host: { '(document:keydown.escape)': 'alEscape($event)' },
  styles: `
    /* ventana alta: el cuerpo se desplaza y el pie (estatus + entregado + guardar) siempre se ve */
    .modal-telefono { max-width: 780px; padding: 0; display: flex; flex-direction: column; max-height: calc(100dvh - 4rem); overflow: hidden; }
    .encabezado-tel { display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap; padding: 1.1rem 1.5rem 0.9rem; border-bottom: 1px solid var(--color-border); }
    .encabezado-tel h2 { margin: 0; flex: 1 1 auto; font-size: 1.25rem; }
    .encabezado-tel .cerrar { margin-left: 0.25rem; }
    .cuerpo-form { display: flex; flex-direction: column; min-height: 0; flex: 1 1 auto; }
    .cuerpo { overflow-y: auto; padding: 1rem 1.5rem 1.25rem; display: grid; gap: 1rem; }
    .cuerpo .alert { margin: 0; }

    .seccion-tel { display: grid; gap: 0.75rem; padding: 1rem 1.1rem 1.1rem; border: 1px solid var(--color-border); border-radius: var(--radius); background: var(--color-surface-2, transparent); }
    .seccion-tel h3 { display: flex; align-items: center; gap: 0.45rem; margin: 0; font-size: 0.78rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: var(--color-text-muted); }
    .titulo-seccion { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap; }
    .seccion-tel .form-field { margin: 0; min-width: 0; }
    .fila { display: grid; gap: 0.75rem; align-items: start; }
    .combo-locatario { position: relative; }
    .combo-panel { position: absolute; top: 100%; left: 0; right: 0; z-index: 20; margin-top: 0.25rem; }
    .fila-locatario { grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr) minmax(0, 1fr); }
    .fila-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .fila-cobro { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1fr); align-items: end; }

    .segmentado.estatus { display: flex; }
    .segmentado button.listo.activo { background: var(--color-success); color: #fff; }
    .segmentado button.no-quedo.activo { background: var(--color-danger); color: #fff; }

    .cifra-cobro { display: grid; gap: 0.1rem; padding: 0.45rem 0.8rem; border-radius: var(--radius); border: 1px dashed var(--color-border-strong); text-align: right; }
    .cifra-cobro span { font-size: 0.78rem; color: var(--color-text-muted); }
    .cifra-cobro strong { font-size: 1.35rem; line-height: 1.2; }
    .cifra-cobro.debe strong { color: var(--color-danger); }
    .cifra-cobro.a-favor strong { color: var(--color-success); }
    .solo-dueno { padding-top: 0.75rem; border-top: 1px dashed var(--color-border); }
    .nota-dueno { align-self: center; }

    .zona-peligro { margin: 0; }
    .pie { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap; padding: 0.85rem 1.5rem; border-top: 1px solid var(--color-border); background: var(--color-surface); }
    .entregado { display: inline-flex; align-items: center; gap: 0.45rem; padding: 0.45rem 0.8rem; border: 1px solid var(--color-border); border-radius: var(--radius); cursor: pointer; font-size: 0.9rem; }
    .entregado.activo { border-color: var(--color-success); color: var(--color-success); font-weight: 600; }
    .entregado input { margin: 0; }
    .acciones { display: flex; gap: 0.6rem; flex-wrap: wrap; margin-left: auto; }

    @media (max-width: 640px) {
      .fila-locatario, .fila-3 { grid-template-columns: 1fr; }
      .fila-cobro { grid-template-columns: 1fr 1fr; }
      .fila-cobro .cifra-cobro { grid-column: 1 / -1; }
      .encabezado-tel, .cuerpo, .pie { padding-left: 1rem; padding-right: 1rem; }
      .pie .segmentado { width: 100%; }
      .pie .segmentado button { flex: 1 1 0; }
    }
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
  readonly errores = signal<ErrorCampo[]>([]);

  readonly estatus = [
    { valor: 'EN TALLER', texto: 'En taller', clase: 'en-taller' },
    { valor: 'LISTO', texto: 'Listo', clase: 'listo' },
    { valor: 'NO QUEDÓ', texto: 'No quedó', clase: 'no-quedo' },
  ];

  /** El estatus está abajo y el motivo de «No quedó», arriba: se lleva a la persona hasta ese campo. */
  elegirEstatus(valor: string): void {
    const cambio = this.m.resultado !== valor;
    this.m.resultado = valor;
    if (cambio && valor === 'NO QUEDÓ') {
      setTimeout(() => {
        const campo = document.getElementById('motivo_no_quedo');
        campo?.scrollIntoView({ block: 'center' });
        campo?.focus({ preventScroll: true });
      });
    }
  }

  /** Lo que falta por pagar (negativo: pagó de más). Si no quedó, no se cobra. */
  resta(): number {
    const total = this.m.resultado === 'NO QUEDÓ' ? 0 : Number(this.m.total || 0);
    return Math.round((total - Number(this.m.pagado || 0)) * 100) / 100;
  }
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

  // ---- lista de locatarios con buscador (se ve igual que las listas de los filtros)
  readonly listaLocatario = signal(false);
  readonly marcadoLocatario = signal(0);
  private readonly textoLocatario = signal('');

  /** Sin acentos ni mayúsculas, y que estén todas las palabras escritas. */
  readonly locatariosFiltrados = computed(() => {
    const plano = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const palabras = plano(this.textoLocatario().trim()).split(/\s+/).filter(Boolean);
    return this.locatarios().filter((l) => palabras.every((p) => plano(l.nombre).includes(p)));
  });

  /** Lo escrito no es ninguno de la lista: se dará de alta al guardar. */
  readonly esNuevoLocatario = computed(() => {
    const t = this.textoLocatario().trim().toLowerCase();
    return !!t && !this.locatarios().some((l) => l.nombre.toLowerCase() === t);
  });

  abrirListaLocatario(): void {
    // al abrirla se ven todos; al escribir se filtra
    this.textoLocatario.set(this.esNuevoLocatario() ? this.m.locatario : '');
    const i = this.locatariosFiltrados().findIndex((l) => l.nombre === this.m.locatario);
    this.marcadoLocatario.set(Math.max(0, i));
    this.listaLocatario.set(true);
  }

  escribirLocatario(): void {
    this.textoLocatario.set(this.m.locatario);
    this.marcadoLocatario.set(0);
    this.listaLocatario.set(true);
    this.alCambiarLocatario();
  }

  elegirLocatario(nombre: string): void {
    this.m.locatario = nombre;
    this.textoLocatario.set(nombre);
    this.listaLocatario.set(false);
    this.alCambiarLocatario();
    this.cdr.markForCheck();
  }

  teclaLocatario(e: KeyboardEvent): void {
    const lista = this.locatariosFiltrados();
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      if (!this.listaLocatario()) return this.abrirListaLocatario();
      const paso = e.key === 'ArrowDown' ? 1 : -1;
      this.marcadoLocatario.set(Math.min(Math.max(this.marcadoLocatario() + paso, 0), Math.max(lista.length - 1, 0)));
      setTimeout(() => document.querySelector('.combo-panel .marcado')?.scrollIntoView({ block: 'nearest' }));
    } else if (e.key === 'Enter' && this.listaLocatario() && lista[this.marcadoLocatario()]) {
      e.preventDefault();
      this.elegirLocatario(lista[this.marcadoLocatario()].nombre);
    } else if (e.key === 'Escape' && this.listaLocatario()) {
      // Escape solo cierra la lista, no la ventana
      e.stopPropagation();
      this.listaLocatario.set(false);
    } else if (e.key === 'Tab') {
      this.listaLocatario.set(false);
    }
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
        // al dar de alta se recuerda el locatario: la siguiente alta (Alt+T) ya lo trae puesto
        if (!id) sessionStorage.setItem(ULTIMO_LOCATARIO, this.m.locatario);
        this.cerrar.emit();
      },
      error: (e: HttpErrorResponse) => {
        this.guardando.set(false);
        // cada error junto a su campo (borde rojo y el texto debajo), y el cursor al primero
        const errores: ErrorCampo[] = Object.entries((e.error?.errors ?? {}) as Record<string, string[]>)
          .map(([campo, textos]) => ({ campo: document.getElementById(campo) ? campo : undefined, texto: textos[0] }));
        if (errores.length) {
          this.errores.set(errores);
          this.cdr.markForCheck();
          const primero = errores.find((x) => x.campo)?.campo;
          if (primero) setTimeout(() => irAlCampo(primero));
        } else this.avisos.fallo(e);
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
