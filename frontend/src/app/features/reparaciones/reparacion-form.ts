import { QuienRecomendo, Recomendacion, SIN_RECOMENDACION } from '../../shared/quien-recomendo';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, Injector, OnInit, afterNextRender, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { CategoriaFoto, Cliente, Equipo, FotoOrden, REVISION_ORDEN, Sucursal, estadosPara } from '../../core/models/taller.model';
import { AvisosService } from '../../core/services/avisos.service';
import { AuthService } from '../../core/services/auth.service';
import { ClienteService } from '../../core/services/cliente.service';
import { EquipoService } from '../../core/services/equipo.service';
import { OrdenService } from '../../core/services/orden.service';
import { PatronDesbloqueo } from '../../shared/patron-desbloqueo/patron-desbloqueo';
import { ZonaFotos } from '../../shared/zona-fotos/zona-fotos';
import { PersonalizacionService } from '../../core/services/personalizacion.service';
import { DetectarUsb, TelefonoUsb, nombreTelefonoUsb } from '../../shared/detectar-usb/detectar-usb';
import { AppIcono } from '../../shared/icono';
import { ErrorCampo, ErroresCampo, irAlCampo } from '../../shared/errores-campo';

const ZONAS_FOTOS: { categoria: CategoriaFoto; titulo: string; descripcion: string }[] = [
  { categoria: 'antes', titulo: 'Fotos antes', descripcion: 'Estado inicial al recibir el equipo' },
  { categoria: 'proceso', titulo: 'Evidencias del proceso', descripcion: 'Desensamble, placa o microscopio' },
  { categoria: 'despues', titulo: 'Fotos después', descripcion: 'Resultado final listo para entrega' },
];

const SECCIONES_VISIBLES = [
  { clave: 'fotos_antes', etiqueta: 'Fotos de antes' },
  { clave: 'fotos_proceso', etiqueta: 'Evidencias del proceso' },
  { clave: 'fotos_despues', etiqueta: 'Fotos de después' },
  { clave: 'motivo', etiqueta: 'Motivo de ingreso' },
  { clave: 'fechas', etiqueta: 'Fechas y tiempos de entrega' },
  { clave: 'diagnostico', etiqueta: 'Diagnóstico, solución y notas para el cliente' },
  { clave: 'costos', etiqueta: 'Costo, abonos y saldo' },
];

const SECCIONES_KEY = 'orden_secciones_abiertas';

/** Secciones opcionales que esta persona dejó abiertas: al recibir otro equipo salen igual (de entrada, todas plegadas). */
function seccionesAbiertas(): string[] {
  try {
    const guardadas: unknown = JSON.parse(localStorage.getItem(SECCIONES_KEY) ?? '[]');
    return Array.isArray(guardadas) ? guardadas : [];
  } catch {
    return [];
  }
}

/** UUID v4 para el lote de fotos; `crypto.randomUUID` solo existe en contextos seguros (https/localhost). */
function nuevoLote(): string {
  if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
  const b = crypto.getRandomValues(new Uint8Array(16));
  b[6] = (b[6] & 0x0f) | 0x40;
  b[8] = (b[8] & 0x3f) | 0x80;
  const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

const BLOQUEOS_CUENTA = [
  { clave: 'operador', etiqueta: 'Bloqueo de operador' },
  { clave: 'frp', etiqueta: 'Bloqueo FRP' },
  { clave: 'icloud', etiqueta: 'Bloqueo iCloud' },
  { clave: 'mdm', etiqueta: 'Bloqueo MDM' },
  { clave: 'knox', etiqueta: 'Bloqueo Knox' },
];

const METODOS_DESBLOQUEO = [
  { valor: 'patron', etiqueta: 'Patrón 3x3', icono: 'grid-dots' },
  { valor: 'pin', etiqueta: 'PIN numérico', icono: 'hash' },
  { valor: 'clave', etiqueta: 'Contraseña', icono: 'key' },
  { valor: 'ninguno', etiqueta: 'Sin bloqueo', icono: 'shield-off' },
];

const FALLAS_COMUNES = [
  { icono: 'device-mobile', texto: 'Pantalla rota / Sin imagen' },
  { icono: 'battery-2', texto: 'Batería degradada / Se apaga' },
  { icono: 'bolt', texto: 'Centro de carga / No enciende' },
  { icono: 'droplet', texto: 'Mojado / En corto' },
  { icono: 'volume', texto: 'Sin audio / Micrófono' },
  { icono: 'camera', texto: 'Cámaras dañadas' },
  { icono: 'puzzle', texto: 'Tapa trasera estrellada' },
  { icono: 'lock', texto: 'Bloqueo / cuenta / software' },
];

/** Fallas rápidas de computadoras (las de arriba son de teléfonos y tablets). */
const FALLAS_LAPTOP = [
  { icono: 'device-laptop', texto: 'No enciende' },
  { icono: 'device-desktop', texto: 'Pantalla rota / Sin imagen' },
  { icono: 'keyboard', texto: 'Teclado / touchpad no funciona' },
  { icono: 'hourglass', texto: 'Lenta / Formateo' },
  { icono: 'battery-2', texto: 'Batería / No carga' },
  { icono: 'nut', texto: 'Bisagras rotas' },
  { icono: 'droplet', texto: 'Derrame de líquido' },
  { icono: 'temperature', texto: 'Se calienta / Ventilador' },
];

const COMPONENTES_FISICOS = [
  { clave: 'pantalla', etiqueta: 'Pantalla' },
  { clave: 'bateria', etiqueta: 'Batería' },
  { clave: 'placa', etiqueta: 'Placa' },
  { clave: 'conectores', etiqueta: 'Conectores / puertos' },
  { clave: 'camaras', etiqueta: 'Cámaras' },
  { clave: 'botones', etiqueta: 'Botones' },
  { clave: 'carcasa', etiqueta: 'Carcasa / tapa' },
  { clave: 'audio', etiqueta: 'Audio / micrófono' },
];

const NIVELES_FISICOS = [
  { valor: 'bueno', etiqueta: 'Bueno' },
  { valor: 'regular', etiqueta: 'Regular' },
  { valor: 'danado', etiqueta: 'Dañado' },
  { valor: 'roto', etiqueta: 'Roto' },
  { valor: 'falta', etiqueta: 'Falta' },
];

function numeroTicket(): string {
  const hoy = new Date();
  const fecha = `${String(hoy.getFullYear()).slice(2)}${String(hoy.getMonth() + 1).padStart(2, '0')}${String(hoy.getDate()).padStart(2, '0')}`;
  const sufijo = Math.random().toString(36).slice(2, 6).toUpperCase();
  return `REP-${fecha}-${sufijo}`;
}

function aLocalInput(fecha: Date): string {
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${fecha.getFullYear()}-${pad(fecha.getMonth() + 1)}-${pad(fecha.getDate())}T${pad(fecha.getHours())}:${pad(fecha.getMinutes())}`;
}

function estimadoPorDefecto(): string {
  const manana = new Date();
  manana.setDate(manana.getDate() + 1);
  manana.setHours(18, 0, 0, 0);
  return aLocalInput(manana);
}

@Component({
  selector: 'app-reparacion-form',
  standalone: true,
  imports: [AppIcono, ReactiveFormsModule, RouterLink, PatronDesbloqueo, ZonaFotos, DetectarUsb, ErroresCampo, QuienRecomendo],
  templateUrl: './reparacion-form.html',
  styleUrl: './reparacion-form.scss',
})
export class ReparacionForm implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  private readonly ordenService = inject(OrdenService);
  private readonly clienteService = inject(ClienteService);
  private readonly equipoService = inject(EquipoService);
  readonly authService = inject(AuthService);
  private readonly avisos = inject(AvisosService);

  readonly pers = inject(PersonalizacionService);
  /** Los puntos de revisión del taller (los de fábrica mientras carga). */
  readonly revisionCampos = computed(() => this.pers.datos()?.formularios.orden.revisiones?.[this.tipoEquipo()] ?? REVISION_ORDEN);
  /** Valores de los campos propios del taller. */
  readonly extras = signal<Record<string, unknown>>({});
  readonly zonasFotos = ZONAS_FOTOS;
  readonly seccionesVisibles = SECCIONES_VISIBLES;
  readonly bloqueosCuenta = BLOQUEOS_CUENTA;
  readonly metodosDesbloqueo = METODOS_DESBLOQUEO;
  /** Fallas rápidas según el tipo de equipo. */
  readonly fallasComunes = computed(() => (this.tipoEquipo() === 'laptop' ? FALLAS_LAPTOP : FALLAS_COMUNES));
  /** Partes del estado físico del taller para este tipo de equipo. */
  readonly componentesFisicos = computed(() =>
    (this.pers.datos()?.formularios.orden.fisicos?.[this.tipoEquipo()] ?? COMPONENTES_FISICOS.map((c) => ({ clave: c.clave, texto: c.etiqueta }))).map((c) => ({
      clave: c.clave,
      etiqueta: c.texto,
    })),
  );
  /** Tipo del equipo de la orden (celular, tablet, laptop, otro): cambia la revisión y el estado físico. */
  readonly tipoEdicion = signal<string | null>(null);
  readonly tipoEquipo = computed(() => {
    if (this.tipoEdicion()) return this.tipoEdicion()!;
    const v = this.valores();
    if (this.modoEquipo() === 'nuevo') return v.equipo_nuevo?.tipo || 'celular';
    return this.equiposCliente().find((e) => e.id === v.equipo_id)?.tipo || 'celular';
  });
  readonly nombreTipo = computed(() => this.pers.datos()?.opciones.tipos_equipo?.[this.tipoEquipo()] ?? this.tipoEquipo());
  readonly nivelesFisicos = NIVELES_FISICOS;
  readonly tiposEquipo = ['celular', 'tablet', 'laptop', 'otro'];

  readonly clientes = signal<Cliente[]>([]);
  /** El taller todavía no tiene ningún cliente (ya se consultó). */
  readonly sinClientes = signal(false);
  readonly equiposCliente = signal<Equipo[]>([]);
  readonly tecnicos = signal<{ id: number; name: string }[]>([]);
  readonly sucursales = signal<Sucursal[]>([]);

  readonly ordenId = signal<number | null>(null);
  readonly esEdicion = computed(() => this.ordenId() !== null);
  readonly resumenEdicion = signal<{ cliente: string; telefono: string; equipo: string; imei: string } | null>(null);

  readonly modoCliente = signal<'registrado' | 'nuevo'>('registrado');
  /** Quién recomendó al cliente nuevo. */
  readonly recomendo = signal<Recomendacion>({ ...SIN_RECOMENDACION });
  readonly modoEquipo = signal<'previo' | 'nuevo'>('previo');
  readonly bloqueoAbierto = signal(seccionesAbiertas().includes('bloqueo'));
  readonly fisicoAbierto = signal(seccionesAbiertas().includes('fisico'));
  readonly estadoFisico = signal<Record<string, string>>({});
  readonly revision = signal<Record<string, string>>({});
  readonly notasAbierto = signal(seccionesAbiertas().includes('notas'));
  readonly fotosAbierto = signal(seccionesAbiertas().includes('fotos'));
  readonly visibilidadAbierto = signal(seccionesAbiertas().includes('visibilidad'));

  private readonly plegables = {
    bloqueo: this.bloqueoAbierto,
    fisico: this.fisicoAbierto,
    notas: this.notasAbierto,
    fotos: this.fotosAbierto,
    visibilidad: this.visibilidadAbierto,
  };

  /** Abre o pliega una sección opcional; al recibir equipos se recuerda en este navegador. */
  plegar(id: keyof typeof this.plegables): void {
    this.plegables[id].update((abierta) => !abierta);
    if (this.esEdicion()) return;
    try {
      const abiertas = Object.entries(this.plegables).filter(([, s]) => s()).map(([clave]) => clave);
      localStorage.setItem(SECCIONES_KEY, JSON.stringify(abiertas));
    } catch {
      // sin almacenamiento: solo no se recuerda
    }
  }

  /** Secciones del índice de arriba; las que el taller ocultó en Personalizar no aparecen. */
  readonly pasos = computed(() =>
    [
      { id: 'cliente', etiqueta: 'Cliente', icono: 'user', color: 'turquesa', ver: true },
      { id: 'equipo', etiqueta: 'Equipo', icono: 'device-mobile', color: 'azul', ver: true },
      { id: 'bloqueo', etiqueta: 'Bloqueo', icono: 'lock', color: 'rojo', ver: this.pers.ve('orden', 'bloqueo') },
      { id: 'falla', etiqueta: 'Falla', icono: 'tool', color: 'naranja', ver: true },
      { id: 'fisico', etiqueta: 'Estado físico', icono: 'eye', color: 'ambar', ver: true },
      { id: 'notas', etiqueta: 'Notas', icono: 'pencil', color: 'indigo', ver: true },
      { id: 'fotos', etiqueta: 'Fotos', icono: 'camera', color: 'morado', ver: this.pers.ve('orden', 'fotos') },
      { id: 'cobro', etiqueta: 'Presupuesto', icono: 'cash', color: 'verde', ver: true },
    ].filter((p) => p.ver),
  );

  ir(id: string): void {
    const abrir: Record<string, () => void> = {
      bloqueo: () => this.bloqueoAbierto.set(true),
      fisico: () => this.fisicoAbierto.set(true),
      notas: () => this.notasAbierto.set(true),
      fotos: () => this.fotosAbierto.set(true),
    };
    abrir[id]?.();
    // tras abrirla, que el navegador ya la tenga dibujada antes de desplazarse
    requestAnimationFrame(() => document.getElementById('sec-' + id)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
  }

  // Fotos subidas en este formulario quedan en borrador bajo `lote` hasta guardar la orden.
  readonly lote = signal(nuevoLote());
  readonly fotos = signal<FotoOrden[]>([]);
  readonly fotosPorCategoria = computed(() => {
    const grupos: Record<CategoriaFoto, FotoOrden[]> = { antes: [], proceso: [], despues: [] };
    for (const foto of this.fotos()) grupos[foto.categoria].push(foto);
    return grupos;
  });

  readonly guardando = signal(false);
  readonly errores = signal<ErrorCampo[]>([]);
  readonly primerCampoConError = computed(() => this.errores().find((e) => e.campo)?.campo);
  private readonly injector = inject(Injector);

  /** Muestra lo que falta en el orden de la pantalla y lleva al primer campo por corregir. */
  private mostrarErrores(errores: ErrorCampo[]): void {
    const lista = errores.map((e) => ({ e, el: e.campo ? document.getElementById(e.campo) : null }));
    // lo que no tiene campo en pantalla va primero: solo se puede leer en el aviso de arriba
    lista.sort((a, b) => {
      if (!a.el || !b.el) return (a.el ? 1 : 0) - (b.el ? 1 : 0);
      return a.el.compareDocumentPosition(b.el) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
    });
    this.errores.set(lista.map(({ e, el }) => (el ? e : { texto: e.texto })));
    if (lista.length) {
      afterNextRender(() => this.irACampo(lista[0].el?.id ?? 'resumen-errores'), { injector: this.injector });
    }
  }

  irACampo(id: string): void {
    irAlCampo(id);
  }

  /** Al corregir un campo se quita su aviso. */
  corregido(id: string | undefined): void {
    if (id && this.errores().some((e) => e.campo === id)) this.errores.update((l) => l.filter((e) => e.campo !== id));
  }

  /** Id del control que corresponde al campo que rechazó el servidor ("cliente_nuevo.telefono", "otros.0.marca"…). */
  private idDeCampo(clave: string): string {
    const [grupo, a, b] = clave.split('.');
    if (grupo === 'cliente_nuevo' && a) return 'cn_' + a;
    if (grupo === 'equipo_nuevo' && a) return 'en_' + a;
    if (grupo === 'extras' && a) return 'x_' + a;
    if (grupo === 'otros' && b) return 'ot_' + (b === 'falla_reportada' ? 'falla' : b === 'costo_estimado' ? 'costo' : b) + a;
    return clave;
  }

  readonly formulario = this.fb.group({
    numero_orden: [numeroTicket(), Validators.required],
    cliente_id: [null as number | null],
    cliente_nuevo: this.fb.group({
      nombre: [''],
      apellido: [''],
      telefono: [''],
      telefono2: [''],
      email: [''],
    }),
    equipo_id: [null as number | null],
    equipo_nuevo: this.fb.group({
      tipo: ['celular'],
      marca: [''],
      modelo: [''],
      imei: [''],
      color: [''],
      accesorios: [''],
    }),
    bloqueo_tipo: ['patron'],
    bloqueo_valor: [''],
    bloqueo_pin: [''],
    bloqueos: this.fb.control<string[]>([]),
    tipo_servicio: ['reparacion', Validators.required],
    falla_reportada: ['', Validators.required],
    observaciones: [''],
    tecnico_id: [null as number | null],
    sucursal_id: [null as number | null],
    estimado_listo_at: [estimadoPorDefecto()],
    costo_estimado: [null as number | null],
    estado: ['recibido'],
    motivo_rechazo: [''],
    diagnostico: [''],
    solucion: [''],
    costo_final: [null as number | null],
    costo_refaccion: [null as number | null],
    costo_mano_obra: [null as number | null],
    costo_mano_externa: [null as number | null],
    mano_externa_detalle: [''],
    notas: [''],
    notas_cliente: [''],
    visible_cliente: [true],
    visibilidad: this.fb.control<string[]>(SECCIONES_VISIBLES.map((s) => s.clave)),
    /** Más teléfonos del mismo cliente en esta orden (solo al crear): cada uno con su falla y precio. */
    otros: this.fb.array([this.nuevoOtro()].slice(1)),
  });

  get otros() {
    return this.formulario.controls.otros;
  }

  /** Lo que ya pagó (solo al editar; cambia con abonos desde la ficha, no aquí). */
  readonly pagado = signal(0);

  private nuevoOtro() {
    return this.fb.group({
      tipo: ['celular'],
      marca: [''],
      modelo: [''],
      imei: [''],
      falla_reportada: [''],
      costo_estimado: [null as number | null],
      bloqueos: this.fb.control<string[]>([]),
      bloqueo_tipo: ['pin'],
      bloqueo_valor: [''],
    });
  }

  agregarOtro(): void {
    this.otros.push(this.nuevoOtro());
  }

  quitarOtro(i: number): void {
    this.errores.set([]);
    this.otros.removeAt(i);
  }

  /** Teléfono detectado por USB para uno de los teléfonos agregados. */
  usarTelefonoEnOtro(i: number, t: TelefonoUsb): void {
    const identificador = t.imei || t.serial || '';
    const modelo = nombreTelefonoUsb(t, false);
    if (t.marca) this.corregido('ot_marca' + i);
    if (modelo) this.corregido('ot_modelo' + i);
    this.otros.at(i).patchValue({
      tipo: t.tipo === 'ipad' ? 'tablet' : 'celular',
      ...(t.marca ? { marca: t.marca } : {}),
      ...(modelo ? { modelo } : {}),
      ...(identificador ? { imei: identificador } : {}),
    });
  }

  alternarBloqueoOtro(i: number, clave: string, activo: boolean): void {
    const control = this.otros.at(i).controls.bloqueos;
    const actuales = control.value ?? [];
    control.setValue(activo ? [...actuales, clave] : actuales.filter((b) => b !== clave));
  }

  /** Suma de lo estimado de los teléfonos agregados. */
  readonly totalOtros = computed(() => (this.valores().otros ?? []).reduce((s, o) => s + Number(o?.costo_estimado ?? 0), 0));

  readonly valores = toSignal(this.formulario.valueChanges, { initialValue: this.formulario.getRawValue() });

  /** Con algún bloqueo (operador, FRP, iCloud, MDM, Knox) la orden es liberación: solo 4 estatus. */
  readonly esLiberacion = computed(() => (this.valores().bloqueos ?? []).length > 0);
  readonly estados = computed(() => estadosPara(this.valores().bloqueos));

  readonly saldo = computed(() => {
    const v = this.valores();
    // lo que se cobra es el costo final si ya se fijó (igual que en el backend)
    return Math.max(0, Number(v.costo_final ?? v.costo_estimado ?? 0) - this.pagado()) + this.totalOtros();
  });

  /** Costo de refacción, mano de obra y ganancia: solo para el dueño. */
  get verCostos(): boolean {
    return this.authService.tienePermiso('ordenes.ver_costos');
  }

  /** Refacciones que ya tiene la orden: con alguna, el costo de refacción es su suma y no se escribe a mano. */
  readonly refaccionesEnLista = signal(0);

  /** Ganancia del local, con el mismo cálculo que el backend. */
  readonly ganancia = computed(() => {
    const v = this.valores();
    const sinCobro = this.esEdicion() && ['no_quedo', 'cancelado', 'rechazado'].includes(v.estado ?? '');
    const ingreso = sinCobro ? 0 : Number(v.costo_final ?? v.costo_estimado ?? 0);
    const refaccion = Number(this.formulario.controls.costo_refaccion.value ?? 0);
    const manoObra = Number(v.costo_mano_obra ?? 0);
    const manoExterna = Number(v.costo_mano_externa ?? 0);
    return { ingreso, refaccion, manoObra, manoExterna, ganancia: ingreso - refaccion - manoObra - manoExterna, sinCobro };
  });

  readonly comprobante = computed(() => {
    const v = this.valores();
    const resumen = this.resumenEdicion();
    if (resumen) {
      return {
        folio: v.numero_orden ?? '',
        fecha: new Date(),
        cliente: resumen.cliente,
        telefono: resumen.telefono,
        equipo: resumen.equipo,
        imei: resumen.imei,
        falla: v.falla_reportada || 'Por diagnosticar en taller',
        costo: Number(v.costo_final ?? v.costo_estimado ?? 0),
        otros: [] as { equipo: string; falla: string; costo: number }[],
      };
    }

    const cliente = this.modoCliente() === 'nuevo'
      ? [v.cliente_nuevo?.nombre, v.cliente_nuevo?.apellido].filter(Boolean).join(' ')
      : this.nombreCliente(v.cliente_id);
    const telefono = this.modoCliente() === 'nuevo'
      ? v.cliente_nuevo?.telefono
      : this.clientes().find((c) => c.id === v.cliente_id)?.telefono;

    let equipo = '';
    let imei = '';
    if (this.modoEquipo() === 'nuevo') {
      equipo = [v.equipo_nuevo?.marca, v.equipo_nuevo?.modelo].filter(Boolean).join(' ');
      imei = v.equipo_nuevo?.imei ?? '';
    } else {
      const e = this.equiposCliente().find((x) => x.id === v.equipo_id);
      equipo = e ? `${e.marca} ${e.modelo}` : '';
      imei = e?.imei ?? '';
    }

    return {
      folio: v.numero_orden ?? '',
      fecha: new Date(),
      cliente: cliente || 'Cliente Seleccionado',
      telefono: telefono || 'Registrado',
      equipo: equipo || 'Dispositivo a Recibir',
      imei: imei || 'Sin registrar',
      falla: v.falla_reportada || 'Por diagnosticar en taller',
      costo: Number(v.costo_estimado ?? 0),
      otros: (v.otros ?? []).map((o) => ({
        equipo: [o?.marca, o?.modelo].filter(Boolean).join(' ') || 'Otro teléfono',
        falla: o?.falla_reportada || 'Por diagnosticar',
        costo: Number(o?.costo_estimado ?? 0),
      })),
    };
  });

  ngOnInit(): void {
    this.pers.cargar().subscribe({ error: () => undefined });
    this.cargarClientes();
    this.ordenService.listarTecnicos().subscribe((t) => this.tecnicos.set(t));
    this.ordenService.listarSucursales().subscribe((s) => {
      this.sucursales.set(s);
      if (!this.formulario.controls.sucursal_id.value && s.length) {
        this.formulario.controls.sucursal_id.setValue(s[0].id);
      }
    });

    this.formulario.controls.cliente_id.valueChanges.subscribe((clienteId) => {
      this.formulario.controls.equipo_id.setValue(null);
      this.equiposCliente.set([]);
      if (clienteId) {
        this.equipoService.listarPorCliente(clienteId).subscribe((r) => {
          this.equiposCliente.set(r.data);
          // no tiene equipos que elegir: se captura uno nuevo
          if (!r.data.length && !this.esEdicion() && this.authService.tienePermiso('equipos.crear')) this.cambiarModoEquipo('nuevo');
        });
      }
    });

    const id = this.route.snapshot.paramMap.get('id');
    if (id) {
      this.ordenId.set(Number(id));
      // al editar se ve todo lo que ya tiene la orden
      Object.values(this.plegables).forEach((s) => s.set(true));
      this.cargarOrden(Number(id));
    }
  }

  private cargarOrden(id: number): void {
    this.ordenService.obtener(id).subscribe((orden) => {
      this.resumenEdicion.set({
        cliente: `${orden.cliente?.nombre ?? ''} ${orden.cliente?.apellido ?? ''}`.trim(),
        telefono: orden.cliente?.telefono ?? '',
        equipo: `${orden.equipo?.marca ?? ''} ${orden.equipo?.modelo ?? ''}`.trim(),
        imei: orden.equipo?.imei ?? 'Sin registrar',
      });
      this.pagado.set(Number(orden.pagado ?? 0));
      this.estadoFisico.set(orden.estado_fisico ?? {});
      this.revision.set(orden.revision ?? {});
      this.fotos.set(orden.fotos ?? []);
      this.extras.set(orden.extras ?? {});
      this.tipoEdicion.set(orden.equipo?.tipo ?? 'celular');
      this.formulario.patchValue(
        {
          numero_orden: orden.numero_orden,
          bloqueo_tipo: orden.bloqueo_tipo ?? 'ninguno',
          bloqueo_valor: orden.bloqueo_valor ?? '',
          bloqueo_pin: orden.bloqueo_pin ?? '',
          bloqueos: orden.bloqueos ?? [],
          tipo_servicio: orden.tipo_servicio ?? 'reparacion',
          falla_reportada: orden.falla_reportada,
          observaciones: orden.observaciones ?? '',
          tecnico_id: orden.tecnico_id ?? null,
          sucursal_id: orden.sucursal_id ?? null,
          estimado_listo_at: orden.estimado_listo_at ? aLocalInput(new Date(orden.estimado_listo_at)) : '',
          costo_estimado: orden.costo_estimado ? Number(orden.costo_estimado) : null,
          estado: orden.estado,
          motivo_rechazo: orden.motivo_rechazo ?? '',
          diagnostico: orden.diagnostico ?? '',
          solucion: orden.solucion ?? '',
          costo_final: orden.costo_final ? Number(orden.costo_final) : null,
          costo_refaccion: orden.costo_refaccion != null ? Number(orden.costo_refaccion) : null,
          costo_mano_obra: orden.costo_mano_obra != null ? Number(orden.costo_mano_obra) : null,
          costo_mano_externa: orden.costo_mano_externa != null ? Number(orden.costo_mano_externa) : null,
          mano_externa_detalle: orden.mano_externa_detalle ?? '',
          notas: orden.notas ?? '',
          notas_cliente: orden.notas_cliente ?? '',
          visible_cliente: orden.visible_cliente ?? true,
          visibilidad: orden.visibilidad ?? SECCIONES_VISIBLES.map((s) => s.clave),
        },
        { emitEvent: false },
      );
      // con refacciones en la lista, el costo es su suma: se ve pero no se escribe (se cambia en la ficha)
      this.refaccionesEnLista.set(orden.refacciones?.length ?? 0);
      if (this.refaccionesEnLista()) this.formulario.controls.costo_refaccion.disable({ emitEvent: false });
      this.formulario.updateValueAndValidity();
    });
  }

  private nombreCliente(id: number | null | undefined): string {
    const c = this.clientes().find((x) => x.id === id);
    return c ? `${c.nombre} ${c.apellido ?? ''}`.trim() : '';
  }

  cambiarModoCliente(modo: 'registrado' | 'nuevo'): void {
    this.errores.set([]);
    this.modoCliente.set(modo);
    if (modo === 'nuevo') {
      this.formulario.controls.cliente_id.setValue(null);
      this.modoEquipo.set('nuevo');
    } else {
      this.modoEquipo.set('previo');
    }
  }

  cambiarModoEquipo(modo: 'previo' | 'nuevo'): void {
    if (modo === 'previo' && this.modoCliente() === 'nuevo') return;
    this.errores.set([]);
    this.modoEquipo.set(modo);
  }

  /** Teléfono detectado por USB (botón "Detectar"): llena solo lo que el teléfono sí dijo. */
  usarTelefono(t: TelefonoUsb): void {
    // el campo es "IMEI / Serie": el IMEI si se pudo leer, si no la serie
    const identificador = t.imei || t.serial || '';
    const modelo = nombreTelefonoUsb(t, false);
    if (t.marca) this.corregido('en_marca');
    if (modelo) this.corregido('en_modelo');
    if (identificador) this.corregido('en_imei');
    this.formulario.controls.equipo_nuevo.patchValue({
      tipo: t.tipo === 'ipad' ? 'tablet' : 'celular',
      ...(t.marca ? { marca: t.marca } : {}),
      ...(modelo ? { modelo } : {}),
      ...(identificador ? { imei: identificador } : {}),
    });
  }

  agregarFalla(texto: string): void {
    const control = this.formulario.controls.falla_reportada;
    const actual = (control.value ?? '').trim();
    if (actual.includes(texto)) return;
    control.setValue(actual ? `${actual}; ${texto}` : texto);
    this.corregido('falla_reportada');
  }

  alternarBloqueo(clave: string, activo: boolean): void {
    const control = this.formulario.controls.bloqueos;
    const actuales = control.value ?? [];
    const antes = actuales.length > 0;
    control.setValue(activo ? [...actuales, clave] : actuales.filter((b) => b !== clave));
    const ahora = (control.value ?? []).length > 0;
    // al pasar de reparación a liberación (o al revés) el estatus tiene que ser uno de los permitidos
    if (antes !== ahora && !this.estados().some((e) => e.valor === this.formulario.controls.estado.value)) {
      const equivalente: Record<string, string> = ahora
        ? { no_quedo: 'rechazado', diagnostico: 'en_proceso', en_reparacion: 'en_proceso', esperando_repuesto: 'en_proceso' }
        : { en_proceso: 'en_reparacion', rechazado: 'no_quedo' };
      this.formulario.controls.estado.setValue(equivalente[this.formulario.controls.estado.value ?? ''] ?? 'recibido');
    }
  }

  cambiarMetodo(tipo: string): void {
    if (this.formulario.controls.bloqueo_tipo.value === tipo) return;
    // Un patrón no es un PIN válido (ni viceversa): al cambiar de método se descarta el valor anterior.
    this.formulario.patchValue({ bloqueo_tipo: tipo, bloqueo_valor: '' });
  }

  agregarFotos(nuevas: FotoOrden[]): void {
    this.fotos.update((actuales) => {
      const ids = new Set(actuales.map((f) => f.id));
      return [...actuales, ...nuevas.filter((f) => !ids.has(f.id))];
    });
  }

  quitarFoto(id: number): void {
    this.fotos.update((actuales) => actuales.filter((f) => f.id !== id));
  }

  alternarVisibilidad(clave: string, visible: boolean): void {
    const control = this.formulario.controls.visibilidad;
    const actuales = control.value ?? [];
    control.setValue(visible ? [...actuales, clave] : actuales.filter((c) => c !== clave));
  }

  marcarVisibilidad(todo: boolean): void {
    this.formulario.controls.visibilidad.setValue(todo ? SECCIONES_VISIBLES.map((s) => s.clave) : []);
  }

  /** Sí / No de la revisión; volver a tocar la misma opción la desmarca. */
  fijarRevision(clave: string, valor: string): void {
    this.revision.update((r) => {
      const { [clave]: actual, ...resto } = r;
      return actual === valor ? resto : { ...resto, [clave]: valor };
    });
  }

  extraTexto(clave: string | undefined): string {
    if (!clave) return '';
    const x = this.extras()[clave];
    if (x === true) return '1';
    if (x === false) return '0';
    return x === null || x === undefined ? '' : String(x);
  }

  fijarExtra(clave: string | undefined, valor: string): void {
    if (!clave) return;
    this.extras.update((e) => ({ ...e, [clave]: valor }));
  }

  fijarExtraSiNo(clave: string | undefined, valor: string): void {
    if (!clave) return;
    this.extras.update((e) => ({ ...e, [clave]: valor === '' ? null : valor === '1' }));
  }

  fijarEstadoFisico(clave: string, valor: string): void {
    this.estadoFisico.update((e) => ({ ...e, [clave]: valor }));
  }

  private construirPayload(): Record<string, unknown> | null {
    const v = this.formulario.getRawValue();
    const errores: ErrorCampo[] = [];
    const falta = (campo: string, texto: string) => errores.push({ campo, texto });

    if (!this.esEdicion()) {
      if (this.modoCliente() === 'registrado' && !v.cliente_id) falta('cliente_id', 'Selecciona un cliente.');
      if (this.modoCliente() === 'nuevo') {
        if (!v.cliente_nuevo.nombre?.trim()) falta('cn_nombre', 'Escribe el nombre del cliente.');
        if (!v.cliente_nuevo.telefono?.trim()) falta('cn_telefono', 'Escribe el teléfono del cliente.');
      }
      if (this.modoEquipo() === 'previo' && !v.equipo_id) falta('equipo_id', 'Selecciona el equipo del cliente.');
      if (this.modoEquipo() === 'nuevo') {
        if (!v.equipo_nuevo.marca?.trim()) falta('en_marca', 'Escribe la marca del equipo.');
        if (!v.equipo_nuevo.modelo?.trim()) falta('en_modelo', 'Escribe el modelo del equipo.');
      }
      v.otros.forEach((o, i) => {
        if (!o.marca?.trim()) falta('ot_marca' + i, `Teléfono ${i + 2}: escribe la marca.`);
        if (!o.modelo?.trim()) falta('ot_modelo' + i, `Teléfono ${i + 2}: escribe el modelo.`);
        if (!o.falla_reportada?.trim()) falta('ot_falla' + i, `Teléfono ${i + 2}: escribe la falla.`);
      });
    }
    if (!v.falla_reportada?.trim()) falta('falla_reportada', 'Describe el problema reportado.');
    // lo que el taller marcó como obligatorio
    const pide = (c: string) => this.pers.pide('orden', c);
    const vacio = (x: unknown) => x === null || x === undefined || String(x).trim() === '';
    if (!this.esEdicion() && this.modoCliente() === 'nuevo') {
      if (pide('cliente_apellido') && vacio(v.cliente_nuevo.apellido)) falta('cn_apellido', 'Falta: apellido del cliente.');
      if (pide('cliente_telefono2') && vacio(v.cliente_nuevo.telefono2)) falta('cn_telefono2', 'Falta: otro teléfono del cliente.');
      if (pide('cliente_email') && vacio(v.cliente_nuevo.email)) falta('cn_email', 'Falta: correo del cliente.');
    }
    if (!this.esEdicion() && this.modoEquipo() === 'nuevo') {
      if (pide('equipo_imei') && vacio(v.equipo_nuevo.imei)) falta('en_imei', 'Falta: IMEI / serie.');
      if (pide('equipo_color') && vacio(v.equipo_nuevo.color)) falta('en_color', 'Falta: color del equipo.');
      if (pide('equipo_accesorios') && vacio(v.equipo_nuevo.accesorios)) falta('en_accesorios', 'Falta: accesorios.');
    }
    if (pide('observaciones') && vacio(v.observaciones)) falta('observaciones', 'Falta: observación.');
    if (pide('tecnico') && vacio(v.tecnico_id)) falta('tecnico_id', 'Falta: técnico.');
    if (pide('estimado_listo') && vacio(v.estimado_listo_at)) falta('estimado_listo_at', 'Falta: fecha estimada.');
    if (pide('costo_estimado') && vacio(v.costo_estimado)) falta('costo_estimado', 'Falta: costo estimado.');
    for (const e of this.pers.extrasSinLlenar('orden', this.extras())) falta('x_' + e.clave, `Falta: ${e.etiqueta}.`);
    if (this.esEdicion() && v.estado === 'rechazado' && !v.motivo_rechazo?.trim()) {
      falta('motivo_rechazo', 'Escribe por qué se rechazó la liberación.');
    }
    if (this.esEdicion() && v.estado === 'no_quedo' && !v.motivo_rechazo?.trim()) {
      falta('motivo_rechazo', 'Escribe por qué no quedó.');
    }

    this.mostrarErrores(errores);
    if (errores.length) return null;

    const base: Record<string, unknown> = {
      tecnico_id: v.tecnico_id,
      sucursal_id: v.sucursal_id,
      tipo_servicio: v.tipo_servicio,
      bloqueo_tipo: v.bloqueo_tipo,
      bloqueo_valor: v.bloqueo_tipo === 'ninguno' ? null : v.bloqueo_valor || null,
      bloqueo_pin: v.bloqueo_tipo === 'patron' ? v.bloqueo_pin || null : null,
      bloqueos: v.bloqueos ?? [],
      falla_reportada: v.falla_reportada,
      estado_fisico: this.estadoFisico(),
      revision: this.revision(),
      observaciones: v.observaciones || null,
      costo_estimado: v.costo_estimado,
      // El input datetime-local no lleva zona horaria; se envía en ISO (UTC) para que el backend guarde la hora correcta.
      estimado_listo_at: v.estimado_listo_at ? new Date(v.estimado_listo_at).toISOString() : null,
      notas: v.notas || null,
      notas_cliente: v.notas_cliente || null,
      visible_cliente: v.visible_cliente ?? true,
      visibilidad: v.visibilidad ?? [],
      lote: this.lote(),
      extras: this.extras(),
    };
    // sin permiso no se mandan: el backend los ignoraría y no se deben pisar
    if (this.verCostos) {
      // con refacciones en la lista el backend calcula el costo de refacción: no se manda
      if (!this.refaccionesEnLista()) base['costo_refaccion'] = v.costo_refaccion;
      base['costo_mano_obra'] = v.costo_mano_obra;
      base['costo_mano_externa'] = v.costo_mano_externa;
      base['mano_externa_detalle'] = v.mano_externa_detalle?.trim() || null;
    }

    if (this.esEdicion()) {
      return {
        ...base,
        estado: v.estado,
        motivo_rechazo: v.estado === 'rechazado' || v.estado === 'no_quedo' ? v.motivo_rechazo?.trim() || null : null,
        diagnostico: v.diagnostico || null,
        solucion: v.solucion || null,
        costo_final: v.costo_final,
      };
    }

    const payload: Record<string, unknown> = { ...base, numero_orden: v.numero_orden };
    if (this.modoCliente() === 'registrado') payload['cliente_id'] = v.cliente_id;
    else payload['cliente_nuevo'] = { ...v.cliente_nuevo, referido_por_id: this.recomendo().referido_por_id, referido_por_nombre: this.recomendo().referido_por_nombre };
    if (this.modoEquipo() === 'previo') payload['equipo_id'] = v.equipo_id;
    else payload['equipo_nuevo'] = v.equipo_nuevo;
    if (v.otros.length) {
      payload['otros'] = v.otros.map((o) => ({
        tipo: o.tipo,
        marca: o.marca?.trim(),
        modelo: o.modelo?.trim(),
        imei: o.imei?.trim() || null,
        falla_reportada: o.falla_reportada?.trim(),
        costo_estimado: o.costo_estimado,
        bloqueos: o.bloqueos ?? [],
        bloqueo_tipo: o.bloqueo_valor?.trim() ? o.bloqueo_tipo : 'ninguno',
        // el patrón se guarda como el del dibujo: "1-5-9"
        bloqueo_valor:
          o.bloqueo_tipo === 'patron'
            ? (o.bloqueo_valor ?? '').replace(/[^1-9]/g, '').split('').join('-') || null
            : o.bloqueo_valor?.trim() || null,
      }));
    }
    return payload;
  }

  guardar(crearOtro = false): void {
    const payload = this.construirPayload();
    if (!payload) return;

    this.guardando.set(true);
    const id = this.ordenId();
    const peticion = id ? this.ordenService.actualizar(id, payload) : this.ordenService.crear(payload);

    peticion.subscribe({
      next: (orden) => {
        this.guardando.set(false);
        if (crearOtro) {
          this.reiniciar();
          this.avisos.ok(`Orden folio ${orden.folio} guardada.`);
          return;
        }
        this.router.navigate(['/reparaciones', orden.id]).then(() => {
          if (id) this.avisos.ok('Cambios guardados.');
          else this.avisos.ok(`Orden folio ${orden.folio} guardada. Imprime el comprobante o mándale el ticket por WhatsApp.`);
        });
      },
      error: (error: HttpErrorResponse) => {
        this.guardando.set(false);
        const detalle: ErrorCampo[] = error.error?.errors
          ? (Object.entries(error.error.errors) as [string, string[]][]).flatMap(([clave, textos]) =>
              textos.map((texto) => ({ texto, campo: this.idDeCampo(clave) })),
            )
          : [{ texto: error.error?.message ?? 'No se pudo guardar la reparación.' }];
        this.mostrarErrores(detalle);
      },
    });
  }

  private reiniciar(): void {
    this.formulario.reset({
      numero_orden: numeroTicket(),
      tipo_servicio: 'reparacion',
      bloqueo_tipo: 'patron',
      bloqueos: [],
      estado: 'recibido',
      estimado_listo_at: estimadoPorDefecto(),
      sucursal_id: this.sucursales()[0]?.id ?? null,
      cliente_nuevo: {},
      equipo_nuevo: { tipo: 'celular' },
      visible_cliente: true,
      visibilidad: SECCIONES_VISIBLES.map((s) => s.clave),
    });
    this.recomendo.set({ ...SIN_RECOMENDACION });
    this.otros.clear();
    this.estadoFisico.set({});
    this.revision.set({});
    this.extras.set({});
    this.lote.set(nuevoLote());
    this.fotos.set([]);
    this.modoCliente.set('registrado');
    this.modoEquipo.set('previo');
    this.errores.set([]);
    this.cargarClientes();
  }

  /** Sin clientes que elegir, el formulario abre directo en "nuevo cliente". */
  private cargarClientes(): void {
    this.clienteService.listarTodos().subscribe((r) => {
      this.clientes.set(r.data);
      this.sinClientes.set(!r.data.length);
      if (!r.data.length && !this.esEdicion() && this.authService.tienePermiso('clientes.crear')) this.cambiarModoCliente('nuevo');
    });
  }

  cancelar(): void {
    const id = this.ordenId();
    this.router.navigate(id ? ['/reparaciones', id] : ['/reparaciones']);
  }
}
