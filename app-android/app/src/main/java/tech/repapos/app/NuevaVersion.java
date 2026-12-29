package tech.repapos.app;

import android.app.AlertDialog;
import android.content.Context;
import android.content.SharedPreferences;
import android.os.Handler;
import android.os.Looper;
import android.widget.LinearLayout;

import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;

/**
 * Avisa cuando en repapos.tech hay una versión más nueva de la app. Lee descargas/version.json (lo escribe compilar.ps1 junto a la APK),
 * sin mandar ningún dato. El aviso se queda en Inicio y una vez al día lo recuerda en una ventana; nunca estorba a media venta.
 */
final class NuevaVersion {

    private static final String DATOS = Api.SERVIDOR + "/descargas/version.json";
    private static final long MINUTO = 60000L;
    private static boolean revisando;

    private NuevaVersion() {
    }

    private static SharedPreferences p(Context c) {
        return c.getSharedPreferences("version", Context.MODE_PRIVATE);
    }

    private static boolean paso(Context c, String cual, long tiempo) {
        // en valor absoluto: si corrigen el reloj hacia atrás no se queda sin avisar
        return Math.abs(System.currentTimeMillis() - p(c).getLong(cual, 0)) >= tiempo;
    }

    @SuppressWarnings("deprecation")
    private static int instalada(Context c) {
        try {
            return c.getPackageManager().getPackageInfo(c.getPackageName(), 0).versionCode;
        } catch (Exception e) {
            return Integer.MAX_VALUE;
        }
    }

    /** La versión nueva que se puede instalar, o null si ya está al día. */
    static JSONObject hay(Context c) {
        try {
            JSONObject o = new JSONObject(p(c).getString("ultima", "{}"));
            return o.optInt("codigo") > instalada(c) ? o : null;
        } catch (Exception e) {
            return null;
        }
    }

    /** Al ver Inicio pregunta cada 5 minutos como mucho. Sin internet no dice nada: lo intenta la próxima vez. */
    static void revisar(App a) {
        if (!revisando && !Sincro.fuera() && paso(a, "revisada", 5 * MINUTO)) preguntarServidor(a, false);
    }

    /** Desde el menú: pregunta en ese momento y siempre contesta algo. */
    static void buscar(App a) {
        a.aviso("Buscando actualización…");
        preguntarServidor(a, true);
    }

    private static void preguntarServidor(App a, boolean aMano) {
        revisando = true;
        Context c = a.getApplicationContext();
        new Thread(() -> {
            String s = null;
            HttpURLConnection h = null;
            try {
                h = (HttpURLConnection) new URL(DATOS + "?t=" + System.currentTimeMillis()).openConnection();
                h.setConnectTimeout(10000);
                h.setReadTimeout(10000);
                if (h.getResponseCode() == 200) {
                    ByteArrayOutputStream b = new ByteArrayOutputStream();
                    try (InputStream in = h.getInputStream()) {
                        byte[] buf = new byte[4096];
                        int n;
                        while ((n = in.read(buf)) > 0 && b.size() < 20000) b.write(buf, 0, n);
                    }
                    s = new JSONObject(new String(b.toByteArray(), StandardCharsets.UTF_8)).toString();
                }
            } catch (Exception ignorado) {
                // sin internet, o el servidor aún no publica version.json (contesta la página web)
            } finally {
                if (h != null) h.disconnect();
            }
            String lista = s;
            new Handler(Looper.getMainLooper()).post(() -> {
                revisando = false;
                App viva = App.viva;
                boolean seVe = viva != null && !viva.isFinishing();
                if (lista == null) {
                    if (aMano && seVe) viva.aviso("No se pudo buscar. Revisa el internet e inténtalo otra vez.");
                    return;
                }
                p(c).edit().putString("ultima", lista).putLong("revisada", System.currentTimeMillis()).apply();
                if (!seVe) return;
                JSONObject v = hay(viva);
                if (aMano && v == null) viva.aviso("Ya tienes la versión más nueva: " + viva.version() + ".");
                if (aMano && v != null) {
                    recordada(viva, v);
                    preguntar(viva, Ui.s(v, "nombre"), Ui.s(v, "novedades"));
                }
                if (viva.arriba() instanceof PInicio) ((PInicio) viva.arriba()).pintarVersion();
            });
        }).start();
    }

    private static void recordada(Context c, JSONObject v) {
        p(c).edit().putLong("recordada", System.currentTimeMillis()).putInt("recordada_codigo", v.optInt("codigo")).apply();
    }

    /** El aviso fijo en Inicio y, una vez al día por versión, la ventana que lo recuerda. */
    static void pintar(App a, LinearLayout dentro) {
        dentro.removeAllViews();
        JSONObject v = hay(a);
        if (v == null) return;
        String nombre = Ui.s(v, "nombre"), novedades = Ui.s(v, "novedades");
        LinearLayout t = Ui.tarjeta(a);
        t.setBackground(Ui.tocable(a, 0xFFFFF7ED, 12, Ui.NARANJA));
        t.addView(Ui.texto(a, "🆕 Hay una versión nueva: " + nombre, 16, Ui.TEXTO, true));
        t.addView(Ui.texto(a, "Tienes la " + a.version() + ". Toca aquí para actualizar.", 14, Ui.SUAVE, false));
        t.setOnClickListener(x -> preguntar(a, nombre, novedades));
        dentro.addView(t);
        // si el mismo día sale otra versión, esa también se avisa
        boolean yaEsta = p(a).getInt("recordada_codigo", 0) == v.optInt("codigo");
        if (a.isFinishing() || yaEsta && !paso(a, "recordada", 24 * 60 * MINUTO)) return;
        recordada(a, v);
        preguntar(a, nombre, novedades);
    }

    static void preguntar(App a, String nombre, String novedades) {
        new AlertDialog.Builder(a).setTitle("Versión nueva " + nombre)
                .setMessage((novedades.isEmpty() ? "" : novedades + "\n\n") + "Se descarga de repapos.tech. Al terminar, abre el archivo y toca Actualizar; tu sesión y tus datos se quedan.")
                .setPositiveButton("Descargar", (d, i) -> Sistema.abrirFuera(a, Api.SERVIDOR + "/apk"))
                .setNegativeButton("Después", null).show();
    }
}
