import { TablaTarjetas } from '../../shared/tabla-tarjetas';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService, textoError } from '../../core/services/api.service';
import { AvisosService } from '../../core/services/avisos.service';
import { FechaPipe } from '../../shared/ui';
import { DialogoService } from '../../core/services/dialogo.service';
import { ContrasenaNueva } from '../../core/models/taller.model';
import { ErrorCampo, ErroresCampo } from '../../shared/errores-campo';
import { ContrasenaNuevaDialogo, PREGUNTA_RESTABLECER } from '../../shared/contrasena-nueva';

interface TallerFila {
  id: number;
  nombre: string;
  whatsapp: string | null;
  notas: string;
  estado: string;
  estado_texto: string;
  vigente: boolean;
  admin: { id: number; name: string; usuario: string | null; email: string | null } | null;
  usuarios_count: number;
  telefonos_count: number;
  ultimo_uso: string | null;
  created_at: string;
}

interface Datos {
  talleres: TallerFila[];
  resumen: { total: number; pagando: number; en_prueba: number; vencidos: number };
}

@Component({
  selector: 'app-talleres',
  imports: [TablaTarjetas, FormsModule, FechaPipe, ErroresCampo, ContrasenaNuevaDialogo],
  templateUrl: './talleres.html',
})
export class Talleres implements OnInit {
  private readonly dialogo = inject(DialogoService);
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);

  readonly d = signal<Datos | null>(null);
  readonly contrasena = signal<ContrasenaNueva | null>(null);
  /** Alta de un taller; null = cerrada. */
  readonly nuevo = signal<{ taller: string; whatsapp: string; name: string; usuario: string; email: string } | null>(null);
  readonly errores = signal<ErrorCampo[]>([]);
  readonly guardando = signal(false);
  q = '';
  meses: Record<number, number> = {};

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.get<Datos>('admin/talleres', { q: this.q }).subscribe({
      next: (d) => this.d.set(d),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  actuar(t: TallerFila, accion: string, extra: object = {}): void {
    this.api.patch<{ message: string }>(`admin/talleres/${t.id}`, { accion, ...extra }).subscribe({
      next: (r) => {
        this.avisos.ok(r.message);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  abrirNuevo(): void {
    this.errores.set([]);
    this.nuevo.set({ taller: '', whatsapp: '', name: '', usuario: '', email: '' });
  }

  crear(): void {
    const n = this.nuevo();
    if (!n || this.guardando()) return;
    this.errores.set([]);
    this.guardando.set(true);
    this.api.post<ContrasenaNueva>('admin/talleres', { ...n, usuario: n.usuario.trim() || null, email: n.email.trim() || null, whatsapp: n.whatsapp.trim() || null }).subscribe({
      next: (c) => {
        this.guardando.set(false);
        this.nuevo.set(null);
        this.contrasena.set(c);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => {
        this.guardando.set(false);
        const campos = e.error?.errors as Record<string, string[]> | undefined;
        if (campos) this.errores.set(Object.entries(campos).map(([campo, t]) => ({ campo: 'nuevo-' + campo, texto: t[0] })));
        else void this.dialogo.alerta(textoError(e, 'No se pudo dar de alta el taller.'));
      },
    });
  }

  async restablecer(t: TallerFila): Promise<void> {
    if (!t.admin || !await this.dialogo.confirmar(PREGUNTA_RESTABLECER(`${t.admin.name} (${t.nombre})`), { titulo: 'Restablecer contraseña', aceptar: 'Restablecer' })) return;
    this.api.post<ContrasenaNueva>(`admin/talleres/${t.id}/usuarios/${t.admin.id}/restablecer`).subscribe({
      next: (c) => this.contrasena.set(c),
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  async suspender(t: TallerFila): Promise<void> {
    if (await this.dialogo.confirmar(`¿Suspender ${t.nombre}? No podrá entrar, pero sus datos se conservan.`)) this.actuar(t, 'suspender');
  }

  async cortesia(t: TallerFila): Promise<void> {
    if (await this.dialogo.confirmar(`¿Dar acceso gratis sin vencimiento a ${t.nombre}?`)) this.actuar(t, 'cortesia');
  }
}
