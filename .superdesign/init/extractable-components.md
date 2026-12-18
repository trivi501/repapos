# Extractable components

## Shell
- Source: `frontend/src/app/layout/shell/shell.html`
- Category: layout
- Description: App shell, left sidebar menu by permission, top bar with branch, theme toggle and user menu
- Extractable props: activeItem (string, default: "panel")
- Hardcoded: logo, menu labels, icons

## LandingNav
- Source: `frontend/src/app/features/publico/inicio.html`
- Category: layout
- Description: Floating pill nav: logo, Cómo funciona, Precio, Consultar reparación, Entrar, Probar gratis
- Extractable props: none

## LandingFooter
- Source: `frontend/src/app/features/publico/inicio.html`
- Category: layout
- Description: Footer mast with product name and links

## KpiTile
- Source: `frontend/src/app/features/dashboard/dashboard.html` (.cifra)
- Category: basic
- Description: Linked metric tile: icon label, big number, caption
- Extractable props: label, value, caption

## ChartCard
- Source: `frontend/src/app/features/dashboard/dashboard.html` (.panel-tarjeta)
- Category: basic
- Description: Card with title, subtitle, total and column/bar chart
- Extractable props: title, subtitle, total
