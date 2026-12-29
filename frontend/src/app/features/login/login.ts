import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { ReactiveFormsModule, FormBuilder, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AuthService, MOTIVO_CIERRE_KEY } from '../../core/services/auth.service';
import { MINUTOS_CIERRE_KEY, MINUTOS_INACTIVIDAD } from '../../core/services/inactividad.service';
import { AppLogo } from '../../shared/ui';

@Component({
  selector: 'app-login',
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink, AppLogo],
  templateUrl: './login.html',
  styleUrl: './login.scss',
})
export class Login {
  private readonly fb = inject(FormBuilder);
  private readonly authService = inject(AuthService);
  private readonly router = inject(Router);

  readonly cargando = signal(false);
  readonly error = signal<string | null>(null);
  readonly aviso = signal<string | null>(this.motivoCierre());

  readonly formulario = this.fb.group({
    email: ['', [Validators.required]],
    password: ['', [Validators.required]],
  });

  /** Si la sesión se cerró sola, se avisa una vez. */
  private motivoCierre(): string | null {
    const motivo = sessionStorage.getItem(MOTIVO_CIERRE_KEY);
    sessionStorage.removeItem(MOTIVO_CIERRE_KEY);
    const minutos = Number(sessionStorage.getItem(MINUTOS_CIERRE_KEY)) || MINUTOS_INACTIVIDAD;
    sessionStorage.removeItem(MINUTOS_CIERRE_KEY);
    return motivo === 'inactividad' ? `Tu sesión se cerró tras ${minutos} minutos sin actividad. Vuelve a entrar.` : null;
  }

  enviar() {
    if (this.formulario.invalid) {
      this.formulario.markAllAsTouched();
      return;
    }

    this.cargando.set(true);
    this.error.set(null);
    this.aviso.set(null);

    const { email, password } = this.formulario.getRawValue();

    this.authService.login(email!, password!).subscribe({
      next: () => {
        this.cargando.set(false);
        this.router.navigateByUrl(this.authService.rutaInicial());
      },
      error: (e: HttpErrorResponse) => {
        this.cargando.set(false);
        this.error.set(
          e.status === 422 ? 'Usuario o contraseña incorrectos.'
          : e.status === 429 ? 'Demasiados intentos. Espera un minuto y vuelve a probar.'
          : 'No se pudo entrar. Revisa tu conexión e intenta de nuevo.',
        );
      },
    });
  }
}
