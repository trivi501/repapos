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
  precio_mensual_usd: number;
  precio_anual_usd: number;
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
  /** Cuánto se ahorra quien paga el año, según los precios configurados. */
  readonly ahorro = computed(() => {
    const p = this.p();
    const pesos = p ? p.precio_mensual * 12 - p.precio_anual : 0;
    return pesos > 0 ? `Ahorras ${this.pesos(pesos)} contra pagar mes a mes.` : '';
  });

  /** La orden de ejemplo de la portada: el visitante la mueve de «Recibido» a «Entregado». */
  readonly etapa = signal(0);
  readonly etapas = [
    { estado: 'Recibido', texto: 'La anotas con su falla, IMEI y anticipo. El cliente se lleva su comprobante.', boton: 'Pasar a reparación', icono: 'tool' },
    { estado: 'En reparación', texto: 'Tu técnico sabe qué sigue y el cliente consulta el avance con su folio.', boton: 'Marcar como listo', icono: 'check' },
    { estado: 'Listo', texto: 'El mensaje ya va escrito con el saldo. Tú solo presionas Enviar.', boton: 'Cobrar y entregar', icono: 'cash' },
    { estado: 'Entregado', texto: 'El cobro entra a la caja del día y la cuenta queda en ceros.', boton: 'Ver otra vez', icono: 'refresh' },
  ];

  /** Pantallas reales del sistema (public/inicio), una a la vez. */
  readonly vista = signal(0);
  readonly vistas = [
    { id: 'panel', nombre: 'Panel', texto: 'Qué está listo, quién debe y cuánto entró.', ancho: 2044, alto: 1449, alt: 'Panel con lo cobrado en 90 días, los equipos listos por entregar y lo que deben los locatarios' },
    { id: 'recibir', nombre: 'Recepción', texto: 'Cliente, equipo, bloqueo y falla en una pantalla.', ancho: 2044, alto: 1225, alt: 'Pantalla para crear una reparación con datos del cliente, del equipo y control de la orden' },
    { id: 'telefonos', nombre: 'Locatarios', texto: 'Los equipos que te mandan otros locales.', ancho: 1970, alto: 1071, alt: 'Lista de teléfonos de locatarios con lo pagado, el saldo y el estatus de cada uno' },
    { id: 'resumen', nombre: 'Cuentas', texto: 'Lo que debe cada local, listo para mandárselo.', ancho: 1970, alto: 549, alt: 'Resumen por locatario con total, pagado, lo que debe y el botón para enviar su cuenta' },
  ];

  readonly dudas = [
    ['¿De quién es este teléfono?', 'Buscas por folio, nombre o IMEI y aparece.'],
    ['¿Ya está el mío?', 'Tu cliente lo consulta solo, con su folio.'],
    ['¿Cuánto te debo?', 'La cuenta de cada local ya está sumada y se manda por WhatsApp.'],
    ['¿Cuadró la caja?', 'El corte te dice si sobra o si falta.'],
  ];

  readonly incluye = ['Reparaciones y comprobantes', 'Punto de venta y caja', 'Inventario, con importación de Excel', 'Cuentas de locatarios', 'Avisos por WhatsApp', 'Usuarios ilimitados', 'Respaldo diario', 'Soporte por WhatsApp'];

  readonly preguntas = [
    ['¿Necesito instalar algo?', 'No. Entras desde el navegador de tu PC o de tu celular con tu correo y contraseña.'],
    ['¿Cómo funcionan los avisos por WhatsApp?', 'Al marcar un equipo como listo, se abre tu WhatsApp con el mensaje ya escrito para tu cliente. Usas tu mismo número; solo presionas Enviar.'],
    ['¿Qué pasa al terminar la prueba?', 'Te avisamos y puedes activar tu plan. Si no lo activas, tu cuenta se pausa pero tus datos se guardan.'],
    ['¿Mis datos están seguros?', 'Cada taller solo ve su propia información, la conexión va cifrada y se hace un respaldo cada día.'],
  ];

  ngOnInit(): void {
    this.api.get<Producto>('producto').subscribe((p) => this.p.set(p));
  }

  avanzar(): void {
    this.etapa.update((n) => (n + 1) % this.etapas.length);
  }

  /** Flechas, Inicio y Fin entre pestañas, como en cualquier lista de pestañas. */
  moverPestana(e: KeyboardEvent): void {
    const n = this.vistas.length;
    const i = this.vista();
    const a: Record<string, number> = { ArrowDown: (i + 1) % n, ArrowRight: (i + 1) % n, ArrowUp: (i + n - 1) % n, ArrowLeft: (i + n - 1) % n, Home: 0, End: n - 1 };
    if (!(e.key in a)) return;
    e.preventDefault();
    this.vista.set(a[e.key]);
    document.getElementById('tab-' + this.vistas[a[e.key]].id)?.focus();
  }

  /** Con <base href> un enlace "#algo" iría a la raíz: se desplaza a mano. */
  irA(e: Event, id: string): void {
    e.preventDefault();
    const destino = document.getElementById(id);
    destino?.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    destino?.focus({ preventScroll: true });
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
