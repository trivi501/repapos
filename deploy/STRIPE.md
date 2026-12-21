# Cobrar la suscripción con Stripe

> Los pagos en pesos van por Mercado Pago (MERCADO-PAGO.md). Stripe queda para dólares; en pesos solo se usa si no hay clave de Mercado Pago.

El taller paga desde **Ajustes › Suscripción** y su plan se activa solo. La tarjeta se captura en la página de Stripe: RepaPOS nunca la ve.
Mientras falten las claves, la pantalla sigue mostrando el pago por WhatsApp.

Los precios salen de `VENTA_PRECIO_*` en el `.env`; no hay que crear productos en Stripe. Si cambias un precio, los cobros automáticos que ya existen siguen con el precio anterior.

## 1. Probar sin dinero real

1. Crea tu cuenta en https://dashboard.stripe.com y entra al modo de prueba.
2. **Métodos de pago:** activa tarjetas, OXXO y transferencias bancarias. Si falta uno, el botón «Pagar un año, sin renovación» marca error.
3. **Portal de clientes** (Configuración › Billing): permite cambiar la tarjeta, ver facturas y cancelar **al final del periodo**. Guarda la configuración aunque no cambies nada. No actives el cambio de plan.
4. **Webhook** (Desarrolladores › Webhooks): agrega `https://repapos.tech/api/stripe/webhook` con estos eventos:
   - `checkout.session.completed`
   - `checkout.session.async_payment_succeeded`
   - `invoice.paid`
   - `customer.subscription.updated`
   - `customer.subscription.deleted`
5. En `/var/www/repapos/backend/.env` pon la clave secreta (`sk_test_…`), el secreto del webhook (`whsec_…`) y el número de cuenta del taller con el que vas a probar:

   ```
   STRIPE_SECRET=
   STRIPE_WEBHOOK_SECRET=
   STRIPE_TALLER_PRUEBA=
   ```

   Con claves de prueba, solo ese taller ve los botones de pago. Usa un taller de prueba, no uno en cortesía.
6. `cd /var/www/repapos/backend && sudo -u repapos php artisan config:cache`
7. Paga con la tarjeta `4242 4242 4242 4242`, cualquier fecha futura y cualquier CVC. Debe decir «Recibimos tu pago».

## 2. Cobrar de verdad

1. Termina de activar tu cuenta en Stripe (datos fiscales y CLABE).
2. En modo real repite los pasos 2, 3 y 4: la configuración de prueba no se copia.
3. Cambia las dos claves del `.env` por las reales, vacía `STRIPE_TALLER_PRUEBA` y corre otra vez `config:cache`.
4. En Configuración › Billing › Suscripciones, pide que se **cancele la suscripción** si fallan todos los reintentos, y activa los correos de pago fallido.

Las claves van solo en el `.env` del servidor. No las mandes por chat ni las subas a GitHub.

## Lo que se hace a mano

- **Reembolsos y contracargos:** se resuelven en Stripe. El plan no se quita solo; suspende el taller desde Talleres si hace falta.
- **Suspender o dar cortesía a un taller con cobro automático:** cancela también su suscripción en Stripe o se le seguirá cobrando.

## Si alguien pagó y no se activó

En Stripe › Webhooks revisa los intentos fallidos. Un 400 es que `STRIPE_WEBHOOK_SECRET` no corresponde. Corrígelo y usa «Reenviar»: el mismo pago nunca se abona dos veces.
