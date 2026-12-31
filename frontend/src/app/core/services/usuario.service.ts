import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { environment } from '../../../environments/environment';
import { ContrasenaNueva, Paginado, UsuarioAdmin } from '../models/taller.model';

@Injectable({ providedIn: 'root' })
export class UsuarioService {
  private readonly baseUrl = `${environment.apiUrl}/usuarios`;

  constructor(private readonly http: HttpClient) {}

  listar(pagina = 1, buscar = '') {
    const params = new HttpParams().set('page', pagina).set('buscar', buscar);
    return this.http.get<Paginado<UsuarioAdmin>>(this.baseUrl, { params });
  }

  crear(datos: { name: string; usuario: string | null; email: string | null; password: string; sucursal_id: number | null; roles: string[]; panel: string[]; ver_costos?: boolean }) {
    return this.http.post<UsuarioAdmin>(this.baseUrl, datos);
  }

  actualizar(id: number, datos: { name: string; usuario: string | null; email: string | null; password?: string; sucursal_id: number | null; roles: string[]; panel: string[]; ver_costos?: boolean }) {
    return this.http.put<UsuarioAdmin>(`${this.baseUrl}/${id}`, datos);
  }

  restablecer(id: number) {
    return this.http.post<ContrasenaNueva>(`${this.baseUrl}/${id}/restablecer`, {});
  }

  eliminar(id: number) {
    return this.http.delete<void>(`${this.baseUrl}/${id}`);
  }
}
