import { revisarClave } from './fuerza-clave';

describe('revisarClave', () => {
  const nivel = (c: string, d: string[] = []) => revisarClave(c, d).nivel;

  it('no acepta menos de 8 y dice cuántos faltan', () => {
    expect(revisarClave('abc12')).toEqual({ nivel: 0, texto: 'Muy corta: faltan 3 caracteres para llegar a 8.' });
    expect(revisarClave('abc1234').texto).toContain('falta 1 carácter');
  });

  it('marca como débiles las fáciles de adivinar', () => {
    for (const c of ['12345678', 'password1', 'Password1234!', 'aaaaaaaaaaaa', 'qwerty1234', 'Contraseña123', '55829103', 'murcielago']) expect(nivel(c), c).toBe(1);
    expect(nivel('Martinez-8250-xk', ['Ana Martínez', 'ana@correo.com'])).toBe(1);
  });

  it('distingue regular de segura', () => {
    expect(nivel('gato8250')).toBe(2);
    for (const c of ['k7mp-4xqd-9rhw', 'Gato-Verde82', 'cuatro perros comen nieve']) expect(nivel(c), c).toBe(3);
  });
});
