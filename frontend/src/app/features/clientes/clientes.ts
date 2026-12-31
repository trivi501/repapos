import { TablaTarjetas } from '../../shared/tabla-tarjetas';
import { Component, DestroyRef, OnInit, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ClienteService } from '../../core/services/cliente.service';
import { AuthService } from '../../core/services/auth.service';
import { Cliente } from '../../core/models/taller.model';
import { DialogoService } from '../../core/services/dialogo.service';
import { QuienRecomendo, Recomendacion, SIN_RECOMENDACION } from '../../shared/quien-recomendo';
import { HttpErrorResponse } from '@angular/common/http';

@Component({
  selector: 'app-clientes',
  standalone: true,
  imports: [TablaTarjetas, ReactiveFormsModule, QuienRecomendo, RouterLink],
  templateUrl: './clientes.html',
  styleUrl: './clientes.scss',
})
export class Clientes implements OnInit {
  private readonly dialogo = inject(DialogoService);
  private readonly fb = inject(FormBuilder);
  private readonly clienteService = inject(ClienteService);
  readonly authService = inject(AuthService);

  readonly clientes = signal<Cliente[]>([]);
  readonly cargando = signal(false);
  readonly error = signal<string | null>(null);
  readonly modalAbierto = signal(false);
  readonly clienteEditando = signal<Cliente | null>(null);
  readonly pagina = signal(1);
  readonly totalPaginas = signal(1);
  readonly termino = signal('');
  /** Quién recomendó al cliente que se da de alta o se edita. */
  readonly recomendo = signal<Recomendacion>({ ...SIN_RECOMENDACION });

  readonly formulario = this.fb.group({
    nombre: ['', Validators.required],
    apellido: [''],
    telefono: ['', Validators.required],
    telefono2: [''],
    email: ['', Validators.email],
    direccion: [''],
    notas: [''],
  });

  private readonly route = inject(ActivatedRoute);
  private readonly destruir = inject(DestroyRef);

  ngOnInit(): void {
    // ?q=texto llega del buscador de arriba
    this.route.queryParamMap.pipe(takeUntilDestroyed(this.destruir)).subscribe((q) => this.buscar(q.get('q') ?? this.termino()));
  }

  cargar(): void {
    this.cargando.set(true);
    this.clienteService.listar(this.pagina(), this.termino()).subscribe({
      next: (respuesta) => {
        this.clientes.set(respuesta.data);
        this.totalPaginas.set(respuesta.last_page);
        this.cargando.set(false);
      },
      error: () => this.cargando.set(false),
    });
  }

  buscar(valor: string): void {
    this.termino.set(valor);
    this.pagina.set(1);
    this.cargar();
  }

  cambiarPagina(delta: number): void {
    const nueva = this.pagina() + delta;
    if (nueva < 1 || nueva > this.totalPaginas()) return;
    this.pagina.set(nueva);
    this.cargar();
  }

  abrirCrear(): void {
    this.clienteEditando.set(null);
    this.formulario.reset();
    this.recomendo.set({ ...SIN_RECOMENDACION });
    this.error.set(null);
    this.modalAbierto.set(true);
  }

  abrirEditar(cliente: Cliente): void {
    this.clienteEditando.set(cliente);
    this.formulario.reset({
      nombre: cliente.nombre,
      apellido: cliente.apellido ?? '',
      telefono: cliente.telefono,
      telefono2: cliente.telefono2 ?? '',
      email: cliente.email ?? '',
      direccion: cliente.direccion ?? '',
      notas: cliente.notas ?? '',
    });
    this.recomendo.set({
      referido_por_id: cliente.referido_por_id ?? null,
      referido_por_nombre: cliente.referido_por_nombre ?? null,
      nombre: cliente.referido_por ? [cliente.referido_por.nombre, cliente.referido_por.apellido].filter(Boolean).join(' ') : undefined,
    });
    this.error.set(null);
    this.modalAbierto.set(true);
  }

  cerrarModal(): void {
    this.modalAbierto.set(false);
  }

  guardar(): void {
    if (this.formulario.invalid) {
      this.formulario.markAllAsTouched();
      return;
    }

    const r = this.recomendo();
    const datos = { ...this.formulario.getRawValue(), referido_por_id: r.referido_por_id, referido_por_nombre: r.referido_por_nombre } as Partial<Cliente>;
    const editando = this.clienteEditando();
    const peticion = editando
      ? this.clienteService.actualizar(editando.id, datos)
      : this.clienteService.crear(datos);

    peticion.subscribe({
      next: () => {
        this.modalAbierto.set(false);
        this.cargar();
      },
      error: (e: HttpErrorResponse) => this.error.set(e.error?.message ?? 'No se pudo guardar el cliente.'),
    });
  }

  async eliminar(cliente: Cliente): Promise<void> {
    if (!await this.dialogo.confirmar(`¿Eliminar al cliente "${cliente.nombre}"?`)) return;
    this.clienteService.eliminar(cliente.id).subscribe(() => this.cargar());
  }
}
