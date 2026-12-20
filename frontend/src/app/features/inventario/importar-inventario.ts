import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { DialogoService } from '../../core/services/dialogo.service';
import { DineroPipe, dinero } from '../../shared/ui';
import { AppIcono } from '../../shared/icono';

type Accion = 'nuevo' | 'actualizar' | 'igual' | 'error';

interface FilaImportacion {
  renglon: number;
  accion: Accion;
  producto_id: number | null;
  producto: { codigo: string; nombre: string } | null;
  datos: {
    codigo?: string; nombre: string; categoria?: string; departamento?: string; marca?: string; calidad?: string;
    costo?: number; precio?: number; precio_locatario?: number | null; existencia?: number; minimo?: number; maximo?: number;
  };
  cambios: { campo: string; antes: string | number | null; despues: string | number | null }[];
  errores: string[];
  avisos: string[];
}

interface VistaPrevia {
  columnas: { campo: string; encabezado: string }[];
  ignoradas: string[];
  filas: FilaImportacion[];
  resumen: { total: number; nuevos: number; actualizar: number; iguales: number; errores: number; avisos: number; piezas: number; valor: number };
}

interface Resultado {
  nuevos: number;
  actualizados: number;
  iguales: number;
  omitidos: number;
  piezas: number;
  valor: number;
}

/** Importar inventario desde Excel o CSV: se sube, se revisa la vista previa y se confirma. */
@Component({
  selector: 'app-importar-inventario',
  imports: [FormsModule, RouterLink, DineroPipe, AppIcono],
  templateUrl: './importar-inventario.html',
  styles: `
    .subir { display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: flex-end; }
    .subir .form-field { margin: 0; }
    .resumen-importacion { display: flex; gap: 0.5rem; flex-wrap: wrap; margin: 0.75rem 0; }
    .resumen-importacion button { cursor: pointer; border: 0; font: inherit; }
    .resumen-importacion button.activo { outline: 2px solid currentColor; outline-offset: 1px; }
    .columnas { font-size: 0.85rem; }
    .detalle { font-size: 0.82rem; min-width: 14rem; }
    .detalle ul { margin: 0; padding-left: 1rem; }
    .detalle .mal { color: var(--color-danger); }
    .detalle .ojo { color: var(--tag-amarillo-t); }
    .fila-error td { background: color-mix(in srgb, var(--color-danger) 6%, transparent); }
    .listo { display: grid; gap: 0.35rem; }
    .listo strong { font-size: 1.1rem; }
  `,
})
export class ImportarInventario {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly dialogo = inject(DialogoService);
  readonly auth = inject(AuthService);

  readonly categorias = ['Pantallas', 'Baterías', 'Centros de carga', 'Tapas', 'Cámaras', 'Flex', 'Accesorios', 'Micas', 'Fundas', 'Cargadores', 'Otro'];
  categoria = 'Pantallas';

  readonly archivo = signal<File | null>(null);
  readonly vista = signal<VistaPrevia | null>(null);
  readonly resultado = signal<Resultado | null>(null);
  readonly trabajando = signal(false);
  readonly filtro = signal<Accion | 'avisos' | ''>('');

  readonly filas = computed(() => {
    const v = this.vista();
    const f = this.filtro();
    if (!v) return [];
    if (f === 'avisos') return v.filas.filter((x) => x.avisos.length);
    return f ? v.filas.filter((x) => x.accion === f) : v.filas;
  });

  readonly porImportar = computed(() => {
    const r = this.vista()?.resumen;
    return r ? r.total - r.errores : 0;
  });

  elegir(evento: Event): void {
    const input = evento.target as HTMLInputElement;
    this.archivo.set(input.files?.[0] ?? null);
    this.vista.set(null);
    this.resultado.set(null);
    if (this.archivo()) this.revisar();
  }

  private formulario(): FormData {
    const f = new FormData();
    f.append('archivo', this.archivo() as File);
    f.append('categoria', this.categoria);
    return f;
  }

  revisar(): void {
    if (!this.archivo()) return;
    this.trabajando.set(true);
    this.filtro.set('');
    this.api.post<VistaPrevia>('inventario-importar/vista-previa', this.formulario()).subscribe({
      next: (v) => {
        this.vista.set(v);
        this.trabajando.set(false);
      },
      error: (e: HttpErrorResponse) => {
        this.vista.set(null);
        this.trabajando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  async importar(): Promise<void> {
    const v = this.vista();
    if (!v || !this.porImportar()) return;
    const r = v.resumen;
    const partes = [
      r.nuevos ? `${r.nuevos} producto(s) nuevo(s)` : '',
      r.actualizar ? `${r.actualizar} se actualizan` : '',
      r.errores ? `${r.errores} con errores NO se importan` : '',
    ].filter(Boolean);
    const sucursal = this.auth.sucursalActual()?.nombre ?? 'esta sucursal';
    if (!await this.dialogo.confirmar(`¿Importar el inventario? ${partes.join(', ')}. La existencia de cada producto queda en lo que dice el archivo, en la sucursal ${sucursal}.`)) return;

    this.trabajando.set(true);
    this.api.post<{ message: string; resumen: Resultado }>('inventario-importar', this.formulario()).subscribe({
      next: (res) => {
        this.resultado.set(res.resumen);
        this.vista.set(null);
        this.trabajando.set(false);
        this.avisos.ok(res.message);
      },
      error: (e: HttpErrorResponse) => {
        this.trabajando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  otroArchivo(entrada: HTMLInputElement): void {
    entrada.value = '';
    this.archivo.set(null);
    this.vista.set(null);
    this.resultado.set(null);
  }

  etiqueta(a: Accion): string {
    return { nuevo: 'Nuevo', actualizar: 'Actualiza', igual: 'Sin cambios', error: 'Error' }[a];
  }

  clase(a: Accion): string {
    return { nuevo: 'badge-success', actualizar: 'badge-primary', igual: '', error: 'badge-danger' }[a];
  }

  valor(campo: string, v: string | number | null): string {
    if (v === null || v === '') return campo === 'Precio locatario' ? 'igual' : '(vacío)';
    if (v === 'no visible') return v; // costo anterior, para quien no ve costos
    return ['Costo', 'Precio cliente', 'Precio locatario'].includes(campo) ? dinero(v) : String(v);
  }
}
