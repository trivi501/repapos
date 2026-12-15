package tech.repapos.app;

import android.net.Uri;
import android.os.Handler;
import android.os.Looper;

import org.json.JSONArray;
import org.json.JSONObject;
import org.json.JSONTokener;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.Iterator;
import java.util.Map;
import java.util.UUID;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Conexión con la API de RepaPOS (la misma que usa la web), con el token de la sesión.
 * Todo se hace en otro hilo y la respuesta llega en el hilo de la pantalla.
 */
final class Api {

    static final String SERVIDOR = "https://repapos.tech";
    static final String BASE = SERVIDOR + "/api/";

    /** Respuesta correcta: JSONObject, JSONArray, byte[] (archivos) o null (sin contenido). */
    interface Ok {
        void ok(Object r) throws Exception;
    }

    interface Falla {
        void falla(String mensaje, int codigo);
    }

    private static final ExecutorService HILOS = Executors.newFixedThreadPool(4);
    private static final Handler UI = new Handler(Looper.getMainLooper());

    private Api() {
    }

    // ------------------------------------------------------------------ atajos

    static void get(App a, String ruta, Ok ok) {
        enviar(a, "GET", ruta, null, null, false, ok, null);
    }

    static void get(App a, String ruta, Ok ok, Falla f) {
        enviar(a, "GET", ruta, null, null, false, ok, f);
    }

    static void post(App a, String ruta, JSONObject cuerpo, Ok ok) {
        enviar(a, "POST", ruta, cuerpo.toString().getBytes(StandardCharsets.UTF_8), "application/json", false, ok, null);
    }

    static void post(App a, String ruta, JSONObject cuerpo, Ok ok, Falla f) {
        enviar(a, "POST", ruta, cuerpo.toString().getBytes(StandardCharsets.UTF_8), "application/json", false, ok, f);
    }

    static void put(App a, String ruta, JSONObject cuerpo, Ok ok, Falla f) {
        enviar(a, "PUT", ruta, cuerpo.toString().getBytes(StandardCharsets.UTF_8), "application/json", false, ok, f);
    }

    static void delete(App a, String ruta, Ok ok) {
        enviar(a, "DELETE", ruta, null, null, false, ok, null);
    }

    /** Un archivo protegido (PDF del recibo): llega como byte[]. */
    static void archivo(App a, String ruta, Ok ok) {
        enviar(a, "GET", ruta, null, null, true, ok, null);
    }

    /** Sube una foto (JPEG) con sus campos, como multipart/form-data. */
    static void foto(App a, String ruta, byte[] jpeg, Map<String, String> campos, Ok ok) {
        String limite = "----RepaPOS" + UUID.randomUUID().toString().replace("-", "");
        ByteArrayOutputStream b = new ByteArrayOutputStream();
        try {
            for (Map.Entry<String, String> c : campos.entrySet()) {
                b.write(("--" + limite + "\r\nContent-Disposition: form-data; name=\"" + c.getKey() + "\"\r\n\r\n"
                        + c.getValue() + "\r\n").getBytes(StandardCharsets.UTF_8));
            }
            b.write(("--" + limite + "\r\nContent-Disposition: form-data; name=\"archivo\"; filename=\"foto.jpg\"\r\n"
                    + "Content-Type: image/jpeg\r\n\r\n").getBytes(StandardCharsets.UTF_8));
            b.write(jpeg);
            b.write(("\r\n--" + limite + "--\r\n").getBytes(StandardCharsets.UTF_8));
        } catch (Exception e) {
            a.aviso("No se pudo preparar la foto.");
            return;
        }
        enviar(a, "POST", ruta, b.toByteArray(), "multipart/form-data; boundary=" + limite, false, ok, null);
    }

    /** "ordenes", "page", 2, "q", "juan"  →  ordenes?page=2&q=juan (los vacíos no se mandan). */
    static String ruta(String base, Object... pares) {
        Uri.Builder u = Uri.parse(base).buildUpon();
        for (int i = 0; i + 1 < pares.length; i += 2) {
            Object v = pares[i + 1];
            if (v == null || String.valueOf(v).isEmpty()) continue;
            u.appendQueryParameter(String.valueOf(pares[i]), String.valueOf(v));
        }
        return u.build().toString();
    }

    // ------------------------------------------------------------------ envío

    private static void enviar(App a, String metodo, String ruta, byte[] cuerpo, String tipo, boolean binario, Ok ok, Falla f) {
        a.cargando(+1);
        String token = Sesion.token(a);
        int sucursal = Sesion.sucursal(a);
        String version = a.version();
        HILOS.execute(() -> {
            Object resultado = null;
            String error = null;
            int codigo = 0;
            HttpURLConnection c = null;
            try {
                c = (HttpURLConnection) new URL(ruta.startsWith("http") ? ruta : BASE + ruta).openConnection();
                c.setRequestMethod(metodo);
                c.setConnectTimeout(20000);
                c.setReadTimeout(60000);
                c.setRequestProperty("Accept", binario ? "application/pdf, application/json" : "application/json");
                c.setRequestProperty("User-Agent", "RepaPOSAndroid/" + version);
                if (token != null) c.setRequestProperty("Authorization", "Bearer " + token);
                if (sucursal > 0) c.setRequestProperty("X-Sucursal", String.valueOf(sucursal));
                if (cuerpo != null) {
                    c.setDoOutput(true);
                    c.setRequestProperty("Content-Type", tipo);
                    c.setFixedLengthStreamingMode(cuerpo.length);
                    try (OutputStream o = c.getOutputStream()) {
                        o.write(cuerpo);
                    }
                }
                codigo = c.getResponseCode();
                InputStream in = codigo >= 400 ? c.getErrorStream() : c.getInputStream();
                byte[] bytes = in == null ? new byte[0] : leer(in);
                if (codigo >= 200 && codigo < 300) {
                    if (binario) resultado = bytes;
                    else if (bytes.length > 0) resultado = new JSONTokener(new String(bytes, StandardCharsets.UTF_8)).nextValue();
                } else {
                    error = mensajeDe(bytes, codigo);
                }
            } catch (java.net.UnknownHostException | java.net.SocketTimeoutException | java.net.ConnectException e) {
                error = "Sin conexión con RepaPOS. Revisa el internet del teléfono.";
            } catch (javax.net.ssl.SSLException e) {
                error = "Conexión no segura: revisa la fecha y hora del teléfono, o si la red está interceptando la conexión.";
            } catch (Exception e) {
                error = "Error de conexión: " + e.getMessage();
            } finally {
                if (c != null) c.disconnect();
            }

            final Object r = resultado;
            final String err = error;
            final int cod = codigo;
            UI.post(() -> {
                a.cargando(-1);
                if (a.isFinishing() || a.isDestroyed()) return;
                if (err == null) {
                    try {
                        ok.ok(r);
                    } catch (Exception e) {
                        a.aviso("Respuesta inesperada del servidor: " + e.getMessage());
                    }
                    return;
                }
                if (cod == 401 && token != null) {
                    Sesion.cerrar(a);
                    a.aviso("Tu sesión terminó. Vuelve a entrar.");
                    a.irLogin();
                    return;
                }
                if (f != null) f.falla(err, cod);
                else a.aviso(err);
            });
        });
    }

    private static byte[] leer(InputStream in) throws Exception {
        try (InputStream i = in) {
            ByteArrayOutputStream b = new ByteArrayOutputStream();
            byte[] buf = new byte[16384];
            int n;
            while ((n = i.read(buf)) > 0) b.write(buf, 0, n);
            return b.toByteArray();
        }
    }

    /** El texto del error que manda Laravel: los de validación juntos, si no el "message". */
    private static String mensajeDe(byte[] bytes, int codigo) {
        try {
            JSONObject o = new JSONObject(new String(bytes, StandardCharsets.UTF_8));
            JSONObject errores = o.optJSONObject("errors");
            if (errores != null) {
                StringBuilder s = new StringBuilder();
                Iterator<String> k = errores.keys();
                while (k.hasNext()) {
                    Object v = errores.get(k.next());
                    if (v instanceof JSONArray) {
                        JSONArray arr = (JSONArray) v;
                        for (int i = 0; i < arr.length(); i++) s.append(s.length() > 0 ? "\n" : "").append(arr.optString(i));
                    } else {
                        s.append(s.length() > 0 ? "\n" : "").append(v);
                    }
                }
                if (s.length() > 0) return s.toString();
            }
            String m = o.optString("message", "");
            if (!m.isEmpty()) return codigo == 402 ? "La suscripción del taller está vencida. " + m : m;
        } catch (Exception ignorado) {
            // no era JSON
        }
        switch (codigo) {
            case 402:
                return "La suscripción del taller está vencida. Renuévala en Ajustes › Suscripción.";
            case 403:
                return "No tienes permiso para hacer esto.";
            case 404:
                return "No se encontró. Puede que se haya borrado.";
            case 429:
                return "Demasiados intentos. Espera un minuto.";
            default:
                return codigo >= 500 ? "Error del servidor (" + codigo + "). Intenta de nuevo." : "Error " + codigo + ".";
        }
    }
}
