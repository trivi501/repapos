package tech.repapos.app;

import android.content.Context;
import android.net.Uri;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.HashMap;
import java.util.Iterator;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.TimeZone;

/**
 * Lo que se puede capturar sin internet: se guarda en la cola, se refleja en la copia de la tablet y se contesta a la
 * pantalla como lo haría el servidor. Solo prepara; quien sube es {@link Sincro} y quien decide es el servidor.
 */
final class Captura {

    /** No se puede guardar sin internet; el mensaje dice por qué. */
    static final class NoSePuede extends Exception {
        NoSePuede(String m) {
            super(m);
        }
    }

    private Captura() {
    }

    // ------------------------------------------------------------------ qué se puede

    /** Rutas que se pueden guardar para después. Todo lo demás (caja, cancelar, borrar, editar…) pide internet. */
    static boolean sePuede(String metodo, String ruta, JSONObject cuerpo) {
        if (!"POST".equals(metodo)) return false;
        if (ruta.equals("clientes") || ruta.equals("ordenes") || ruta.equals("telefonos") || ruta.equals("ventas") || ruta.equals("fotos")) return true;
        String accion = Ui.s(cuerpo, "accion");
        if (ruta.matches("ordenes/-?\\d+/accion")) return accion.matches("estatus|entregar|quitar_entrega|abono|liquidar");
        if (ruta.matches("telefonos/-?\\d+/accion")) return accion.matches("listo|noquedo|entregado|abono|liquidar");
        return ruta.matches("ventas/-?\\d+/abonar");
    }

    /** El registro que toca una ruta (ordenes/15/accion → 15), o 0. */
    static long registroDe(String ruta, JSONObject cuerpo) {
        if ("fotos".equals(ruta)) return cuerpo == null ? 0 : cuerpo.optLong("orden_id");
        List<String> p = Uri.parse(ruta).getPathSegments();
        return p.size() > 1 && p.get(1).matches("-?\\d+") ? Long.parseLong(p.get(1)) : 0;
    }

    static String recursoDe(String ruta) {
        return ruta.startsWith("fotos") ? "ordenes" : Uri.parse(ruta).getPathSegments().get(0);
    }

    // ------------------------------------------------------------------ números provisionales

    /** Los números provisionales (negativos) que usa un cambio y que tienen que existir antes de subirlo. */
    static List<Long> provisionales(Copia.Pendiente p) {
        List<Long> l = new ArrayList<>();
        long r = registroDe(p.ruta, p.cuerpo);
        if (r < 0) l.add(r);
        for (String k : new String[]{"cliente_id", "equipo_id", "orden_id"}) {
            long v = p.cuerpo.optLong(k);
            if (v < 0 && !l.contains(v)) l.add(v);
        }
        return l;
    }

    static long real(Copia k, long id) {
        Long r = id < 0 ? k.real(id) : null;
        return r == null ? id : r;
    }

    /** ordenes/-100/accion → ordenes/57/accion, si la orden ya subió. */
    static String rutaReal(Copia k, String ruta) {
        long id = ruta.contains("/-") ? registroDe(ruta, null) : 0;
        return id < 0 ? ruta.replaceFirst("/" + id + "(?!\\d)", "/" + real(k, id)) : ruta;
    }

    static void cuerpoReal(Copia k, JSONObject c) throws JSONException {
        for (String campo : new String[]{"cliente_id", "equipo_id", "orden_id"}) {
            long v = c.optLong(campo);
            if (v < 0) c.put(campo, real(k, v));
        }
    }

    // ------------------------------------------------------------------ guardar

    /** Guarda el cambio y devuelve lo que contestaría el servidor. */
    static JSONObject guardar(Context c, String clave, String metodo, String ruta, JSONObject original, byte[] foto) throws Exception {
        Copia k = Copia.de(c);
        if (!Sesion.dueno(c).equals(k.meta("dueno"))) throw new NoSePuede("Todavía no se guarda la copia en esta tablet. Conéctate a internet una vez.");
        if (k.vencida()) throw new NoSePuede("Pasaron más de " + Copia.DIAS + " días sin conexión. Conéctate a internet para seguir. Lo que ya capturaste no se pierde.");
        JSONObject cuerpo = new JSONObject(original.toString());
        Copia.Pendiente p = new Copia.Pendiente();
        p.clave = clave;
        p.metodo = metodo;
        p.usuario = Sesion.usuarioId(c);
        p.sucursal = Sesion.sucursalReal(c);
        p.capturado = k.ahora();
        p.recurso = recursoDe(ruta);
        p.cuerpo = cuerpo;
        p.ruta = rutaReal(k, ruta);
        cuerpoReal(k, cuerpo);
        p.registro = registroDe(p.ruta, cuerpo);
        JSONObject o = p.registro == 0 ? null : k.registro(p.recurso, p.registro);
        if (p.registro != 0 && o == null) throw new NoSePuede("Este registro no está en la copia de la tablet. Conéctate a internet para cambiarlo.");

        JSONObject base = new JSONObject();
        String mensaje;
        boolean nuevo = p.registro == 0 && foto == null;
        if (nuevo) {
            revisarNuevo(c, k, p.recurso, cuerpo);
            p.temporal = p.registro = k.provisional();
            if (!"clientes".equals(p.recurso)) p.folio = k.folio();
        }
        if (foto != null) {
            p.temporal = k.provisional();
            p.titulo = "Foto" + (o == null ? " de una orden nueva" : " del folio " + folio(o));
            p.foto = k.guardarFoto(clave, foto);
            mensaje = "Foto guardada en la tablet.";
        } else if (nuevo) {
            switch (p.recurso) {
                case "clientes":
                    p.titulo = "Cliente nuevo: " + Ui.nombreCliente(cuerpo);
                    break;
                case "ordenes":
                    p.titulo = "Reparación nueva " + p.folio;
                    break;
                case "telefonos":
                    p.titulo = "Teléfono nuevo " + p.folio + ": " + Ui.s(cuerpo, "modelo") + " de " + Ui.s(cuerpo, "locatario");
                    break;
                default:
                    p.titulo = "Venta " + p.folio;
                    break;
            }
            mensaje = p.titulo + ". Guardada en la tablet: sube sola cuando haya internet.";
        } else {
            mensaje = accion(k, p, o, base);
        }
        if (base.length() > 0) p.base = base.toString();
        try {
            k.capturar(p);
        } catch (Exception e) {
            k.borrarFoto(p.foto);
            throw e;
        }

        if (foto != null) return new JSONObject().put("id", p.temporal).put("categoria", Ui.s(cuerpo, "categoria")).put("url", "local:" + p.foto);
        JSONObject r = k.registro(p.recurso, p.registro);
        if (nuevo && ("clientes".equals(p.recurso) || "ordenes".equals(p.recurso))) return r;
        String clase = "ordenes".equals(p.recurso) ? "orden" : "telefonos".equals(p.recurso) ? "telefono" : "venta";
        return new JSONObject().put("message", nuevo ? mensaje : mensaje + " Sube cuando haya internet.").put(clase, r);
    }

    private static String folio(JSONObject o) {
        return Ui.s(o, "folio").isEmpty() ? "#" + Ui.s(o, "id") : Ui.s(o, "folio");
    }

    /** Lo que el servidor rechazaría seguro: mejor avisar ahorita que después. */
    private static void revisarNuevo(Context c, Copia k, String recurso, JSONObject b) throws NoSePuede {
        switch (recurso) {
            case "clientes":
                telefono(Ui.s(b, "telefono"), "El teléfono del cliente");
                break;
            case "ordenes":
                JSONObject cn = b.optJSONObject("cliente_nuevo");
                if (cn != null) {
                    if (!Sesion.puede(c, "clientes.crear")) throw new NoSePuede("No tienes permiso para registrar clientes nuevos.");
                    telefono(Ui.s(cn, "telefono"), "El teléfono del cliente");
                }
                if ((b.optJSONObject("equipo_nuevo") != null || b.optJSONArray("otros") != null) && !Sesion.puede(c, "equipos.crear")) {
                    throw new NoSePuede("No tienes permiso para registrar equipos nuevos.");
                }
                break;
            case "telefonos":
                if (!Ui.s(b, "whatsapp").isEmpty()) telefono(Ui.s(b, "whatsapp"), "El WhatsApp");
                break;
            case "ventas":
                Object cat = k.respuesta("ventas/catalogo");
                if (!(cat instanceof JSONObject)) throw new NoSePuede("El catálogo todavía no está en la tablet. Conéctate a internet una vez para bajarlo.");
                String sinCaja = Ui.s((JSONObject) cat, "sin_caja");
                if (!sinCaja.isEmpty()) {
                    throw new NoSePuede("La caja no estaba abierta la última vez que hubo internet, así que no se puede vender sin conexión.\n\n" + sinCaja);
                }
                break;
            default:
                break;
        }
    }

    private static void telefono(String t, String cual) throws NoSePuede {
        if (t.replaceAll("\\D", "").length() < 10) throw new NoSePuede(cual + " debe tener al menos 10 dígitos.");
    }

    /** Un botón sobre algo que ya existe. Deja en base cómo se veía, para que el servidor note si alguien más lo cambió. */
    private static String accion(Copia k, Copia.Pendiente p, JSONObject o, JSONObject base) throws Exception {
        JSONObject b = p.cuerpo;
        String accion = Ui.s(b, "accion");
        if ("ventas".equals(p.recurso)) {
            double monto = Ui.n(b, "monto"), saldo = Ui.n(o, "saldo");
            if (monto - saldo > 0.009) throw new NoSePuede("Esta venta solo debe " + Ui.dinero(saldo) + ".");
            p.titulo = "Abono de " + Ui.dinero(monto) + " a la venta " + folio(o);
            return p.titulo + ".";
        }
        boolean orden = "ordenes".equals(p.recurso);
        String quien = orden ? "Folio " + folio(o) : folio(o) + " " + Ui.s(o, "modelo");
        switch (accion) {
            case "estatus":
                base.put("estado", Ui.s(o, "estado"));
                p.titulo = quien + ": poner " + Ui.nombreEstado(Ui.s(b, "estado"));
                return p.titulo + ".";
            case "entregar":
            case "quitar_entrega":
                base.put("entregado", o.optBoolean("entregado"));
                p.titulo = quien + (accion.equals("entregar") ? ": entregar" + (b.optBoolean("todo") ? " toda la orden" : "") : ": quitar entrega");
                return p.titulo + ".";
            case "entregado":
                base.put("entregado", o.optBoolean("entregado"));
                p.titulo = quien + (o.optBoolean("entregado") ? ": quitar entrega" : ": entregar");
                return p.titulo + ".";
            case "listo":
            case "noquedo":
                String destino = destino(accion, Ui.s(o, "resultado"));
                base.put("resultado", Ui.s(o, "resultado"));
                p.titulo = quien + ": poner " + destino;
                return p.titulo + ".";
            case "liquidar":
                // se guarda como el abono de lo que se vio en pantalla: si mientras tanto cambió el precio, no se cobra otra cosa
                double debe = orden && b.optBoolean("todo") ? debeGrupo(k, o) : Ui.n(o, "saldo");
                if (debe <= 0.009) throw new NoSePuede("No tiene saldo pendiente.");
                b.put("accion", "abono").put("monto", Math.round(debe * 100) / 100.0);
                p.titulo = quien + ": liquidar " + Ui.dinero(debe);
                return p.titulo + ".";
            default:
                p.titulo = quien + ": abono de " + Ui.dinero(Ui.n(b, "monto"));
                return p.titulo + ".";
        }
    }

    /** Los botones Listo y No quedó se quitan al presionarlos otra vez. */
    static String destino(String accion, String antes) {
        String e = "listo".equals(accion) ? "LISTO" : "NO QUEDÓ";
        return e.equals(antes) ? "EN TALLER" : e;
    }

    private static List<JSONObject> grupo(Copia k, JSONObject o) {
        List<JSONObject> l = new ArrayList<>();
        JSONArray g = o.optJSONArray("grupo_ordenes");
        for (int i = 0; g != null && i < g.length(); i++) {
            JSONObject x = k.registro("ordenes", g.optJSONObject(i).optLong("id"));
            if (x != null) l.add(x);
        }
        if (l.isEmpty()) l.add(o);
        return l;
    }

    private static double debeGrupo(Copia k, JSONObject o) {
        double s = 0;
        for (JSONObject x : grupo(k, o)) s += Math.max(0, Ui.n(x, "saldo"));
        return s;
    }

    // ------------------------------------------------------------------ reflejar en la copia

    /** Pone el cambio encima de la copia. Se vuelve a llamar cada vez que baja algo nuevo y este sigue sin subir. */
    static void aplicar(Context c, Copia k, Copia.Pendiente p) throws Exception {
        if (p.sucursal != Sesion.sucursalReal(c)) return;   // la copia es de otra sucursal
        if (p.foto != null) {
            long id = real(k, p.cuerpo.optLong("orden_id"));
            JSONObject o = id == 0 ? null : k.registro("ordenes", id);
            if (o == null) return;
            foto(o, p);
            k.ponerLocal("ordenes", o);
            return;
        }
        if (p.registro == p.temporal && p.temporal != 0) {
            if ("clientes".equals(p.recurso)) k.ponerLocal("clientes", cliente(p.temporal, p.cuerpo, p));
            else if ("ordenes".equals(p.recurso)) ordenNueva(c, k, p);
            else if ("telefonos".equals(p.recurso)) telefonoNuevo(k, p);
            else ventaNueva(c, k, p);
            return;
        }
        JSONObject o = k.registro(p.recurso, real(k, p.registro));
        if (o == null) return;
        JSONObject b = p.cuerpo;
        if ("ventas".equals(p.recurso)) {
            pagar(o, p, Ui.n(b, "monto"), Ui.n(o, "neto"));
            if (Ui.n(o, "saldo") <= 0.009) o.put("estatus", "PAGADA");
        } else if ("telefonos".equals(p.recurso)) {
            JSONObject base = Copia.objeto(p.base);
            switch (Ui.s(b, "accion")) {
                case "listo":
                case "noquedo":
                    String r = destino(Ui.s(b, "accion"), Ui.s(base, "resultado"));
                    o.put("resultado", r).put("motivo_no_quedo", "NO QUEDÓ".equals(r) ? Ui.s(b, "motivo") : JSONObject.NULL);
                    pagar(o, p, 0, Ui.n(o, "total"));
                    break;
                case "entregado":
                    boolean e = !base.optBoolean("entregado");
                    o.put("entregado", e).put("fecha_entrega", e ? iso(p.capturado) : JSONObject.NULL);
                    break;
                default:
                    pagar(o, p, Ui.n(b, "monto"), Ui.n(o, "total"));
                    break;
            }
        } else {
            orden(k, p, o);
            return;
        }
        for (String w : new String[]{"aviso_url", "whatsapp"}) o.remove(w);   // dirían lo de antes
        k.ponerLocal(p.recurso, o);
    }

    private static void orden(Copia k, Copia.Pendiente p, JSONObject o) throws Exception {
        JSONObject b = p.cuerpo;
        String accion = Ui.s(b, "accion");
        boolean todo = b.optBoolean("todo");
        List<JSONObject> cambian = new ArrayList<>();
        if ("estatus".equals(accion)) {
            String e = Ui.s(b, "estado");
            o.put("estado", e).put("estado_texto", Ui.nombreEstado(e).toUpperCase(Locale.ROOT)).put("motivo_rechazo", b.opt("motivo"));
            pagar(o, p, 0, Ui.n(o, "total"));
            cambian.add(o);
        } else if (accion.endsWith("entrega") || "entregar".equals(accion)) {
            boolean e = "entregar".equals(accion);
            cambian = todo ? grupo(k, o) : cambian;
            if (!todo) cambian.add(o);
            for (JSONObject x : cambian) if (x.optBoolean("entregado") != e) x.put("entregado", e).put("fecha_entrega_real", e ? iso(p.capturado) : JSONObject.NULL);
        } else {
            double resta = Ui.n(b, "monto");
            if (todo) {
                // igual que el servidor: va llenando lo que debe cada teléfono; lo que sobre, a este
                for (JSONObject x : grupo(k, o)) {
                    if (x.optLong("id") == o.optLong("id")) x = o;
                    double parte = Math.min(resta, Math.max(0, Ui.n(x, "saldo")));
                    if (parte > 0) {
                        pagar(x, p, parte, Ui.n(x, "total"));
                        resta = Math.round((resta - parte) * 100) / 100.0;
                        if (x != o) cambian.add(x);
                    }
                }
            }
            if (resta > 0) pagar(o, p, resta, Ui.n(o, "total"));
            cambian.add(o);
        }
        for (JSONObject x : cambian) {
            // los mensajes de WhatsApp los arma el servidor: estos dirían el estatus o el saldo de antes
            JSONObject enlaces = x.optJSONObject("enlaces");
            if (enlaces != null) for (String w : new String[]{"whatsapp_ticket", "whatsapp_estatus"}) enlaces.remove(w);
            k.ponerLocal("ordenes", x);
        }
        // el resumen "Teléfonos de esta orden" también se ve en la ficha de los otros
        for (JSONObject x : grupo(k, o)) {
            JSONArray g = x.optJSONArray("grupo_ordenes");
            if (g == null || g.length() < 2) continue;
            for (int i = 0; i < g.length(); i++) {
                JSONObject r = g.getJSONObject(i);
                for (JSONObject y : cambian) if (y.optLong("id") == r.optLong("id")) {
                    for (String f : new String[]{"estado", "estado_texto", "pagado", "saldo", "entregado"}) r.put(f, y.opt(f));
                }
            }
            k.ponerLocal("ordenes", x);
        }
    }

    /** Suma lo cobrado, calcula lo que resta y agrega el renglón del cobro. monto 0 = solo recalcular. */
    private static void pagar(JSONObject o, Copia.Pendiente p, double monto, double vale) throws JSONException {
        double pagado = Math.round((Ui.n(o, "pagado") + monto) * 100) / 100.0;
        boolean noCobra = "NO QUEDÓ".equals(Ui.s(o, "resultado")) || Ui.s(o, "estado").matches("no_quedo|cancelado|rechazado");
        double saldo = noCobra ? 0 : Math.round((vale - pagado) * 100) / 100.0;
        o.put("pagado", pagado).put("saldo", saldo);
        if (o.has("estado_pago")) o.put("estado_pago", noCobra ? "NO SE COBRA" : saldo <= 0 ? "PAGADO" : "DEBE");
        if (monto == 0) return;
        JSONArray pagos = o.optJSONArray("pagos");
        if (pagos == null) o.put("pagos", pagos = new JSONArray());
        String metodo = Ui.s(p.cuerpo, "metodo");
        pagos.put(new JSONObject().put("id", -p.n).put("monto", monto).put("fecha", iso(p.capturado)).put("metodo", metodo.isEmpty() ? "EFECTIVO" : metodo)
                .put("concepto", "Cobro sin conexión, por subir"));
        if (o.has("cobros_total")) o.put("cobros_total", Ui.n(o, "cobros_total") + monto);
    }

    private static void foto(JSONObject o, Copia.Pendiente p) throws JSONException {
        JSONArray f = o.optJSONArray("fotos");
        if (f == null) o.put("fotos", f = new JSONArray());
        f.put(new JSONObject().put("id", p.temporal).put("categoria", Ui.s(p.cuerpo, "categoria")).put("url", "local:" + p.foto));
    }

    private static JSONObject cliente(long id, JSONObject d, Copia.Pendiente p) throws JSONException {
        return new JSONObject(d.toString()).put("id", id).put("created_at", iso(p.capturado)).put("sin_subir", true);
    }

    private static void ordenNueva(Context c, Copia k, Copia.Pendiente p) throws Exception {
        JSONObject b = p.cuerpo;
        long t = p.temporal;
        long clienteId = real(k, b.optLong("cliente_id")), equipoId = real(k, b.optLong("equipo_id"));
        JSONObject cn = b.optJSONObject("cliente_nuevo"), en = b.optJSONObject("equipo_nuevo");
        JSONObject cli = cn != null ? cliente(t - 1, cn, p) : k.registro("clientes", clienteId);
        if (cn != null) {
            clienteId = t - 1;
            if (k.meta("desde:clientes") != null) k.ponerLocal("clientes", cli);
        }
        JSONObject eq = en != null ? new JSONObject(en.toString()).put("id", t - 2).put("cliente_id", clienteId) : k.registro("equipos", equipoId);
        if (en != null) {
            equipoId = t - 2;
            if (k.meta("desde:equipos") != null) k.ponerLocal("equipos", new JSONObject(eq.toString()).put("cliente", cli == null ? JSONObject.NULL : cli));
        }
        JSONObject o = new JSONObject();
        for (String f : new String[]{"tipo_servicio", "falla_reportada", "observaciones", "costo_estimado", "estimado_listo_at", "bloqueo_tipo", "bloqueos",
                "revision", "estado_fisico", "notas_cliente", "notas", "visible_cliente", "extras", "tecnico_id"}) if (b.has(f)) o.put(f, b.get(f));
        comunes(o, p, t, p.folio, clienteId, cli, equipoId, eq);
        Object tecnicos = k.respuesta("ordenes-tecnicos");
        if (tecnicos instanceof JSONArray) for (int i = 0; i < ((JSONArray) tecnicos).length(); i++) {
            JSONObject x = ((JSONArray) tecnicos).getJSONObject(i);
            if (x.optLong("id") == b.optLong("tecnico_id")) o.put("tecnico", x);
        }
        // las fotos que se tomaron antes de guardar
        for (Copia.Pendiente f : k.todos(p.usuario)) {
            if (f.foto != null && !Ui.s(f.cuerpo, "lote").isEmpty() && Ui.s(f.cuerpo, "lote").equals(Ui.s(b, "lote"))) foto(o, f);
        }
        List<JSONObject> todas = new ArrayList<>();
        todas.add(o);
        JSONArray otros = b.optJSONArray("otros");
        for (int i = 0; otros != null && i < otros.length(); i++) {
            JSONObject x = otros.getJSONObject(i), n = new JSONObject();
            for (String f : new String[]{"falla_reportada", "costo_estimado", "bloqueo_tipo", "bloqueos"}) if (x.has(f)) n.put(f, x.get(f));
            if (o.has("estimado_listo_at")) n.put("estimado_listo_at", o.get("estimado_listo_at"));
            JSONObject e = new JSONObject().put("id", t - 11 - 2 * i).put("tipo", "celular").put("marca", x.opt("marca")).put("modelo", x.opt("modelo")).put("imei", x.opt("imei"));
            comunes(n, p, t - 10 - 2 * i, p.folio + "·" + (i + 2), clienteId, cli, t - 11 - 2 * i, e);
            todas.add(n);
        }
        if (todas.size() > 1) {
            JSONArray g = new JSONArray();
            for (JSONObject x : todas) {
                JSONObject r = new JSONObject().put("equipo", Ui.nombreEquipo(x.optJSONObject("equipo")));
                for (String f : new String[]{"id", "folio", "falla_reportada", "estado", "estado_texto", "total", "pagado", "saldo", "entregado"}) r.put(f, x.opt(f));
                g.put(r);
            }
            for (JSONObject x : todas) x.put("grupo_ordenes", g);
        }
        for (JSONObject x : todas) k.ponerLocal("ordenes", x);
    }

    private static void comunes(JSONObject o, Copia.Pendiente p, long id, String folio, long clienteId, JSONObject cli, long equipoId, JSONObject eq) throws JSONException {
        double total = Ui.n(o, "costo_estimado");
        JSONArray bl = o.optJSONArray("bloqueos");
        o.put("id", id).put("folio", folio).put("folio_provisional", p.folio).put("sin_subir", true)
                .put("cliente_id", clienteId).put("cliente", cli == null ? JSONObject.NULL : cli).put("equipo_id", equipoId).put("equipo", eq == null ? JSONObject.NULL : eq)
                .put("estado", "recibido").put("estado_texto", "RECIBIDO").put("entregado", false).put("es_liberacion", bl != null && bl.length() > 0)
                .put("fecha_recepcion", iso(p.capturado)).put("prioridad", "media").put("total", total).put("pagado", 0).put("saldo", total)
                .put("pagos", new JSONArray()).put("grupo_ordenes", new JSONArray());
        if (!o.has("fotos")) o.put("fotos", new JSONArray());
    }

    private static void telefonoNuevo(Copia k, Copia.Pendiente p) throws JSONException {
        JSONObject b = p.cuerpo;
        JSONObject loc = new JSONObject().put("id", 0).put("nombre", Ui.s(b, "locatario")).put("whatsapp", b.opt("whatsapp"));
        Object base = k.respuesta("telefonos?por_pagina=1");
        JSONArray ls = base instanceof JSONObject ? ((JSONObject) base).optJSONArray("locatarios") : null;
        for (int i = 0; ls != null && i < ls.length(); i++) {
            if (Copia.plano(Ui.s(ls.getJSONObject(i), "nombre")).equals(Copia.plano(Ui.s(b, "locatario")))) loc.put("id", ls.getJSONObject(i).optLong("id"));
        }
        JSONObject o = new JSONObject();
        for (String f : new String[]{"prioridad", "fecha_recibido", "modelo", "serie", "imei", "trabajo", "notas", "total", "resultado", "motivo_no_quedo", "entregado"}) o.put(f, b.opt(f));
        o.put("id", p.temporal).put("folio_provisional", p.folio).put("sin_subir", true).put("locatario_id", loc.optLong("id")).put("locatario", loc)
                .put("pagado", 0).put("estado_pago", "").put("cobros_total", 0).put("fecha_entrega", b.optBoolean("entregado") ? iso(p.capturado) : JSONObject.NULL);
        pagar(o, p, Ui.n(b, "pagado"), Ui.n(b, "total"));
        k.ponerLocal("telefonos", o);
    }

    private static void ventaNueva(Context c, Copia k, Copia.Pendiente p) throws JSONException {
        JSONObject b = p.cuerpo;
        JSONArray ls = b.getJSONArray("lineas"), det = new JSONArray();
        double sub = 0;
        for (int i = 0; i < ls.length(); i++) {
            JSONObject l = ls.getJSONObject(i);
            long pid = l.optLong("producto_id");
            int n = l.optInt("cantidad");
            double importe = n * Ui.n(l, "precio");
            sub += importe;
            JSONObject cat = k.registro("catalogo", pid), inv = k.registro("inventario", pid);
            det.put(new JSONObject().put("id", -i - 1).put("nombre", l.optJSONObject("comun") != null ? Ui.s(l.optJSONObject("comun"), "nombre") : cat == null ? "Producto" : Ui.s(cat, "nombre")).put("cantidad", n).put("precio", Ui.n(l, "precio"))
                    .put("importe", importe).put("devuelto", 0));
            if (cat != null) k.ponerLocal("catalogo", cat.put("existencia", cat.optInt("existencia") - n));
            if (inv != null) k.ponerLocal("inventario", inv.put("hay", inv.optInt("hay") - n));
        }
        double total = Math.round(Math.max(0, sub - Ui.n(b, "descuento")) * 100) / 100.0;
        boolean credito = "CRÉDITO".equals(Ui.s(b, "metodo")), locatario = "LOCATARIO".equals(Ui.s(b, "tipo"));
        JSONObject v = new JSONObject().put("id", p.temporal).put("folio", p.folio).put("folio_provisional", p.folio).put("sin_subir", true)
                .put("tipo", Ui.s(b, "tipo")).put("estatus", credito ? "CRÉDITO" : "PAGADA").put("created_at", iso(p.capturado))
                .put("user", new JSONObject().put("name", Ui.s(Sesion.usuario(c), "name"))).put("cliente_nombre", locatario ? Ui.s(b, "locatario") : Ui.s(b, "cliente_nombre"))
                .put("cliente_telefono", b.opt("cliente_telefono")).put("detalles", det).put("subtotal", sub).put("descuento", Ui.n(b, "descuento"))
                .put("total", total).put("neto", total).put("devuelto", 0).put("metodo", Ui.s(b, "metodo")).put("recibido", b.opt("recibido"))
                .put("cambio", b.isNull("recibido") ? 0 : Math.max(0, Ui.n(b, "recibido") - total)).put("pagado", 0).put("saldo", total);
        if (!credito) pagar(v, p, total, total);
        k.ponerLocal("ventas", v);
    }

    static String iso(long ms) {
        SimpleDateFormat f = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss'Z'", Locale.US);
        f.setTimeZone(TimeZone.getTimeZone("UTC"));
        return f.format(new Date(ms));
    }

    // ------------------------------------------------------------------ al subir

    /** Qué número real le tocó a cada número provisional de este cambio. */
    static Map<Long, Long> reales(Copia.Pendiente p, Object respuesta) {
        Map<Long, Long> m = new HashMap<>();
        if (p.temporal == 0 || !(respuesta instanceof JSONObject)) return m;
        JSONObject r = (JSONObject) respuesta;
        JSONObject o = r.optJSONObject("telefono") != null ? r.optJSONObject("telefono") : r.optJSONObject("venta") != null ? r.optJSONObject("venta") : r;
        long t = p.temporal;
        m.put(t, o.optLong("id"));
        if ("ordenes".equals(p.recurso) && p.foto == null) {
            m.put(t - 1, o.optLong("cliente_id"));
            m.put(t - 2, o.optLong("equipo_id"));
            JSONArray g = o.optJSONArray("grupo_ordenes");
            int n = 0;
            for (int i = 0; g != null && i < g.length(); i++) {
                long id = g.optJSONObject(i).optLong("id");
                if (id != o.optLong("id")) m.put(t - 10 - 2 * n++, id);
            }
        }
        Iterator<Long> it = m.values().iterator();
        while (it.hasNext()) if (it.next() <= 0) it.remove();
        return m;
    }

    /** "Usar lo mío": repite el cambio partiendo de como está ahora en el servidor. */
    static void imponer(Copia.Pendiente p) throws JSONException {
        JSONObject base = Copia.objeto(p.base);
        String actual = Ui.s(base, "_actual");
        base.remove("_actual");
        if (base.has("resultado")) {
            String quiero = destino(Ui.s(p.cuerpo, "accion"), Ui.s(base, "resultado"));
            // para regresarlo a "En taller" se presiona el botón del estatus que tiene ahora
            if ("EN TALLER".equals(quiero)) p.cuerpo.put("accion", "LISTO".equals(actual) ? "listo" : "noquedo");
            base.put("resultado", actual);
        } else if (base.has("estado")) {
            base.put("estado", actual);
        }
        p.base = base.toString();
    }
}
