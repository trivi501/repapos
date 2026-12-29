import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { ApiService, textoError } from '../../core/services/api.service';
import { AvisosService } from '../../core/services/avisos.service';
import { FuerzaClave } from '../../shared/fuerza-clave';
import { AppLogo } from '../../shared/ui';

/** Se abre con el enlace del correo: /restablecer/:token?email=... */
@Component({
  selector: 'app-restablecer-contrasena',
  imports: [FormsModule, RouterLink, AppLogo, FuerzaClave],
  styleUrl: '../login/login.scss',
  template: `
    <div class="login-page">
      <form class="card login-card" (ngSubmit)="enviar()">
        <div class="login-brand">
          <app-logo tamano="md" />
          <h1>Pon tu contraseña nueva</h1>
          @if (m.email) {
            <p>{{ m.email }}</p>
          }
        </div>
        @if (error()) {
          <div class="alert alert-error" role="alert">{{ error() }}</div>
        }
        @if (!m.email) {
          <div class="form-field">
            <label for="email">Correo electrónico</label>
            <input id="email" name="email" type="email" required autocomplete="username" [(ngModel)]="m.email" />
          </div>
        }
        <div class="form-field">
          <label for="password">Contraseña nueva (mínimo 8)</label>
          <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password" [(ngModel)]="m.password" />
          <app-fuerza-clave [clave]="m.password" [datos]="[m.email]" />
        </div>
        <div class="form-field">
          <label for="password_confirmation">Repítela</label>
          <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" [(ngModel)]="m.password_confirmation" />
        </div>
        <button class="btn btn-primary login-submit" type="submit" [disabled]="enviando()">
          {{ enviando() ? 'Guardando…' : 'Guardar contraseña' }}
        </button>
        <p class="login-consulta"><a routerLink="/olvide-contrasena">Pedir otro enlace</a> · <a routerLink="/login">Entrar</a></p>
      </form>
    </div>
  `,
})
export class RestablecerContrasena {
  private readonly api = inject(ApiService);
  private readonly avisos = inject(AvisosService);
  private readonly router = inject(Router);
  private readonly ruta = inject(ActivatedRoute);

  readonly enviando = signal(false);
  readonly error = signal<string | null>(null);

  m = {
    token: this.ruta.snapshot.paramMap.get('token') ?? '',
    email: this.ruta.snapshot.queryParamMap.get('email') ?? '',
    password: '',
    password_confirmation: '',
  };

  enviar(): void {
    if (this.m.password.length < 8) {
      this.error.set('La contraseña debe tener al menos 8 caracteres.');
      return;
    }
    if (this.m.password !== this.m.password_confirmation) {
      this.error.set('Las contraseñas no coinciden.');
      return;
    }
    this.enviando.set(true);
    this.error.set(null);
    this.api.post<{ message: string }>('password/restablecer', this.m).subscribe({
      next: (r) => this.router.navigateByUrl('/login').then(() => this.avisos.ok(r.message)),
      error: (e: HttpErrorResponse) => {
        this.enviando.set(false);
        this.error.set(e.status === 429 ? 'Demasiados intentos. Espera un minuto y vuelve a probar.' : textoError(e));
      },
    });
  }
}
