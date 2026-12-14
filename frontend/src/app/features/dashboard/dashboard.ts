import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Subscription } from 'rxjs';
import { ESTADOS_ORDEN } from '../../core/models/taller.model';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { FilaGrafica, GraficaBarras, GraficaColumnas } from '../../shared/graficas';
import { DineroPipe } from '../../shared/ui';
import { AppIcono } from '../../shared/icono';

/**
 * Línea de tendencia chiquita para el número principal (sin ejes): el periodo en el color de la serie 1.
 * Es apoyo visual; los valores exactos están en la gráfica de columnas de abajo.
 */
@Component({
  selector: 'app-tendencia',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <svg [attr.viewBox]="'0 0 ' + ancho + ' ' + alto" preserveAspectRatio="none" role="img" [attr.aria-label]="descripcion()">
      <path class="tendencia-area" [attr.d]="area()" />
      <path class="tendencia-linea" [attr.d]="linea()" vector-effect="non-scaling-stroke" />
    </svg>
  `,
  host: { class: 'tendencia' },
})
export class Tendencia {
  readonly valores = input.required<number[]>();
  readonly descripcion = input('');
  readonly ancho = 300;
  readonly alto = 60;
  private readonly puntos = computed(() => {
    const v = this.valores();
    const max = Math.max(...v, 0) || 1;
    const paso = v.length > 1 ? this.ancho / (v.length - 1) : this.ancho;
    return v.map((y, i) => [i * paso, this.alto - 3 - (y / max) * (this.alto - 8)] as const);
  });
  readonly linea = computed(() => this.puntos().map(([x, y], i) => `${i ? 'L' : 'M'}${x.toFixed(1)},${y.toFixed(1)}`).join(' '));
  readonly area = computed(() => {
    const p = this.puntos();
    return p.length ? `${this.linea()} L${p[p.length - 1][0].toFixed(1)},${this.alto} L0,${this.alto} Z` : '';
  });
}

function periodoGuardado(): number {
  try {
    const d = Number(localStorage.getItem('panel_periodo'));
    return [7, 30, 90].includes(d) ? d : 30;
  } catch {
    return 30;
  }
}

/** Cambio contra el periodo anterior del mismo largo. */
interface Cambio {
  porcentaje: number;
  sube: boolean;
}

/** Cada sección llega solo si el usuario tiene su permiso. */
interface DatosPanel {
  dias: number;
  fechas: string[];
  ingresos?: { cobrado: number[]; salidas: number[]; total_cobrado: number; total_salidas: number; anterior_cobrado: number; metodos: FilaGrafica[] };
  ventas?: { importes: number[]; total: number; numero: number; anterior_total: number; productos: FilaGrafica[] };
  reparaciones?: {
    estados: { estado: string; valor: number }[];
    abiertas: number;
    recibidas: number;
    entregadas: number;
    recibidas_dias: number[];
    entregadas_dias: number[];
    por_entregar: { id: number; folio: number; cliente: string | null; equipo: string | null; saldo: number; desde: string | null }[];
  };
  telefonos?: {
    recibidos: number[];
    entregados: number[];
    en_taller: number;
    listos: number;
    no_quedaron: number;
    por_entregar: { id: number; modelo: string | null; locatario: string | null; saldo: number; desde: string | null }[];
  };
  cobranza?: { total: number; deudores: number; locatarios: FilaGrafica[] };
  /** valor = reparaciones que dio de alta en el periodo; parte = cuántas de ésas ya se entregaron. */
  usuarios?: { por_usuario: FilaGrafica[]; por_cliente: FilaGrafica[] };
}

@Component({
  selector: 'app-dashboard',
  standalone: true,
  imports: [RouterLink, DineroPipe, GraficaColumnas, GraficaBarras, AppIcono, Tendencia],
  templateUrl: './dashboard.html',
  styleUrl: './dashboard.scss',
})
export class Dashboard implements OnInit {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  readonly auth = inject(AuthService);

  readonly usuario = this.auth.usuarioActual;
  readonly periodos = [7, 30, 90];
  /** El periodo elegido se recuerda en este navegador. */
  readonly periodo = signal(periodoGuardado());
  readonly datos = signal<DatosPanel | null>(null);
  readonly cargando = signal(true);
  readonly hayGraficas = computed(() => {
    const d = this.datos();
    return !!d && !!(d.ingresos || d.ventas || d.reparaciones || d.telefonos || d.cobranza || d.usuarios);
  });

  private peticion?: Subscription;

  ngOnInit(): void {
    this.cargar();
  }

  elegir(dias: number): void {
    this.periodo.set(dias);
    try {
      localStorage.setItem('panel_periodo', String(dias));
    } catch {
      // sin almacenamiento: solo dura esta visita
    }
    this.cargar();
  }

  /** Mientras llegan los datos nuevos, las gráficas anteriores siguen en su lugar. */
  cargar(): void {
    this.cargando.set(true);
    this.peticion?.unsubscribe();
    this.peticion = this.api.get<DatosPanel>('panel', { dias: this.periodo() }).subscribe({
      next: (d) => {
        this.datos.set(d);
        this.cargando.set(false);
      },
      error: (e: HttpErrorResponse) => {
        this.cargando.set(false);
        this.avisos.fallo(e);
      },
    });
  }

  /** Fecha larga de hoy para el saludo. */
  readonly hoy = new Intl.DateTimeFormat('es-MX', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date());

  cambio(actual: number, anterior: number): Cambio | null {
    if (!anterior) return null;
    const p = Math.round(((actual - anterior) / anterior) * 100);
    return { porcentaje: Math.abs(p), sube: p >= 0 };
  }

  /** Días que lleva esperando desde esa fecha (AAAA-MM-DD). */
  diasEsperando(fecha: string | null): number {
    if (!fecha) return 0;
    const [a, m, d] = fecha.split('-').map(Number);
    const inicio = new Date(a, m - 1, d).getTime();
    return Math.max(0, Math.floor((Date.now() - inicio) / 86400000));
  }

  hayValores(valores: number[]): boolean {
    return valores.some((v) => v !== 0);
  }

  filasEstados(estados: { estado: string; valor: number }[]): FilaGrafica[] {
    return estados.map((e) => ({
      nombre: ESTADOS_ORDEN.find((o) => o.valor === e.estado)?.etiqueta ?? e.estado,
      valor: e.valor,
    }));
  }
}
