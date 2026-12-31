import { HttpErrorResponse } from '@angular/common/http';
import { Component, DestroyRef, HostListener, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { Subject, debounceTime, distinctUntilChanged, switchMap } from 'rxjs';
import { PersonalizacionService } from '../../core/services/personalizacion.service';
import { CategoriaFoto, OrdenReparacion, ProductoRefaccion, REVISION_ORDEN, RefaccionOrden, estadosPara } from '../../core/models/taller.model';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService, AvisoWhatsapp } from '../../core/services/avisos.service';
import { DineroPipe, Estatus, FechaPipe, PatronVista, dinero, fecha } from '../../shared/ui';
import { metodoTexto } from '../ventas/ventas';
import { MOTIVOS_NO_QUEDO } from '../../shared/motivos-no-quedo';
import { DialogoService } from '../../core/services/dialogo.service';
import { FotoService } from '../../core/services/foto.service';
import { AppIcono } from '../../shared/icono';
import { DondeHay } from '../../shared/donde-hay/donde-hay';

type Ficha = OrdenReparacion & {
  enlaces: { publico: string; pdf_publico: string; whatsapp_ticket: string; whatsapp_estatus: string; firma: string; whatsapp_firma: string };
  firmado_at: string | null;
  firma_nombre: string | null;
  firma_imagen: string | null;
  estado_texto: string;
  total: number;
  saldo: number;
  pagado: string;
  created_at: string;
};

@Component({
  selector: 'app-reparacion-detalle',
  imports: [AppIcono, FormsModule, RouterLink, DineroPipe, FechaPipe, Estatus, PatronVista, DondeHay],
  templateUrl: './reparacion-detalle.html',
})
export class ReparacionDetalle implements OnInit {
  private readonly dialogo = inject(DialogoService);
  readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  readonly auth = inject(AuthService);

  readonly o = signal<Ficha | null>(null);
  readonly pers = inject(PersonalizacionService);
  /** Los puntos de revisión del taller. */
  readonly revision = computed(() => this.pers.datos()?.formularios.orden.revisiones?.[this.o()?.equipo?.tipo ?? 'celular'] ?? REVISION_ORDEN);
  /** Campos propios del taller con su valor en esta orden. */
  readonly extras = computed(() => {
    const o = this.o();
    return this.pers
      .extras('orden')
      .map((e) => ({ etiqueta: e.etiqueta, valor: PersonalizacionService.mostrar(e, o?.extras?.[e.clave!]) }))
      .filter((x) => x.valor !== '');
  });
  readonly metodoTexto = metodoTexto;
  /** Se está escribiendo el motivo: para rechazar la liberación o porque no quedó (va en el aviso al cliente). */
  readonly pidiendoMotivo = signal<'rechazado' | 'no_quedo' | null>(null);
  readonly motivosNoQuedo = MOTIVOS_NO_QUEDO;

  monto: number | null = null;
  /** Abono para toda la orden cuando trae varios teléfonos. */
  montoGrupo: number | null = null;
  motivo = '';
  metodo = 'EFECTIVO';
  destinoCobros = '';

  // ---- agregar refacción: del inventario (descuenta la pieza) o comprada fuera
  private readonly destroyRef = inject(DestroyRef);
  private readonly busqueda = new Subject<string>();
  readonly agregandoRefaccion = signal(false);
  readonly productos = signal<ProductoRefaccion[]>([]);
  readonly guardandoRefaccion = signal(false);
  origenRefaccion: 'inventario' | 'fuera' = 'inventario';
  textoProducto = '';
  productoElegido: ProductoRefaccion | null = null;
  refDescripcion = '';
  refCantidad = 1;
  refCosto: number | null = null;

  private get id(): number {
    return Number(this.route.snapshot.paramMap.get('id'));
  }

  /** Costos de las refacciones, mano de obra, mano externa y ganancia: solo el dueño. */
  get verCostos(): boolean {
    return this.auth.tienePermiso('ordenes.ver_costos');
  }

  /** Al volver de la pestaña donde firmó el cliente, se ve la firma sin recargar a mano. */
  @HostListener('window:focus')
  revisarFirma(): void {
    const x = this.o();
    if (!x || x.firmado_at) return;
    this.api.get<Ficha>(`ordenes/${x.id}`).subscribe({ next: (o) => o.firmado_at && this.mostrar(o) });
  }

  async quitarFirma(x: Ficha): Promise<void> {
    if (!(await this.dialogo.confirmar('¿Quitar la firma del cliente? Podrá volver a firmar con el mismo enlace.'))) return;
    this.api.delete<{ message: string }>(`ordenes/${x.id}/firma`).subscribe({
      next: (r) => {
        this.avisos.ok(r.message);
        this.api.get<Ficha>(`ordenes/${x.id}`).subscribe({ next: (o) => this.mostrar(o) });
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  // ---- fotos de la reparación: se suben directo a la orden guardada
  private readonly fotoService = inject(FotoService);
  readonly categoriasFoto: { valor: CategoriaFoto; texto: string }[] = [
    { valor: 'antes', texto: 'Antes' },
    { valor: 'proceso', texto: 'Proceso' },
    { valor: 'despues', texto: 'Después' },
  ];
  readonly categoriaFoto = signal<CategoriaFoto>('proceso');
  readonly subiendoFotos = signal(0);

  textoCategoria(c: CategoriaFoto): string {
    return this.categoriasFoto.find((x) => x.valor === c)?.texto ?? c;
  }

  /** De qué son las fotos según cómo va la reparación (se puede cambiar). */
  private categoriaSugerida(x: Ficha): CategoriaFoto {
    if (x.entregado || ['reparado', 'no_quedo', 'rechazado', 'cancelado'].includes(x.estado)) return 'despues';
    return x.estado === 'recibido' ? 'antes' : 'proceso';
  }

  subirFotos(x: Ficha, e: Event): void {
    const campo = e.target as HTMLInputElement;
    const archivos = [...(campo.files ?? [])].filter((a) => a.type.startsWith('image/') || /\.(heic|heif)$/i.test(a.name));
    campo.value = '';
    let pendientes = archivos.length;
    for (const archivo of archivos) {
      this.subiendoFotos.update((n) => n + 1);
      this.fotoService.subirAOrden(archivo, this.categoriaFoto(), x.id).subscribe({
        next: (f) => this.o.update((o) => (o && o.id === x.id ? { ...o, fotos: [...(o.fotos ?? []), f] } : o)),
        error: (err: HttpErrorResponse) => {
          this.subiendoFotos.update((n) => n - 1);
          this.avisos.fallo(err.error?.errors?.archivo?.[0] ?? `No se pudo subir ${archivo.name}.`);
        },
        complete: () => {
          this.subiendoFotos.update((n) => n - 1);
          if (--pendientes === 0) this.avisos.ok(archivos.length === 1 ? 'Foto agregada.' : `${archivos.length} fotos agregadas.`);
        },
      });
    }
  }

  async quitarFoto(x: Ficha, id: number): Promise<void> {
    if (!(await this.dialogo.confirmar('¿Eliminar esta foto de la reparación? No se puede deshacer.'))) return;
    this.fotoService.eliminar(id).subscribe({
      next: () => this.o.update((o) => (o && o.id === x.id ? { ...o, fotos: (o.fotos ?? []).filter((f) => f.id !== id) } : o)),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  ngOnInit(): void {
    this.pers.cargar().subscribe({ error: () => undefined });
    // al pasar a otro teléfono de la misma orden Angular reutiliza esta pantalla: se recarga con cada id
    this.route.paramMap.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
      this.agregandoRefaccion.set(false);
      this.api.get<Ficha>(`ordenes/${this.id}`).subscribe({
        next: (o) => this.mostrar(o),
        error: (e: HttpErrorResponse) => this.avisos.fallo(e),
      });
    });
    this.busqueda
      .pipe(
        debounceTime(250),
        distinctUntilChanged(),
        switchMap((q) => this.api.get<ProductoRefaccion[]>('ordenes-refacciones/productos', { q })),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe({ next: (p) => this.productos.set(p), error: (e: HttpErrorResponse) => this.avisos.fallo(e) });
  }

  abrirRefaccion(): void {
    this.origenRefaccion = 'inventario';
    this.textoProducto = '';
    this.productoElegido = null;
    this.refDescripcion = '';
    this.refCantidad = 1;
    this.refCosto = null;
    this.productos.set([]);
    this.agregandoRefaccion.set(true);
    this.busqueda.next(' '); // trae los primeros productos para elegir sin escribir
  }

  buscarProducto(texto: string): void {
    this.textoProducto = texto;
    this.productoElegido = null;
    this.busqueda.next(texto.trim() || ' ');
  }

  elegirProducto(p: ProductoRefaccion): void {
    this.productoElegido = p;
    this.textoProducto = p.nombre;
    this.productos.set([]);
  }

  /** Refacción de la que se ve en qué otras sucursales y almacenes hay. */
  readonly dondeHay = signal<ProductoRefaccion | null>(null);

  /** Se trajeron piezas a esta sucursal: ya se pueden usar en la reparación. */
  traido(p: ProductoRefaccion, hay: number): void {
    const nuevo = { ...p, en_otras: Math.max(0, (p.en_otras ?? 0) - (hay - p.hay)), hay };
    if (this.productoElegido?.id === p.id) this.productoElegido = nuevo;
    this.dondeHay.set(nuevo);
  }

  /** Listo para guardar: un producto con piezas suficientes, o el nombre de la que se compró fuera. */
  puedeGuardarRefaccion(): boolean {
    if (!(this.refCantidad >= 1) || this.guardandoRefaccion()) return false;
    if (this.origenRefaccion === 'fuera') return this.refDescripcion.trim() !== '';
    return !!this.productoElegido && this.refCantidad <= this.productoElegido.hay;
  }

  guardarRefaccion(): void {
    if (!this.puedeGuardarRefaccion()) return;
    const cuerpo: Record<string, unknown> =
      this.origenRefaccion === 'inventario'
        ? { producto_id: this.productoElegido!.id, cantidad: this.refCantidad }
        : { descripcion: this.refDescripcion.trim(), cantidad: this.refCantidad };
    if (this.verCostos && this.origenRefaccion === 'fuera' && this.refCosto != null) cuerpo['costo_unitario'] = this.refCosto;
    this.guardandoRefaccion.set(true);
    this.api.post<{ message: string; orden: Ficha }>(`ordenes/${this.id}/refacciones`, cuerpo).subscribe({
      next: (r) => {
        this.guardandoRefaccion.set(false);
        this.agregandoRefaccion.set(false);
        this.avisos.ok(r.message);
        this.mostrar(r.orden);
      },
      error: (e: HttpErrorResponse) => {
        this.guardandoRefaccion.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  async quitarRefaccion(r: RefaccionOrden): Promise<void> {
    const aviso = r.del_inventario ? ' La pieza regresa al inventario.' : '';
    if (!await this.dialogo.confirmar(`¿Quitar "${r.descripcion}" de la orden?${aviso}`)) return;
    this.api.delete<{ message: string; orden: Ficha }>(`ordenes/${this.id}/refacciones/${r.id}`).subscribe({
      next: (res) => {
        this.avisos.ok(res.message);
        this.mostrar(res.orden);
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  private mostrar(o: Ficha): void {
    this.monto = o.saldo > 0 ? o.saldo : null;
    const saldoGrupo = this.saldoGrupo(o);
    this.montoGrupo = saldoGrupo > 0 ? Math.round(saldoGrupo * 100) / 100 : null;
    this.pidiendoMotivo.set(null);
    this.motivo = '';
    this.categoriaFoto.set(this.categoriaSugerida(o));
    this.o.set(o);
  }

  /** Una liberación solo tiene Recibido, En proceso, Listo y Rechazado. */
  estadosDe(x: Ficha) {
    return estadosPara(x.bloqueos);
  }

  /** Lo que entra por la orden: nada si no quedó, se rechazó o se canceló. */
  ingreso(x: Ficha): number {
    return ['no_quedo', 'cancelado', 'rechazado'].includes(x.estado) ? 0 : x.total;
  }

  nombresBloqueos(x: Ficha): string {
    const nombres: Record<string, string> = { operador: 'Operador', frp: 'FRP', icloud: 'iCloud', mdm: 'MDM', knox: 'Knox' };
    return (x.bloqueos ?? []).map((b) => nombres[b] ?? b).join(', ');
  }

  nombreCliente(x: Ficha): string {
    return `${x.cliente?.nombre ?? ''} ${x.cliente?.apellido ?? ''}`.trim();
  }

  cobrosTotal(x: Ficha): number {
    return (x.pagos ?? []).reduce((s, p) => s + Number(p.monto), 0);
  }

  private accion(cuerpo: Record<string, unknown>): void {
    this.api.post<{ message: string; aviso: AvisoWhatsapp | null; orden: Ficha }>(`ordenes/${this.id}/accion`, cuerpo).subscribe({
      next: (r) => {
        this.avisos.ok(r.message, r.aviso);
        this.mostrar(r.orden);
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  abonar(): void {
    if (this.monto && this.monto > 0) this.accion({ accion: 'abono', monto: this.monto, metodo: this.metodo });
  }

  async liquidar(x: Ficha): Promise<void> {
    if (await this.dialogo.confirmar(`¿Liquidar ${dinero(x.saldo)}?`)) this.accion({ accion: 'liquidar', metodo: this.metodo });
  }

  /** Teléfonos de la orden que todavía no se entregan (contando este). */
  pendientesDeEntregar(x: Ficha) {
    return (x.grupo_ordenes ?? []).filter((g) => !g.entregado);
  }

  /** Lo que debe toda la orden (todos sus teléfonos). */
  saldoGrupo(x: Ficha): number {
    return (x.grupo_ordenes ?? []).reduce((s, g) => s + Math.max(0, g.saldo), 0);
  }

  totalGrupo(x: Ficha): number {
    return (x.grupo_ordenes ?? []).reduce((s, g) => s + g.total, 0);
  }

  /** Entrega este teléfono, o todos los de la orden que falten (todo = true). El estatus no cambia. */
  async entregar(x: Ficha, todo = false): Promise<void> {
    const cuales = todo ? this.pendientesDeEntregar(x) : [x];
    const debe = todo ? cuales.reduce((s, g) => s + Math.max(0, g.saldo), 0) : x.saldo;
    const sinTerminar = cuales.filter((g) => ['recibido', 'diagnostico', 'en_reparacion', 'esperando_repuesto', 'en_proceso'].includes(g.estado));
    const que = todo ? `los ${cuales.length} teléfonos de esta orden` : `el folio ${x.folio}`;
    const avisos = [
      sinTerminar.length ? `${sinTerminar.length > 1 ? 'Hay teléfonos que siguen' : 'Sigue'} en trabajo (no está Listo, No quedó ni Rechazado).` : '',
      debe > 0 ? `Aún debe ${dinero(debe)}.` : '',
    ].filter(Boolean).join('\n');
    const ok = await this.dialogo.confirmar(`${avisos ? avisos + '\n\n' : ''}¿Entregar ${que}?`, { titulo: 'Entregar', aceptar: 'Entregar' });
    if (ok) this.accion({ accion: 'entregar', todo });
  }

  async quitarEntrega(x: Ficha): Promise<void> {
    if (await this.dialogo.confirmar(`¿Quitar la marca de entregado del folio ${x.folio}? Úsalo solo si se marcó por error.`, { titulo: 'Quitar entregado', aceptar: 'Quitar', peligro: true })) {
      this.accion({ accion: 'quitar_entrega' });
    }
  }

  /** Abono mal capturado: se borra de la caja y lo pagado baja (solo mientras su turno no tenga corte). */
  async quitarCobro(p: { id: number; fecha: string; concepto: string; monto: string }): Promise<void> {
    const ok = await this.dialogo.confirmar(
      `¿Quitar el cobro "${p.concepto}" de ${dinero(p.monto)} del ${fecha(p.fecha, true)}?\nSe borra de la caja y lo pagado baja.`,
      { titulo: 'Quitar cobro', aceptar: 'Quitar', peligro: true },
    );
    if (ok) this.accion({ accion: 'quitar_cobro', pago_id: p.id });
  }

  abonarGrupo(): void {
    if (this.montoGrupo && this.montoGrupo > 0) this.accion({ accion: 'abono', monto: this.montoGrupo, metodo: this.metodo, todo: true });
  }

  async liquidarGrupo(x: Ficha): Promise<void> {
    if (await this.dialogo.confirmar(`¿Liquidar ${dinero(this.saldoGrupo(x))} de los ${x.grupo_ordenes?.length} teléfonos de la orden?`)) {
      this.accion({ accion: 'liquidar', metodo: this.metodo, todo: true });
    }
  }

  async cambiarEstado(x: Ficha, estado: string): Promise<void> {
    // rechazar y "no quedó" siempre llevan el motivo: primero se escribe
    if (estado === 'rechazado' || estado === 'no_quedo') {
      this.motivo = '';
      this.pidiendoMotivo.set(estado);
      return;
    }
    this.accion({ accion: 'estatus', estado });
  }

  confirmarMotivo(): void {
    const motivo = this.motivo.trim();
    const estado = this.pidiendoMotivo();
    if (!motivo || !estado) return;
    this.accion({ accion: 'estatus', estado, motivo });
  }

  async eliminar(x: Ficha): Promise<void> {
    if (!await this.dialogo.confirmar(`¿Eliminar la orden N° ${x.folio}? No se puede deshacer.`)) return;
    this.api.delete(`ordenes/${x.id}`, { cobros: this.destinoCobros }).subscribe({
      next: () => this.router.navigate(['/reparaciones']).then(() => this.avisos.ok(`Orden folio ${x.folio} eliminada.`)),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }
}
