package tech.repapos.app;

import android.content.Context;
import android.net.Uri;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Collections;
import java.util.Date;
import java.util.List;
import java.util.Locale;

/**
 * Contesta las consultas de las pantallas con la copia de la tablet, en el mismo formato que el servidor:
 * así cada pantalla funciona igual con internet y sin él.
 */
final class Fuera {

    private Fuera() {
    }

    // ------------------------------------------------------------------ índice (lo que se guarda para buscar)

    static long orden(String recurso, JSONObject o) {
        long id = o.optLong("id");
        // lo que aún no sube va hasta arriba, lo más nuevo primero
        if (id < 0) return Long.MAX_VALUE / 2 - id;
        return "ordenes".equals(recurso) ? o.optLong("folio") : id;
    }

    static JSONObject indice(String recurso, JSONObject o) {
        JSONObject x = new JSONObject();
        try {
            switch (recurso) {
                case "clientes":
                    x.put("t", texto(o, "nombre", "apellido", "telefono", "telefono2", "email"));
                    x.put("nombre", Copia.plano(Ui.nombreCliente(o)));
                    break;
                case "equipos":
                    x.put("t", texto(o, "marca", "modelo", "imei"));
                    x.put("cliente", o.optLong("cliente_id"));
                    break;
                case "ordenes":
                    x.put("t", texto(o, "folio", "folio_provisional", "numero_orden") + " " + texto(o.optJSONObject("cliente"), "nombre", "apellido", "telefono")
                            + " " + texto(o.optJSONObject("equipo"), "marca", "modelo", "imei"));
                    x.put("cliente", o.optLong("cliente_id")).put("equipo", o.optLong("equipo_id"))
                            .put("estado", Ui.s(o, "estado")).put("entregado", o.optBoolean("entregado"));
                    break;
                case "telefonos":
                    x.put("t", texto(o, "folio_provisional", "modelo", "trabajo", "notas", "serie", "imei") + " " + texto(o.optJSONObject("locatario"), "nombre"));
                    x.put("locatario", o.optLong("locatario_id")).put("resultado", Ui.s(o, "resultado")).put("entregado", o.optBoolean("entregado"))
                            .put("total", Ui.n(o, "total")).put("pagado", Ui.n(o, "pagado"));
                    if (o.has("ganancia")) x.put("gasto", Ui.n(o, "costo"));
                    break;
                case "ventas":
                    x.put("fecha", Ui.s(o, "created_at")).put("estatus", Ui.s(o, "estatus"));
                    break;
                case "consolas":
                    x.put("t", texto(o, "folio", "cliente", "telefono", "modelo_color", "serie"));
                    x.put("entregada", !Ui.s(o, "entregado_at").isEmpty());
                    break;
                case "inventario":
                    x.put("t", texto(o, "codigo", "nombre", "categoria", "marca", "modelos", "calidad"));
                    x.put("nombre", Copia.plano(Ui.s(o, "nombre"))).put("categoria", Ui.s(o, "categoria"))
                            .put("hay", o.optInt("hay")).put("minimo", o.optInt("minimo"));
                    if (o.has("costo")) x.put("costo", Ui.n(o, "costo"));
                    break;
                case "catalogo":
                    x.put("nombre", Copia.plano(Ui.s(o, "nombre")));
                    break;
                default:
                    break;
            }
        } catch (JSONException e) {
            throw new IllegalStateException(e);
        }
        return x;
    }

    private static String texto(JSONObject o, String... campos) {
        StringBuilder b = new StringBuilder();
        for (String k : campos) b.append(Ui.s(o, k)).append(' ');
        return Copia.plano(b.toString());
    }

    // ------------------------------------------------------------------ responder

    /** La respuesta para una consulta, o null si eso no está en la copia. */
    static Object responder(Context c, String ruta) throws Exception {
        Copia k = Copia.de(c);
        Uri u = Uri.parse(ruta);
        List<String> p = u.getPathSegments();
        if (p.isEmpty()) return null;
        String que = p.get(0);
        if (p.size() == 1) {
            switch (que) {
                case "me":
                    return Sesion.usuario(c);
                case "clientes":
                case "equipos":
                case "ordenes":
                case "telefonos":
                case "consolas":
                    return k.meta("desde:" + que) == null ? null : lista(k, que, u);
                case "ventas":
                    return k.meta("desde:ventas") == null ? null : ventas(c, k, u);
                case "inventario":
                    return inventario(k, u);
                default:
                    return k.respuesta(ruta);
            }
        }
        if (p.size() == 2 && p.get(1).matches("-?\\d+")) {
            long id = Long.parseLong(p.get(1));
            Long real = id < 0 ? k.real(id) : null;
            JSONObject o = real == null ? null : k.registro(que, real);
            if (o != null) id = real;
            else o = k.registro(que, id);   // recién subido: su versión del servidor aún no baja
            if (o == null) return null;
            if ("clientes".equals(que)) {
                o.put("equipos", k.registros("equipos", conCliente(k, "equipos", "cliente", id)));
                List<Copia.Fila> l = conCliente(k, "ordenes", "cliente", id);
                Collections.reverse(l);   // la ficha las espera de la más vieja a la más nueva
                o.put("ordenes_reparacion", k.registros("ordenes", l));
            } else if ("equipos".equals(que)) {
                List<Copia.Fila> l = conCliente(k, "ordenes", "equipo", id);
                Collections.reverse(l);
                o.put("ordenes_reparacion", k.registros("ordenes", l));
            }
            return o;
        }
        if ("ventas/catalogo".equals(u.getPath())) return catalogo(k);
        if ("inventario".equals(que) && p.size() == 3 && "kardex".equals(p.get(2))) {
            Object r = k.respuesta(ruta);
            JSONObject producto = k.registro("inventario", Long.parseLong(p.get(1)));
            if (producto == null) return null;
            JSONObject o = r instanceof JSONObject ? (JSONObject) r : new JSONObject().put("movimientos", new JSONObject().put("data", new JSONArray()));
            return o.put("producto", producto);
        }
        return k.respuesta(ruta);
    }

    private static List<Copia.Fila> conCliente(Copia k, String recurso, String campo, long id) {
        List<Copia.Fila> l = new ArrayList<>();
        for (Copia.Fila f : k.indice(recurso)) if (f.x.optLong(campo) == id) l.add(f);
        return l;
    }

    private static String q(Uri u, String campo) {
        String v = u.getQueryParameter(campo);
        return v == null ? "" : v.trim();
    }

    /** Todas las palabras tienen que estar, en cualquier orden. */
    private static boolean coincide(Copia.Fila f, String[] palabras) {
        String t = f.x.optString("t");
        for (String w : palabras) if (!t.contains(w)) return false;
        return true;
    }

    private static JSONObject lista(Copia k, String que, Uri u) throws JSONException {
        String buscar = Copia.plano(q(u, "clientes".equals(que) || "equipos".equals(que) ? "buscar" : "q").replaceFirst("^#", ""));
        String[] palabras = buscar.isEmpty() ? new String[0] : buscar.split("\\s+");
        String estado = q(u, "estado");
        long cliente = numero(q(u, "cliente_id")), locatario = numero(q(u, "locatario"));
        List<Copia.Fila> l = new ArrayList<>();
        for (Copia.Fila f : k.indice(que)) {
            if (cliente != 0 && f.x.optLong("cliente") != cliente) continue;
            if (locatario != 0 && f.x.optLong("locatario") != locatario) continue;
            if (!estado.isEmpty() && !conEstado(que, f.x, estado)) continue;
            if (palabras.length > 0 && !coincide(f, palabras)) continue;
            l.add(f);
        }
        if ("clientes".equals(que)) Collections.sort(l, (a, b) -> a.x.optString("nombre").compareTo(b.x.optString("nombre")));
        int por = (int) numero(q(u, "por_pagina")), pagina = Math.max(1, (int) numero(q(u, "page")));
        if (por <= 0) por = 50;
        int desde = Math.min(l.size(), (pagina - 1) * por);
        JSONObject r = new JSONObject()
                .put("data", k.registros(que, l.subList(desde, Math.min(l.size(), desde + por))))
                .put("current_page", pagina).put("last_page", Math.max(1, (l.size() + por - 1) / por)).put("total", l.size());
        if ("telefonos".equals(que)) {
            r.put("resumen", resumenTelefonos(l));
            Object base = k.respuesta("telefonos?por_pagina=1");
            r.put("locatarios", base instanceof JSONObject && ((JSONObject) base).optJSONArray("locatarios") != null
                    ? ((JSONObject) base).optJSONArray("locatarios") : new JSONArray());
        }
        return r;
    }

    private static boolean conEstado(String que, JSONObject x, String estado) {
        boolean entregado = x.optBoolean("entregado");
        switch (que) {
            case "ordenes":
                if ("abiertas".equals(estado)) return !entregado && !"cancelado".equals(x.optString("estado"));
                if ("entregadas".equals(estado) || "entregado".equals(estado)) return entregado;
                return estado.equals(x.optString("estado"));
            case "telefonos":
                String r = x.optString("resultado");
                boolean debe = !"NO QUEDÓ".equals(r) && x.optDouble("total") > x.optDouble("pagado");
                switch (estado) {
                    case "taller":
                        return !entregado && "EN TALLER".equals(r);
                    case "listos":
                        return !entregado && "LISTO".equals(r);
                    case "noquedo":
                        return !entregado && "NO QUEDÓ".equals(r);
                    case "saldo":
                        return debe;
                    case "entregados_deben":
                        return entregado && debe;
                    case "entregados_pagados":
                        return entregado && !debe;
                    default:
                        return true;
                }
            case "consolas":
                return !"pendientes".equals(estado) && !"entregadas".equals(estado) || x.optBoolean("entregada") == "entregadas".equals(estado);
            default:
                return true;
        }
    }

    private static JSONObject resumenTelefonos(List<Copia.Fila> l) throws JSONException {
        int taller = 0, listos = 0, no = 0;
        double total = 0, cobrado = 0, deuda = 0, gasto = 0;
        boolean costos = false;
        for (Copia.Fila f : l) {
            String r = f.x.optString("resultado");
            boolean dentro = !f.x.optBoolean("entregado");
            double t = f.x.optDouble("total", 0), p = f.x.optDouble("pagado", 0);
            if (dentro && "EN TALLER".equals(r)) taller++;
            if (dentro && "LISTO".equals(r)) listos++;
            if (dentro && "NO QUEDÓ".equals(r)) no++;
            if (!"NO QUEDÓ".equals(r)) total += t;
            if ("LISTO".equals(r) && t > p) deuda += t - p;
            cobrado += p;
            if (f.x.has("gasto")) {
                costos = true;
                gasto += f.x.optDouble("gasto", 0);
            }
        }
        JSONObject s = new JSONObject().put("telefonos", l.size()).put("en_taller", taller).put("listos", listos).put("no_quedaron", no)
                .put("total", total).put("cobrado", cobrado).put("deuda_total", deuda);
        if (costos) s.put("ganancia", total - gasto);
        return s;
    }

    private static JSONObject ventas(Context c, Copia k, Uri u) throws Exception {
        SimpleDateFormat dia = new SimpleDateFormat("yyyy-MM-dd", Locale.US);
        String hoy = dia.format(new Date(k.ahora()));
        String desde = q(u, "desde").isEmpty() ? hoy : q(u, "desde"), hasta = q(u, "hasta").isEmpty() ? hoy : q(u, "hasta");
        boolean credito = "1".equals(q(u, "credito"));
        List<Copia.Fila> l = new ArrayList<>();
        for (Copia.Fila f : k.indice("ventas")) {
            if (credito) {
                if ("CRÉDITO".equals(f.x.optString("estatus"))) l.add(f);
                continue;
            }
            String d = dia.format(Ui.instante(f.x.optString("fecha")));
            if (d.compareTo(desde) >= 0 && d.compareTo(hasta) <= 0) l.add(f);
        }
        JSONArray v = k.registros("ventas", l);
        double total = 0, cobrar = 0, ganancia = 0;
        int cuantas = 0;
        boolean costos = Sesion.puede(c, "ordenes.ver_costos");
        JSONObject metodos = new JSONObject();
        for (int i = 0; i < v.length(); i++) {
            JSONObject x = v.getJSONObject(i);
            if ("CANCELADA".equals(Ui.s(x, "estatus"))) continue;
            cuantas++;
            total += Ui.n(x, "neto");
            cobrar += Ui.n(x, "saldo");
            ganancia += Ui.n(x, "ganancia");
            JSONObject partes = x.optJSONObject("desglose");
            if (partes == null) {
                metodos.put(Ui.s(x, "metodo"), metodos.optDouble(Ui.s(x, "metodo"), 0) + Ui.n(x, "neto"));
            } else {
                java.util.Iterator<String> it = partes.keys();
                while (it.hasNext()) {
                    String m = it.next();
                    metodos.put(m, metodos.optDouble(m, 0) + partes.optDouble(m, 0) - ("EFECTIVO".equals(m) ? Ui.n(x, "devuelto") : 0));
                }
            }
        }
        JSONObject r = new JSONObject().put("ventas", cuantas).put("total", total).put("por_cobrar", cobrar).put("metodos", metodos);
        if (costos) r.put("ganancia", ganancia);
        return new JSONObject().put("ventas", v).put("resumen", r).put("desde", desde).put("hasta", hasta);
    }

    private static JSONObject inventario(Copia k, Uri u) throws JSONException {
        Object base = k.respuesta("inventario");
        if (!(base instanceof JSONObject)) return null;
        JSONObject r = (JSONObject) base;
        String buscar = Copia.plano(q(u, "q")), categoria = q(u, "categoria");
        String[] palabras = buscar.isEmpty() ? new String[0] : buscar.split("\\s+");
        boolean bajos = "1".equals(q(u, "bajos")), costos = false;
        List<Copia.Fila> l = new ArrayList<>();
        int enMinimo = 0;
        double valor = 0;
        for (Copia.Fila f : k.indice("inventario")) {
            if (!categoria.isEmpty() && !categoria.equals(f.x.optString("categoria"))) continue;
            if (palabras.length > 0 && !coincide(f, palabras)) continue;
            boolean bajo = f.x.optInt("hay") <= f.x.optInt("minimo");
            if (bajos && !bajo) continue;
            if (bajo && f.x.optInt("minimo") > 0) enMinimo++;
            if (f.x.has("costo")) {
                costos = true;
                valor += f.x.optInt("hay") * f.x.optDouble("costo");
            }
            l.add(f);
        }
        Collections.sort(l, (a, b) -> {
            int n = a.x.optString("categoria").compareTo(b.x.optString("categoria"));
            return n != 0 ? n : a.x.optString("nombre").compareTo(b.x.optString("nombre"));
        });
        r.put("productos", k.registros("inventario", l)).put("bajos", enMinimo);
        if (costos) r.put("valor", valor);
        return r;
    }

    private static JSONObject catalogo(Copia k) throws JSONException {
        Object base = k.respuesta("ventas/catalogo");
        if (!(base instanceof JSONObject)) return null;
        List<Copia.Fila> l = new ArrayList<>(k.indice("catalogo"));
        Collections.sort(l, (a, b) -> a.x.optString("nombre").compareTo(b.x.optString("nombre")));
        return ((JSONObject) base).put("productos", k.registros("catalogo", l));
    }

    private static long numero(String s) {
        try {
            return Long.parseLong(s);
        } catch (NumberFormatException e) {
            return 0;
        }
    }
}
