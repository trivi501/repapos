import { HttpErrorResponse } from '@angular/common/http';
import { Component, Injector, OnInit, afterNextRender, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { ApiService, textoError } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { AvisosService } from '../../core/services/avisos.service';
import { ErrorCampo, ErroresCampo, irAlCampo } from '../../shared/errores-campo';
import { FuerzaClave } from '../../shared/fuerza-clave';
import { AppLogo } from '../../shared/ui';
import { Producto } from './inicio';

const REF_GUARDADO = 'repapos_ref';

@Component({
  selector: 'app-registro',
  imports: [FormsModule, RouterLink, AppLogo, ErroresCampo, FuerzaClave],
  styleUrl: '../login/login.scss',
  template: `
    <div class="login-page">
      <form class="card login-card" [erroresCampo]="errores()" (ngSubmit)="enviar()" (input)="corregido($any($event.target).id)">
        <div class="login-brand">
          <app-logo tamano="md" />
          <h1>Crea la cuenta de tu taller</h1>
          <p>{{ diasPrueba() }} días gratis, sin tarjeta.</p>
          @if (ref()) { <p class="tenue"><small>Te invitó un taller (código {{ ref() }}).</small></p> }
        </div>
        @if (error()) {
          <div class="alert alert-error" id="aviso-registro" role="alert" tabindex="-1">{{ error() }}</div>
        }
        <div class="form-field"><label for="taller">Nombre del taller</label><input id="taller" name="taller" required [(ngModel)]="m.taller" /></div>
        <div class="form-field"><label for="whatsapp">WhatsApp del taller (opcional)</label><input id="whatsapp" name="whatsapp" inputmode="tel" placeholder="10 dígitos" [(ngModel)]="m.whatsapp" aria-describedby="ayuda-whatsapp" /><small class="ayuda" id="ayuda-whatsapp">Sale en tus comprobantes para que te contacten.</small></div>
        <div class="form-field"><label for="name">Tu nombre</label><input id="name" name="name" required autocomplete="name" [(ngModel)]="m.name" /></div>
        <div class="form-field"><label for="email">Correo (con él vas a entrar)</label><input id="email" name="email" type="email" required autocomplete="username" [(ngModel)]="m.email" /></div>
        <div class="form-field"><label for="password">Contraseña</label><input id="password" name="password" [type]="verClave() ? 'text' : 'password'" aria-describedby="ayuda-clave" required minlength="8" autocomplete="new-password" [(ngModel)]="m.password" /><small class="ayuda" id="ayuda-clave">Mínimo 8 caracteres.</small><app-fuerza-clave [clave]="m.password" [datos]="[m.name, m.email, m.taller]" /></div>
        <div class="form-field"><label for="password_confirmation">Repítela</label><input id="password_confirmation" name="password_confirmation" [type]="verClave() ? 'text' : 'password'" required autocomplete="new-password" [(ngModel)]="m.password_confirmation" /></div>
        <label class="check-linea ver-clave"><input type="checkbox" name="ver" [ngModel]="verClave()" (ngModelChange)="verClave.set($event)" /> Ver contraseñas</label>
        <button class="btn btn-primary login-submit" type="submit" [disabled]="enviando()">{{ enviando() ? 'Creando…' : 'Empezar prueba gratis' }}</button>
        <p class="login-consulta">¿Ya tienes cuenta? <a routerLink="/login">Entrar</a></p>
      </form>
    </div>
  `,
})
export class Registro implements OnInit {
  private readonly api = inject(ApiService);
  private readonly auth = inject(AuthService);
  private readonly avisos = inject(AvisosService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  /** Código del taller que lo recomendó (enlace /registro?ref=CODIGO); se guarda por si sale y vuelve. */
  readonly ref = signal('');

  readonly diasPrueba = signal(15);
  readonly error = signal<string | null>(null);
  readonly errores = signal<ErrorCampo[]>([]);
  readonly verClave = signal(false);
  readonly enviando = signal(false);
  private readonly injector = inject(Injector);

  m = { taller: '', whatsapp: '', name: '', email: '', password: '', password_confirmation: '' };

  ngOnInit(): void {
    this.api.get<Producto>('producto').subscribe((p) => this.diasPrueba.set(p.dias_prueba));
    const ref = (this.route.snapshot.queryParamMap.get('ref') ?? '').trim().toUpperCase();
    try {
      if (ref) localStorage.setItem(REF_GUARDADO, ref);
      this.ref.set(ref || localStorage.getItem(REF_GUARDADO) || '');
    } catch {
      this.ref.set(ref);
    }
  }

  corregido(id: string | undefined): void {
    if (id && this.errores().some((e) => e.campo === id)) this.errores.update((l) => l.filter((e) => e.campo !== id));
  }

  /** Lo que se puede revisar antes de mandar, en el orden de la pantalla. */
  private revisar(): ErrorCampo[] {
    const { taller, whatsapp, name, email, password, password_confirmation } = this.m;
    const errores: ErrorCampo[] = [];
    const falta = (campo: string, texto: string) => errores.push({ campo, texto });
    if (!taller.trim()) falta('taller', 'Escribe el nombre de tu taller.');
    // solo cuentan los dígitos: un número pegado desde los contactos trae puntos o caracteres invisibles
    if (whatsapp.trim() && !/^\d{10,15}$/.test(whatsapp.replace(/\D/g, ''))) falta('whatsapp', 'El WhatsApp debe tener entre 10 y 15 dígitos.');
    if (!name.trim()) falta('name', 'Escribe tu nombre.');
    if (!email.trim()) falta('email', 'Escribe tu correo.');
    else if (!/^\S+@\S+\.\S+$/.test(email.trim())) falta('email', 'Ese correo no está completo. Ejemplo: taller@correo.com');
    if (password.length < 8) falta('password', password ? `Le faltan caracteres: llevas ${password.length} de 8.` : 'Escribe una contraseña.');
    else if (password !== password_confirmation) falta('password_confirmation', 'No es igual a la contraseña de arriba.');
    return errores;
  }

  private mostrar(errores: ErrorCampo[], aviso: string | null = null): void {
    this.errores.set(errores);
    this.error.set(aviso);
    const destino = aviso ? 'aviso-registro' : errores[0]?.campo;
    if (destino) afterNextRender(() => irAlCampo(destino), { injector: this.injector });
  }

  enviar(): void {
    const errores = this.revisar();
    this.mostrar(errores);
    if (errores.length) return;

    this.enviando.set(true);
    this.auth.registrar({ ...this.m, email: this.m.email.trim(), whatsapp: this.m.whatsapp.trim() || null, ref: this.ref() || null }).subscribe({
      next: (r) => {
        try {
          localStorage.removeItem(REF_GUARDADO);
        } catch {
          // sin almacenamiento: nada que limpiar
        }
        void this.router.navigateByUrl('/bienvenida').then(() => this.avisos.ok(r.message));
      },
      error: (e: HttpErrorResponse) => {
        this.enviando.set(false);
        const delServidor = e.error?.errors as Record<string, string[]> | undefined;
        if (delServidor) this.mostrar(Object.entries(delServidor).map(([campo, textos]) => ({ campo, texto: textos[0] })));
        else this.mostrar([], e.status === 429 ? 'Hiciste varios intentos seguidos. Espera un minuto y vuelve a intentar.' : textoError(e, 'No se pudo crear la cuenta. Revisa tu conexión e intenta de nuevo.'));
      },
    });
  }
}
