# Pages

## / (Landing)
Entry: frontend/src/app/features/publico/inicio.ts
Dependencies:
- frontend/src/app/features/publico/inicio.html
- frontend/src/app/features/publico/inicio.scss
- frontend/src/app/shared/ui.ts (AppLogo, DineroPipe)
- frontend/src/app/core/services/api.service.ts
- assets: frontend/public/inicio/*.webp (panel, recibir, telefonos, resumen, telefonos-celular screenshots), cotton.svg, felt.svg

## /panel (Dashboard)
Entry: frontend/src/app/features/dashboard/dashboard.ts
Dependencies:
- frontend/src/app/features/dashboard/dashboard.html
- frontend/src/app/features/dashboard/dashboard.scss
- frontend/src/app/shared/graficas.ts
- frontend/src/app/shared/ui.ts
- frontend/src/app/shared/icono.ts
  - frontend/src/app/shared/iconos.ts
- frontend/src/app/core/services/auth.service.ts, api.service.ts, avisos.service.ts
- frontend/src/app/core/models/taller.model.ts
- layout: frontend/src/app/layout/shell/shell.html, shell.scss, shell.ts
