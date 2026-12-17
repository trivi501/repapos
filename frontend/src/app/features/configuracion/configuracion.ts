import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { WhatsAppApi } from './whatsapp-api';
import { AppIcono } from '../../shared/icono';

interface Datos {
  lada: string;
  sesion_inactividad: number;
  mensaje_listo: string;
  mensaje_no_quedo: string;
  mensaje_cobro: string;
  textos: { clave: string; titulo: string; valor: string; renglones: number }[];
  taller: { nombre: string; logo_url: string | null };
}

@Component({
  selector: 'app-configuracion',
  imports: [AppIcono, FormsModule, WhatsAppApi],
  templateUrl: './configuracion.html',
})
export class Configuracion implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  readonly auth = inject(AuthService);

  /** Qué parte se muestra (cada una es una pestaña de Ajustes); todas guardan el mismo formulario. */
  readonly seccion: string = inject(ActivatedRoute).snapshot.data['seccion'] ?? 'general';

  readonly cargado = signal(false);
  readonly textos = signal<Datos['textos']>([]);
  readonly logoUrl = signal<string | null>(null);

  readonly puedeEditar = this.auth.tienePermiso('configuracion.editar');
  nombreTaller = '';
  lada = '52';
  sesionInactividad = 30;
  readonly opcionesInactividad = [
    { valor: 15, texto: '15 minutos' }, { valor: 30, texto: '30 minutos' }, { valor: 60, texto: '1 hora' },
    { valor: 120, texto: '2 horas' }, { valor: 240, texto: '4 horas' }, { valor: 480, texto: '8 horas' }, { valor: 0, texto: 'Nunca' },
  ];
  mensajeListo = '';
  mensajeNoQuedo = '';
  mensajeCobro = '';
  quitarLogo = false;
  private logo: File | null = null;

  ngOnInit(): void {
    if (this.seccion === 'descargas' || this.seccion === 'whatsapp-conexion') return;
    this.cargar();
  }

  private cargar(): void {
    this.api.get<Datos>('configuracion').subscribe({
      next: (d) => {
        this.nombreTaller = d.taller.nombre;
        this.lada = d.lada;
        this.sesionInactividad = d.sesion_inactividad;
        this.mensajeListo = d.mensaje_listo;
        this.mensajeNoQuedo = d.mensaje_no_quedo;
        this.mensajeCobro = d.mensaje_cobro;
        this.quitarLogo = false;
        this.logo = null;
        this.logoUrl.set(d.taller.logo_url);
        this.textos.set(d.textos);
        this.cargado.set(true);
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }

  llaves(nombre: string): string {
    return `{${nombre}}`;
  }

  alElegirLogo(e: Event): void {
    this.logo = (e.target as HTMLInputElement).files?.[0] ?? null;
  }

  guardar(): void {
    // multipart: puede llevar el archivo del logo
    const f = new FormData();
    f.append('nombre_taller', this.nombreTaller);
    f.append('lada', this.lada);
    if (this.auth.tienePermiso('taller.editar')) f.append('sesion_inactividad', String(this.sesionInactividad));
    f.append('mensaje_listo', this.mensajeListo);
    f.append('mensaje_no_quedo', this.mensajeNoQuedo);
    f.append('mensaje_cobro', this.mensajeCobro);
    if (this.quitarLogo) f.append('quitar_logo', '1');
    if (this.logo) f.append('logo', this.logo);
    for (const t of this.textos()) f.append(`textos[${t.clave}]`, t.valor);

    this.api.post<{ message: string }>('configuracion', f).subscribe({
      next: (r) => {
        this.avisos.ok(r.message);
        this.auth.refrescar().subscribe();   // nombre y logo salen en el menú
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.avisos.fallo(e),
    });
  }
}
