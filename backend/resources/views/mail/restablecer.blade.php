<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Restablece tu contraseña</title>
</head>
<body style="margin:0;padding:0;background:#eceef3;font-family:Arial,Helvetica,sans-serif;color:#2a2e47;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eceef3;padding:32px 12px;">
  <tr>
    <td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:12px;overflow:hidden;">
        <tr>
          <td style="background:#2b2f80;padding:22px 28px;color:#ffffff;font-size:22px;font-weight:bold;letter-spacing:0.5px;">
            {{ $producto }}
          </td>
        </tr>
        <tr>
          <td style="padding:28px;font-size:15px;line-height:1.55;">
            <p style="margin:0 0 14px;">Hola {{ $nombre }}:</p>
            <p style="margin:0 0 20px;">Recibimos una solicitud para restablecer la contraseña de tu cuenta. Da clic en el botón para poner una nueva:</p>
            <p style="margin:0 0 22px;text-align:center;">
              <a href="{{ $url }}" style="display:inline-block;background:#2b2f80;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 26px;border-radius:8px;">Poner contraseña nueva</a>
            </p>
            <p style="margin:0 0 14px;color:#61667b;font-size:13px;">El enlace vence en {{ $minutos }} minutos y solo sirve una vez.</p>
            <p style="margin:0 0 14px;color:#61667b;font-size:13px;">Si tú no lo pediste, ignora este correo: tu contraseña no cambia.</p>
            <p style="margin:18px 0 0;color:#61667b;font-size:12px;word-break:break-all;">Si el botón no funciona, copia esta dirección en tu navegador:<br><a href="{{ $url }}" style="color:#3b44b8;">{{ $url }}</a></p>
          </td>
        </tr>
      </table>
      <p style="margin:16px 0 0;color:#61667b;font-size:12px;">{{ $producto }} · Sistema para talleres de reparación</p>
    </td>
  </tr>
</table>
</body>
</html>
