package tech.repapos.app;

import android.content.ContentValues;
import android.content.Context;
import android.os.Handler;
import android.os.Looper;
import android.util.Log;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.HashMap;
import java.util.HashSet;
import java.util.List;
import java.util.Map;

/**
 * Un solo hilo que revisa si hay internet, sube en orden lo que se capturó sin conexión y después baja lo que cambió.
 * Trabaja mientras la app está abierta; si se cerró, sigue al volver a abrirla.
 */
final class Sincro {

    private static final String[] RECURSOS = {"clientes", "equipos", "ordenes", "telefonos", "ventas", "consolas"};
    private static final long SIN_RED = 15000, CON_PENDIENTES = 60000, NORMAL = 300000;

    private static Context c;
    private static Thread hilo;
    private static final Object AVISO = new Object();
    private static boolean pedido, visible;
    private static final Handler UI = new Handler(Looper.getMainLooper());
    private static Runnable alCambiar;

    private static volatile boolean fuera;
    /** Lo que está haciendo ("Subiendo…"), o por qué está detenido. */
    static volatile String haciendo, detenido;
    /** Sube cada vez que se guardó algo en el servidor: las pantallas abiertas se vuelven a leer. */
    static volatile int vuelta;
    /** Por subir, por corregir, avisos y hora de la última actualización. */
    static volatile long[] estado = {0, 0, 0, 0};
    private static final java.util.concurrent.ExecutorService CUENTA = java.util.concurrent.Executors.newSingleThreadExecutor();

    private Sincro() {
    }

    // ------------------------------------------------------------------ desde las pantallas

    /** La app quedó a la vista. */
    static synchronized void abrir(Context ctx, Runnable cambio) {
        c = ctx.getApplicationContext();
        alCambiar = cambio;
        visible = true;
        if (hilo == null) {
            hilo = new Thread(Sincro::vivir, "sincro");
            hilo.setDaemon(true);
            hilo.start();
        }
        ya();
    }

    static void ocultar() {
        visible = false;
    }

    /** Que revise de una vez. */
    static void ya() {
        synchronized (AVISO) {
            pedido = true;
            AVISO.notifyAll();
        }
    }

    static boolean fuera() {
        return fuera;
    }

    /** Una petición no llegó al servidor. */
    static void sinRed() {
        if (fuera) return;
        fuera = true;
        avisar();
    }

    /** Vuelve a contar lo pendiente (en otro hilo: la base puede estar ocupada guardando la copia) y repinta. */
    static void avisar() {
        if (c == null) return;
        CUENTA.execute(() -> {
            if (Sesion.activa(c)) {
                Copia k = Copia.de(c);
                int u = Sesion.usuarioId(c);
                int[] n = k.cuenta(u);
                estado = new long[]{n[0], n[1], k.avisos(u).size(), k.numero("actualizada")};
            }
            UI.post(() -> {
                if (alCambiar != null) alCambiar.run();
            });
        });
    }

    // ------------------------------------------------------------------ el hilo

    private static void vivir() {
        while (true) {
            long espera = NORMAL;
            try {
                if (Sesion.activa(c)) espera = una();
            } catch (Exception e) {
                Log.w("RepaPOS", "sincronizar: " + e.getClass().getSimpleName());
                espera = CON_PENDIENTES;
            }
            haciendo = null;
            avisar();
            synchronized (AVISO) {
                try {
                    if (!pedido) AVISO.wait(espera);
                    // con la app escondida no se gasta batería, salvo que falte algo por subir
                    while (!pedido && !visible && !faltan()) AVISO.wait(NORMAL);
                } catch (InterruptedException e) {
                    return;
                }
                pedido = false;
            }
        }
    }

    private static boolean faltan() {
        return Sesion.activa(c) && Copia.de(c).cuenta(Sesion.usuarioId(c))[0] > 0;
    }

    /** Una vuelta completa. Devuelve cuánto esperar para la siguiente. */
    private static long una() throws Exception {
        String token = Sesion.token(c);
        Api.Respuesta me;
        try {
            me = Api.pedir(c, "GET", "me", null, null, token, Sesion.sucursal(c), null, false);
        } catch (Api.SinRed e) {
            fuera = true;
            return SIN_RED;
        }
        // cerraron sesión o entró otra persona mientras tanto
        if (!token.equals(Sesion.token(c))) return 0L + 1;
        if (me.codigo == 401) {
            detenido = "La sesión terminó: vuelve a entrar para subir los cambios.";
            UI.post(() -> Api.terminarSesion(token));
            return NORMAL;
        }
        if (me.codigo >= 500) return CON_PENDIENTES;
        detenido = me.codigo == 402 ? "La suscripción del taller está vencida: los cambios suben al renovarla." : null;
        if (me.codigo != 200) return NORMAL;
        fuera = false;
        Sesion.usuario(c, new JSONObject(me.texto()));
        Copia k = Copia.de(c);
        String dueno = Sesion.dueno(c);
        // otro usuario, otra sucursal u otros permisos: la copia anterior ya no es la suya
        if (!dueno.equals(k.meta("dueno"))) {
            k.borrarCopia();
            k.meta("dueno", dueno);
        }
        avisar();
        try {
            boolean subio = subir(k, token);
            haciendo = null;
            if (!token.equals(Sesion.token(c))) return 1;
            bajar(k, token, dueno);
            if (subio) vuelta++;
        } catch (Api.SinRed e) {
            fuera = true;
            return SIN_RED;
        }
        return faltan() ? CON_PENDIENTES : NORMAL;
    }

    // ------------------------------------------------------------------ subir

    private static boolean subir(Copia k, String token) throws Exception {
        boolean alguno = false;
        int usuario = Sesion.usuarioId(c);
        for (Copia.Pendiente p : k.pendientes(usuario)) {
            if (Copia.ERROR.equals(p.estado)) continue;
            if (!token.equals(Sesion.token(c))) return alguno;
            JSONObject cuerpo = new JSONObject(p.cuerpo.toString());
            Captura.cuerpoReal(k, cuerpo);
            String ruta = Captura.rutaReal(k, p.ruta);
            Copia.Pendiente q = new Copia.Pendiente();
            q.ruta = ruta;
            q.cuerpo = cuerpo;
            if (!Captura.provisionales(q).isEmpty()) continue;   // espera a que suba la orden o el cliente del que depende
            haciendo = "Subiendo: " + p.titulo;
            avisar();

            Map<String, String> cab = new HashMap<>();
            cab.put("X-Operacion", p.clave);
            cab.put("X-Capturado", Captura.iso(p.capturado));
            if (p.folio != null) cab.put("X-Folio-Provisional", p.folio);
            if (p.base != null) {
                JSONObject base = Copia.objeto(p.base);
                base.remove("_actual");
                cab.put("X-Base", android.net.Uri.encode(base.toString()));
            }
            byte[] bytes;
            String tipo = "application/json";
            if (p.foto != null) {
                String limite = "----RepaPOS" + p.clave.replace("-", "");
                Map<String, String> campos = new HashMap<>();
                java.util.Iterator<String> it = cuerpo.keys();
                while (it.hasNext()) {
                    String campo = it.next();
                    campos.put(campo, cuerpo.optString(campo));
                }
                try {
                    bytes = Api.multiparte(limite, k.foto(p.foto), campos);
                } catch (java.io.IOException e) {
                    k.marcar(p.n, Copia.ERROR, "La foto ya no está en la tablet. Descártala y tómala otra vez.", false, 0, null);
                    continue;
                }
                tipo = "multipart/form-data; boundary=" + limite;
            } else {
                bytes = cuerpo.toString().getBytes(java.nio.charset.StandardCharsets.UTF_8);
            }

            Api.Respuesta r = Api.pedir(c, p.metodo, ruta, bytes, tipo, token, p.sucursal, cab, false);
            if (r.codigo >= 200 && r.codigo < 300) {
                Object o = r.json();
                List<String> avisos = new ArrayList<>();
                JSONArray a = o instanceof JSONObject ? ((JSONObject) o).optJSONArray("avisos") : null;
                for (int i = 0; a != null && i < a.length(); i++) avisos.add(a.optString(i));
                // había llegado antes de cortarse la señal: el servidor no conoce el folio provisional
                if (r.repetida && p.folio != null) avisos.add(p.folio + " ya había llegado al servidor antes de cortarse la señal. Quedó guardado una sola vez.");
                k.subido(p, Captura.reales(p, o), avisos);
                alguno = true;
                continue;
            }
            if (r.codigo == 401 || r.codigo == 402) {
                detenido = r.codigo == 402 ? "La suscripción del taller está vencida: los cambios suben al renovarla." : "La sesión terminó: vuelve a entrar.";
                return alguno;
            }
            if (r.codigo == 423) {
                k.marcar(p.n, Copia.ESPERA, r.error(), false, 0, null);
                continue;
            }
            boolean nuestro = r.json() instanceof JSONObject;
            if (r.codigo == 429 || r.codigo >= 500 || !nuestro) {
                // falla pasajera del servidor: se reintenta; si no se compone, se avisa
                int n = p.intentos + 1;
                k.marcar(p.n, n >= 5 && r.codigo != 429 ? Copia.ERROR : p.estado, r.error(), false, n, null);
                if (r.codigo == 429) return alguno;
                continue;
            }
            JSONObject o = (JSONObject) r.json();
            boolean choque = o.optBoolean("choque");
            String base = null;
            if (choque) base = Copia.objeto(p.base).put("_actual", o.opt("actual")).toString();
            k.marcar(p.n, Copia.ERROR, r.error(), choque, p.intentos, base);
        }
        return alguno;
    }

    // ------------------------------------------------------------------ bajar

    private static void bajar(Copia k, String token, String dueno) throws Exception {
        boolean primera = k.meta("completa") == null;
        haciendo = primera ? "Guardando la copia en la tablet…" : null;
        if (primera) avisar();
        int sucursal = Sesion.sucursal(c);
        List<Copia.Bajada> todo = new ArrayList<>();
        for (String recurso : RECURSOS) {
            if (!Sesion.puede(c, recurso + ".ver")) continue;
            Copia.Bajada b = new Copia.Bajada(recurso);
            String desde = k.meta("desde:" + recurso);
            // la primera vez se guarda página por página: si se corta la señal, sigue donde iba
            boolean porPartes = desde == null;
            int pagina = porPartes ? (int) Math.max(1, k.numero("pagina:" + recurso)) : 1, ultima = pagina;
            while (pagina <= ultima) {
                Api.Respuesta r = Api.pedir(c, "GET", Api.ruta("copia/" + recurso, "desde", desde, "page", pagina, "por_pagina", 100), null, null, token, sucursal, null, false);
                if (r.codigo != 200) {
                    b = null;
                    break;
                }
                JSONObject o = (JSONObject) r.json();
                if (pagina == 1) {
                    b.hora = o.optString("hora");
                    if (porPartes) k.meta("hora:" + recurso, b.hora);
                    b.ids = new HashSet<>();
                    JSONArray ids = o.getJSONArray("ids");
                    for (int i = 0; i < ids.length(); i++) b.ids.add(ids.getLong(i));
                }
                JSONArray d = o.getJSONArray("data");
                for (int i = 0; i < d.length(); i++) b.filas.add(k.preparar(recurso, (JSONObject) Copia.limpiar(d.getJSONObject(i))));
                ultima = o.optInt("last_page", 1);
                if (primera && ultima > 1) {
                    haciendo = "Guardando la copia en la tablet: " + recurso + " " + Math.min(100, pagina * 100 / ultima) + "%";
                    avisar();
                }
                pagina++;
                if (porPartes) {
                    if (!token.equals(Sesion.token(c)) || !dueno.equals(Sesion.dueno(c))) return;
                    b.ids = null;
                    b.hora = pagina > ultima ? k.meta("hora:" + recurso) : null;
                    k.recibir(java.util.Collections.singletonList(b), Sesion.usuarioId(c));
                    k.meta("pagina:" + recurso, pagina > ultima ? null : String.valueOf(pagina));
                    b = new Copia.Bajada(recurso);
                }
            }
            if (b != null && !porPartes) todo.add(b);
        }
        // el inventario y el catálogo de venta cambian por movimientos, no por fecha: se bajan enteros solo si cambiaron
        Map<String, String> huellas = new HashMap<>();
        if (Sesion.puede(c, "inventario.ver")) productos(k, token, sucursal, "inventario", "inventario", todo, huellas);
        if (Sesion.puede(c, "ventas.crear")) productos(k, token, sucursal, "ventas/catalogo", "catalogo", todo, huellas);

        // cambió la sesión o la sucursal mientras bajaba: esto ya no es suyo
        if (!token.equals(Sesion.token(c)) || !dueno.equals(Sesion.dueno(c))) return;
        if (!todo.isEmpty()) k.recibir(todo, Sesion.usuarioId(c));
        for (Map.Entry<String, String> e : huellas.entrySet()) k.meta(e.getKey(), e.getValue());

        // los resúmenes se bajan cada tanto, no con cada cambio que se guarda
        long hace = System.currentTimeMillis() - k.numero("pantallas");
        if (!primera && hace >= 0 && hace < NORMAL - 30000) return;
        String[][] pantallas = {{"panel?dias=7", null}, {"personalizacion", null}, {"ordenes-tecnicos", "ordenes.ver"}, {"telefonos?por_pagina=1", "telefonos.ver"},
                {"resumen", "resumen.ver"}, {"saldos", "saldos.ver"}, {"salidas", "salidas.ver"}, {"cortes", "cortes.ver"}, {"sucursales", "sucursales.ver"},
                {"inventario-resurtir", "inventario.ver"}};
        for (String[] x : pantallas) {
            if (x[1] != null && !Sesion.puede(c, x[1])) continue;
            Api.Respuesta r = Api.pedir(c, "GET", x[0], null, null, token, sucursal, null, false);
            if (r.codigo == 200 && dueno.equals(Sesion.dueno(c)) && token.equals(Sesion.token(c))) k.respuesta(x[0], Copia.limpiar(r.json()));
        }
        k.meta("completa", "1");
        k.meta("pantallas", String.valueOf(System.currentTimeMillis()));
        k.meta("actualizada", String.valueOf(System.currentTimeMillis()));
    }

    private static void productos(Copia k, String token, int sucursal, String ruta, String recurso, List<Copia.Bajada> todo, Map<String, String> huellas) throws Exception {
        Api.Respuesta r = Api.pedir(c, "GET", ruta, null, null, token, sucursal, null, false);
        if (r.codigo != 200) return;
        String huella = Copia.huella(r.texto());
        if (huella.equals(k.meta("desde:huella-" + recurso))) return;
        JSONObject o = (JSONObject) Copia.limpiar(r.json());
        JSONArray d = o.getJSONArray("productos");
        o.put("productos", new JSONArray());
        Copia.Bajada b = new Copia.Bajada(recurso);
        b.ids = new HashSet<>();
        for (int i = 0; i < d.length(); i++) {
            ContentValues v = k.preparar(recurso, d.getJSONObject(i));
            b.filas.add(v);
            b.ids.add(v.getAsLong("id"));
        }
        k.respuesta(ruta, o);
        todo.add(b);
        huellas.put("desde:huella-" + recurso, huella);
    }
}
