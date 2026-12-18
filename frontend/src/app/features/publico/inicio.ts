import { Component, OnInit, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AppIcono } from '../../shared/icono';
import { AppLogo, DineroPipe } from '../../shared/ui';

export interface Producto {
  producto: string;
  dias_prueba: number;
  precio_mensual: number;
  precio_anual: number;
  moneda: string;
  whatsapp: string;
}

/** Página de venta para visitantes (quien ya inició sesión va directo a su pantalla de trabajo). */
@Component({
  selector: 'app-inicio',
  imports: [RouterLink, AppLogo, AppIcono, DineroPipe],
  templateUrl: './inicio.html',
  styleUrl: './inicio.scss',
})
export class Inicio implements OnInit {
  private readonly api = inject(ApiService);

  readonly p = signal<Producto | null>(null);
  readonly anio = new Date().getFullYear();

  readonly preguntas = [
    ['¿Necesito instalar algo?', 'No. Entras desde el navegador de tu PC o de tu celular con tu correo y contraseña.'],
    ['¿Cómo funcionan los avisos por WhatsApp?', 'Al marcar un equipo como listo, se abre tu WhatsApp con el mensaje ya escrito para tu cliente. Usas tu mismo número; solo presionas Enviar.'],
    ['¿Qué pasa al terminar la prueba?', 'Te avisamos y puedes activar tu plan. Si no lo activas, tu cuenta se pausa pero tus datos se guardan.'],
    ['¿Mis datos están seguros?', 'Cada taller solo ve su propia información, la conexión va cifrada y se hace un respaldo cada día.'],
  ];

  ngOnInit(): void {
    this.api.get<Producto>('producto').subscribe((p) => this.p.set(p));
  }

  /** Con <base href> un enlace "#algo" iría a la raíz: se desplaza a mano. */
  irA(e: Event, id: string): void {
    e.preventDefault();
    document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' });
  }

  /** El número como se lee en México: 492 264 2225 (sin la lada del país). */
  numeroVisible(): string {
    const n = (this.p()?.whatsapp ?? '').replace(/\D/g, '').slice(-10);
    return n.length === 10 ? `${n.slice(0, 3)} ${n.slice(3, 6)} ${n.slice(6)}` : n;
  }

  contacto(): string {
    const p = this.p();
    return `https://wa.me/${(p?.whatsapp ?? '').replace(/\D/g, '')}?text=${encodeURIComponent('Hola, quiero información de ' + p?.producto)}`;
  }
}
