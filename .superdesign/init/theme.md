# Theme

## Part 1 — Token summary

App (styles.scss, `:root` light; `:root[data-theme='dark']` dark, toggled by TemaService):
- Light: bg #eceef3, surface #f9fafb, hover #e4e7ee, border #d9dce5 / strong #c5c9d6, text #2a2e47, muted #61667b, primary #2b2f80 (dark #20236a), accent #3b44b8, danger #b4322a, success #1e7a45, warning #a86400, banda (hero band) #363a7c with white text, table head #363a7c, sidebar #e6e9f0. Chart series --serie-1 #2a78d6, --serie-2 #eb6834.
- Dark: bg #0e1024, surface #161935, surface-2 #12142c, border #2a2e52, text #e7e9f5, muted #9a9fbd, primary #5960d8, accent #a5aaf7, danger #f28b82, success #5fd08e, warning #f2c15c, banda #1b1e45, serie-1 #3987e5.
- Status tags (bg/text): amarillo #fff1cc/#7a4e00, verde #dcf2e3/#17603a, rojo #fbe1de/#9b2c22, azul #e2ecfb/#1d4f8c, indigo #e9eaf8/#2b2f80, gris #eceef3/#4a5060.
- Font 'Archivo', system-ui. Radius 10px / sm 6px. Shadow 0 1px 0 subtle; floating 0 12px 32px rgba(26,29,59,.16). Sidebar 248px.
- Per-workshop customization (PersonalizacionService.VARIABLES_COLOR): each taller can override banda, primario, fondo, tarjetas, menu, texto, texto_suave, borde, tabla_cabeza at runtime via CSS variables — designs must use those variables, not hardcoded colors.

Landing (inicio.scss, scoped on :host, "Hallmark Coral", light only today):
- paper oklch(97% .006 55), paper-2 oklch(94.5% .007 55), ink oklch(21% .012 38), muted oklch(47% .013 45), rule oklch(87% .009 55), coral accent oklch(54% .165 29), paid oklch(55.5% .15 33), board (dark price band) oklch(22% .011 40).
- Font General Sans 400/500/600. Display clamp(2.75rem,5vw+1rem,5.25rem), tracking -0.03em, weight 600. Container 1440px, gutter 64px, section gap 144px. Radius 8px.

## Part 2 — Raw sources

### `frontend/src/styles.scss`

```scss

/*
 * Estilo "Etiqueta": papel blanco, tinta índigo y cada estado con el color de su etiqueta de reparación.
 * Tema claro (por defecto)
 */
:root {
  --color-bg: #eceef3;
  --color-surface: #f9fafb;
  --color-surface-2: #f9fafb;
  --color-surface-hover: #e4e7ee;
  --color-border: #d9dce5;
  --color-border-strong: #c5c9d6;
  --color-text: #2a2e47;
  --color-text-muted: #61667b;
  --color-primary: #2b2f80;
  --color-primary-dark: #20236a;
  --color-accent: #3b44b8;
  --color-danger: #b4322a;
  --color-success: #1e7a45;
  --color-warning: #a86400;
  --color-focus-ring: rgba(59, 68, 184, 0.22);
  --tint-primary: #e9eaf8;
  --tint-danger: #fdf1ef;
  --tint-danger-strong: #fbe1de;
  --tint-danger-border: #f2c2bc;
  --tint-success: #eef8f2;
  --tint-success-strong: #dcf2e3;
  --tint-success-border: #b5dfc4;
  --tint-warning: #fff1cc;
  --tint-neutral: #eceef3;
  /* Etiquetas de estado: fondo / texto */
  --tag-amarillo: #fff1cc;
  --tag-amarillo-t: #7a4e00;
  --tag-verde: #dcf2e3;
  --tag-verde-t: #17603a;
  --tag-rojo: #fbe1de;
  --tag-rojo-t: #9b2c22;
  --tag-azul: #e2ecfb;
  --tag-azul-t: #1d4f8c;
  --tag-indigo: #e9eaf8;
  --tag-indigo-t: #2b2f80;
  --tag-gris: #eceef3;
  --tag-gris-t: #4a5060;
  --overlay: rgba(26, 29, 59, 0.5);
  --banda: #363a7c;
  --banda-texto: #ffffff;
  --banda-suave: rgba(255, 255, 255, 0.14);
  /* números sobre la banda: lo que sube, lo que baja y la línea de tendencia */
  --banda-sube: #8ff0b4;
  --banda-baja: #ffb3b3;
  --banda-linea: color-mix(in srgb, var(--banda-texto) 72%, var(--banda));
  --banda-relleno: color-mix(in srgb, var(--banda-texto) 16%, transparent);
  --banda-division: color-mix(in srgb, var(--banda-texto) 12%, transparent);
  /* texto sobre el color primario y la vista previa del ticket impreso (papel en ambos temas) */
  --color-primary-texto: #ffffff;
  --ticket-papel: #fdf8ec;
  --ticket-tinta: #1f2937;
  --ticket-linea: #9ca3af;
  --letra-ticket: 'Courier New', monospace;
  --sidebar-bg: #e6e9f0;
  --sidebar-border: #d9dce5;
  --sidebar-text: #40455f;
  --sidebar-hover: rgba(42, 46, 71, 0.07);
  --tabla-cabeza: #363a7c;
  --tabla-cabeza-texto: #ffffff;
  --tabla-alterna: #eef0f6;
  --tabla-linea: #d3d7e2;
  --tabla-encima: #e1e5f3;
  --login-glow: #e9eaf8;
  --sidebar-width: 248px;
  /* Gráficas: validadas contra la superficie de cada tema (daltonismo y contraste) */
  --serie-1: #2a78d6;
  --serie-2: #eb6834;
  --radius: 10px;
  --radius-sm: 6px;
  --shadow: 0 1px 0 rgba(26, 29, 59, 0.04);
  --shadow-flotante: 0 12px 32px rgba(26, 29, 59, 0.16), 0 2px 6px rgba(26, 29, 59, 0.08);
  --letra: 'Archivo', system-ui, -apple-system, 'Segoe UI', sans-serif;
  color-scheme: light;
}

/* Tema oscuro (opcional, se activa desde el selector de tema) */
:root[data-theme='dark'] {
  --color-bg: #0e1024;
  --color-surface: #161935;
  --color-surface-2: #12142c;
  --color-surface-hover: #1d2142;
  --color-border: #2a2e52;
  --color-border-strong: #3b4070;
  --color-text: #e7e9f5;
  --color-text-muted: #9a9fbd;
  --color-primary: #5960d8;
  --color-primary-dark: #4a51c4;
  --color-accent: #a5aaf7;
  --color-danger: #f28b82;
  --color-success: #5fd08e;
  --color-warning: #f2c15c;
  --color-focus-ring: rgba(165, 170, 247, 0.25);
  --tint-primary: rgba(165, 170, 247, 0.14);
  --tint-danger: rgba(242, 139, 130, 0.1);
  --tint-danger-strong: rgba(242, 139, 130, 0.16);
  --tint-danger-border: rgba(242, 139, 130, 0.35);
  --tint-success: rgba(95, 208, 142, 0.1);
  --tint-success-strong: rgba(95, 208, 142, 0.16);
  --tint-success-border: rgba(95, 208, 142, 0.35);
  --tint-warning: rgba(242, 193, 92, 0.16);
  --tint-neutral: #1f2345;
  --tag-amarillo: rgba(242, 193, 92, 0.16);
  --tag-amarillo-t: #f2c15c;
  --tag-verde: rgba(95, 208, 142, 0.15);
  --tag-verde-t: #6fd99b;
  --tag-rojo: rgba(242, 139, 130, 0.16);
  --tag-rojo-t: #f5a199;
  --tag-azul: rgba(120, 170, 240, 0.16);
  --tag-azul-t: #9cc2f5;
  --tag-indigo: rgba(165, 170, 247, 0.16);
  --tag-indigo-t: #bcc0fa;
  --tag-gris: #22264a;
  --tag-gris-t: #b3b7cf;
  --overlay: rgba(0, 0, 0, 0.65);
  --banda: #1b1e45;
  --banda-texto: #e7e9f5;
  --banda-suave: rgba(255, 255, 255, 0.08);
  /* números sobre la banda: lo que sube, lo que baja y la línea de tendencia */
  --banda-sube: #7fdca4;
  --banda-baja: #f2a5a5;
  --banda-linea: color-mix(in srgb, var(--banda-texto) 72%, var(--banda));
  --banda-relleno: color-mix(in srgb, var(--banda-texto) 16%, transparent);
  --banda-division: color-mix(in srgb, var(--banda-texto) 12%, transparent);
  --sidebar-bg: #12142c;
  --sidebar-border: #2a2e52;
  --sidebar-text: #b3b7cf;
  --sidebar-hover: rgba(255, 255, 255, 0.06);
  --tabla-cabeza: #262a5c;
  --tabla-cabeza-texto: #e7e9f5;
  --tabla-alterna: rgba(255, 255, 255, 0.03);
  --tabla-linea: #2f3460;
  --tabla-encima: rgba(165, 170, 247, 0.1);
  --login-glow: #1d2142;
  --serie-1: #3987e5;
  --serie-2: #d95926;
  --shadow: none;
  --shadow-flotante: 0 12px 32px rgba(0, 0, 0, 0.5);
  color-scheme: dark;
}

* {
  box-sizing: border-box;
}

html,
body {
  height: 100%;
  overflow-x: clip;
}

body {
  margin: 0;
  font-family: var(--letra);
  font-size: 15px;
  line-height: 1.45;
  background: var(--color-bg);
  color: var(--color-text);
  font-variant-numeric: tabular-nums;
  -webkit-font-smoothing: antialiased;
}

/* Los títulos van un poco anchos, como el rótulo impreso de una etiqueta */
h1,
h2,
h3 {
  margin: 0 0 0.5rem;
  font-weight: 700;
  font-stretch: 112%;
  letter-spacing: -0.01em;
  line-height: 1.2;
}

h1 {
  font-size: 1.6rem;
}

h2 {
  font-size: 1.15rem;
}

h3 {
  font-size: 1rem;
}

a {
  color: var(--color-accent);
  text-decoration: none;
}

a:hover {
  text-decoration: underline;
  text-underline-offset: 2px;
}

a.btn:hover,
a.sidebar-link:hover,
a.menu-item:hover,
a.icono-btn:hover {
  text-decoration: none;
}

button {
  font-family: inherit;
}

:focus-visible {
  outline: 2px solid var(--color-accent);
  outline-offset: 2px;
}

.icono {
  display: inline-flex;
  width: 1.15em;
  height: 1.15em;
  flex-shrink: 0;
  vertical-align: -0.2em;

  svg {
    width: 100%;
    height: 100%;
  }
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.45rem;
  border: 1px solid transparent;
  border-radius: var(--radius-sm);
  padding: 0.55rem 1rem;
  font-size: 0.9rem;
  font-weight: 600;
  line-height: 1.2;
  cursor: pointer;
  transition: background-color 0.15s ease, border-color 0.15s ease, transform 0.08s ease;
}

/* al presionar, el botón se hunde un poco: se nota que sí lo tocaste */
.btn:active:not(:disabled) {
  transform: translateY(1px);
}

.btn-primary {
  background: var(--color-primary);
  color: #fff;
}

.btn-primary:hover {
  background: var(--color-primary-dark);
}

.btn-secondary {
  background: var(--color-surface);
  border-color: var(--color-border-strong);
  color: var(--color-text);
}

.btn-secondary:hover {
  background: var(--color-surface-hover);
  border-color: var(--color-text-muted);
}

.btn-danger {
  background: var(--tint-danger);
  color: var(--color-danger);
  border-color: var(--tint-danger-border);
}

.btn-danger:hover {
  background: var(--tint-danger-strong);
}

.btn:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.card {
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
}

.form-field {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  margin-bottom: 1rem;
}

.form-field label {
  font-size: 0.85rem;
  font-weight: 600;
  color: var(--color-text);
}

.form-field input,
.form-field select,
.form-field textarea {
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-sm);
  padding: 0.6rem 0.75rem;
  font-size: 0.95rem;
  font-family: inherit;
  background: var(--color-surface-2);
  color: var(--color-text);
}

.form-field input:focus,
.form-field select:focus,
.form-field textarea:focus {
  outline: none;
  border-color: var(--color-accent);
  box-shadow: 0 0 0 3px var(--color-focus-ring);
}

.form-error {
  color: var(--color-danger);
  font-size: 0.8rem;
}

table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.9rem;
}

/* tablas con contraste: encabezado oscuro, renglones alternados y líneas marcadas (colores en Ajustes → Colores) */
thead th {
  text-align: left;
  font-size: 0.8rem;
  font-weight: 700;
  color: var(--tabla-cabeza-texto);
  padding: 0.7rem 1rem;
  background: var(--tabla-cabeza);
  border-bottom: 0;
  white-space: nowrap;
}

tbody td {
  padding: 0.7rem 1rem;
  border-bottom: 1px solid var(--tabla-linea);
  vertical-align: middle;
  color: var(--color-text);
}

tbody tr:nth-child(even) {
  background: var(--tabla-alterna);
}

tbody tr:last-child td {
  border-bottom: 0;
}

tbody tr:hover {
  background: var(--tabla-encima);
}

/*
 * Etiqueta de estado: el rasgo propio del sistema. Esquina recortada y perforación,
 * como la etiqueta que se le cuelga al equipo en el taller.
 */
.badge {
  position: relative;
  display: inline-flex;
  align-items: center;
  padding: 0.22rem 0.6rem 0.22rem 1.2rem;
  border-radius: 3px 5px 5px 3px;
  font-size: 0.78rem;
  font-weight: 600;
  line-height: 1.3;
  white-space: nowrap;
  background: var(--tag-gris);
  color: var(--tag-gris-t);
  clip-path: polygon(0.45rem 0, 100% 0, 100% 100%, 0.45rem 100%, 0 50%);

  &::before {
    content: '';
    position: absolute;
    left: 0.55rem;
    top: 50%;
    width: 0.32rem;
    height: 0.32rem;
    margin-top: -0.16rem;
    border-radius: 50%;
    background: var(--color-surface);
    box-shadow: inset 0 0 0 1px currentColor;
    opacity: 0.9;
  }
}

.badge-primary {
  background: var(--tag-azul);
  color: var(--tag-azul-t);
}

.badge-success {
  background: var(--tag-verde);
  color: var(--tag-verde-t);
}

.badge-warning {
  background: var(--tag-amarillo);
  color: var(--tag-amarillo-t);
}

.badge-danger {
  background: var(--tag-rojo);
  color: var(--tag-rojo-t);
}

.badge-indigo {
  background: var(--tag-indigo);
  color: var(--tag-indigo-t);
}

.alert {
  padding: 0.7rem 1rem;
  border-radius: var(--radius-sm);
  font-size: 0.9rem;
  margin-bottom: 1rem;
}

.alert-error {
  background: var(--tint-danger);
  color: var(--color-danger);
  border: 1px solid var(--tint-danger-border);
}

.alert-success {
  background: var(--tint-success);
  color: var(--color-success);
  border: 1px solid var(--tint-success-border);
}

.alert-info {
  background: color-mix(in srgb, var(--color-warning) 12%, transparent);
  color: var(--color-text);
  border: 1px solid color-mix(in srgb, var(--color-warning) 40%, transparent);
}

.modal-backdrop {
  position: fixed;
  inset: 0;
  background: var(--overlay);
  display: flex;
  align-items: flex-start;
  justify-content: center;
  padding: 3rem 1rem;
  overflow-y: auto;
  z-index: 50;
}

.modal {
  background: var(--color-surface);
  border-radius: var(--radius);
  border-top: 4px solid var(--color-primary);
  width: 100%;
  max-width: 560px;
  padding: 1.5rem;
  box-shadow: var(--shadow-flotante);
}

.modal-wide {
  max-width: 720px;
}

.modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 1rem;
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 0.6rem;
  margin-top: 1.25rem;
}

.toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 1rem;
  flex-wrap: wrap;
}

.search-input {
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-sm);
  padding: 0.55rem 0.9rem;
  font-size: 0.9rem;
  min-width: 240px;
  background: var(--color-surface-2);
  color: var(--color-text);
}

/* Interruptor on/off: <label class="switch"><input type="checkbox" role="switch" /><span class="switch-pista"></span> Texto</label> */
.switch {
  display: inline-flex;
  align-items: center;
  gap: 0.6rem;
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;

  input {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
  }
}

.switch-pista {
  position: relative;
  flex-shrink: 0;
  width: 42px;
  height: 24px;
  border: 1px solid var(--color-border);
  border-radius: 999px;
  background: var(--color-surface-2);
  transition: background-color 0.15s ease, border-color 0.15s ease;

  &::after {
    content: '';
    position: absolute;
    top: 2px;
    left: 2px;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: var(--color-text-muted);
    transition: transform 0.15s ease, background-color 0.15s ease;
  }
}

.switch input:checked + .switch-pista {
  background: var(--color-primary);
  border-color: var(--color-primary);

  &::after {
    background: #fff;
    transform: translateX(18px);
  }
}

.switch input:focus-visible + .switch-pista {
  outline: 2px solid var(--color-accent);
  outline-offset: 2px;
}

.empty-state {
  text-align: center;
  color: var(--color-text-muted);
  padding: 2.5rem 1rem;
}

.pagination {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 0.75rem;
  padding: 0.9rem 1rem;
  font-size: 0.85rem;
  color: var(--color-text-muted);
}

/* ---------------------------------------------------------------- pantallas de trabajo */

.encabezado {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  margin-bottom: 1rem;

  h1 {
    margin: 0;
    font-size: 1.5rem;
  }

  small {
    font-size: 0.95rem;
    font-weight: 400;
  }
}

.acciones-fila {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.btn-sm {
  padding: 0.3rem 0.6rem;
  font-size: 0.78rem;
}

.btn-grande {
  padding: 0.75rem 1.5rem;
  font-size: 1rem;
}

.btn-whatsapp {
  background: #16a34a;
  color: #fff;
}

.btn-whatsapp:hover {
  background: #15803d;
}

/* el teléfono que se está viendo, dentro de la lista de su orden */
tr.fila-actual td {
  background: var(--tint-primary);
}

.btn.activo {
  background: var(--tint-primary);
  border-color: var(--color-accent);
}

.bloque {
  width: 100%;
  justify-content: center;
}

.enlace {
  padding: 0;
  border: 0;
  background: none;
  color: var(--color-accent);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.enlace:hover {
  text-decoration: underline;
}

.filtros {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  margin-bottom: 0.75rem;

  .form-field {
    margin-bottom: 0;
  }
}

.barra-resumen {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem 1.5rem;
  padding: 0.5rem 1rem;
  margin-bottom: 0.75rem;
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  color: var(--color-text);
  font-size: 0.85rem;
  font-weight: 600;

  .resaltado {
    color: var(--color-danger);
  }

  &.compacta {
    margin-bottom: 0;
  }
}

.tabla-scroll {
  overflow-x: auto;
}

.tabla-scroll table {
  min-width: max-content;
}

.der {
  text-align: right !important;
}

.sin-salto {
  white-space: nowrap;
}

.tenue {
  color: var(--color-text-muted);
}

.debe {
  color: var(--color-danger);
  font-weight: 600;
}

.a-favor {
  color: var(--color-success);
  font-weight: 600;
}

.sobra {
  color: var(--color-accent);
  font-weight: 600;
}

.recortado {
  max-width: 16rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

tr.fila-activa td {
  background: var(--tint-primary);
}

tr.cancelada td {
  opacity: 0.55;
  text-decoration: line-through;
}

tfoot th {
  padding: 0.75rem 1rem;
  border-top: 2px solid var(--color-border);
  font-size: 0.9rem;
  text-align: left;
}

.ayuda {
  margin: 0.4rem 0 0;
  font-size: 0.8rem;
  color: var(--color-text-muted);
}

.aviso-naranja {
  color: var(--color-warning);
  font-weight: 600;
}

.iconos {
  display: flex;
  align-items: center;
  gap: 0.15rem;
}

.icono-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 1.9rem;
  height: 1.9rem;
  border: 1px solid transparent;
  border-radius: 6px;
  background: none;
  color: var(--color-text);
  font-size: 0.95rem;
  cursor: pointer;
}

.icono-btn:hover {
  background: var(--color-surface-hover);
}

.icono-btn.encendido {
  background: var(--tint-primary);
  border-color: var(--color-accent);
}

.menu-fondo {
  position: fixed;
  inset: 0;
  z-index: 49;
}

.menu-flotante {
  position: fixed;
  z-index: 50;
  width: 16.5rem;
  padding: 0.25rem 0;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: var(--color-surface);
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.25);
  font-size: 0.85rem;

  &.ancho {
    width: 20rem;
  }
}

.menu-titulo {
  padding: 0.4rem 0.75rem;
  border-bottom: 1px solid var(--color-border);
  font-size: 0.75rem;
  color: var(--color-text-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.menu-item {
  display: block;
  width: 100%;
  padding: 0.45rem 0.75rem;
  border: 0;
  background: none;
  color: var(--color-text);
  font: inherit;
  text-align: left;
  cursor: pointer;

  &:hover {
    background: var(--color-surface-hover);
  }

  &.peligro {
    color: var(--color-danger);
  }

  &.entre {
    display: flex;
    justify-content: space-between;
    gap: 1rem;
  }
}

.menu-linea {
  display: flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.35rem 0.75rem;

  input,
  select {
    flex: 1;
    min-width: 0;
    padding: 0.3rem 0.4rem;
    border: 1px solid var(--color-border);
    border-radius: 6px;
    background: var(--color-surface-2);
    color: var(--color-text);
    font: inherit;
  }

  input.corto {
    flex: 0 0 3.5rem;
  }

  &.envuelve {
    flex-wrap: wrap;
  }
}

.check-linea {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding-bottom: 0.45rem;
  font-size: 0.85rem;
}

.contenido {
  padding: 1.1rem;
}

.ancho-3xl {
  max-width: 48rem;
}

.ancho-5xl {
  max-width: 64rem;
}

.ancho-total {
  width: 100%;
}

.separado {
  margin-top: 0.9rem;
}

.separado-poco {
  margin-top: 0.3rem;
}

.separado-abajo {
  margin-bottom: 1rem;
}

.separador-superior {
  border-top: 1px solid var(--color-border);
  padding-top: 0.75rem;
}

.sin-margen {
  margin-bottom: 0;
}

.sin-margen-abajo {
  margin: 0.75rem 0 0;
}

.pila {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  min-width: 0;
}

.rejilla-2,
.rejilla-3,
.rejilla-4,
.rejilla-1-2,
.rejilla-3-1,
.rejilla-2-3,
.rejilla-venta {
  display: grid;
  gap: 0 1rem;
}

.rejilla-2 {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}

.rejilla-3 {
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.rejilla-4 {
  grid-template-columns: repeat(4, minmax(0, 1fr));
}

.rejilla-1-2 {
  grid-template-columns: 1fr 2fr;
}

.rejilla-3-1 {
  grid-template-columns: 2fr 1fr;
}

.rejilla-2-3 {
  grid-template-columns: 2fr 3fr;
  gap: 1rem;
  align-items: start;
}

.rejilla-venta {
  grid-template-columns: minmax(0, 2fr) minmax(280px, 1fr);
  gap: 1rem;
  align-items: start;
}

.alinear-arriba {
  gap: 1rem;
  align-items: start;
}

.ocupa-todo {
  grid-column: 1 / -1;
}

.doble {
  grid-column: span 2;
}

.triple {
  grid-column: span 3;
}

.crece {
  flex: 1;
  min-width: 12rem;
}

.campo-corto {
  max-width: 18rem;
}

.input-corto {
  width: 6.5rem;
}

input.input-corto,
.grupo-en-linea input,
.grupo-en-linea select,
.filas-centro > input,
.encabezado input[type='date'],
.tabla-scroll td input {
  border: 1px solid var(--color-border);
  border-radius: 8px;
  padding: 0.4rem 0.6rem;
  background: var(--color-surface-2);
  color: var(--color-text);
  font: inherit;
  font-size: 0.85rem;
}

.grupo-en-linea {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;

  &.envuelve {
    display: flex;
    flex-wrap: wrap;
  }

  input.chico {
    width: 11rem;
    padding: 0.2rem 0.4rem;
    font-size: 0.75rem;
  }
}

.filas-centro {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 1rem;
}

.titulo-tarjeta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.6rem 1rem;
  border-bottom: 1px solid var(--color-border);

  h2 {
    margin: 0;
    font-size: 0.95rem;
  }

  &.sin-borde {
    padding: 0 0 0.75rem;
    border: 0;
  }
}

.contenido h2 {
  font-size: 1rem;
}

.etiqueta-campo {
  display: block;
  margin: 0 0 0.3rem;
  font-size: 0.8rem;
  font-weight: 500;
  color: var(--color-text-muted);
}

.segmentado {
  display: inline-flex;
  gap: 0.2rem;
  padding: 0.2rem;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: var(--color-surface-2);

  button {
    padding: 0.4rem 0.8rem;
    border: 0;
    border-radius: 6px;
    background: none;
    color: var(--color-text-muted);
    font: inherit;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;

    &.activo {
      background: var(--color-primary);
      color: #fff;
    }
  }
}

.buscador {
  position: relative;
}

.resultados {
  position: absolute;
  left: 1.1rem;
  right: 1.1rem;
  z-index: 20;
  max-height: 20rem;
  margin-top: 0.25rem;
  overflow-y: auto;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: var(--color-surface);
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
}

.linea-monto {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.15rem 0;

  &.total {
    margin-top: 0.35rem;
    padding-top: 0.5rem;
    border-top: 1px solid var(--color-border);
    font-size: 1.35rem;
    font-weight: 700;
  }
}

.cobro {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
}

.opciones-pago {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.3rem;

  button {
    padding: 0.5rem;
    border: 1px solid var(--color-border);
    border-radius: 6px;
    background: var(--color-surface-2);
    color: var(--color-text);
    font: inherit;
    font-size: 0.8rem;
    font-weight: 600;
    cursor: pointer;

    &.activo {
      background: var(--color-primary);
      border-color: var(--color-primary);
      color: #fff;
    }
  }
}

.tarjetas {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
  gap: 0.75rem;
  margin-bottom: 0.75rem;

  &.cuatro {
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  }
}

.dato {
  padding: 0.75rem 1rem;

  > span {
    display: block;
    font-size: 0.75rem;
    color: var(--color-text-muted);
  }

  > strong {
    display: block;
    font-size: 1.45rem;
    font-weight: 700;
  }

  > strong.mediano {
    font-size: 1rem;
  }
}

.grande {
  font-size: 1.05rem;
}

.muy-grande {
  font-size: 1.5rem;
  font-weight: 700;
}

.bloque-texto {
  display: block;
  color: var(--color-accent);
}

.lista-corte {
  display: grid;
  grid-template-columns: auto 1fr;
  align-items: center;
  gap: 0.75rem 1rem;

  input:not(.input-corto) {
    border: 1px solid var(--color-border);
    border-radius: 8px;
    padding: 0.4rem 0.6rem;
    background: var(--color-surface-2);
    color: var(--color-text);
    font: inherit;
  }
}

.zona-peligro {
  margin-top: 1rem;
  border-color: var(--tint-danger-border);

  h2 {
    color: var(--color-danger);
  }

  .check-linea {
    display: flex;
  }
}

.fila-logo {
  display: flex;
  align-items: center;
  gap: 1rem;
}

.logo-vista {
  width: 4rem;
  height: 4rem;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: #fff;
  object-fit: contain;

  &.vacio {
    display: flex;
    align-items: center;
    justify-content: center;
    border-style: dashed;
    background: none;
    font-size: 0.7rem;
    color: var(--color-text-muted);
  }
}

.plan {
  padding: 0.75rem;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  text-align: center;

  span {
    display: block;
    font-size: 0.8rem;
    color: var(--color-text-muted);
  }

  strong {
    font-size: 1.4rem;
  }

  &.destacado {
    border: 2px solid var(--color-primary);
  }
}

.texto-renglones {
  white-space: pre-line;
}

.revision-vista {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 0.4rem;
  font-size: 0.82rem;

  div {
    display: flex;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.25rem 0.5rem;
    border: 1px solid var(--color-border);
    border-radius: 6px;
  }
}

.codigo {
  font-family: ui-monospace, Consolas, monospace;
}

.patron-vista {
  color: var(--color-accent);
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: var(--color-surface-2);

  circle {
    fill: var(--color-surface);
    stroke: currentColor;
    stroke-width: 3;
  }

  circle.usado {
    fill: currentColor;
  }

  text {
    fill: var(--color-surface);
  }
}

.aviso-cerrable {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;

  .cerrar {
    border: 0;
    background: none;
    color: inherit;
    cursor: pointer;
  }
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  margin: -1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}

/* ---------------------------------------------------------------- páginas públicas */

.consulta-publica {
  min-height: 100vh;
  display: flex;
  justify-content: center;
  align-items: flex-start;
  padding: 2rem 1rem;
  background: var(--color-bg);
}

.tarjeta-publica {
  width: 100%;
  max-width: 28rem;

  h1 {
    margin: 0.25rem 0;
    font-size: 1.25rem;
  }

  p {
    margin: 0.15rem 0;
  }
}

.logo-publico {
  max-height: 5rem;
  max-width: 100%;
  object-fit: contain;
}

.pasos {
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
  margin: 1.25rem 0;
  padding: 0;
  list-style: none;

  li {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    color: var(--color-text-muted);
  }

  li.hecho {
    color: var(--color-text);
    font-weight: 600;
  }

  .paso-num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
    border-radius: 50%;
    background: var(--tint-neutral);
    font-size: 0.85rem;
    font-weight: 700;
  }

  li.hecho .paso-num {
    background: var(--color-primary);
    color: #fff;
  }
}

.dato-publico {
  margin-top: 0.75rem;
  padding-top: 0.75rem;
  border-top: 1px solid var(--color-border);
  font-size: 0.9rem;

  p {
    margin: 0.2rem 0;
  }
}

.galeria-publica {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(90px, 1fr));
  gap: 0.5rem;

  img {
    display: block;
    width: 100%;
    aspect-ratio: 1;
    object-fit: cover;
    border: 1px solid var(--color-border);
    border-radius: 8px;
  }
}

.clausulas-publicas {
  font-size: 0.78rem;
  color: var(--color-text-muted);

  summary {
    font-weight: 600;
    cursor: pointer;
  }

  ul {
    margin: 0.5rem 0 0;
    padding-left: 1rem;
  }
}

.venta {
  background: var(--color-surface);
}

.venta-ancho {
  max-width: 72rem;
  margin: 0 auto;
  padding: 0 1.25rem;
}

.venta-hero {
  background: var(--banda);
  color: #fff;
  padding-bottom: 3.5rem;
}

.venta-nav {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  padding-top: 1rem;
  padding-bottom: 1rem;
}

.venta-marca {
  color: #fff;
  font-size: 1.15rem;
  font-weight: 700;
}

/* Gráficas del panel (shared/graficas.ts) */
app-grafica-lineas,
app-grafica-columnas,
app-grafica-barras {
  display: block;
  min-width: 0;
}

.grafica-lineas {
  position: relative;
  height: 220px;
  border-radius: 6px;
  touch-action: pan-y;
  cursor: crosshair;

  svg {
    display: block;
  }

  &:focus-visible {
    outline: 2px solid var(--color-primary);
    outline-offset: 2px;
  }

  .rejilla {
    stroke: var(--color-border);
    stroke-width: 1;

    &.base {
      stroke: var(--color-text-muted);
    }
  }

  .eje {
    fill: var(--color-text-muted);
    font-size: 11px;
  }

  .linea {
    fill: none;
    stroke-width: 2;
    stroke-linecap: round;
    stroke-linejoin: round;
  }

  .punto {
    stroke: var(--color-surface);
    stroke-width: 2;
  }

  .guia {
    stroke: var(--color-text-muted);
    stroke-width: 1;
  }
}

.grafica-columnas {
  position: relative;
  height: 170px;
  border-radius: 6px;
  touch-action: pan-y;

  svg {
    display: block;
  }

  &:focus-visible {
    outline: 2px solid var(--color-primary);
    outline-offset: 2px;
  }

  .rejilla {
    stroke: var(--color-border);
    stroke-width: 1;

    &.base {
      stroke: var(--color-text-muted);
    }
  }

  .eje {
    fill: var(--color-text-muted);
    font-size: 11px;
  }

  /* el día bajo el puntero, apenas marcado */
  .banda {
    fill: var(--color-surface-hover);
  }
}

/* en las columnas la clave es un cuadrito, no una rayita de línea */
.clave.cuadro {
  width: 10px;
  height: 10px;
  border-radius: 2px;
}

.grafica-globo {
  position: absolute;
  top: 6px;
  z-index: 2;
  margin-left: 12px;
  padding: 0.5rem 0.65rem;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: var(--color-surface);
  box-shadow: 0 4px 14px rgba(16, 24, 40, 0.16);
  font-size: 0.8rem;
  white-space: nowrap;
  pointer-events: none;

  &.al-reves {
    margin-left: -12px;
    transform: translateX(-100%);
  }
}

.grafica-globo-fecha {
  margin-bottom: 0.25rem;
  color: var(--color-text-muted);
}

.grafica-globo-fila {
  display: flex;
  align-items: center;
  gap: 0.4rem;

  span:last-child {
    color: var(--color-text-muted);
  }
}

.clave {
  flex: none;
  display: inline-block;
  width: 12px;
  height: 2px;
  border-radius: 1px;
}

.grafica-leyenda {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem 1rem;
  margin: 0.5rem 0 0;
  padding: 0;
  list-style: none;
  font-size: 0.8rem;
  color: var(--color-text-muted);

  li {
    display: flex;
    align-items: center;
    gap: 0.4rem;
  }
}

.grafica-tabla {
  margin-top: 0.5rem;
  font-size: 0.8rem;

  summary {
    color: var(--color-text-muted);
    cursor: pointer;
  }

  .der {
    text-align: right;
    font-variant-numeric: tabular-nums;
  }
}

.grafica-tabla-marco {
  max-height: 240px;
  margin-top: 0.4rem;
  overflow: auto;
}

.grafica-barras {
  display: flex;
  flex-direction: column;
  gap: 0.7rem;
  margin: 0;
  padding: 0;
  list-style: none;

  li:hover .grafica-barra {
    filter: brightness(1.15);
  }
}

.grafica-barras-texto {
  display: flex;
  justify-content: space-between;
  gap: 0.75rem;
  margin-bottom: 0.2rem;
  font-size: 0.85rem;

  .nombre {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  strong {
    flex: none;
    font-variant-numeric: tabular-nums;
  }
}

.grafica-barras-pista {
  height: 10px;
}

.grafica-barra {
  min-width: 2px;
  height: 100%;
  border-radius: 0 4px 4px 0;
  background: var(--serie-1);
}

/* barra con una parte encima (recibidas y, sobre ellas, las entregadas) */
.grafica-barras-pista.con-parte {
  position: relative;

  .grafica-barra:not(.grafica-barra-parte) {
    opacity: 0.35;
  }
}

.grafica-barra-parte {
  position: absolute;
  inset: 0 auto 0 0;
  background: var(--serie-2);
}

.grafica-barras-parte {
  margin-left: 0.2rem;
  color: var(--color-text-muted);
  font-weight: 500;
}

.grafica-leyenda {
  display: flex;
  flex-wrap: wrap;
  gap: 0.9rem;
  margin: 0 0 0.6rem;
  font-size: 0.8rem;
  color: var(--color-text-muted);

  span::before {
    content: '';
    display: inline-block;
    width: 0.7rem;
    height: 0.7rem;
    margin-right: 0.3rem;
    border-radius: 2px;
    vertical-align: -1px;
    background: var(--serie-1);
    opacity: 0.35;
  }

  .parte::before {
    background: var(--serie-2);
    opacity: 1;
  }
}

/* Logo de RepaPOS (componente app-logo) */
.app-logo {
  --logo-tinta: #111827;
  --logo-naranja: #ea580c;
  --logo-lema: #64748b;
  display: inline-flex;
  align-items: center;
  gap: 0.55rem;
  text-align: left;
  line-height: 1.1;
  color: var(--logo-tinta);

  .tinta {
    stroke: var(--logo-tinta);
  }

  .naranja {
    stroke: var(--logo-naranja);
  }
}

:root[data-theme='dark'] .app-logo,
.app-logo.sobre-oscuro {
  --logo-tinta: #ffffff;
  --logo-naranja: #fb923c;
  --logo-lema: #cbd5e1;
}

.app-logo-icono {
  flex: none;
  width: auto;
  height: 3rem;
}

.app-logo-nombre {
  display: block;
  font-size: 1.875rem;
  font-weight: 800;
  letter-spacing: -0.03em;
}

.app-logo-pos {
  color: var(--logo-naranja);
}

.app-logo-lema {
  display: block;
  margin-top: 0.15rem;
  font-size: 0.75rem;
  font-weight: 500;
  color: var(--logo-lema);
}

.app-logo-sm {
  .app-logo-icono {
    height: 2rem;
  }

  .app-logo-nombre {
    font-size: 1.25rem;
  }

  .app-logo-lema {
    font-size: 0.625rem;
  }
}

.app-logo-lg {
  .app-logo-icono {
    height: 4rem;
  }

  .app-logo-nombre {
    font-size: 2.25rem;
  }

  .app-logo-lema {
    font-size: 0.8rem;
  }
}

.venta-enlaces {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.9rem;
  font-size: 0.9rem;

  a:not(.btn) {
    color: #c9cbe8;
  }

  a:not(.btn):hover {
    color: #fff;
  }
}

.venta-portada {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 2.5rem;
  align-items: center;
  padding-top: 2.5rem;

  h1 {
    font-size: 2.3rem;
    font-weight: 800;
    line-height: 1.15;
  }
}

.venta-sub {
  margin: 1.1rem 0 1.75rem;
  font-size: 1.1rem;
  color: #c9cbe8;
}

.venta-nota {
  margin-top: 0.75rem;
  font-size: 0.85rem;
  color: #c9cbe8;
}

.venta-muestra {
  padding: 1rem;
  color: var(--color-text);
  font-size: 0.85rem;

  td {
    padding: 0.4rem 0.25rem;
  }

  tr:hover {
    background: none;
  }
}

.venta-seccion {
  padding-top: 3.5rem;
  padding-bottom: 3.5rem;

  h2 {
    font-size: 1.9rem;
    text-align: center;
  }
}

.venta-centro {
  text-align: center;
}

.venta-funciones {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
  gap: 1.25rem;
  margin-top: 2rem;

  h3 {
    margin: 0.6rem 0 0;
    font-size: 1rem;
  }
}

.venta-icono {
  font-size: 1.8rem;
}

.venta-franja {
  background: var(--color-bg);
}

.venta-precios {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 1.25rem;
  max-width: 48rem;
  margin: 2rem auto 0;

  .destacado {
    border: 2px solid var(--color-primary);
  }
}

.venta-lista {
  margin: 1rem 0;
  padding: 0;
  list-style: none;
  font-size: 0.9rem;
  line-height: 1.8;
}

.venta-preguntas {
  max-width: 48rem;
  margin: 0 auto;
  padding-left: 1.25rem;
  padding-right: 1.25rem;

  details {
    margin-bottom: 0.75rem;
  }

  summary {
    font-weight: 600;
    cursor: pointer;
  }

  .venta-centro {
    margin-top: 2rem;
  }
}

.venta-pie {
  padding: 1.25rem 0;
  background: var(--banda);
  color: #c9cbe8;
  font-size: 0.85rem;

  a {
    color: inherit;
  }
}

@media (max-width: 900px) {
  .rejilla-2,
  .rejilla-3,
  .rejilla-4,
  .rejilla-1-2,
  .rejilla-3-1,
  .rejilla-2-3,
  .rejilla-venta,
  .venta-portada {
    grid-template-columns: minmax(0, 1fr);
  }

  .doble,
  .triple {
    grid-column: auto;
  }

  .revision-vista {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .venta-portada h1 {
    font-size: 1.8rem;
  }
}

/* ---- celular ---- */
@media (max-width: 640px) {
  /* filtros en dos columnas, la búsqueda a lo ancho */
  .filtros {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: end;
    gap: 0.5rem 0.6rem;
    padding: 0.65rem 0.75rem;

    .form-field {
      min-width: 0;
    }

    input:not([type='checkbox']):not([type='radio']),
    select {
      width: 100%;
      min-width: 0;
    }

    .form-field:has(input[type='search']),
    .form-field:has(input[type='text']) {
      grid-column: 1 / -1;
    }
  }

  .encabezado {
    flex-wrap: wrap;
    gap: 0.5rem;

    h1 {
      font-size: 1.35rem;
    }
  }

  .barra-resumen {
    gap: 0.25rem 0.9rem;
    font-size: 0.8rem;
  }

  .filtros .check-linea {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    justify-self: start;
    align-self: center;
    text-align: left;
  }

  /* botones extra de los filtros (como buscar el teléfono conectado) a lo ancho */
  .filtros > :not(.form-field):not(.btn):not(.check-linea) {
    grid-column: 1 / -1;

    .btn {
      width: 100%;
      justify-content: center;
    }
  }

  /* tablas marcadas con tablaTarjetas: cada renglón es una tarjeta "etiqueta: valor" */
  .tabla-scroll table.tabla-tarjetas,
  .tabla-tarjetas {
    display: block;
    width: 100%;
    min-width: 0;
  }

  .tabla-tarjetas {
    thead {
      display: none;
    }

    /* un dato vacío no ocupa renglón en la tarjeta */
    td[data-vacia] {
      display: none !important;
    }

    /* botones de acción del tamaño del dedo */
    .icono-btn {
      min-width: 2.25rem;
      min-height: 2.25rem;
    }

    tbody,
    tfoot {
      display: block;
    }

    tr {
      display: block;
      margin: 0.5rem;
      padding: 0.35rem 0.7rem;
      border: 1px solid var(--color-border);
      border-radius: 10px;
      background: var(--color-surface);
    }

    tbody tr:hover {
      background: var(--color-surface);
    }

    td {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      /* la etiqueta a la izquierda; el valor (aunque sean varios datos) junto, a la derecha */
      justify-content: flex-end;
      gap: 0.2rem 0.45rem;
      padding: 0.3rem 0;
      border: 0;
      border-bottom: 1px dashed var(--color-border);
      text-align: right;
      white-space: normal;

      &:last-child {
        border-bottom: 0;
      }

      &::before {
        content: attr(data-label);
        flex: none;
        max-width: 45%;
        margin-right: auto;
        text-align: left;
        font-size: 0.72rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        color: var(--color-text-muted);
      }

      /* sin etiqueta (acciones, mensaje de "sin datos"): a lo ancho */
      &[data-label='']::before {
        display: none;
      }

      &[data-label=''] {
        justify-content: flex-end;
      }

      &[colspan] {
        display: block;
        text-align: center;
      }
    }
  }
}

@media print {
  .no-imprimir {
    display: none !important;
  }
}

// ---- refacciones de una reparación (ficha de la orden)
.form-refaccion {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  border-bottom: 1px solid var(--color-border);
}

.resultados.resultados-refaccion {
  left: 0;
  right: 0;
}

.consultas-cliente {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
}

// ---- detectar el teléfono conectado por USB (recepción de equipo)
.detectar-usb {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.75rem;

  .lista-usb {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    width: 100%;
  }
}

// ---- teléfono que ya vino al taller (garantía)
.aviso-garantia {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  margin-bottom: 0.75rem;
  padding: 0.6rem 0.85rem;
  border: 1px solid var(--color-warning, #f59e0b);
  border-radius: 8px;
  background: color-mix(in srgb, var(--color-warning, #f59e0b) 12%, transparent);
}

.d-bloque {
  display: block;
}

// ---- el conector USB no respondió
.aviso-conector {
  width: 100%;
  padding: 0.5rem 0.75rem;
  border: 1px solid var(--color-danger, #dc2626);
  border-radius: 8px;
  background: color-mix(in srgb, var(--color-danger, #dc2626) 8%, transparent);
  font-size: 0.85rem;

  ul {
    margin: 0.3rem 0 0;
    padding-left: 1.2rem;
  }
}

// ---- motivos frecuentes de "No quedó"
.motivos-rapidos {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  margin-bottom: 0.6rem;
}

.motivo-corto {
  display: block;
  max-width: 11rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* Ventana de confirmación (reemplaza confirm/alert del navegador) */
.dialogo-fondo {
  z-index: 100;
  align-items: center;
}
.modal-dialogo {
  max-width: 440px;
}
.dialogo-texto {
  white-space: pre-line;
  margin: 0;
}

/* Buscador de las listas desplegables (SelectBuscableService) */
.select-buscable {
  position: fixed;
  z-index: 1000;
  display: flex;
  flex-direction: column;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: var(--color-surface);
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.25);
  font-size: 0.9rem;
  overflow: hidden;

  input {
    margin: 0.4rem;
    padding: 0.4rem 0.55rem;
    border: 1px solid var(--color-border);
    border-radius: 6px;
    background: var(--color-surface-2);
    color: var(--color-text);
    font: inherit;
    outline: none;

    &:focus {
      border-color: var(--color-primary);
      box-shadow: 0 0 0 3px var(--color-focus-ring);
    }
  }
}

.select-buscable-lista {
  max-height: 18rem;
  overflow-y: auto;
  padding-bottom: 0.25rem;
}

.select-buscable-item {
  padding: 0.4rem 0.75rem;
  color: var(--color-text);
  cursor: pointer;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;

  &:hover {
    background: var(--color-surface-hover);
  }

  &.elegido {
    font-weight: 600;
  }

  &.marcado {
    background: var(--tint-primary);
  }

  &.deshabilitado {
    color: var(--color-text-muted);
    cursor: default;
  }
}

.select-buscable-vacio {
  padding: 0.5rem 0.75rem;
  color: var(--color-text-muted);
}

/* Vista previa de un mensaje de WhatsApp antes de enviarlo */
.modal-vista-wa {
  max-width: 32rem;
  width: 100%;
}

.burbuja-wa {
  max-height: 22rem;
  overflow-y: auto;
  padding: 0.6rem 0.8rem;
  border-radius: 8px 8px 8px 0;
  background: #dcf8c6;
  color: #111b21;
  font-size: 0.9rem;
  line-height: 1.4;
  white-space: normal;
  overflow-wrap: anywhere;
  box-shadow: 0 1px 1px rgba(0, 0, 0, 0.12);
}

:root[data-theme='dark'] .burbuja-wa {
  background: #005c4b;
  color: #e9edef;
}

/* firma de enterado del cliente (fondo blanco también en tema oscuro) */
.firma-cliente { display: block; max-width: 220px; max-height: 80px; background: #fff; border-radius: var(--radius); padding: 0.2rem; margin: 0.25rem 0; }

/* ---- Ajustes: pestañas de las secciones */
.pestanas-ajustes {
  display: flex;
  gap: 0.25rem;
  margin: 0.25rem 0 1.5rem;
  border-bottom: 1px solid var(--color-border);
  overflow-x: auto;
  scrollbar-width: thin;

  a {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.6rem 0.85rem;
    margin-bottom: -1px;
    border-bottom: 3px solid transparent;
    color: var(--color-text-muted);
    font-size: 0.9rem;
    font-weight: 600;
    white-space: nowrap;

    &:hover {
      color: var(--color-text);
      text-decoration: none;
    }

    &.activa {
      color: var(--tag-indigo-t);
      border-bottom-color: var(--color-primary);
    }
  }
}

/* segundo nivel de Ajustes: las pestañas del grupo elegido, como botones redondeados */
.subpestanas-ajustes {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin: -0.75rem 0 1.25rem;

  a {
    padding: 0.35rem 0.8rem;
    border-radius: 999px;
    border: 1px solid var(--color-border);
    color: var(--color-text-muted);
    font-size: 0.85rem;
    font-weight: 600;
    white-space: nowrap;

    &:hover {
      color: var(--color-text);
      text-decoration: none;
    }

    &.activa {
      background: var(--tint-primary);
      border-color: var(--color-primary);
      color: var(--tag-indigo-t);
    }
  }
}

/* dentro de Ajustes el título lo pone la pestaña: el h1 de cada sección baja de tamaño */
.ajustes-contenido > * > h1:first-child,
.ajustes-contenido > * > .encabezado h1,
.ajustes-contenido > * > .contenido > h1:first-child {
  font-size: 1.2rem;
}

.venta-whatsapp {
  color: #8ff0b4;
  font-weight: 700;
  white-space: nowrap;
}

/* Colores de los íconos (menú y donde se quiera dar color): trazo fuerte y fondo tenue */
.ic-indigo { --ic: #4a4fc4; --ic-fondo: #e7e8fa; }
.ic-azul { --ic: #2470c9; --ic-fondo: #e0ecfb; }
.ic-turquesa { --ic: #0e8a8a; --ic-fondo: #daf3f1; }
.ic-verde { --ic: #23874d; --ic-fondo: #dcf2e3; }
.ic-ambar { --ic: #b26a00; --ic-fondo: #fdefd0; }
.ic-naranja { --ic: #d0571f; --ic-fondo: #fde5d8; }
.ic-rojo { --ic: #c23a30; --ic-fondo: #fbe1de; }
.ic-rosa { --ic: #c13b7e; --ic-fondo: #fbe2ef; }
.ic-morado { --ic: #7c47c9; --ic-fondo: #eee5fb; }
.ic-gris { --ic: #5b6178; --ic-fondo: #e3e6ee; }

:root[data-theme='dark'] {
  .ic-indigo { --ic: #a5aaf7; --ic-fondo: rgba(165, 170, 247, 0.16); }
  .ic-azul { --ic: #8cbcf5; --ic-fondo: rgba(140, 188, 245, 0.15); }
  .ic-turquesa { --ic: #5fd3cc; --ic-fondo: rgba(95, 211, 204, 0.14); }
  .ic-verde { --ic: #6fd99b; --ic-fondo: rgba(111, 217, 155, 0.14); }
  .ic-ambar { --ic: #f2c15c; --ic-fondo: rgba(242, 193, 92, 0.15); }
  .ic-naranja { --ic: #f59b6b; --ic-fondo: rgba(245, 155, 107, 0.15); }
  .ic-rojo { --ic: #f5a199; --ic-fondo: rgba(245, 161, 153, 0.15); }
  .ic-rosa { --ic: #f19ac6; --ic-fondo: rgba(241, 154, 198, 0.15); }
  .ic-morado { --ic: #c3a3f5; --ic-fondo: rgba(195, 163, 245, 0.15); }
  .ic-gris { --ic: #b3b7cf; --ic-fondo: rgba(179, 183, 207, 0.12); }
}

/*
 * Cifras (Panel, Teléfonos…): una sola tarjeta con divisiones finas, sin tarjetas dentro.
 * Cada cifra lleva su etiqueta con el ícono en línea y en su color (.ic-*), la cifra y una nota;
 * la cifra se pinta verde o roja solo cuando importa. Pueden ser enlace.
 */
.cifras {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
  gap: 1px;
  padding: 0;
  overflow: hidden;
  background: var(--color-border);
  border: 1px solid var(--color-border);
  border-radius: var(--radius);
  box-shadow: none;
  transition: opacity 0.15s ease;
}

.cifra {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  min-width: 0;
  padding: 1rem 1.1rem;
  background: var(--color-surface);
  color: var(--color-text);
  text-decoration: none;

  strong {
    font-size: clamp(1.4rem, 2vw, 1.75rem);
    font-weight: 700;
    line-height: 1.15;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;

    &.listo {
      color: var(--color-success);
    }

    &.debe {
      color: var(--color-danger);
    }
  }

  small {
    font-size: 0.78rem;
    color: var(--color-text-muted);
  }
}

a.cifra {
  transition: background-color 0.15s ease;

  &:hover {
    background: var(--color-surface-hover);
    text-decoration: none;
  }

  &:active {
    background: var(--color-border);
  }

  &:focus-visible {
    outline-offset: -3px;
  }
}

.cifra-etiqueta {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  font-size: 0.82rem;
  font-weight: 600;
  color: var(--color-text-muted);

  app-icono {
    flex: none;
    font-size: 1.05rem;
    color: var(--ic);
  }
}

@media (prefers-reduced-motion: reduce) {
  .btn {
    transition: background-color 0.15s ease, border-color 0.15s ease;
  }

  .btn:active:not(:disabled) {
    transform: none;
  }
}


```

### `frontend/src/app/core/services/personalizacion.service.ts`

```ts
import { Injectable, inject, signal } from '@angular/core';
import { Observable, map, of, shareReplay, tap } from 'rxjs';
import { ApiService } from './api.service';

export type EstadoCampo = 'visible' | 'obligatorio' | 'oculto';
export type TipoExtra = 'texto' | 'numero' | 'si_no' | 'lista' | 'fecha';

export interface CampoExtra {
  clave?: string;
  etiqueta: string;
  tipo: TipoExtra;
  opciones: string[];
  obligatorio: boolean;
  en_pdf: boolean;
}

export interface Documento {
  color: string;
  titulo: string;
  encabezado: string;
  pie: string;
  papel: string;
  mostrar: Record<string, boolean>;
  diseno: string;
  letra: string;
  tamano: number;
  margen: string;
  logo_pos: string;
  logo_tam: string;
  clausulas: string;
  texto: string;
  etiquetas: Record<string, string>;
  bloques: string[];
}

export interface Formulario {
  campos: Record<string, EstadoCampo>;
  extras: CampoExtra[];
  /** Revisión SÍ/NO por tipo de equipo (celular, tablet, laptop, otro). */
  revisiones?: Record<string, { clave: string; texto: string }[]>;
  /** Partes del estado físico por tipo de equipo. */
  fisicos?: Record<string, { clave: string; texto: string }[]>;
  accesorios?: string[];
}

/** Colores de la aplicación que el taller cambió (clave => #rrggbb); lo que no viene queda de fábrica. */
export type Colores = Record<string, string>;

/** Qué variables de styles.scss pinta cada color que el taller puede cambiar. */
export const VARIABLES_COLOR: Record<string, string[]> = {
  banda: ['--banda'],
  primario: ['--color-primary', '--color-primary-dark', '--color-accent', '--tag-indigo-t'],
  fondo: ['--color-bg'],
  tarjetas: ['--color-surface', '--color-surface-2'],
  menu: ['--sidebar-bg'],
  texto: ['--color-text', '--sidebar-text'],
  texto_suave: ['--color-text-muted'],
  borde: ['--color-border', '--sidebar-border'],
  tabla_cabeza: ['--tabla-cabeza'],
  tabla_cabeza_texto: ['--tabla-cabeza-texto'],
  tabla_alterna: ['--tabla-alterna'],
  tabla_linea: ['--tabla-linea'],
  peligro: ['--color-danger'],
  exito: ['--color-success'],
};

export interface Personalizacion {
  documentos: Record<'orden' | 'consola' | 'venta', Documento>;
  formularios: { orden: Formulario; consola: Formulario };
  colores: Colores;
  opciones: {
    colores: Record<string, { nombre: string; fabrica: string }>;
    documentos: Record<string, { nombre: string; secciones: Record<string, string>; papeles: Record<string, string> }>;
    campos: Record<string, Record<string, { nombre: string; obligable: boolean }>>;
    tipos_extra: Record<TipoExtra, string>;
    letras: Record<string, string>;
    disenos: Record<string, string>;
    tipos_equipo: Record<string, string>;
    tamanos: Record<string, string>;
    margenes: Record<string, string>;
    logo_pos: Record<string, string>;
    logo_tam: Record<string, string>;
    bloques: Record<string, Record<string, string>>;
    etiquetas: Record<string, Record<string, string>>;
  };
}

/**
 * Cómo quiere el taller sus documentos y qué piden sus formularios.
 * Se pide una vez y la usan el formulario de reparaciones, la ficha, el comprobante y las consolas.
 */
@Injectable({ providedIn: 'root' })
export class PersonalizacionService {
  private readonly api = inject(ApiService);
  readonly datos = signal<Personalizacion | null>(null);
  private pedido: Observable<Personalizacion> | null = null;

  cargar(forzar = false): Observable<Personalizacion> {
    const ya = this.datos();
    if (ya && !forzar) return of(ya);
    if (!this.pedido || forzar) {
      this.pedido = this.api.get<Personalizacion>('personalizacion').pipe(
        tap((p) => {
          this.datos.set(p);
          this.aplicarColores(p.colores);
        }),
        shareReplay(1),
      );
    }
    return this.pedido;
  }

  guardar(p: Partial<Pick<Personalizacion, 'documentos' | 'formularios' | 'colores'>>): Observable<string> {
    return this.api.put<Personalizacion & { message: string }>('personalizacion', p).pipe(
      tap((r) => {
        this.datos.set(r);
        this.pedido = null;
        this.aplicarColores(r.colores);
      }),
      map((r) => r.message),
    );
  }

  /**
   * Pinta los colores del taller encima del tema claro (el oscuro se queda como está).
   * También sirve para la vista previa mientras se eligen.
   */
  aplicarColores(c: Colores | null | undefined): void {
    let estilo = document.getElementById('colores-taller');
    const reglas = Object.entries(c ?? {})
      .filter(([k, v]) => VARIABLES_COLOR[k] && /^#[0-9a-fA-F]{6}$/.test(v))
      .flatMap(([k, v]) => VARIABLES_COLOR[k].map((nombre) => `${nombre}: ${v};`));
    const css = reglas.length ? `:root:not([data-theme='dark']) { ${reglas.join(' ')} }` : '';
    try {
      // para pintarlos desde el arranque la próxima vez (ver index.html)
      if (css) localStorage.setItem('taller_colores', css);
      else localStorage.removeItem('taller_colores');
    } catch {
      // sin almacenamiento: se pintan al llegar del servidor
    }
    if (!css) {
      estilo?.remove();
      return;
    }
    if (!estilo) {
      estilo = document.createElement('style');
      estilo.id = 'colores-taller';
      document.head.appendChild(estilo);
    }
    estilo.textContent = css;
  }

  /** Estado de un campo de un formulario (visible si todavía no carga). */
  estado(form: 'orden' | 'consola', campo: string): EstadoCampo {
    return this.datos()?.formularios[form].campos[campo] ?? 'visible';
  }

  ve(form: 'orden' | 'consola', campo: string): boolean {
    return this.estado(form, campo) !== 'oculto';
  }

  pide(form: 'orden' | 'consola', campo: string): boolean {
    return this.estado(form, campo) === 'obligatorio';
  }

  extras(form: 'orden' | 'consola'): CampoExtra[] {
    return this.datos()?.formularios[form].extras ?? [];
  }

  /** Lo que falta de los campos propios obligatorios (para avisar antes de mandar). */
  faltanExtras(form: 'orden' | 'consola', valores: Record<string, unknown>): string[] {
    return this.extras(form)
      .filter((e) => e.obligatorio && (valores[e.clave!] === undefined || valores[e.clave!] === null || valores[e.clave!] === ''))
      .map((e) => `Falta: ${e.etiqueta}.`);
  }

  /** Valor para mostrar (Sí/No, fecha dd/mm/aaaa). */
  static mostrar(e: CampoExtra, v: unknown): string {
    if (v === undefined || v === null || v === '') return '';
    if (e.tipo === 'si_no') return v ? 'Sí' : 'No';
    if (e.tipo === 'fecha' && typeof v === 'string') {
      const [a, m, d] = v.split('-');
      return d ? `${d}/${m}/${a}` : v;
    }
    return String(v);
  }
}

```

### `frontend/src/app/core/services/tema.service.ts`

```ts
import { Injectable, effect, signal } from '@angular/core';

export type Tema = 'claro' | 'oscuro';

const TEMA_KEY = 'taller_tema';

@Injectable({ providedIn: 'root' })
export class TemaService {
  readonly tema = signal<Tema>(this.leerTemaGuardado());

  constructor() {
    effect(() => {
      const tema = this.tema();
      document.documentElement.setAttribute('data-theme', tema === 'oscuro' ? 'dark' : 'light');
      try {
        localStorage.setItem(TEMA_KEY, tema);
      } catch {
        // Sin almacenamiento disponible: el tema solo dura la sesión actual.
      }
    });
  }

  alternar(): void {
    this.tema.update((t) => (t === 'oscuro' ? 'claro' : 'oscuro'));
  }

  private leerTemaGuardado(): Tema {
    try {
      return localStorage.getItem(TEMA_KEY) === 'oscuro' ? 'oscuro' : 'claro';
    } catch {
      return 'claro';
    }
  }
}

```

### `frontend/src/app/features/publico/inicio.scss`

```scss
/* Hallmark · shape: Narrative Workflow (draw 6cac2e) · genre: modern-minimal · theme: Coral (deal 1/3, seed point-sale-saas-cell-94c2·827ed016·2026-12-17·r0) · redesign: full
 * hero: Banner · nav: floating pill · footer: mast (swap: index columns is for a sitemap hub) · imagery: screenshots 5 (puppeteer, cuenta de prueba local) · signature: el trabajo del taller en cuatro etapas, cada una con su pantalla real y el aviso de WhatsApp sellado «Listo»
 * axes: light/grotesk-sans/warm · posture: restrained · contrast: pass · fold: pass · v2.0.0 */
/* Hallmark · pre-emit critique: P4 H4 E4 S4 R4 V4 · weakest: P, «sin cuaderno» es la idea; la portada la sostiene el Panel real, no un adorno */
/* Hallmark · dismissed 48 · las variables del tema están en :host, la raíz de esta página en Angular; en :root pisarían las de la app */
/* Hallmark · dropped «Hecho por un taller, para talleres», la rejilla de 8 funciones con emojis y la tabla dibujada · 30a y 84: ahora hablan las capturas */

@import url('https://api.fontshare.com/v2/css?f[]=general-sans@400,500,600&display=swap');

/* el tema vive solo en esta página: no toca las variables de la app */
:host {
  --space-xs: 8px; --space-sm: 12px; --space-md: 16px; --space-lg: 24px; --space-xl: 40px; --space-2xl: 64px; --space-3xl: 96px;
  --text-xs: 0.8125rem; --text-sm: 0.875rem; --text-md: 1rem; --text-lg: 1.25rem;
  --text-display: clamp(2.75rem, 5vw + 1rem, 5.25rem);
  --text-section: clamp(2rem, 2.5vw + 1rem, 3.5rem);
  --text-title: clamp(1.25rem, 0.75vw + 0.875rem, 1.625rem);
  --text-lead: clamp(1.125rem, 0.35vw + 1rem, 1.375rem);
  --ease-out: cubic-bezier(0.16, 1, 0.3, 1);
  --dur-micro: 120ms; --dur-short: 220ms;
  --container: 1440px; --gutter: 64px; --gap-columns: 32px; --section-gap: 144px;
  --color-paper: oklch(97% 0.006 55); --color-paper-2: oklch(94.5% 0.007 55);
  --color-ink: oklch(21% 0.012 38); --color-muted: oklch(47% 0.013 45);
  --color-rule: oklch(87% 0.009 55); --color-rule-2: oklch(81% 0.011 55);
  --color-accent-2: oklch(54% 0.165 29); --color-focus: oklch(54% 0.17 30);
  --color-cotton: oklch(98.8% 0.0045 80); --color-desk: oklch(94.3% 0.008 64); --color-print: oklch(23% 0.012 38);
  --color-board: oklch(22% 0.011 40); --color-board-type: oklch(96.5% 0.006 70); --color-board-muted: oklch(78% 0.01 60);
  --color-paid: oklch(55.5% 0.15 33);
  --tex-cotton: url('/inicio/cotton.svg'); --tex-desk: url('/inicio/felt.svg');
  --shade: 32% 0.03 50; --lit: 100% 0.005 80; --deep: 7% 0.01 40;
  --font-display: 'General Sans', ui-sans-serif, system-ui, sans-serif; --font-body: var(--font-display);
  --radius-card: 8px; --radius-stock: 8px;
  --edge-stock: inset 0 1px 0 oklch(var(--lit) / 0.9), inset 0 -1px 0 oklch(var(--shade) / 0.07), 0 0 0 0.5px oklch(var(--shade) / 0.22), 0 1px 0 oklch(var(--shade) / 0.12);
  --cast-stock: 6px 5px 10px -6px oklch(var(--shade) / 0.3);
  --cast-stock-lift: 12px 10px 18px -8px oklch(var(--shade) / 0.3);
  --cast-deep: 10px 12px 24px -10px oklch(var(--deep) / 0.6);
  --tracking-display: -0.03em; --display-weight: 600;

  display: block;
  color-scheme: light;
  background: var(--color-paper);
  color: var(--color-ink);
  font-family: var(--font-body);
  font-size: var(--text-md);
  line-height: 1.55;
}

.pagina {
  min-height: 100dvh;
}

::selection {
  background: color-mix(in oklab, var(--color-paid) 22%, transparent);
}

h1,
h2 {
  margin: 0;
  font-family: var(--font-display);
  font-weight: var(--display-weight);
  letter-spacing: var(--tracking-display);
  line-height: 1.05;
  overflow-wrap: break-word;
  min-width: 0;
  text-wrap: balance;
  color: var(--color-ink);
}

p {
  margin: 0;
  text-wrap: pretty;
}

a {
  color: inherit;
  text-decoration-thickness: 1px;
  text-underline-offset: 0.16em;
}

a:hover {
  text-decoration-color: var(--color-accent-2);
}

:focus-visible {
  outline: 2px solid var(--color-focus);
  outline-offset: 2px;
}

.contenedor {
  width: 100%;
  max-width: var(--container);
  margin-inline: auto;
  padding-inline: var(--gutter);
}

.visualmente-oculto {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}

/* ---- botones: tarjetas prensadas, nunca pastillas */
.boton {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 48px;
  padding: 0 var(--space-lg);
  border-radius: var(--radius-stock);
  font-weight: 500;
  white-space: nowrap;
  text-decoration: none;
  transition: transform var(--dur-short) var(--ease-out), box-shadow var(--dur-short) var(--ease-out);

  &:hover {
    transform: translateY(-1px);
    text-decoration: none;
  }

  &:active {
    transform: translateY(1px);
  }
}

.boton-tinta {
  background: var(--color-board);
  color: var(--color-board-type);
  text-shadow: 0 -0.75px 0 var(--color-ink);
  box-shadow: var(--cast-stock);

  &:hover {
    box-shadow: var(--cast-stock-lift);
  }
}

.boton-papel {
  background-color: var(--color-cotton);
  background-image: var(--tex-cotton);
  color: var(--color-print);
  text-shadow: 0.5px 0.75px 0 var(--color-cotton);
  box-shadow: var(--edge-stock), var(--cast-deep);
}

.enlace {
  font-weight: 500;
  text-decoration: underline;
  text-decoration-color: var(--color-rule-2);
}

/* ---- barra flotante */
.barra {
  position: sticky;
  top: var(--space-md);
  z-index: 300;
  padding-inline: var(--space-md);
}

.barra-pastilla {
  display: flex;
  align-items: center;
  gap: var(--space-lg);
  max-width: 1100px;
  min-height: 60px;
  margin: var(--space-md) auto 0;
  padding: 0 var(--space-xs) 0 var(--space-lg);
  border-radius: 14px;
  background-color: var(--color-cotton);
  background-image: var(--tex-cotton);
  box-shadow: var(--edge-stock), var(--cast-stock);
}

.barra-marca {
  display: inline-flex;
  text-decoration: none;
}

.barra-enlaces {
  display: flex;
  gap: var(--space-lg);
  margin-inline: auto;
  font-size: var(--text-sm);
  font-weight: 500;

  a {
    color: var(--color-muted);
    text-decoration: none;
    white-space: nowrap;

    &:hover {
      color: var(--color-ink);
    }
  }
}

.barra-acciones {
  display: flex;
  align-items: center;
  gap: var(--space-md);
  font-size: var(--text-sm);

  .boton {
    min-height: 44px;
  }
}

.enlace-entrar {
  font-weight: 500;
  text-decoration: none;
  white-space: nowrap;
}

/* ---- portada (Banner): la frase a la izquierda, el Panel real sobre el escritorio */
.escritorio {
  background-color: var(--color-desk);
  background-image: radial-gradient(90% 120% at 0% 30%, var(--color-cotton), transparent 62%), var(--tex-desk);
}

.portada {
  margin-top: calc(-60px - var(--space-md) * 2);
  padding: calc(60px + var(--space-md) * 2 + var(--space-2xl)) 0 var(--space-2xl);
  overflow: clip;
}

.portada-rejilla {
  display: grid;
  grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
  align-items: center;
  gap: var(--space-2xl);
}

.portada-texto {
  display: flex;
  flex-direction: column;
  gap: var(--space-lg);

  h1 {
    font-size: var(--text-display);
    max-width: 11ch;
  }
}

.entrada {
  max-width: 34ch;
  font-size: var(--text-lead);
  line-height: 1.45;
  color: var(--color-print);
}

.portada-acciones {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-sm);
}

.nota {
  font-size: var(--text-sm);
  color: var(--color-muted);
}

/* una pantalla real como hoja de algodón: canto iluminado arriba e izquierda, sombra hacia la derecha */
.hoja {
  position: relative;
  margin: 0;
  overflow: hidden;
  border-radius: var(--radius-card);
  background: var(--color-cotton);
  box-shadow: var(--edge-stock), var(--cast-stock);

  img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: top left;
  }

  &::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: inherit;
    outline: 1px solid oklch(var(--shade) / 0.08);
    outline-offset: -1px;
    pointer-events: none;
  }
}

/* el Panel sin el saludo: de "Listos para entregar" a lo cobrado (la captura ya viene recortada) */
.hoja-portada {
  aspect-ratio: 1192 / 584;
  margin-right: calc(var(--gutter) * -1);
}

/* ---- las cuatro etapas */
.etapas {
  padding-block: var(--section-gap) 0;

  ol {
    margin: 0;
    padding: 0;
    list-style: none;
  }
}

.etapa {
  display: grid;
  grid-template-columns: minmax(0, 4fr) minmax(0, 8fr);
  align-items: start;
  gap: var(--space-2xl);
  padding-block: var(--space-2xl);
  border-top: 1px solid var(--color-rule);

  &:first-child {
    border-top: 0;
    padding-top: 0;
  }

  .hoja {
    aspect-ratio: 16 / 10;
  }

  .hoja-ancha {
    aspect-ratio: 16 / 11;
  }

  .hoja-natural {
    aspect-ratio: 1192 / 408;
  }
}

.etapa-texto {
  position: sticky;
  top: 120px;
  display: flex;
  flex-direction: column;
  gap: var(--space-md);

  h2 {
    font-size: var(--text-title);
    letter-spacing: -0.02em;
  }

  p {
    max-width: 38ch;
    color: var(--color-muted);
  }
}

/* etapa 3: el mensaje de WhatsApp como tarjeta de algodón, con el sello "Listo" prensado en coral */
.etapa-aviso {
  align-items: center;
}

.tarjeta-mensaje {
  position: relative;
  justify-self: center;
  width: min(100%, 460px);
  padding: var(--space-xl);
  border-radius: var(--radius-stock);
  background-color: var(--color-cotton);
  background-image: linear-gradient(100deg, var(--color-cotton), transparent 45%), var(--tex-cotton);
  color: var(--color-print);
  box-shadow: var(--edge-stock), var(--cast-stock-lift);
  transform: rotate(-1.2deg);
}

.mensaje-para {
  margin-bottom: var(--space-md);
  padding-bottom: var(--space-sm);
  border-bottom: 1px solid var(--color-rule);
  font-size: var(--text-sm);
  color: var(--color-muted);
}

.mensaje-texto {
  font-size: var(--text-lg);
  line-height: 1.5;

  b {
    font-weight: 600;
  }
}

.sello {
  position: absolute;
  right: var(--space-xl);
  bottom: var(--space-lg);
  font-size: 2.25rem;
  font-weight: 600;
  letter-spacing: -0.02em;
  color: var(--color-paid);
  opacity: 0.88;
  transform: rotate(-8deg);
  text-shadow: 0.5px 0.5px 0 oklch(var(--shade) / 0.25), -0.5px -0.5px 0 oklch(var(--lit) / 0.6);
}

/* ---- celular */
.celular {
  display: grid;
  grid-template-columns: minmax(0, 4fr) minmax(0, 6fr);
  align-items: center;
  gap: var(--space-3xl);
  padding-block: var(--section-gap);

  h2 {
    font-size: var(--text-section);
    max-width: 16ch;
  }
}

.hoja-celular {
  justify-self: end;
  width: min(100%, 340px);
  aspect-ratio: 390 / 700;
  border-radius: 20px;
}

.celular-texto {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: var(--space-lg);

  p {
    max-width: 46ch;
    font-size: var(--text-lead);
    line-height: 1.45;
    color: var(--color-muted);
  }
}

/* ---- el precio en el pizarrón: la cifra grande en papel, lo que paga en renglones */
.pizarron {
  padding-block: var(--space-3xl);
  background: var(--color-board);
  color: var(--color-board-type);
}

.pizarron-rejilla {
  display: grid;
  grid-template-columns: minmax(0, 7fr) minmax(0, 5fr);
  align-items: end;
  gap: var(--space-3xl);
}

.precio {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: var(--space-lg);
}

.precio-cifra {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: var(--space-sm);
  font-size: clamp(4.5rem, 9vw, 10rem);
  font-weight: 600;
  letter-spacing: -0.05em;
  line-height: 0.85;
}

.precio-unidad {
  font-size: var(--text-title);
  font-weight: 500;
  letter-spacing: 0;
  color: var(--color-board-muted);
}

.precio-anual {
  max-width: 40ch;
  color: var(--color-board-muted);
}

.precio-lista {
  margin: 0;
  padding: 0;
  list-style: none;
  border-top: 1px solid oklch(var(--lit) / 0.18);

  li {
    padding-block: var(--space-md);
    border-bottom: 1px solid oklch(var(--lit) / 0.18);
    font-size: var(--text-lg);
  }
}

/* ---- preguntas en renglones */
.preguntas {
  display: grid;
  grid-template-columns: minmax(0, 4fr) minmax(0, 8fr);
  gap: var(--space-2xl);
  padding-block: var(--section-gap);

  h2 {
    font-size: var(--text-section);
  }
}

.preguntas-lista {
  border-top: 1px solid var(--color-rule-2);

  details {
    border-bottom: 1px solid var(--color-rule-2);
  }

  summary {
    padding-block: var(--space-lg);
    font-size: var(--text-lg);
    font-weight: 500;
    cursor: pointer;
    list-style-position: outside;

    &:hover {
      color: var(--color-accent-2);
    }
  }

  p {
    max-width: 62ch;
    padding-bottom: var(--space-lg);
    color: var(--color-muted);
  }
}

/* ---- cierre */
.cierre {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-xl);
  padding-block: var(--space-3xl);
  border-top: 1px solid var(--color-rule);

  h2 {
    font-size: var(--text-section);
    max-width: 18ch;
  }
}

/* ---- pie: la marca grande sobre los enlaces */
.pie {
  padding-block: var(--space-3xl) var(--space-xl);
  background: var(--color-paper-2);
}

.pie-marca {
  font-family: var(--font-display);
  font-size: clamp(3.5rem, 12vw, 11rem);
  font-weight: 600;
  letter-spacing: -0.05em;
  line-height: 0.9;
  color: var(--color-ink);
}

.pie-enlaces {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-sm) var(--space-xl);
  margin-top: var(--space-xl);
  padding-top: var(--space-lg);
  border-top: 1px solid var(--color-rule-2);
  font-size: var(--text-sm);

  a {
    font-weight: 500;
    text-decoration: none;

    &:hover {
      text-decoration: underline;
    }
  }
}

.pie-anio {
  margin-left: auto;
  color: var(--color-muted);
}

/* ---- pantallas medianas y celular */
@media (max-width: 60rem) {
  :host {
    --gutter: 24px;
    --section-gap: 96px;
  }

  .barra-enlaces {
    display: none;
  }

  .barra-pastilla {
    justify-content: space-between;
  }

  .portada-rejilla,
  .etapa,
  .celular,
  .pizarron-rejilla,
  .preguntas {
    grid-template-columns: minmax(0, 1fr);
    gap: var(--space-xl);
  }

  .hoja-portada {
    margin-right: 0;
  }

  .etapa-texto {
    position: static;
  }

  .hoja-celular {
    justify-self: center;
    order: 2;
  }
}

@media (max-width: 40rem) {
  :host {
    --gutter: 16px;
    --section-gap: 72px;
  }

  .enlace-entrar {
    display: none;
  }

  .hoja-portada {
    aspect-ratio: 1192 / 700;
  }

  .tarjeta-mensaje {
    padding: var(--space-lg);
    transform: none;
  }

  .pie-anio {
    margin-left: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .boton {
    transition: none;

    &:hover,
    &:active {
      transform: none;
    }
  }
}

```

