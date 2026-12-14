# Correo de RepaPOS ("¿Olvidaste tu contraseña?")

RepaPOS manda los correos por SMTP. No conviene montar un servidor de correo propio
(Postfix) en el VPS: las IP de VPS suelen estar en listas negras y los correos se van a spam.
Se usa un servicio de correo transaccional con plan gratis.

## 1. Crear la cuenta del servicio (recomendado: Brevo)

- **Brevo** (brevo.com): 300 correos al día gratis. SMTP `smtp-relay.brevo.com`, puerto 587.
- Otras opciones: Resend (3,000 al mes gratis, `smtp.resend.com`, usuario `resend`),
  Mailgun, Amazon SES (el más barato si un día mandas muchos).
- Gmail con "contraseña de aplicación" (`smtp.gmail.com`, 587) sirve para probar, pero el
  remitente sería tu Gmail y tiene límite diario; mejor un servicio con tu dominio.

En el servicio: agrega el dominio `repapos.tech` como remitente y genera la clave SMTP.

## 2. Registros DNS (en donde administras repapos.tech)

El servicio te da los valores exactos; son de este tipo:

| Tipo | Nombre | Para qué |
|------|--------|----------|
| TXT  | `@` | **SPF**: `v=spf1 include:<el del servicio> ~all` (si ya hay un SPF, agrega el `include:` al mismo; solo puede haber uno) |
| TXT o CNAME | el que te dé el servicio (p. ej. `brevo1._domainkey`) | **DKIM**: firma los correos |
| TXT  | `_dmarc` | **DMARC**: `v=DMARC1; p=none; rua=mailto:tu-correo` (después de unas semanas, `p=quarantine`) |

Espera a que el servicio marque el dominio como verificado.

## 3. Poner los datos en el servidor

```bash
ssh root@2.25.95.80
nano /var/www/repapos/backend/.env
```

```
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=<usuario SMTP del servicio>
MAIL_PASSWORD=<clave SMTP del servicio>
MAIL_FROM_ADDRESS="no-responder@repapos.tech"
MAIL_FROM_NAME="RepaPOS"
```

Revisa también que `FRONTEND_URL=https://repapos.tech` (el enlace del correo lleva ahí).
Luego:

```bash
bash /var/www/repapos/deploy/actualizar.sh   # baja el código nuevo y recarga la configuración (config:cache)
```

## 4. Probar

Entra a https://repapos.tech/login → "¿Olvidaste tu contraseña?" → escribe tu correo.
Si no llega, revisa `storage/logs/laravel.log` en el servidor.

## En local

Arranca Mailpit (`C:\laragon\bin\mailpit\...\mailpit.exe`) y en `backend/.env` pon
`MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`. Los correos se ven en
http://localhost:8025.

## Cómo funciona

- `POST /api/password/olvide` siempre responde lo mismo (no revela si el correo existe) y manda
  el correo después de responder. Límite: 5 por minuto por IP y un enlace por minuto por correo.
- `POST /api/password/restablecer` pone la contraseña nueva; el enlace vence en 60 minutos,
  sirve una sola vez y cierra las sesiones abiertas del usuario. Límite: 10 por minuto por IP.
