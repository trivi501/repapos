# Cobrar la suscripción con Mercado Pago (pesos)

El taller paga desde **Ajustes › Suscripción** y su plan se activa solo:

- **Por mes o por año con tarjeta**, con cobro automático.
- **Un año en un solo pago**, con los medios que ofrezca Mercado Pago (tarjeta, OXXO, transferencia, saldo).

Sin `MERCADOPAGO_ACCESS_TOKEN` esto queda apagado. Con ella, los pesos van por Mercado Pago aunque también haya claves de Stripe;
Stripe solo se usaría para dólares (ver STRIPE.md). Los precios salen de `VENTA_PRECIO_*`; los cobros automáticos ya activos conservan el precio con el que se crearon.

## 1. Preparar la aplicación

1. Entra a https://www.mercadopago.com.mx/developers/panel/app con la cuenta donde quieres recibir el dinero y crea una aplicación. Mercado Pago pide tener **verificados tus datos personales** para usar suscripciones.
2. En la aplicación abre **Webhooks** y pon esta dirección, en modo de prueba y en modo productivo:

   `https://repapos.tech/api/mercadopago/aviso`

   Marca los eventos **Pagos** y **Planes y suscripciones**. La clave secreta que muestra no se usa: RepaPOS consulta cada pago con Mercado Pago antes de abonarlo.

## 2. Probar sin dinero real

Las dos partes deben ser cuentas de prueba: el **vendedor** (de quien es el token) y el **comprador** (quien paga). Si una es real sale "Una de las partes con la que intentas hacer el pago es de prueba".

1. En **Cuentas de prueba** ten un vendedor (seller) y un comprador (buyer), los dos de México.
2. En la aplicación abre **Credenciales de prueba** y copia el **Access Token** (no la Public Key ni el usuario `TESTUSER…`). Si las suscripciones lo rechazan, entra al panel con la cuenta del vendedor de prueba, crea ahí una aplicación y usa su Access Token de producción: esa cuenta es ficticia.
3. En una ventana de incógnito entra a mercadopago.com.mx con la cuenta del **comprador de prueba** y copia de su perfil el correo.
4. En `/var/www/repapos/backend/.env`:

   ```
   MERCADOPAGO_ACCESS_TOKEN=
   MERCADOPAGO_TALLER_PRUEBA=
   MERCADOPAGO_CORREO_PRUEBA=
   ```

   En `MERCADOPAGO_TALLER_PRUEBA` va el número de cuenta del taller de prueba (nunca uno en cortesía). **No lo dejes vacío mientras uses credenciales de prueba**: cualquier taller podría activar su plan con una tarjeta de prueba. En `MERCADOPAGO_CORREO_PRUEBA` va el correo del comprador de prueba.
5. `cd /var/www/repapos/backend && sudo -u repapos php artisan config:cache`
6. En **la misma ventana de incógnito**, con la sesión del comprador abierta, entra a RepaPOS con el taller de prueba y paga con una tarjeta de prueba, por ejemplo `5474 9254 3267 0366`, vencimiento `11/30`, CVV `123`, titular `APRO`. Con titular `FUND` se rechaza por fondos.

## 3. Cobrar de verdad

1. Cambia el Access Token por el de **producción**, vacía `MERCADOPAGO_TALLER_PRUEBA` y `MERCADOPAGO_CORREO_PRUEBA` y corre `config:cache`.
2. Antes, cancela el cobro automático de prueba desde la pantalla del taller de prueba.
3. Haz un pago real con otra cuenta (no puedes pagarte a ti mismo) y reembólsalo desde Mercado Pago.

El Access Token va solo en el `.env` del servidor. No lo mandes por chat ni lo subas a GitHub.

## Lo que se hace a mano

- **Reembolsos y contracargos:** el plan no se quita solo; suspende el taller desde Talleres si hace falta.
- **Suspender o dar cortesía a un taller con cobro automático:** cancela también su suscripción en Mercado Pago o se le seguirá cobrando.

## Si alguien pagó y no se activó

- Al volver de pagar se consulta solo. Si cerró la ventana antes, revisa en Webhooks los envíos fallidos y reenvíalos; un pago nunca se abona dos veces.
- "Pago rechazado" en un plan automático casi siempre es que el correo escrito no es el de la cuenta de Mercado Pago con la que pagó.
- Los errores quedan en `backend/storage/logs` como `Pago en línea: …`.
