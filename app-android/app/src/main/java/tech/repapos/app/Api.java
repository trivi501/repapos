package tech.repapos.app;

import android.content.Context;
import android.net.Uri;
import android.os.Handler;
import android.os.Looper;

import org.json.JSONArray;
import org.json.JSONObject;
import org.json.JSONTokener;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.HashMap;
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
        enviar(a, "GET", ruta, null, null, null, false, ok, null);
    }

    static void get(App a, String ruta, Ok ok, Falla f) {
        enviar(a, "GET", ruta, null, null, null, false, ok, f);
    }

    static void post(App a, String ruta, JSONObject cuerpo, Ok ok) {
        enviar(a, "POST", ruta, cuerpo, null, null, false, ok, null);
    }

    static void post(App a, String ruta, JSONObject cuerpo, Ok ok, Falla f) {
        enviar(a, "POST", ruta, cuerpo, null, null, false, ok, f);
    }

    static void put(App a, String ruta, JSONObject cuerpo, Ok ok, Falla f) {
        enviar(a, "PUT", ruta, cuerpo, null, null, false, ok, f);
    }

    static void delete(App a, String ruta, Ok ok) {
        enviar(a, "DELETE", ruta, null, null, null, false, ok, null);
    }

    static void delete(App a, String ruta, Ok ok, Falla f) {
        enviar(a, "DELETE", ruta, null, null, null, false, ok, f);
    }

    /** Un archivo protegido (PDF del recibo): llega como byte[]. */
    static void archivo(App a, String ruta, Ok ok) {
        enviar(a, "GET", ruta, null, null, null, true, ok, null);
    }

    /** Sube una foto (JPEG) con sus campos, como multipart/form-data. Sin internet queda guardada para después. */
    static void foto(App a, String ruta, byte[] jpeg, Map<String, String> campos, Ok ok) {
        foto(a, ruta, jpeg, campos, ok, null);
    }

    static void foto(App a, String ruta, byte[] jpeg, Map<String, String> campos, Ok ok, Falla f) {
        JSONObject datos = new JSONObject(campos);
        String limite = "----RepaPOS" + UUID.randomUUID().toString().replace("-", "");
        enviar(a, "POST", ruta, datos, jpeg, limite, false, ok, f);
    }

    static byte[] multiparte(String limite, byte[] jpeg, Map<String, String> campos) throws IOException {
        ByteArrayOutputStream b = new ByteArrayOutputStream();
        for (Map.Entry<String, String> c : campos.entrySet()) {
            b.write(("--" + limite + "\r\nContent-Disposition: form-data; name=\"" + c.getKey() + "\"\r\n\r\n"
                    + c.getValue() + "\r\n").getBytes(StandardCharsets.UTF_8));
        }
        b.write(("--" + limite + "\r\nContent-Disposition: form-data; name=\"archivo\"; filename=\"foto.jpg\"\r\n"
                + "Content-Type: image/jpeg\r\n\r\n").getBytes(StandardCharsets.UTF_8));
        b.write(jpeg);
        b.write(("\r\n--" + limite + "--\r\n").getBytes(StandardCharsets.UTF_8));
        return b.toByteArray();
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

    /** No hubo respuesta del servidor (sin señal, wifi sin internet, servidor apagado). */
    static class SinRed extends IOException {
        /** true si la petición pudo haber llegado aunque no se recibió la respuesta. */
        final boolean pudoLlegar;

        SinRed(String m, boolean pudoLlegar) {
            super(m);
            this.pudoLlegar = pudoLlegar;
        }
    }

    static final class Respuesta {
        int codigo;
        byte[] bytes;
        boolean repetida;

        String texto() {
            return new String(bytes, StandardCharsets.UTF_8);
        }

        /** JSONObject, JSONArray… o null si no trae nada o no es JSON. */
        Object json() {
            if (bytes.length == 0) return null;
            try {
                Object o = new JSONTokener(texto()).nextValue();
                return o == JSONObject.NULL || o instanceof String ? null : o;
            } catch (Exception e) {
                return null;
            }
        }

        String error() {
            return mensajeDe(bytes, codigo);
        }
    }

    /** Una petición, en el hilo que la llama. Lanza SinRed si no contestó el servidor de RepaPOS. */
    static Respuesta pedir(Context x, String metodo, String ruta, byte[] cuerpo, String tipo, String token, int sucursal,
                           Map<String, String> cabeceras, boolean binario) throws IOException {
        // el servidor cierra las conexiones que llevan segundos sin usarse: no es falta de internet, basta repetir
        // (leer no cambia nada, y lo que se guarda lleva su clave única)
        boolean repetible = "GET".equals(metodo) || cabeceras != null && cabeceras.containsKey("X-Operacion");
        try {
            return intentar(x, metodo, ruta, cuerpo, tipo, token, sucursal, cabeceras, binario, false);
        } catch (Cortada e) {
            if (!repetible) throw e;
            return intentar(x, metodo, ruta, cuerpo, tipo, token, sucursal, cabeceras, binario, true);
        }
    }

    /** Había conexión y se cerró sin contestar. */
    private static final class Cortada extends SinRed {
        Cortada(String m) {
            super(m, true);
        }
    }

    private static Respuesta intentar(Context x, String metodo, String ruta, byte[] cuerpo, String tipo, String token, int sucursal,
                                      Map<String, String> cabeceras, boolean binario, boolean nueva) throws IOException {
        HttpURLConnection c = null;
        boolean conectado = false;
        try {
            c = (HttpURLConnection) new URL(ruta.startsWith("http") ? ruta : BASE + ruta).openConnection();
            c.setRequestMethod(metodo);
            c.setConnectTimeout(10000);
            c.setReadTimeout(45000);
            c.setRequestProperty("Accept", binario ? "application/pdf, application/json" : "application/json");
            c.setRequestProperty("User-Agent", "RepaPOSAndroid/" + version(x));
            if (token != null) c.setRequestProperty("Authorization", "Bearer " + token);
            if (sucursal > 0) c.setRequestProperty("X-Sucursal", String.valueOf(sucursal));
            if (cabeceras != null) for (Map.Entry<String, String> h : cabeceras.entrySet()) c.setRequestProperty(h.getKey(), h.getValue());
            if (nueva) c.setRequestProperty("Connection", "close");
            if (cuerpo != null) {
                c.setDoOutput(true);
                c.setRequestProperty("Content-Type", tipo);
                c.setFixedLengthStreamingMode(cuerpo.length);
            }
            c.connect();
            conectado = true;
            if (cuerpo != null) try (OutputStream o = c.getOutputStream()) {
                o.write(cuerpo);
            }
            Respuesta r = new Respuesta();
            r.codigo = c.getResponseCode();
            InputStream in = r.codigo >= 400 ? c.getErrorStream() : c.getInputStream();
            r.bytes = in == null ? new byte[0] : leer(in);
            r.repetida = c.getHeaderField("X-Operacion-Repetida") != null;
            if (r.codigo >= 502 && r.codigo <= 504) throw new SinRed("El servidor de RepaPOS no responde.", true);
            // un wifi con página de acceso contesta 200 con su propia página
            if (!binario && r.codigo < 400 && r.bytes.length > 0 && r.json() == null && !"null".equals(r.texto().trim())) {
                throw new SinRed("Este wifi pide entrar en una página antes de dar internet.", false);
            }
            if (token != null && r.codigo < 500) Copia.de(x).contacto(c.getDate());
            return r;
        } catch (SinRed e) {
            throw e;
        } catch (javax.net.ssl.SSLException e) {
            throw new SinRed("Conexión no segura: revisa la fecha y hora de la tablet, o si la red está interceptando la conexión.", conectado);
        } catch (IOException e) {
            if (conectado && !(e instanceof java.net.SocketTimeoutException)) throw new Cortada("Sin conexión con RepaPOS. Revisa el internet.");
            throw new SinRed("Sin conexión con RepaPOS. Revisa el internet.", conectado);
        } finally {
            if (c != null) c.disconnect();
        }
    }

    private static String version(Context x) {
        try {
            return x.getPackageManager().getPackageInfo(x.getPackageName(), 0).versionName;
        } catch (Exception e) {
            return "?";
        }
    }

    private static void enviar(App a, String metodo, String ruta0, JSONObject cuerpo, byte[] jpeg, String limite, boolean binario, Ok ok, Falla f) {
        a.cargando(+1);
        String token = Sesion.token(a);
        int sucursal = Sesion.sucursal(a);
        Context x = a.getApplicationContext();
        HILOS.execute(() -> {
            Object resultado = null;
            String error = null;
            int codigo = 0;
            try {
                if (token == null || "logout".equals(ruta0)) {
                    Respuesta r = pedir(x, metodo, ruta0, bytes(cuerpo), "application/json", token, sucursal, null, false);
                    codigo = r.codigo;
                    if (codigo < 300) resultado = r.json();
                    else error = r.error();
                } else if ("GET".equals(metodo)) {
                    resultado = leer(x, ruta0, token, sucursal, binario);
                } else {
                    resultado = escribir(x, metodo, ruta0, cuerpo, jpeg, limite, token, sucursal);
                }
            } catch (ConError e) {
                error = e.getMessage();
                codigo = e.codigo;
            } catch (Captura.NoSePuede e) {
                error = e.getMessage();
                codigo = 422;
            } catch (SinRed e) {
                error = e.getMessage();
            } catch (Exception e) {
                error = "No se pudo: " + e.getMessage();
            }

            final Object r = resultado;
            final String err = error;
            final int cod = codigo;
            UI.post(() -> {
                a.cargando(-1);
                if (a.isFinishing() || a.isDestroyed()) return;
                // lo pidió otra sesión: ya no se muestra
                if (token != null && !"logout".equals(ruta0) && !token.equals(Sesion.token(a))) return;
                if (err == null) {
                    try {
                        ok.ok(r);
                    } catch (Exception e) {
                        a.aviso("Respuesta inesperada del servidor: " + e.getMessage());
                    }
                    return;
                }
                if (cod == 401 && token != null) {
                    terminarSesion(token);
                    return;
                }
                if (f != null) f.falla(err, cod);
                else a.aviso(err);
            });
        });
    }

    /** El servidor ya no acepta la sesión: a la entrada. Lo que falta por subir se queda guardado para cuando vuelva a entrar. */
    static void terminarSesion(String token) {
        App a = App.viva;
        if (a == null || !token.equals(Sesion.token(a))) return;
        Sesion.cerrar(a);
        // quien ya no puede entrar tampoco se queda con la copia
        Copia.de(a).borrarCopia();
        a.aviso("Tu sesión terminó. Vuelve a entrar.");
        a.irLogin();
    }

    private static final class ConError extends Exception {
        final int codigo;

        ConError(Respuesta r) {
            super(r.error());
            codigo = r.codigo;
        }

        ConError(String m, int codigo) {
            super(m);
            this.codigo = codigo;
        }
    }

    private static byte[] bytes(JSONObject o) {
        return o == null ? null : o.toString().getBytes(StandardCharsets.UTF_8);
    }

    /** Con internet se lee del servidor; sin él, de la copia de la tablet. */
    private static Object leer(Context x, String ruta0, String token, int sucursal, boolean binario) throws Exception {
        Copia k = Copia.de(x);
        String ruta = Captura.rutaReal(k, ruta0);
        // la copia puede ser aún de otro usuario o de otra sucursal
        boolean mia = Sesion.dueno(x).equals(k.meta("dueno"));
        long id = Captura.registroDe(ruta, null);
        boolean ficha = ruta.matches("(clientes|equipos|ordenes|telefonos|ventas|consolas)/-?\\d+");
        String recurso = ficha ? Captura.recursoDe(ruta) : null;
        // tiene cambios sin subir: se muestra la de la tablet, que ya los trae puestos
        boolean deAqui = mia && (id < 0 || ficha && k.conCambios(recurso, id));
        if (!Sincro.fuera() && !deAqui) {
            try {
                Respuesta r = pedir(x, "GET", ruta, null, null, token, sucursal, null, binario);
                if (r.codigo >= 300) throw new ConError(r);
                if (binario) return r.bytes;
                if (ficha && !recurso.matches("clientes|equipos")) k.visto(recurso, new JSONObject(r.texto()));
                else if (ruta.matches("(cortes|salidas|saldos|abono-locatario/|panel|personalizacion|inventario/\\d+/kardex).*")) k.respuesta(ruta, Copia.limpiar(r.json()));
                return r.json();
            } catch (SinRed e) {
                Sincro.sinRed();
                Sincro.ya();
            }
        }
        if (binario) throw new Captura.NoSePuede("El PDF se arma en el servidor: hace falta internet.");
        if (k.vencida()) {
            throw new Captura.NoSePuede("Pasaron más de " + Copia.DIAS + " días sin conexión. Conéctate a internet para volver a ver la información.");
        }
        if (!mia) throw new Captura.NoSePuede("Sin conexión: todavía no se guarda la copia en esta tablet. Conéctate a internet una vez.");
        Object o = Fuera.responder(x, ruta);
        if (o == null) throw new Captura.NoSePuede("Sin conexión: esto no está en la copia de la tablet.");
        return o;
    }

    /** Cada cambio lleva su clave única: si se corta la señal a la mitad se repite con la misma y queda una sola vez. */
    private static Object escribir(Context x, String metodo, String ruta0, JSONObject cuerpo0, byte[] jpeg, String limite, String token, int sucursal) throws Exception {
        Copia k = Copia.de(x);
        String ruta = Captura.rutaReal(k, ruta0), clave = UUID.randomUUID().toString();
        JSONObject cuerpo = cuerpo0 == null ? null : new JSONObject(cuerpo0.toString());
        if (cuerpo != null) Captura.cuerpoReal(k, cuerpo);
        boolean sePuede = Captura.sePuede(metodo, ruta, cuerpo);
        long id = Captura.registroDe(ruta, cuerpo);
        if ("DELETE".equals(metodo) && ruta.startsWith("fotos/-")) {
            for (Copia.Pendiente p : k.pendientes(Sesion.usuarioId(x))) if (p.foto != null && p.temporal == id) k.descartar(p);
            Sincro.avisar();
            return null;
        }
        boolean provisional = id < 0 || cuerpo != null && (cuerpo.optLong("cliente_id") < 0 || cuerpo.optLong("equipo_id") < 0);
        boolean enCola = provisional || id > 0 && k.conCambios(Captura.recursoDe(ruta), id);
        String motivo = null;
        if (!Sincro.fuera() && !enCola) {
            try {
                Map<String, String> cab = new HashMap<>();
                cab.put("X-Operacion", clave);
                byte[] b = bytes(cuerpo);
                String tipo = "application/json";
                if (jpeg != null) {
                    Map<String, String> campos = new HashMap<>();
                    Iterator<String> it = cuerpo.keys();
                    while (it.hasNext()) {
                        String campo = it.next();
                        campos.put(campo, cuerpo.optString(campo));
                    }
                    b = multiparte(limite, jpeg, campos);
                    tipo = "multipart/form-data; boundary=" + limite;
                }
                Respuesta r = pedir(x, metodo, ruta, b, tipo, token, sucursal, cab, false);
                if (r.codigo >= 300) throw new ConError(r);
                Object o = r.json();
                if (o instanceof JSONObject && ((JSONObject) o).optJSONObject("orden") != null) {
                    k.visto("ordenes", new JSONObject(((JSONObject) o).getJSONObject("orden").toString()));
                }
                Sincro.ya();   // que la copia quede al día
                return o;
            } catch (SinRed e) {
                Sincro.sinRed();
                Sincro.ya();
                if (!sePuede && e.pudoLlegar) {
                    throw new ConError("Se cortó la conexión a la mitad. Cuando vuelva el internet revisa si quedó guardado antes de repetirlo.", 0);
                }
                motivo = e.getMessage();
            }
        }
        if (!sePuede) {
            throw new ConError(enCola && !Sincro.fuera() ? "Este registro todavía tiene cambios por subir. Espera a que terminen e intenta de nuevo."
                    : "Esto solo se puede hacer con internet.", 0);
        }
        try {
            JSONObject o = Captura.guardar(x, clave, metodo, ruta, cuerpo, jpeg);
            Sincro.avisar();
            if (!Sincro.fuera()) Sincro.ya();
            return o;
        } catch (IllegalStateException e) {
            throw new ConError((motivo == null ? "" : motivo + " ") + "No se pudo guardar en la tablet: " + e.getMessage(), 0);
        }
    }

    private static byte[] leer(InputStream in) throws IOException {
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
