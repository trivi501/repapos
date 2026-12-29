import { HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { AuthService } from '../services/auth.service';
import { reporteErrores } from '../services/errores.service';

export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const authService = inject(AuthService);
  const router = inject(Router);
  const token = authService.obtenerToken();
  const sucursal = authService.sucursalCabecera();

  const solicitud = token
    ? req.clone({ setHeaders: { Authorization: `Bearer ${token}`, ...(sucursal ? { 'X-Sucursal': sucursal } : {}) } })
    : req;

  return next(solicitud).pipe(
    catchError((error) => {
      if (error.status === 401 && token) {
        // el servidor también vence la sesión web por inactividad
        authService.limpiarSesion('inactividad');
      }
      // el servidor no alcanzó a contestar: él no lo puede guardar, se avisa desde aquí
      if (error.status === 502 || error.status === 504) {
        reporteErrores.avisar('El servidor no respondió', `${error.status} en ${new URL(req.url, location.origin).pathname.replace(/\/\d+/g, '/{id}')}`);
      }
      // suscripción vencida: solo se puede ver la pantalla de suscripción
      if (error.status === 402) {
        router.navigate(['/ajustes/suscripcion']);
      }
      return throwError(() => error);
    }),
  );
};
