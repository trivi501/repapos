package tech.repapos.app;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.os.CancellationSignal;
import android.os.ParcelFileDescriptor;
import android.print.PageRange;
import android.print.PrintAttributes;
import android.print.PrintDocumentAdapter;
import android.print.PrintDocumentInfo;
import android.print.PrintManager;
import android.text.TextUtils;
import android.widget.Toast;

import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.util.List;
import java.util.Locale;

/** Lo que usan la app nativa y la vista web: abrir enlaces en su app (WhatsApp…), y abrir, compartir o imprimir archivos. */
final class Sistema {

    private Sistema() {
    }

    static void aviso(Activity a, String texto) {
        Toast.makeText(a, texto, Toast.LENGTH_LONG).show();
    }

    /** No dio permiso para la cámara. Si ya no lo vuelve a preguntar, hay que darlo en los ajustes de Android. */
    static void sinCamara(Activity a) {
        if (a.shouldShowRequestPermissionRationale(android.Manifest.permission.CAMERA)) {
            aviso(a, "Sin permiso de la cámara no se puede usar.");
            return;
        }
        new AlertDialog.Builder(a).setTitle("Falta el permiso de la cámara")
                .setMessage("Para escanear y tomar fotos, entra a los ajustes de la app → Permisos → Cámara y elige Permitir.")
                .setPositiveButton("Abrir ajustes", (d, i) -> a.startActivity(new Intent(android.provider.Settings.ACTION_APPLICATION_DETAILS_SETTINGS,
                        Uri.fromParts("package", a.getPackageName(), null))))
                .setNegativeButton("Ahora no", null).show();
    }

    static void abrirFuera(Activity a, String url) {
        if (!TextUtils.isEmpty(url)) abrirFuera(a, Uri.parse(url));
    }

    /** WhatsApp, teléfono, correo, mapas y cualquier otra página se abren en su app. */
    static void abrirFuera(Activity a, Uri u) {
        String esquema = u.getScheme() == null ? "" : u.getScheme().toLowerCase(Locale.ROOT);
        String host = u.getHost() == null ? "" : u.getHost().toLowerCase(Locale.ROOT);

        if (host.equals("localhost") || host.equals("127.0.0.1")) {
            aviso(a, "El conector USB solo funciona en la computadora.");
            return;
        }
        if (esquema.equals("intent")) {
            try {
                Intent i = Intent.parseUri(u.toString(), Intent.URI_INTENT_SCHEME);
                i.addCategory(Intent.CATEGORY_BROWSABLE);
                i.setComponent(null);
                i.setSelector(null);
                try {
                    a.startActivity(i);
                } catch (ActivityNotFoundException e) {
                    String respaldo = i.getStringExtra("browser_fallback_url");
                    if (respaldo != null) abrirFuera(a, Uri.parse(respaldo));
                }
            } catch (Exception e) {
                aviso(a, "No se pudo abrir el enlace.");
            }
            return;
        }
        if (host.equals("wa.me") || host.equals("api.whatsapp.com") || host.equals("web.whatsapp.com") || host.equals("whatsapp.com") || host.equals("www.whatsapp.com")) {
            Uri wa = aWhatsApp(u, host);
            if (wa != null) {
                try {
                    a.startActivity(new Intent(Intent.ACTION_VIEW, wa).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK));
                    return;
                } catch (ActivityNotFoundException e) {
                    // sin WhatsApp instalado: se abre en el navegador
                }
            }
        }
        try {
            Intent i = new Intent(Intent.ACTION_VIEW, u).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            if (esquema.equals("http") || esquema.equals("https")) i.addCategory(Intent.CATEGORY_BROWSABLE);
            a.startActivity(i);
        } catch (ActivityNotFoundException e) {
            aviso(a, "No hay una app para abrir este enlace.");
        }
    }

    /** https://wa.me/52155...?text=Hola  →  whatsapp://send?phone=52155...&text=Hola (abre la app directo). */
    static Uri aWhatsApp(Uri u, String host) {
        String telefono = null;
        if (host.equals("wa.me")) {
            List<String> partes = u.getPathSegments();
            if (!partes.isEmpty()) telefono = partes.get(0);
        } else if (u.getPath() != null && u.getPath().startsWith("/send")) {
            telefono = u.getQueryParameter("phone");
        } else {
            return null;
        }
        Uri.Builder b = new Uri.Builder().scheme("whatsapp").authority("send");
        if (telefono != null) {
            telefono = telefono.replaceAll("\\D", "");
            if (!telefono.isEmpty()) b.appendQueryParameter("phone", telefono);
        }
        String texto = u.getQueryParameter("text");
        if (texto != null) b.appendQueryParameter("text", texto);
        return b.build();
    }

    /** Guarda bytes en la carpeta de archivos compartibles y ofrece imprimir, compartir o abrir. */
    static void guardarYOfrecer(Activity a, byte[] bytes, String nombre, String tipo) {
        try {
            File f = new File(Archivos.carpeta(a, Archivos.ARCHIVOS), nombre.replaceAll("[\\\\/:*?\"<>|]", "_"));
            try (OutputStream o = new FileOutputStream(f)) {
                o.write(bytes);
            }
            opcionesArchivo(a, f, tipo);
        } catch (Exception e) {
            aviso(a, "No se pudo guardar el archivo: " + e.getMessage());
        }
    }

    static void opcionesArchivo(Activity a, File f, String tipo) {
        Uri u = Archivos.uri(a, Archivos.ARCHIVOS, f.getName());
        boolean pdf = tipo.contains("pdf") || f.getName().toLowerCase(Locale.ROOT).endsWith(".pdf");
        String[] opciones = pdf ? new String[]{"🖨  Imprimir", "📤  Compartir (WhatsApp, correo…)", "📄  Abrir"}
                : new String[]{"📤  Compartir o guardar", "📄  Abrir"};
        new AlertDialog.Builder(a)
                .setTitle(f.getName())
                .setItems(opciones, (d, i) -> {
                    int opcion = pdf ? i : i + 1;
                    if (opcion == 0) {
                        PrintManager pm = (PrintManager) a.getSystemService(Activity.PRINT_SERVICE);
                        pm.print(f.getName(), new AdaptadorPdf(f), null);
                    } else if (opcion == 1) {
                        Intent s = new Intent(Intent.ACTION_SEND).setType(tipo).putExtra(Intent.EXTRA_STREAM, u);
                        s.setClipData(ClipData.newRawUri("", u));
                        s.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                        a.startActivity(Intent.createChooser(s, "Compartir " + f.getName()));
                    } else {
                        Intent v = new Intent(Intent.ACTION_VIEW).setDataAndType(u, tipo).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                        try {
                            a.startActivity(v);
                        } catch (ActivityNotFoundException e) {
                            aviso(a, "No hay una app para abrir este archivo. Usa Compartir.");
                        }
                    }
                })
                .show();
    }

    static void compartirTexto(Activity a, String titulo, String texto, String url) {
        String todo = TextUtils.isEmpty(texto) ? (url == null ? "" : url) : (TextUtils.isEmpty(url) ? texto : texto + "\n" + url);
        Intent s = new Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT, todo);
        if (!TextUtils.isEmpty(titulo)) s.putExtra(Intent.EXTRA_SUBJECT, titulo);
        a.startActivity(Intent.createChooser(s, "Compartir"));
    }

    /** Manda un PDF ya hecho a la impresora tal cual. */
    static class AdaptadorPdf extends PrintDocumentAdapter {
        private final File f;

        AdaptadorPdf(File f) {
            this.f = f;
        }

        @Override
        public void onLayout(PrintAttributes antes, PrintAttributes nuevos, CancellationSignal cancelar, LayoutResultCallback cb, Bundle extras) {
            if (cancelar.isCanceled()) {
                cb.onLayoutCancelled();
                return;
            }
            cb.onLayoutFinished(new PrintDocumentInfo.Builder(f.getName()).setContentType(PrintDocumentInfo.CONTENT_TYPE_DOCUMENT).build(), true);
        }

        @Override
        public void onWrite(PageRange[] paginas, ParcelFileDescriptor destino, CancellationSignal cancelar, WriteResultCallback cb) {
            try (InputStream in = new FileInputStream(f); OutputStream out = new FileOutputStream(destino.getFileDescriptor())) {
                byte[] buf = new byte[16384];
                int n;
                while ((n = in.read(buf)) > 0) out.write(buf, 0, n);
                cb.onWriteFinished(new PageRange[]{PageRange.ALL_PAGES});
            } catch (Exception e) {
                cb.onWriteFailed(e.getMessage());
            }
        }
    }
}
