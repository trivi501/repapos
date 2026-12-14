import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { DomSanitizer, SafeResourceUrl } from '@angular/platform-browser';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { CampoExtra, Personalizacion, PersonalizacionService, TipoExtra } from '../../core/services/personalizacion.service';
import { AppIcono } from '../../shared/icono';

type Pestana = 'orden' | 'consola' | 'venta' | 'form_orden' | 'form_consola';

/**
 * Cada taller ajusta sus documentos (color, título, encabezado, pie, tamaño de hoja y partes visibles)
 * y lo que piden sus formularios (revisión SÍ/NO, campos propios, campos ocultos u obligatorios, accesorios).
 */
@Component({
  selector: 'app-personalizar',
  imports: [AppIcono, FormsModule, RouterLink],
  templateUrl: './personalizar.html',
  styles: `
    .pestanas { display: flex; flex-wrap: wrap; gap: 0.35rem; margin-bottom: 1rem; }
    .pestanas button { padding: 0.45rem 0.9rem; border-radius: 999px; border: 1px solid var(--color-border); background: var(--color-surface); color: var(--color-text); font: inherit; cursor: pointer; }
    .pestanas button.activa { background: var(--color-primary); border-color: var(--color-primary); color: #fff; }
    .dos { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 1rem; align-items: start; }
    @media (max-width: 1000px) { .dos { grid-template-columns: 1fr; } }
    .muestra { width: 100%; height: 75vh; border: 1px solid var(--color-border); border-radius: var(--radius); background: #fff; }
    .muestra-vacia { display: grid; place-items: center; min-height: 240px; text-align: center; padding: 1rem; }
    .color { display: flex; gap: 0.5rem; align-items: center; }
    .color input[type='color'] { width: 3rem; height: 2.4rem; padding: 0.1rem; border: 1px solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); }
    .checks { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 0.35rem 1rem; }
    .fila-lista { display: flex; gap: 0.4rem; align-items: center; margin-bottom: 0.4rem; }
    .fila-lista input[type='text'], .fila-lista input:not([type]) { flex: 1; }
    .extra { border: 1px solid var(--color-border); border-radius: var(--radius); padding: 0.6rem; margin-bottom: 0.6rem; display: grid; grid-template-columns: 2fr 1fr auto; gap: 0.5rem; align-items: end; }
    .extra .opciones { grid-column: 1 / -1; }
    .extra .marcas { grid-column: 1 / -1; display: flex; gap: 1rem; flex-wrap: wrap; }
    .tabla-campos td { vertical-align: middle; }
    .barra-guardar { position: sticky; bottom: 0; display: flex; gap: 0.5rem; justify-content: flex-end; padding: 0.75rem 0; background: var(--color-bg, transparent); }
  `,
})
export class Personalizar implements OnInit, OnDestroy {
  private readonly servicio = inject(PersonalizacionService);
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly sanitizer = inject(DomSanitizer);
  readonly auth = inject(AuthService);

  readonly pestana = signal<Pestana>('orden');
  readonly p = signal<Personalizacion | null>(null);
  readonly guardando = signal(false);
  readonly muestra = signal<SafeResourceUrl | null>(null);
  readonly cargandoMuestra = signal(false);
  readonly errorMuestra = signal('');
  private urlMuestra: string | null = null;

  readonly pestanas: { clave: Pestana; texto: string }[] = [
    { clave: 'orden', texto: 'Nota de reparación' },
    { clave: 'consola', texto: 'Nota de consolas' },
    { clave: 'venta', texto: 'Ticket de venta' },
    { clave: 'form_orden', texto: 'Formulario de reparación' },
    { clave: 'form_consola', texto: 'Formulario de consolas' },
  ];

  get puedeEditar(): boolean {
    return this.auth.tienePermiso('configuracion.editar');
  }

  ngOnInit(): void {
    this.servicio.cargar(true).subscribe({
      next: (p) => this.p.set(structuredClone(p)),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  ngOnDestroy(): void {
    if (this.urlMuestra) URL.revokeObjectURL(this.urlMuestra);
  }

  cambiar(p: Pestana): void {
    this.pestana.set(p);
    this.muestra.set(null);
    this.errorMuestra.set('');
  }

  esDocumento(p: Pestana): p is 'orden' | 'consola' | 'venta' {
    return p === 'orden' || p === 'consola' || p === 'venta';
  }

  secciones(doc: string): { clave: string; texto: string }[] {
    const s = this.p()?.opciones.documentos[doc]?.secciones ?? {};
    return Object.entries(s).map(([clave, texto]) => ({ clave, texto }));
  }

  papeles(doc: string): { clave: string; texto: string }[] {
    const s = this.p()?.opciones.documentos[doc]?.papeles ?? {};
    return Object.entries(s).map(([clave, texto]) => ({ clave, texto }));
  }

  /** Pares clave/texto de una lista de opciones del servidor. */
  lista(o: Record<string, string> | undefined): { clave: string; texto: string }[] {
    return Object.entries(o ?? {}).map(([clave, texto]) => ({ clave, texto }));
  }

  nombreBloque(doc: string, b: string): string {
    return this.p()?.opciones.bloques[doc]?.[b] ?? b;
  }

  /** Regresa los nombres de los campos a los de fábrica. */
  etiquetasDeFabrica(doc: 'orden' | 'consola' | 'venta'): void {
    const p = this.p()!;
    p.documentos[doc].etiquetas = { ...p.opciones.etiquetas[doc] };
  }

  campos(form: 'orden' | 'consola'): { clave: string; nombre: string; obligable: boolean }[] {
    const c = this.p()?.opciones.campos[form] ?? {};
    return Object.entries(c).map(([clave, x]) => ({ clave, ...x }));
  }

  tipos(): { clave: TipoExtra; texto: string }[] {
    const t = this.p()?.opciones.tipos_extra ?? ({} as Record<TipoExtra, string>);
    return (Object.entries(t) as [TipoExtra, string][]).map(([clave, texto]) => ({ clave, texto }));
  }

  // ---------------------------------------------------------------- revisión SÍ/NO

  /** Tipo de equipo que se está editando en revisión y estado físico. */
  readonly tipoRevision = signal('celular');

  tiposEquipo(): { clave: string; texto: string }[] {
    return this.lista(this.p()?.opciones.tipos_equipo);
  }

  puntos(cual: 'revisiones' | 'fisicos'): { clave: string; texto: string }[] {
    return this.p()!.formularios.orden[cual]![this.tipoRevision()];
  }

  agregarPunto(cual: 'revisiones' | 'fisicos' = 'revisiones'): void {
    this.puntos(cual).push({ clave: '', texto: '' });
  }

  quitarPunto(i: number, cual: 'revisiones' | 'fisicos' = 'revisiones'): void {
    this.puntos(cual).splice(i, 1);
  }

  mover<T>(lista: T[], i: number, paso: number): void {
    const j = i + paso;
    if (j < 0 || j >= lista.length) return;
    [lista[i], lista[j]] = [lista[j], lista[i]];
  }

  // ---------------------------------------------------------------- campos propios

  agregarExtra(form: 'orden' | 'consola'): void {
    this.p()!.formularios[form].extras.push({ etiqueta: '', tipo: 'texto', opciones: [], obligatorio: false, en_pdf: true });
  }

  quitarExtra(form: 'orden' | 'consola', i: number): void {
    this.p()!.formularios[form].extras.splice(i, 1);
  }

  opcionesTexto(e: CampoExtra): string {
    return e.opciones.join(', ');
  }

  fijarOpciones(e: CampoExtra, texto: string): void {
    e.opciones = texto.split(',').map((o) => o.trim()).filter(Boolean);
  }

  // ---------------------------------------------------------------- accesorios de consolas

  nuevoAccesorio = '';

  agregarAccesorio(): void {
    const a = this.nuevoAccesorio.trim();
    const lista = this.p()!.formularios.consola.accesorios!;
    if (a && !lista.some((x) => x.toLowerCase() === a.toLowerCase())) lista.push(a);
    this.nuevoAccesorio = '';
  }

  quitarAccesorio(i: number): void {
    this.p()!.formularios.consola.accesorios!.splice(i, 1);
  }

  // ---------------------------------------------------------------- vista previa y guardar

  async verMuestra(doc: 'orden' | 'consola' | 'venta'): Promise<void> {
    this.cargandoMuestra.set(true);
    this.errorMuestra.set('');
    try {
      const url = await this.api.pdfConDatos(`personalizacion/vista-previa/${doc}`, { documento: this.p()!.documentos[doc] });
      if (this.urlMuestra) URL.revokeObjectURL(this.urlMuestra);
      this.urlMuestra = url;
      this.muestra.set(this.sanitizer.bypassSecurityTrustResourceUrl(url));
    } catch (e) {
      this.muestra.set(null);
      this.errorMuestra.set((e as Error).message);
    } finally {
      this.cargandoMuestra.set(false);
    }
  }

  guardar(): void {
    const p = this.p();
    if (!p) return;
    this.guardando.set(true);
    this.servicio.guardar({ documentos: p.documentos, formularios: p.formularios }).subscribe({
      next: (m) => {
        this.guardando.set(false);
        this.avisos.ok(m);
        this.p.set(structuredClone(this.servicio.datos()!));
      },
      error: (e: HttpErrorResponse) => {
        this.guardando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  deshacer(): void {
    this.p.set(structuredClone(this.servicio.datos()!));
    this.avisos.ok('Se regresó a lo que estaba guardado.');
  }
}
