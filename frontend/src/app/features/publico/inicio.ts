import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/services/api.service';
import { AppIcono } from '../../shared/icono';
import { AppLogo } from '../../shared/ui';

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
  imports: [RouterLink, AppLogo, AppIcono],
  templateUrl: './inicio.html',
  styleUrl: './inicio.scss',
})
export class Inicio implements OnInit {
  private readonly api = inject(ApiService);

  readonly p = signal<Producto | null>(null);
  readonly anio = new Date().getFullYear();
  /** «15 días»; vacío mientras carga, para que el botón se lea completo. */
  readonly dias = computed(() => (this.p() ? `${this.p()!.dias_prueba} días` : ''));
  /** Cuántos meses se ahorra quien paga el año, según los precios configurados. */
  readonly ahorro = computed(() => {
    const p = this.p();
    const meses = p && p.precio_mensual > 0 ? Math.floor(12 - p.precio_anual / p.precio_mensual) : 0;
    return meses > 0 ? `Ahorras ${meses === 1 ? 'un mes' : meses === 2 ? 'dos meses' : meses + ' meses'}.` : '';
  });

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

  /** Precio sin centavos cuando es cerrado: $100, $1,000. */
  pesos(n?: number): string {
    if (n == null) return '';
    return '$' + n.toLocaleString('es-MX', { minimumFractionDigits: Number.isInteger(n) ? 0 : 2, maximumFractionDigits: 2 });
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
