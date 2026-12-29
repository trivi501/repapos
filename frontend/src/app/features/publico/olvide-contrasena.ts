import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService, textoError } from '../../core/services/api.service';
import { AppLogo } from '../../shared/ui';

/** Pide el enlace para restablecer la contraseña. La respuesta es la misma exista o no el correo. */
@Component({
  selector: 'app-olvide-contrasena',
  imports: [FormsModule, RouterLink, AppLogo],
  styleUrl: '../login/login.scss',
  template: `
    <div class="login-page">
      <form class="card login-card" (ngSubmit)="enviar()">
        <div class="login-brand">
          <app-logo tamano="md" />
          <h1>¿Olvidaste tu contraseña?</h1>
          <p>Escribe tu correo y te mandamos un enlace para poner una nueva. Si entras con un usuario sin correo, pídele una nueva al administrador de tu taller.</p>
        </div>
        @if (enviado()) {
          <div class="alert alert-success" role="status">{{ enviado() }}</div>
        } @else {
          @if (error()) {
            <div class="alert alert-error" role="alert">{{ error() }}</div>
          }
          <div class="form-field">
            <label for="email">Correo electrónico</label>
            <input id="email" name="email" type="email" required autocomplete="username" placeholder="tu@correo.com" [(ngModel)]="email" />
          </div>
          <button class="btn btn-primary login-submit" type="submit" [disabled]="enviando()">
            {{ enviando() ? 'Enviando…' : 'Mandar enlace' }}
          </button>
        }
        <p class="login-consulta"><a routerLink="/login">Volver a entrar</a></p>
      </form>
    </div>
  `,
})
export class OlvideContrasena {
  private readonly api = inject(ApiService);

  readonly enviando = signal(false);
  readonly enviado = signal<string | null>(null);
  readonly error = signal<string | null>(null);
  email = '';

  enviar(): void {
    if (!/^\S+@\S+\.\S+$/.test(this.email.trim())) {
      this.error.set('Ingresa un correo válido.');
      return;
    }
    this.enviando.set(true);
    this.error.set(null);
    this.api.post<{ message: string }>('password/olvide', { email: this.email.trim() }).subscribe({
      next: (r) => {
        this.enviando.set(false);
        this.enviado.set(r.message);
      },
      error: (e: HttpErrorResponse) => {
        this.enviando.set(false);
        this.error.set(e.status === 429 ? 'Demasiados intentos. Espera un minuto y vuelve a probar.' : textoError(e));
      },
    });
  }
}
