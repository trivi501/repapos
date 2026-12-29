package tech.repapos.app;

import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.os.Handler;
import android.os.Looper;
import android.util.LruCache;
import android.widget.ImageView;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/** Miniaturas de las fotos de las órdenes y de los productos: se bajan en otro hilo, reducidas, y quedan en memoria. */
final class Imagenes {

    private static final LruCache<String, Bitmap> CACHE = new LruCache<String, Bitmap>(24 * 1024 * 1024) {
        @Override
        protected int sizeOf(String k, Bitmap b) {
            return b.getByteCount();
        }
    };
    private static final ExecutorService HILOS = Executors.newFixedThreadPool(3);
    private static final Handler UI = new Handler(Looper.getMainLooper());

    private Imagenes() {
    }

    static void cargar(ImageView v, String url, int lado) {
        v.setTag(url);
        String clave = url + "@" + lado;   // la miniatura no sirve para la imagen grande
        Bitmap b = CACHE.get(clave);
        if (b != null) {
            v.setImageBitmap(b);
            return;
        }
        v.setImageDrawable(null);
        HILOS.execute(() -> {
            Bitmap r = bajar(url, lado);
            if (r == null) return;
            CACHE.put(clave, r);
            UI.post(() -> {
                if (url.equals(v.getTag())) v.setImageBitmap(r);
            });
        });
    }

    /** Cuadro con la imagen de un producto; null si no tiene. */
    static ImageView producto(App app, org.json.JSONObject p, int lado) {
        String url = Ui.s(p, "imagen_url");
        if (url.isEmpty()) return null;
        ImageView v = marco(app);
        cargar(v, PReparacion.urlFoto(url), Ui.dp(app, lado));
        return v;
    }

    /** Fondo blanco con borde: la imagen se ve completa, sin recortes. */
    static ImageView marco(App app) {
        ImageView v = new ImageView(app);
        v.setScaleType(ImageView.ScaleType.FIT_CENTER);
        v.setBackground(Ui.fondo(app, Ui.BLANCO, 8, Ui.BORDE));
        v.setClipToOutline(true);
        return v;
    }

    /** JPEG de máximo {lado} px: la imagen de un producto no necesita el tamaño de una foto. */
    static byte[] achicar(byte[] jpeg, int lado) {
        Bitmap b = reducida(jpeg, lado);
        if (b == null) return jpeg;
        float e = Math.min(1f, (float) lado / Math.max(b.getWidth(), b.getHeight()));
        if (e < 1f) b = Bitmap.createScaledBitmap(b, Math.max(1, Math.round(b.getWidth() * e)), Math.max(1, Math.round(b.getHeight() * e)), true);
        ByteArrayOutputStream s = new ByteArrayOutputStream();
        b.compress(Bitmap.CompressFormat.JPEG, 82, s);
        return s.toByteArray();
    }

    private static Bitmap bajar(String url, int lado) {
        HttpURLConnection c = null;
        try {
            // tomada sin internet: está cifrada en la tablet
            if (url.startsWith("local:")) return App.viva == null ? null : reducida(Copia.de(App.viva).foto(url.substring(6)), lado);
            c = (HttpURLConnection) new URL(url).openConnection();
            c.setConnectTimeout(15000);
            c.setReadTimeout(30000);
            if (c.getResponseCode() != 200) return null;
            byte[] bytes;
            try (InputStream in = c.getInputStream()) {
                ByteArrayOutputStream s = new ByteArrayOutputStream();
                byte[] buf = new byte[16384];
                int n;
                while ((n = in.read(buf)) > 0) s.write(buf, 0, n);
                bytes = s.toByteArray();
            }
            return reducida(bytes, lado);
        } catch (Exception e) {
            return null;
        } finally {
            if (c != null) c.disconnect();
        }
    }

    static Bitmap reducida(byte[] bytes, int lado) {
        BitmapFactory.Options o = new BitmapFactory.Options();
        o.inJustDecodeBounds = true;
        BitmapFactory.decodeByteArray(bytes, 0, bytes.length, o);
        int muestra = 1;
        while (Math.min(o.outWidth, o.outHeight) / (muestra * 2) >= lado) muestra *= 2;
        BitmapFactory.Options o2 = new BitmapFactory.Options();
        o2.inSampleSize = muestra;
        return BitmapFactory.decodeByteArray(bytes, 0, bytes.length, o2);
    }
}
