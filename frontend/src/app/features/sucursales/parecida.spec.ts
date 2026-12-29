import { sucursalParecida } from './parecida';

describe('sucursalParecida', () => {
  const guardadas = [{ nombre: 'DULCELL', telefono: '458 104 6695' }, { nombre: 'Centro 1', telefono: '' }];
  const busca = (nombre: string, telefono = '') => sucursalParecida({ nombre, telefono }, guardadas)?.nombre ?? null;

  it('reconoce la misma sucursal', () => {
    expect(busca('DULCECELL')).toBe('DULCELL');
    expect(busca('Otra', '+52 4581046695')).toBe('DULCELL');
    expect(busca('centro 1')).toBe('Centro 1');
  });

  it('no molesta con las que sí son distintas', () => {
    expect(busca('Centro 2')).toBeNull();
    expect(busca('Plaza Norte', '4440001122')).toBeNull();
  });
});
