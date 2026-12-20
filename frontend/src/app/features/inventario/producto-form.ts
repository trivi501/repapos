import { DecimalPipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DineroPipe, dinero } from '../../shared/ui';
import { Producto } from './inventario';
import { DialogoService } from '../../core/services/dialogo.service';

@Component({
  selector: 'app-producto-form',
  imports: [DecimalPipe, DineroPipe, FormsModule, RouterLink],
  templateUrl: './producto-form.html',
})
export class ProductoForm implements OnInit {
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
  readonly marcas = ['Motorola', 'Samsung', 'iPhone', 'Xiaomi', 'Redmi', 'Poco', 'Huawei', 'Honor', 'Oppo', 'Vivo', 'Realme', 'ZTE', 'LG', 'Nokia', 'TCL', 'Alcatel', 'Infinix', 'Tecno', 'Google Pixel'];
  readonly calidades = ['Original', 'Original con marco', 'OLED', 'Incell', 'TFT', 'AAA', 'Genérica', 'Service Pack'];
  readonly categorias = ['Pantallas', 'Baterías', 'Centros de carga', 'Tapas', 'Cámaras', 'Flex', 'Accesorios', 'Micas', 'Fundas', 'Cargadores', 'Otro'];

  m: { codigo: string; nombre: string; categoria: string; departamento: string; marca: string; modelos: string; calidad: string; costo: number; precio: number; precio_locatario: number | null; minimo: number; maximo: number; existencia_inicial: number } = {
    codigo: '', nombre: '', categoria: '', departamento: '', marca: '', modelos: '', calidad: '', costo: 0, precio: 0, precio_locatario: null, minimo: 0, maximo: 0, existencia_inicial: 0,
  };

  ngOnInit(): void {
    const id = Number(this.route.snapshot.paramMap.get('id'));
    if (!id) return;
    this.id.set(id);
    this.api.get<Producto>(`inventario/${id}`).subscribe({
      next: (p) => {
        this.m = {
          codigo: p.codigo, nombre: p.nombre, categoria: p.categoria, departamento: p.departamento ?? '', marca: p.marca ?? '', modelos: p.modelos ?? '', calidad: p.calidad ?? '', costo: Number(p.costo ?? 0), precio: Number(p.precio),
          precio_locatario: p.precio_locatario !== null ? Number(p.precio_locatario) : null, minimo: p.minimo, maximo: p.maximo ?? 0, existencia_inicial: 0,
        };
        this.porCompletar.set(!!p.por_completar);
        this.id.set(id);
        this.guardando.set(false);
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  guardar(): void {
    this.guardando.set(true);
    const id = this.id();
    const peticion = id ? this.api.put<{ message: string }>(`inventario/${id}`, this.m) : this.api.post<{ message: string }>('inventario', this.m);
    peticion.subscribe({
      next: (r) => this.router.navigate(['/inventario']).then(() => this.avisos.ok(r.message)),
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
