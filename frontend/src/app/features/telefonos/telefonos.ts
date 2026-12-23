import { TablaTarjetas } from '../../shared/tabla-tarjetas';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, DestroyRef, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService, AvisoWhatsapp } from '../../core/services/avisos.service';
import { DineroPipe, Estatus, FechaPipe, dinero, fechaISO } from '../../shared/ui';
import { TelefonoForm } from './telefono-form';
import { TelefonoDetalle } from './telefono-detalle';
import { MOTIVOS_NO_QUEDO } from '../../shared/motivos-no-quedo';
import { DetectarUsb, TelefonoUsb, nombreTelefonoUsb } from '../../shared/detectar-usb/detectar-usb';
import { DialogoService } from '../../core/services/dialogo.service';
import { textoPlan, type Elegido } from '../saldos/saldo-plan';
import { AbonoLocatario } from './abono-locatario';
import { AppIcono } from '../../shared/icono';
import { BuscarAlEscribir } from '../../shared/buscar-al-escribir';

export interface Telefono {
  id: number;
  prioridad: string;
  fecha_recibido: string;
  modelo: string;
  serie?: string | null;
  imei?: string | null;
  /** Solo llega al abrir el teléfono (nunca en la lista). */
  pin?: string | null;
  trabajo: string;
  notas: string;
  total: string;
  /** Gasto y ganancia: solo llegan si el usuario tiene "ordenes.ver_costos". */
  costo?: string | null;
  ganancia?: number;
  pagado: string;
  saldo: number;
  estado_pago: string;
  resultado: string;
  /** Por qué no quedó (va en el aviso por WhatsApp). */
  motivo_no_quedo?: string | null;
  entregado: boolean;
  fecha_entrega: string | null;
  aviso_url: string | null;
  locatario?: { id: number; nombre: string; whatsapp: string | null };
  locatario_id: number;
  cobros_total?: number;
}

interface Respuesta {
  data: Telefono[];
  current_page: number;
  last_page: number;
  resumen: {
    telefonos: number; en_taller: string; listos: string; no_quedaron: string; total: string; cobrado: string; por_cobrar: string; deuda_total: string;
    gasto?: string; ganancia?: number;
  };
  locatarios: { id: number; nombre: string; whatsapp: string | null }[];
  /** Saldo pendiente del locatario filtrado (teléfonos entregados que debe), listo para mandar por WhatsApp. */
  cuenta: Cuenta | null;
  por_entregar?: PorEntregar | null;
}

interface PorEntregar {
  nombre: string;
  listos: number;
  no_quedaron: number;
  total: number;
  tiene_whatsapp: boolean;
  url: string;
}

interface Cuenta {
  nombre: string;
  telefonos: number;
  debe: number;
  a_pagar: number;
  tiene_whatsapp: boolean;
  url: string;
}

@Component({
  selector: 'app-telefonos',
  imports: [AppIcono, RouterLink, TablaTarjetas, FormsModule, DineroPipe, FechaPipe, Estatus, TelefonoForm, TelefonoDetalle, DetectarUsb, AbonoLocatario, BuscarAlEscribir],
  templateUrl: './telefonos.html',
  // tabla compacta: caben más teléfonos en pantalla sin desplazarse a los lados
  styles: `
    /* Hallmark · shape: app screen · genre: modern-minimal · theme: brand · redesign: restyle
     * nav: kept · signature: kept, la tabla de teléfonos con sus cifras arriba · states: kept
     * axes: light/grotesk-sans/cool · posture: herramienta, el color solo marca estado · contrast: pass · v2.0.0 */
    /* Hallmark · pre-emit critique: P3 H4 E4 S4 R4 V3 · weakest: V, mismas cifras que el Panel a propósito: un solo sistema */
    .tabla-compacta { font-size: 0.8rem; }
    .tabla-compacta thead th { padding: 0.45rem 0.4rem; font-size: 0.68rem; }
    .tabla-compacta tbody td { padding: 0.35rem 0.4rem; }
    .tabla-compacta ::ng-deep .badge { padding: 0.1rem 0.45rem 0.1rem 1.05rem; font-size: 0.68rem; }
    .tabla-compacta .icono-btn { width: 1.6rem; height: 1.6rem; font-size: 0.85rem; }
    /* acciones en un renglón y los estatus uno al lado del otro: renglones más bajos */
    .tabla-compacta .iconos { flex-wrap: nowrap; gap: 0.15rem; }
    /* casillas para liquidar varios */
    .col-marca { width: 1.8rem; text-align: center; }
    .col-marca input { width: 1.05rem; height: 1.05rem; cursor: pointer; accent-color: var(--color-primary); }
    .col-marca input:disabled { cursor: not-allowed; opacity: 0.35; }
    .tabla-compacta tr.fila-marcada td { background: color-mix(in srgb, var(--color-primary) 9%, transparent); }
    .barra-liquidar { position: sticky; top: 0.5rem; z-index: 5; align-items: center; }
    .barra-liquidar .input-chico { width: auto; min-width: 9rem; padding: 0.3rem 0.5rem; font-size: 0.85rem; }
    .barra-liquidar input.input-chico { flex: 1 1 14rem; }
    .estatus-apilados { display: flex; flex-wrap: wrap; align-items: center; gap: 0.2rem 0.25rem; max-width: 15rem; }
    /* 6 cifras: en un renglón en pantalla ancha, de 3 en 3 en laptop y de 2 en 2 en celular */
    .resumen-telefonos { grid-template-columns: repeat(3, minmax(0, 1fr)); margin-bottom: 1rem; }
    @media (min-width: 1500px) {
      .resumen-telefonos { grid-template-columns: repeat(6, minmax(0, 1fr)); }
    }
    /* celular (la tabla se ve como tarjetas): acciones en un renglón y del tamaño del dedo */
    @media (max-width: 760px) {
      .resumen-telefonos { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 640px) {
      .tabla-compacta .iconos { width: auto; flex-wrap: nowrap; gap: 0.3rem; }
      .tabla-compacta .icono-btn { width: 2.25rem; height: 2.25rem; font-size: 1rem; }
      .estatus-apilados { flex-direction: row; flex-wrap: wrap; justify-content: flex-end; }
    }
  `,
})
export class Telefonos implements OnInit {
  private readonly dialogo = inject(DialogoService);
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly route = inject(ActivatedRoute);
  private readonly destruir = inject(DestroyRef);
  private readonly router = inject(Router);
  readonly auth = inject(AuthService);

  readonly estados = [
    { valor: '', texto: 'Todos' },
    { valor: 'taller', texto: 'En taller' },
    { valor: 'listos', texto: 'Listos (por entregar)' },
    { valor: 'noquedo', texto: 'No quedaron (por regresar)' },
    { valor: 'saldo', texto: 'Con saldo pendiente' },
    { valor: 'entregados_deben', texto: 'Entregados que deben' },
    { valor: 'entregados_pagados', texto: 'Entregados y pagados' },
  ];

  readonly telefonos = signal<Telefono[]>([]);
  readonly locatarios = signal<Respuesta['locatarios']>([]);
  readonly resumen = signal<Respuesta['resumen'] | null>(null);
  readonly cargando = signal(true);
  /** La lista que se ve salió de una búsqueda o un filtro (si está vacía, no es que el taller no tenga teléfonos). */
  readonly conFiltros = signal(false);
  readonly paginaActual = signal(1);
  readonly ultimaPagina = signal(1);
  readonly menu = signal<{ t: Telefono; x: number; y: number } | null>(null);

  /** Ventana de alta / edición: id null = teléfono nuevo. */
  readonly formulario = signal<{ id: number | null; eliminar: boolean } | null>(null);
  /** Ventana de detalles (solo ver) del teléfono con este id. */
  readonly detalle = signal<number | null>(null);

  verDetalle(id: number): void {
    this.menu.set(null);
    this.detalle.set(id);
  }

  filtros = { locatario: '', estado: '', prioridad: '', q: '', urgentes: false, ident: '' };
  montoAbono: number | null = null;

  /** Teléfono conectado por USB que se está buscando (para ver si ya vino y si entra en garantía). */
  readonly buscandoUsb = signal<TelefonoUsb | null>(null);

  buscarConectado(t: TelefonoUsb): void {
    const ident = [t.serial, t.imei].filter(Boolean).join(',');
    if (!ident) {
      this.avisos.ok('Ese teléfono no reportó serie ni IMEI: búscalo por modelo.');
      return;
    }
    this.buscandoUsb.set(t);
    // se busca en todos: entregados, en taller y de cualquier locatario
    this.filtros = { ...this.filtros, ident, q: '', estado: '', locatario: '' };
    this.filtrar();
  }

  quitarBusquedaUsb(): void {
    this.buscandoUsb.set(null);
    this.filtros = { ...this.filtros, ident: '' };
    this.filtrar();
  }

  /** Días desde que se entregó: para ver si entra en garantía. */
  diasDesde(fecha: string | null): number {
    return fecha ? Math.floor((Date.now() - new Date(fecha).getTime()) / 86400000) : 0;
  }

  nombreUsb(t: TelefonoUsb): string {
    return nombreTelefonoUsb(t) || 'Teléfono';
  }

  ngOnInit(): void {
    this.filtros.locatario = this.route.snapshot.queryParamMap.get('locatario') ?? '';
    // ?nuevo, ?editar=id y ?ver=id abren su ventana (las direcciones viejas, los botones rápidos y el buscador de arriba);
    // se escucha el cambio porque pueden llegar estando ya en esta pantalla
    this.route.queryParamMap.pipe(takeUntilDestroyed(this.destruir)).subscribe((q) => {
      if (q.has('nuevo')) this.abrirFormulario(null);
      else if (q.get('editar')) this.abrirFormulario(Number(q.get('editar')));
      else if (q.get('ver')) this.verDetalle(Number(q.get('ver')));
      if (q.has('nuevo') || q.has('editar') || q.has('ver')) {
        this.router.navigate([], { queryParams: { nuevo: null, editar: null, ver: null }, queryParamsHandling: 'merge', replaceUrl: true });
      }
    });
    this.cargar();
  }

  /** Gasto y ganancia de cada teléfono: solo para el dueño. */
  get verCostos(): boolean {
    return this.auth.tienePermiso('ordenes.ver_costos');
  }

  abrirFormulario(id: number | null, eliminar = false): void {
    this.menu.set(null);
    this.formulario.set({ id, eliminar });
  }

  cargar(): void {
    this.cargando.set(true);
    const f = this.filtros;
    const conFiltros = !!(f.locatario || f.estado || f.prioridad || f.q.trim() || f.ident);
    this.api.get<Respuesta>('telefonos', { ...this.filtros, page: this.paginaActual() }).subscribe({
      next: (r) => {
        this.telefonos.set(r.data);
        // al cambiar de página o filtro solo siguen marcados los que se ven y todavía deben
        this.marcados.set(new Set(r.data.filter((t) => this.marcados().has(t.id) && this.liquidable(t)).map((t) => t.id)));
        this.conFiltros.set(conFiltros);
        this.resumen.set(r.resumen);
        this.locatarios.set(r.locatarios);
        this.cuenta.set(r.cuenta ?? null);
        this.porEntregar.set(r.por_entregar ?? null);
        this.paginaActual.set(r.current_page);
        this.ultimaPagina.set(r.last_page);
        this.cargando.set(false);
      },
      error: (e: HttpErrorResponse) => {
        this.cargando.set(false);
        this.avisos.fallo(e);
      },
    });
    this.cargarSaldo();
  }

  // ---- saldo a favor del locatario elegido en el filtro: botón para pagar con él

  /** Lo que debe el locatario filtrado en teléfonos entregados: botón para mandarle su saldo por WhatsApp. */
  readonly cuenta = signal<Cuenta | null>(null);

  /** Teléfonos del locatario filtrado que ya puede recoger (listos y los que no quedaron), con lo que pagará. */
  readonly porEntregar = signal<PorEntregar | null>(null);

  /** "2 teléfonos listos y 1 que no quedó", sin mencionar lo que no hay. */
  textoPorEntregar(p: PorEntregar): string {
    const partes = [];
    if (p.listos) partes.push(`${p.listos} ${p.listos === 1 ? 'teléfono listo' : 'teléfonos listos'}`);
    const nq = p.no_quedaron === 1 ? 'que no quedó' : 'que no quedaron';
    if (p.no_quedaron) partes.push(p.listos ? `${p.no_quedaron} ${nq}` : `${p.no_quedaron} ${p.no_quedaron === 1 ? 'teléfono' : 'teléfonos'} ${nq}`);
    return partes.join(' y ');
  }

  /** Saldo a favor y plan de pago del locatario que se eligió en el filtro (null si no hay o no tiene). */
  readonly saldoFavor = signal<Elegido | null>(null);

  private cargarSaldo(): void {
    if (!this.filtros.locatario || !this.auth.tienePermiso('saldos.ver')) {
      this.saldoFavor.set(null);
      return;
    }
    this.api.get<{ elegido: Elegido | null }>('saldos', { locatario: this.filtros.locatario }).subscribe({
      next: (r) => this.saldoFavor.set(r.elegido && r.elegido.a_favor > 0 ? r.elegido : null),
      error: () => this.saldoFavor.set(null),
    });
  }

  sumaPlan(e: Elegido): number {
    return e.plan.reduce((s, p) => s + p.monto, 0);
  }

  /** "liquida 2 y abona $140.00 al siguiente", "abona $250.00 al primero" o "liquida 3". */
  resumenPlan(e: Elegido): string {
    const liquidados = e.plan.filter((p) => !p.parcial).length;
    const abono = e.plan.find((p) => p.parcial)?.monto;
    if (!liquidados) return `abona ${dinero(abono ?? 0)} al primero`;
    const liq = `liquida ${liquidados} ${liquidados === 1 ? 'adeudo' : 'adeudos'}`;
    return abono ? `${liq} y abona ${dinero(abono)} al siguiente` : liq;
  }

  /** Paga con el saldo a favor: primero lo entregado que debe, luego lo demás (del más antiguo al más nuevo). */
  async pagarConSaldo(e: Elegido): Promise<void> {
    const texto = `${e.nombre} tiene ${dinero(e.a_favor)} a favor. Se pagará así (primero lo entregado que debe, luego lo demás, del más antiguo al más nuevo):\n\n${textoPlan(e.plan)}\n\n¿Continuar?`;
    if (!await this.dialogo.confirmar(texto)) return;
    this.api.post<{ message: string }>(`saldos/${e.id}/aplicar`).subscribe({
      next: (r) => {
        this.avisos.ok(r.message);
        this.cargar();
      },
      error: (er: HttpErrorResponse) => this.avisos.fallo(er),
    });
  }

  quitarFiltros(): void {
    this.buscandoUsb.set(null);
    this.filtros = { locatario: '', estado: '', prioridad: '', q: '', urgentes: this.filtros.urgentes, ident: '' };
    this.filtrar();
  }

  filtrar(): void {
    this.paginaActual.set(1);
    this.cargar();
  }

  pagina(delta: number): void {
    this.paginaActual.update((p) => p + delta);
    this.cargar();
  }

  abrirMenu(evento: MouseEvent, t: Telefono): void {
    evento.preventDefault();
    this.montoAbono = t.saldo > 0 ? t.saldo : null;
    // que no se salga de la pantalla
    const x = Math.min(evento.clientX, window.innerWidth - 280);
    const y = Math.min(evento.clientY, window.innerHeight - 340);
    this.menu.set({ t, x: Math.max(8, x), y: Math.max(8, y) });
  }

  // ---- "No quedó" pide el motivo: va en el WhatsApp de aviso al locatario
  readonly motivos = MOTIVOS_NO_QUEDO;
  readonly noQuedo = signal<Telefono | null>(null);
  motivoNoQuedo = '';

  marcarNoQuedo(t: Telefono): void {
    // si ya está "No quedó", el botón lo regresa a "En taller" (no pide motivo)
    if (t.resultado === 'NO QUEDÓ') return this.accion(t, 'noquedo');
    this.menu.set(null);
    this.motivoNoQuedo = '';
    this.noQuedo.set(t);
  }

  confirmarNoQuedo(): void {
    const t = this.noQuedo();
    const motivo = this.motivoNoQuedo.trim();
    if (!t || !motivo) return;
    this.noQuedo.set(null);
    this.accion(t, 'noquedo', { motivo });
  }

  accion(t: Telefono, accion: string, extra: Record<string, unknown> = {}): void {
    this.menu.set(null);
    this.api.post<{ message: string; aviso: AvisoWhatsapp | null }>(`telefonos/${t.id}/accion`, { accion, ...extra }).subscribe({
      next: (r) => {
        this.avisos.ok(r.message, r.aviso);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  async entregar(t: Telefono): Promise<void> {
    const pregunta = t.entregado
      ? 'Ya está entregado. ¿Quitarle la entrega?'
      : t.resultado === 'EN TALLER'
        ? 'Sigue En taller (no está Listo ni No quedó). ¿Entregarlo de todos modos?'
        : null;
    this.menu.set(null);
    if (pregunta && !await this.dialogo.confirmar(pregunta)) return;
    this.accion(t, 'entregado');
  }

  // ---- "Enviar saldo por WhatsApp": primero se ve (y se puede cambiar) el mensaje
  readonly vistaSaldo = signal<{ titulo: string; numero: string; texto: string } | null>(null);
  readonly editandoSaldo = signal(false);

  previsualizarSaldo(c: { nombre: string; url: string }, titulo = `Saldo de ${c.nombre}`): void {
    const url = new URL(c.url);
    this.editandoSaldo.set(false);
    this.vistaSaldo.set({ titulo, numero: url.pathname.replace(/\D/g, ''), texto: url.searchParams.get('text') ?? '' });
  }

  enlaceWhatsapp(v: { numero: string; texto: string }): string {
    return `https://wa.me/${v.numero}?text=${encodeURIComponent(v.texto)}`;
  }

  /** Como se ve en WhatsApp: *negritas*, _cursiva_ y saltos de línea. */
  formatoWhatsapp(texto: string): string {
    return texto
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>')
      .replace(/(^|\s)_([^_\n]+)_/g, '$1<em>$2</em>')
      .replace(/\n/g, '<br>');
  }

  copiarSaldo(texto: string): void {
    navigator.clipboard.writeText(texto).then(
      () => this.avisos.ok('Mensaje copiado.'),
      () => this.avisos.fallo('No se pudo copiar el mensaje.'),
    );
  }

  // ---- "Abonar a locatario": un monto que se descuenta de sus trabajos ya hechos, con forma de pago y nota
  readonly abonoLocatario = signal<{ inicial: number | null } | null>(null);

  abrirAbonoLocatario(locatarioId: number | null = null): void {
    this.menu.set(null);
    this.abonoLocatario.set({ inicial: locatarioId ?? (this.filtros.locatario ? Number(this.filtros.locatario) : null) });
  }

  abonar(t: Telefono): void {
    if (!this.montoAbono || this.montoAbono <= 0) return;
    this.accion(t, 'abono', { monto: this.montoAbono });
  }

  // ---- casillas de la tabla: liquidar varios teléfonos de una vez con la misma forma de pago
  readonly marcados = signal<ReadonlySet<number>>(new Set());
  readonly metodosPago = [
    { valor: 'EFECTIVO', texto: 'Efectivo' },
    { valor: 'TRANSFERENCIA', texto: 'Transferencia' },
    { valor: 'TARJETA', texto: 'Tarjeta' },
  ];
  metodoMasivo = 'EFECTIVO';
  motivoMasivo = '';

  get puedeCobrar(): boolean {
    return this.auth.tienePermiso('telefonos.cobrar');
  }

  /** Solo se pueden marcar los que deben algo y sí quedaron. */
  liquidable(t: Telefono): boolean {
    return t.saldo > 0 && t.resultado !== 'NO QUEDÓ';
  }

  marcar(t: Telefono, si: boolean): void {
    const s = new Set(this.marcados());
    if (si) s.add(t.id); else s.delete(t.id);
    this.marcados.set(s);
  }

  /** Lo que se ve en la página que se puede liquidar. */
  readonly liquidablesVisibles = computed(() => this.telefonos().filter((t) => this.liquidable(t)));
  readonly todosMarcados = computed(() => {
    const v = this.liquidablesVisibles();
    return v.length > 0 && v.every((t) => this.marcados().has(t.id));
  });
  readonly totalMarcado = computed(() =>
    this.telefonos().filter((t) => this.marcados().has(t.id)).reduce((s, t) => s + t.saldo, 0));

  marcarTodos(si: boolean): void {
    this.marcados.set(si ? new Set(this.liquidablesVisibles().map((t) => t.id)) : new Set());
  }

  async liquidarMarcados(): Promise<void> {
    const ids = [...this.marcados()];
    if (!ids.length || !this.motivoMasivo.trim()) return;
    const metodo = this.metodosPago.find((m) => m.valor === this.metodoMasivo)?.texto.toLowerCase();
    const cuantos = ids.length === 1 ? '1 teléfono' : `${ids.length} teléfonos`;
    if (!await this.dialogo.confirmar(`¿Liquidar ${cuantos} por ${dinero(this.totalMarcado())} en ${metodo}? Cada uno queda pagado completo y con el motivo en sus notas.`)) return;
    this.api.post<{ message: string }>('telefonos/liquidar', { ids, metodo: this.metodoMasivo, motivo: this.motivoMasivo.trim() }).subscribe({
      next: (r) => {
        this.avisos.ok(r.message);
        this.marcados.set(new Set());
        this.motivoMasivo = '';
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  async liquidar(t: Telefono): Promise<void> {
    this.menu.set(null);
    if (!await this.dialogo.confirmar(`¿Marcar como pagado completo? Se registra un cobro de ${dinero(t.saldo)}.`)) return;
    this.accion(t, 'liquidar');
  }

  exportar(): void {
    this.api.descargar('telefonos/exportar', `telefonos_${fechaISO()}.xlsx`, this.filtros);
  }
}
