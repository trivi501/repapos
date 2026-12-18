# RepaPOS — Design system

## Product context
RepaPOS is a web POS (SaaS) for small cell-phone repair & unlocking shops in Mexico. Spanish (es-MX) UI, everything in plain shop language. Users: shop owner and counter employees, on a desktop PC at the counter or on a phone.
JTBD: receive a device (model, fault, IMEI, unlock pattern, deposit), track its status (en taller, listo, no quedó, entregado), notify the customer by WhatsApp when ready, collect payments and balance the cash register. "Locatarios" are other shop owners in the plaza who bring phones in bulk and pay on account.

Key pages
- `/` public landing (sales page): floating pill nav, hero "Tu taller, sin cuaderno.", 4 workflow stages each with a real product screenshot, WhatsApp "Listo" message card, mobile section, dark price board (monthly/annual price, free trial days), FAQ, closing CTA, footer.
- `/panel` dashboard inside the app shell (left sidebar + top bar): greeting with date, period switch 7/30/90 días, "Listos para entregar" list, KPI tiles (teléfonos en taller, listos por entregar, reparaciones abiertas, por cobrar a locatarios), hero band "Cobrado en N días" with trend line and comparison %, chart cards (cobros y salidas columns, ventas de mostrador, teléfonos de locatarios, reparaciones de clientes, reparaciones por usuario bars, reparaciones abiertas por estado, por cobrar a locatarios). Every section is permission-gated, so the layout must still look good when only some sections appear.

## Hard constraints
- Light AND dark theme: every color is a CSS variable with a light value and a `[data-theme='dark']` value.
- Each workshop can override these colors at runtime: banda (hero band), primario, fondo, tarjetas, menu (sidebar), texto, texto_suave, borde, tabla_cabeza. Designs must be built on those variables (`--banda`, `--color-primary`, `--color-bg`, `--color-surface`, `--sidebar-bg`, `--color-text`, `--color-text-muted`, `--color-border`) so a custom palette still works.
- Money in MXN `$1,250.00`. Numbers tabular.
- No emoji as icons; icons are Tabler-style line icons (1.75 stroke).

## App tokens (current, "Etiqueta")
Light: bg #eceef3, surface #f9fafb, hover #e4e7ee, border #d9dce5, border-strong #c5c9d6, text #2a2e47, muted #61667b, primary #2b2f80, accent #3b44b8, danger #b4322a, success #1e7a45, warning #a86400, banda #363a7c (white text), sidebar #e6e9f0.
Dark: bg #0e1024, surface #161935, surface-2 #12142c, border #2a2e52, text #e7e9f5, muted #9a9fbd, primary #5960d8, accent #a5aaf7, danger #f28b82, success #5fd08e, warning #f2c15c, banda #1b1e45.
Status tags (bg/text): amarillo #fff1cc/#7a4e00, verde #dcf2e3/#17603a, rojo #fbe1de/#9b2c22, azul #e2ecfb/#1d4f8c, indigo #e9eaf8/#2b2f80, gris #eceef3/#4a5060.
Chart series: serie-1 #2a78d6 (dark #3987e5), serie-2 #eb6834.
Font: Archivo (sans). Radius 10px cards, 6px small. Shadows nearly flat (0 1px 0); floating menus 0 12px 32px rgba(26,29,59,.16). Sidebar 248px.

## Landing tokens (current, "Hallmark Coral")
Warm paper oklch(97% .006 55), paper-2 oklch(94.5% .007 55), ink oklch(21% .012 38), muted oklch(47% .013 45), rules oklch(87% .009 55), coral accent oklch(54% .165 29) / oklch(55.5% .15 33), dark board oklch(22% .011 40) with cream type.
Font: General Sans 400/500/600; display clamp(2.75rem, 5vw+1rem, 5.25rem), weight 600, tracking -0.03em. Container 1440px, gutter 64px, section gap 144px, radius 8px. Screenshots shown as paper "sheets" with a soft cast shadow.

## Motion
Restrained: 120–220ms ease-out (cubic-bezier(.16,1,.3,1)) on hover/press; period switch keeps old charts dimmed while loading. Respect prefers-reduced-motion.
