import { DecimalPipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { comprimirImagen } from '../../core/utils/comprimir-imagen';
import { DineroPipe, dinero } from '../../shared/ui';
import { Producto } from './inventario';
import { DialogoService } from '../../core/services/dialogo.service';

@Component({
  selector: 'app-producto-form',
  imports: [DecimalPipe, DineroPipe, FormsModule, RouterLink],
  templateUrl: './producto-form.html',
  styles: `
    .imagen { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; margin-bottom: 1rem; }
    .vista { width: 8rem; height: 8rem; object-fit: contain; display: grid; place-items: center; border: 1px solid var(--color-border); border-radius: var(--radius); background: #fff; color: #6b7280; font-size: 0.85rem; }
  `,
})
export class ProductoForm implements OnInit, OnDestroy {
  private readonly dialogo = inject(DialogoService);
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  readonly auth = inject(AuthService);

  readonly id = signal<number | null>(null);
  readonly guardando = signal(false);
  readonly dinero = dinero;
  readonly porCompletar = signal(false);
  /** Lo que se ve: la imagen guardada o la que se acaba de elegir. */
  readonly imagen = signal<string | null>(null);
  /** Reduciendo la foto elegida: mientras, no se puede guardar para no dejarla fuera. */
  readonly preparando = signal(false);
  private imagenNueva: File | null = null;
  private imagenGuardada: string | null = null;
  readonly marcas = ['Motorola', 'Samsung', 'iPhone', 'Xiaomi', 'Redmi', 'Poco', 'Huawei', 'Honor', 'Oppo', 'Vivo', 'Realme', 'ZTE', 'LG', 'Nokia', 'TCL', 'Alcatel', 'Infinix', 'Tecno', 'Google Pixel'];
  readonly calidades = ['Original', 'Original con marco', 'OLED', 'Incell', 'TFT', 'AAA', 'Genérica', 'Service Pack'];
  readonly categorias = ['Pantallas', 'Baterías', 'Centros de carga', 'Tapas', 'Cámaras', 'Flex', 'Accesorios', 'Micas', 'Fundas', 'Cargadores', 'Otro'];

  m: { codigo: string; nombre: string; categoria: string; departamento: string; marca: string; modelos: string; calidad: string; costo: number | null; precio: number; precio_locatario: number | null; minimo: number; maximo: number; existencia_inicial: number } = {
    codigo: '', nombre: '', categoria: '', departamento: '', marca: '', modelos: '', calidad: '', costo: null, precio: 0, precio_locatario: null, minimo: 0, maximo: 0, existencia_inicial: 0,
  };

  ngOnInit(): void {
    const id = Number(this.route.snapshot.paramMap.get('id'));
    if (!id) return;
    this.id.set(id);
    this.api.get<Producto>(`inventario/${id}`).subscribe({
      next: (p) => {
        this.m = {
          codigo: p.codigo, nombre: p.nombre, categoria: p.categoria, departamento: p.departamento ?? '', marca: p.marca ?? '', modelos: p.modelos ?? '', calidad: p.calidad ?? '', costo: p.por_completar && !Number(p.costo) ? null : Number(p.costo ?? 0), precio: Number(p.precio),
          precio_locatario: p.precio_locatario !== null ? Number(p.precio_locatario) : null, minimo: p.minimo, maximo: p.maximo ?? 0, existencia_inicial: 0,
        };
        this.porCompletar.set(!!p.por_completar);
        this.revisarCodigo();
        this.imagenGuardada = p.imagen_url ?? null;
        this.imagen.set(this.imagenGuardada);
        this.id.set(id);
        this.guardando.set(false);
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  /** Producto que ya tiene el código que se está capturando. */
  readonly repetido = signal<{ id: number; nombre: string } | null>(null);
  private esperaCodigo?: ReturnType<typeof setTimeout>;

  revisarCodigo(): void {
    clearTimeout(this.esperaCodigo);
    this.repetido.set(null);
    const codigo = this.m.codigo?.trim();
    if (!codigo) return;
    this.esperaCodigo = setTimeout(() => {
      this.api.get<{ producto: { id: number; nombre: string } | null }>('inventario-codigo', { codigo, ...(this.id() ? { menos: this.id()! } : {}) }).subscribe({
        next: (r) => codigo === this.m.codigo?.trim() && this.repetido.set(r.producto),
        error: () => undefined, // al guardar el servidor lo vuelve a revisar
      });
    }, 300);
  }

  ngOnDestroy(): void {
    clearTimeout(this.esperaCodigo);
    this.soltarVista();
  }

  /** Libera la vista previa del archivo elegido. */
  private soltarVista(): void {
    if (this.imagenNueva && this.imagen()) URL.revokeObjectURL(this.imagen()!);
  }

  async elegirImagen(evento: Event): Promise<void> {
    const campo = evento.target as HTMLInputElement;
    const archivo = campo.files?.[0];
    campo.value = '';
    if (!archivo) return;
    this.preparando.set(true);
    const lista = await comprimirImagen(archivo, 1000);
    this.preparando.set(false);
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(lista.type) || lista.size > 5 * 1024 * 1024) {
      this.avisos.fallo('Esa imagen no se puede usar. Elige una JPG, PNG o WEBP de hasta 5 MB.');
      return;
    }
    this.soltarVista();
    this.imagenNueva = lista;
    this.imagen.set(URL.createObjectURL(lista));
  }

  quitarImagen(): void {
    this.soltarVista();
    this.imagenNueva = null;
    this.imagen.set(null);
  }

  /** La imagen va aparte de los datos: sube la nueva o quita la que tenía. */
  private async guardarImagen(id: number): Promise<void> {
    if (this.imagenNueva) {
      const f = new FormData();
      f.append('archivo', this.imagenNueva);
      await firstValueFrom(this.api.post(`inventario/${id}/imagen`, f));
    } else if (this.imagenGuardada && !this.imagen()) {
      await firstValueFrom(this.api.delete(`inventario/${id}/imagen`));
    }
  }

  guardar(): void {
    if (this.preparando()) return;
    this.guardando.set(true);
    const id = this.id();
    const peticion = id ? this.api.put<{ message: string; producto: Producto }>(`inventario/${id}`, this.m) : this.api.post<{ message: string; producto: Producto }>('inventario', this.m);
    peticion.subscribe({
      next: async (r) => {
        try {
          await this.guardarImagen(r.producto.id);
        } catch (e) {
          this.guardando.set(false);
          this.avisos.fallo(e as HttpErrorResponse);
          // el producto sí quedó: se sigue en su edición para no darlo de alta dos veces al reintentar
          this.id.set(r.producto.id);
          return;
        }
        this.router.navigate(['/inventario']).then(() => this.avisos.ok(r.message));
      },
      error: (e: HttpErrorResponse) => {
        this.guardando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  async eliminar(): Promise<void> {
    if (!await this.dialogo.confirmar(`¿Eliminar ${this.m.nombre} del catálogo? Se borran también sus existencias y movimientos en todas las sucursales.`)) return;
    this.api.delete(`inventario/${this.id()}`).subscribe({
      next: () => this.router.navigate(['/inventario']).then(() => this.avisos.ok(`Producto ${this.m.nombre} eliminado del catálogo.`)),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }
}
