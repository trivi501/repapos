package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.text.TextUtils;
import android.view.Gravity;
import android.view.View;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.HorizontalScrollView;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.HashMap;
import java.util.List;
import java.util.Map;

/**
 * Ficha de una orden (GET /api/ordenes/{id}): datos, cobros y fotos, con las acciones del mostrador:
 * cambiar estatus, abonar, liquidar, entregar, avisar por WhatsApp, recibo PDF (imprimir o compartir) y fotos.
 */
class PReparacion extends Pantalla {

    private static final String[] METODOS = {"EFECTIVO", "TARJETA", "TRANSFERENCIA"};
    private static final String[] METODOS_TEXTO = {"💵 Efectivo", "💳 Tarjeta", "🏦 Transferencia"};

    private final long id;
    private JSONObject orden;
    private LinearLayout cuerpo;

    PReparacion(long id) {
        this.id = id;
    }

    @Override
    String titulo() {
        return orden == null ? "Reparación" : "Folio #" + Ui.s(orden, "folio");
    }

    @Override
    String accion() {
        return Sesion.puede(app, "ordenes.editar") ? "Editar" : null;
    }

    @Override
    void alAccion() {
        app.abrir(new PNuevaReparacion(id));
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        cuerpo = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        cuerpo.setPadding(p, p, p, p * 3);
        sv.addView(cuerpo);
        cargar();
        return sv;
    }

    @Override
    void alVolver() {
        cargar();   // pudo cambiar en la web (Editar) o en otra ficha
    }

    private void cargar() {
        Api.get(app, "ordenes/" + id, r -> pintar((JSONObject) r), (m, c) -> {
            if (orden == null) {
                cuerpo.removeAllViews();
                TextView t = Ui.texto(app, m, 15, Ui.ROJO, false);
                t.setPadding(0, Ui.dp(app, 30), 0, 0);
                t.setGravity(Gravity.CENTER);
                cuerpo.addView(t);
                cuerpo.addView(Ui.boton(app, "Reintentar", Ui.SECUNDARIO, v -> cargar()));
            } else {
                app.aviso(m);
            }
        });
    }

    // ------------------------------------------------------------------ pintar

    private void pintar(JSONObject o) {
        orden = o;
        app.refrescarBarra();
        cuerpo.removeAllViews();

        String est = Ui.s(o, "estado");
        JSONObject cli = o.optJSONObject("cliente");
        JSONObject eq = o.optJSONObject("equipo");

        // encabezado
        LinearLayout cab = Ui.tarjeta(app);
        LinearLayout f = Ui.horizontal(app);
        f.addView(Ui.texto(app, "#" + Ui.s(o, "folio"), 24, Ui.TEXTO, true), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        f.addView(Ui.chip(app, Ui.s(o, "estado_texto").isEmpty() ? Ui.nombreEstado(est) : Ui.s(o, "estado_texto"), Ui.colorEstado(est)));
        cab.addView(f);
        LinearLayout marcas = Ui.horizontal(app);
        marcas.setPadding(0, Ui.dp(app, 6), 0, 0);
        if (o.optBoolean("es_liberacion")) marcas.addView(conMargen(Ui.chip(app, "LIBERACIÓN", Ui.MORADO)));
        if (o.optBoolean("entregado")) marcas.addView(conMargen(Ui.chip(app, "ENTREGADO " + Ui.fecha(Ui.s(o, "fecha_entrega_real")), Ui.GRIS)));
        if (!Ui.s(o, "prioridad").isEmpty() && !"media".equals(Ui.s(o, "prioridad")))
            marcas.addView(conMargen(Ui.chip(app, "PRIORIDAD " + Ui.s(o, "prioridad").toUpperCase(), "alta".equals(Ui.s(o, "prioridad")) ? Ui.ROJO : Ui.GRIS)));
        if (marcas.getChildCount() > 0) cab.addView(marcas);
        String prov = Ui.s(o, "folio_provisional");
        if (!prov.isEmpty() && !prov.equals(Ui.s(o, "folio"))) Ui.dato(app, cab, "Folio sin conexión", prov);
        if (o.optBoolean("sin_subir")) Ui.dato(app, cab, "Estado", "Guardada en la tablet, por subir");
        Ui.dato(app, cab, "Recibido", Ui.fecha(Ui.s(o, "fecha_recepcion")));
        Ui.dato(app, cab, "Listo aprox.", Ui.fecha(Ui.s(o, "estimado_listo_at")));
        Ui.dato(app, cab, "Técnico", Ui.s(o.optJSONObject("tecnico"), "name"));
        Ui.dato(app, cab, "N° de orden", Ui.s(o, "numero_orden"));
        cuerpo.addView(cab);

        // botones principales
        cuerpo.addView(botonesAcciones(o));

        // cliente
        cuerpo.addView(Ui.titulo(app, "Cliente"));
        LinearLayout tc = Ui.tarjeta(app);
        TextView nombre = Ui.texto(app, Ui.nombreCliente(cli) + "  ›", 18, Ui.AZUL, true);
        if (cli != null) nombre.setOnClickListener(v -> app.abrir(new PCliente(cli.optLong("id"))));
        tc.addView(nombre);
        String tel = Ui.s(cli, "telefono");
        Ui.dato(app, tc, "Teléfono", tel);
        Ui.dato(app, tc, "Otro teléfono", Ui.s(cli, "telefono2"));
        Ui.dato(app, tc, "Correo", Ui.s(cli, "email"));
        if (!tel.isEmpty()) {
            tc.addView(Ui.filaBotones(app,
                    Ui.boton(app, "📞 Llamar", Ui.SECUNDARIO, v -> Sistema.abrirFuera(app, "tel:" + tel.replaceAll("[^\\d+]", ""))),
                    Ui.boton(app, "💬 WhatsApp", Ui.WHATSAPP, v -> Sistema.abrirFuera(app, "https://wa.me/" + Ui.telefonoWhatsApp(tel)))));
        }
        cuerpo.addView(tc);

        // equipo
        cuerpo.addView(Ui.titulo(app, "Equipo"));
        LinearLayout te = Ui.tarjeta(app);
        te.addView(Ui.texto(app, Ui.nombreEquipo(eq), 18, Ui.TEXTO, true));
        Ui.dato(app, te, "Tipo", Ui.s(eq, "tipo"));
        Ui.dato(app, te, "Color", Ui.s(eq, "color"));
        Ui.dato(app, te, "IMEI / serie", Ui.s(eq, "imei"));
        Ui.dato(app, te, "Accesorios", Ui.s(eq, "accesorios"));
        String bt = Ui.s(o, "bloqueo_tipo");
        if (!bt.isEmpty() && !"ninguno".equals(bt)) {
            String valor = Ui.s(o, "bloqueo_valor");
            if ("patron".equals(bt) && !Ui.s(o, "bloqueo_pin").isEmpty()) valor += "  (PIN " + Ui.s(o, "bloqueo_pin") + ")";
            Ui.dato(app, te, "patron".equals(bt) ? "Patrón" : "pin".equals(bt) ? "PIN" : "Contraseña", !valor.isEmpty() ? valor : Sincro.fuera() ? "Solo se ve con internet" : "—");
        }
        JSONArray bloqueos = o.optJSONArray("bloqueos");
        if (bloqueos != null && bloqueos.length() > 0) {
            StringBuilder s = new StringBuilder();
            for (int i = 0; i < bloqueos.length(); i++) s.append(i > 0 ? ", " : "").append(bloqueos.optString(i));
            Ui.dato(app, te, "Bloqueos", s.toString());
        }
        cuerpo.addView(te);

        // trabajo
        cuerpo.addView(Ui.titulo(app, "Trabajo"));
        LinearLayout tt = Ui.tarjeta(app);
        Ui.dato(app, tt, "Falla", Ui.s(o, "falla_reportada"));
        Ui.dato(app, tt, "Observaciones", Ui.s(o, "observaciones"));
        Ui.dato(app, tt, "Diagnóstico", Ui.s(o, "diagnostico"));
        Ui.dato(app, tt, "Solución", Ui.s(o, "solucion"));
        Ui.dato(app, tt, "Motivo", Ui.s(o, "motivo_rechazo"));
        Ui.dato(app, tt, "Notas", Ui.s(o, "notas"));
        Ui.dato(app, tt, "Para el cliente", Ui.s(o, "notas_cliente"));
        if (tt.getChildCount() > 0) cuerpo.addView(tt);

        // otros teléfonos de la misma orden
        JSONArray grupo = o.optJSONArray("grupo_ordenes");
        if (grupo != null && grupo.length() > 1) {
            cuerpo.addView(Ui.titulo(app, "Teléfonos de esta orden (" + grupo.length() + ")"));
            LinearLayout tg = Ui.tarjeta(app);
            tg.setPadding(0, Ui.dp(app, 4), 0, Ui.dp(app, 4));
            for (int i = 0; i < grupo.length(); i++) {
                JSONObject g = grupo.optJSONObject(i);
                long gid = g.optLong("id");
                LinearLayout fg = Ui.horizontal(app);
                fg.setPadding(Ui.dp(app, 14), Ui.dp(app, 8), Ui.dp(app, 14), Ui.dp(app, 8));
                LinearLayout izq = Ui.vertical(app);
                izq.addView(Ui.texto(app, "#" + Ui.s(g, "folio") + "  " + Ui.s(g, "equipo"), 15, gid == id ? Ui.NARANJA : Ui.TEXTO, true));
                izq.addView(Ui.texto(app, Ui.s(g, "falla_reportada"), 13, Ui.SUAVE, false));
                fg.addView(izq, new LinearLayout.LayoutParams(0, Ui.WC, 1));
                fg.addView(Ui.chip(app, Ui.s(g, "estado_texto"), Ui.colorEstado(Ui.s(g, "estado"))));
                if (gid != id) {
                    fg.setBackground(Ui.tocable(app, Ui.BLANCO, 0, 0));
                    fg.setOnClickListener(v -> app.abrir(new PReparacion(gid)));
                }
                tg.addView(fg);
            }
            cuerpo.addView(tg);
        }

        // dinero
        cuerpo.addView(Ui.titulo(app, "Cobro"));
        LinearLayout td = Ui.tarjeta(app);
        double total = Ui.n(o, "total"), pagado = Ui.n(o, "pagado"), saldo = Ui.n(o, "saldo");
        LinearLayout montos = Ui.horizontal(app);
        montos.addView(monto("Total", total, Ui.TEXTO), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        montos.addView(monto("Pagado", pagado, Ui.VERDE), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        montos.addView(monto("Saldo", saldo, saldo > 0.009 ? Ui.ROJO : Ui.VERDE), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        td.addView(montos);
        if (o.has("ganancia")) Ui.dato(app, td, "Ganancia", Ui.dinero(Ui.n(o, "ganancia")));
        JSONArray pagos = o.optJSONArray("pagos");
        if (pagos != null && pagos.length() > 0) {
            TextView tp = Ui.texto(app, "Cobros (mantén presionado para quitar uno mal capturado)", 12, Ui.SUAVE, false);
            tp.setPadding(0, Ui.dp(app, 10), 0, Ui.dp(app, 2));
            td.addView(tp);
            for (int i = 0; i < pagos.length(); i++) {
                JSONObject pg = pagos.optJSONObject(i);
                LinearLayout fp = Ui.horizontal(app);
                fp.setPadding(0, Ui.dp(app, 6), 0, Ui.dp(app, 6));
                fp.addView(Ui.texto(app, Ui.fecha(Ui.s(pg, "fecha")) + "  " + Ui.s(pg, "concepto") + " · " + Ui.s(pg, "metodo"), 14, Ui.SUAVE, false),
                        new LinearLayout.LayoutParams(0, Ui.WC, 1));
                fp.addView(Ui.texto(app, Ui.dinero(Ui.n(pg, "monto")), 15, Ui.TEXTO, true));
                if (Sesion.puede(app, "ordenes.cobrar")) {
                    long pagoId = pg.optLong("id");
                    String desc = Ui.dinero(Ui.n(pg, "monto")) + " del " + Ui.fecha(Ui.s(pg, "fecha"));
                    fp.setOnLongClickListener(v -> {
                        app.confirmar("Quitar cobro", "¿Quitar el cobro de " + desc + "? Solo se puede si su turno no tiene corte.", "Quitar",
                                () -> accion(json("accion", "quitar_cobro", "pago_id", pagoId)));
                        return true;
                    });
                }
                td.addView(fp);
            }
        }
        cuerpo.addView(td);

        // fotos
        pintarFotos(o.optJSONArray("fotos"));

        // documentos y WhatsApp
        cuerpo.addView(Ui.titulo(app, "Comprobante y avisos"));
        JSONObject enl = o.optJSONObject("enlaces");
        LinearLayout tw = Ui.tarjeta(app);
        tw.addView(Ui.filaBotones(app,
                Ui.boton(app, "🧾 Recibo PDF", Ui.SECUNDARIO, v -> recibo()),
                Ui.boton(app, "🔗 Compartir enlace", Ui.SECUNDARIO, v -> {
                    if (Ui.s(enl, "publico").isEmpty()) app.aviso("El enlace se crea cuando suba la orden.");
                    else Sistema.compartirTexto(app, "Orden #" + Ui.s(o, "folio"), "Consulta tu orden #" + Ui.s(o, "folio") + ":", Ui.s(enl, "publico"));
                })));
        if (enl != null) {
            tw.addView(Ui.filaBotones(app,
                    Ui.boton(app, "💬 Mandar ticket", Ui.WHATSAPP, v -> whatsapp(Ui.s(enl, "whatsapp_ticket"))),
                    Ui.boton(app, "💬 Avisar estatus", Ui.WHATSAPP, v -> whatsapp(Ui.s(enl, "whatsapp_estatus")))));
            if (Ui.s(o, "firmado_at").isEmpty() && !Ui.s(enl, "whatsapp_firma").isEmpty()) {
                tw.addView(Ui.filaBotones(app, Ui.boton(app, "✍ Pedir firma por WhatsApp", Ui.SECUNDARIO, v -> whatsapp(Ui.s(enl, "whatsapp_firma")))));
            }
        }
        if (!Ui.s(o, "firmado_at").isEmpty()) Ui.dato(app, tw, "Firmó", Ui.fecha(Ui.s(o, "firmado_at")));
        cuerpo.addView(tw);

        if (Sesion.puede(app, "ordenes.eliminar")) {
            TextView borrar = Ui.boton(app, "🗑 Eliminar orden", Ui.PELIGRO, v -> app.confirmar("Eliminar orden",
                    "¿Eliminar la orden #" + Ui.s(o, "folio") + "? No se puede deshacer.", "Eliminar",
                    () -> Api.delete(app, "ordenes/" + id, r -> {
                        app.aviso("Orden eliminada.");
                        app.cerrar();
                    })));
            LinearLayout.LayoutParams lp = Ui.lp(Ui.MW, Ui.WC);
            lp.topMargin = Ui.dp(app, 16);
            cuerpo.addView(borrar, lp);
        }
    }

    private View botonesAcciones(JSONObject o) {
        LinearLayout caja = Ui.vertical(app);
        boolean estatus = Sesion.puede(app, "ordenes.cambiar_estado", "ordenes.editar");
        boolean cobrar = Sesion.puede(app, "ordenes.cobrar");
        double saldo = Ui.n(o, "saldo");
        boolean entregado = o.optBoolean("entregado");

        caja.addView(Ui.filaBotones(app,
                estatus ? Ui.boton(app, "🔄 Cambiar estatus", Ui.PRINCIPAL, v -> cambiarEstatus()) : null,
                estatus ? Ui.boton(app, entregado ? "↩ Quitar entrega" : "✅ Entregar", entregado ? Ui.SECUNDARIO : Ui.EXITO, v -> entregar(entregado)) : null));
        if (cobrar) {
            caja.addView(Ui.filaBotones(app,
                    Ui.boton(app, "💵 Abonar", Ui.SECUNDARIO, v -> abonar()),
                    saldo > 0.009 ? Ui.boton(app, "Liquidar " + Ui.dinero(saldo), Ui.SECUNDARIO, v -> liquidar(saldo)) : null));
        }
        return caja;
    }

    private View monto(String etiqueta, double v, int color) {
        LinearLayout c = Ui.vertical(app);
        c.setGravity(Gravity.CENTER);
        c.addView(Ui.texto(app, etiqueta, 13, Ui.SUAVE, false));
        c.addView(Ui.texto(app, Ui.dinero(v), 17, color, true));
        return c;
    }

    private View conMargen(View v) {
        LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
        lp.rightMargin = Ui.dp(app, 6);
        v.setLayoutParams(lp);
        return v;
    }

    // ------------------------------------------------------------------ fotos

    private void pintarFotos(JSONArray fotos) {
        int n = fotos == null ? 0 : fotos.length();
        boolean puede = Sesion.puede(app, "ordenes.editar");
        if (n == 0 && !puede) return;
        cuerpo.addView(Ui.titulo(app, "Fotos" + (n > 0 ? " (" + n + ")" : "")));
        LinearLayout tf = Ui.tarjeta(app);
        if (n > 0) {
            HorizontalScrollView hs = new HorizontalScrollView(app);
            LinearLayout fila = Ui.horizontal(app);
            int lado = Ui.dp(app, 110);
            for (int i = 0; i < n; i++) {
                JSONObject foto = fotos.optJSONObject(i);
                String url = urlFoto(Ui.s(foto, "url"));
                LinearLayout c = Ui.vertical(app);
                ImageView img = new ImageView(app);
                img.setScaleType(ImageView.ScaleType.CENTER_CROP);
                img.setBackground(Ui.fondo(app, 0xFFE5E7EB, 8, 0));
                img.setClipToOutline(true);
                Imagenes.cargar(img, url, 300);
                c.addView(img, Ui.lp(lado, lado));
                TextView cat = Ui.texto(app, Ui.s(foto, "categoria"), 12, Ui.SUAVE, false);
                cat.setGravity(Gravity.CENTER);
                c.addView(cat, Ui.lp(lado, Ui.WC));
                img.setOnClickListener(v -> {
                    if (url.startsWith("local:")) app.aviso("Esta foto todavía no sube.");
                    else if (Sincro.fuera()) app.sinInternet();
                    else Sistema.abrirFuera(app, url);
                });
                if (puede) {
                    long fid = foto.optLong("id");
                    img.setOnLongClickListener(v -> {
                        app.confirmar("Eliminar foto", "¿Eliminar esta foto de la orden?", "Eliminar",
                                () -> Api.delete(app, "fotos/" + fid, r -> cargar()));
                        return true;
                    });
                }
                LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
                lp.rightMargin = Ui.dp(app, 8);
                fila.addView(c, lp);
            }
            hs.addView(fila);
            tf.addView(hs);
        }
        if (puede) {
            TextView b = Ui.boton(app, "📷 Agregar foto", Ui.SECUNDARIO, v -> agregarFoto());
            LinearLayout.LayoutParams lp = Ui.lp(Ui.MW, Ui.WC);
            lp.topMargin = Ui.dp(app, n > 0 ? 10 : 0);
            tf.addView(b, lp);
        }
        cuerpo.addView(tf);
    }

    static String urlFoto(String url) {
        if (url.startsWith("local:")) return url;
        if (url.startsWith("http")) {
            // si el servidor arma la dirección con localhost (pruebas), se cambia por el servidor real
            android.net.Uri u = android.net.Uri.parse(url);
            String host = u.getHost() == null ? "" : u.getHost();
            String ruta = u.getEncodedPath() == null ? "" : u.getEncodedPath();
            // las del propio servidor, siempre por la dirección segura de la app (Android no abre http://)
            if (host.equals("localhost") || host.equals("127.0.0.1") || ruta.startsWith("/storage/")) return Api.SERVIDOR + ruta;
            return url;
        }
        return Api.SERVIDOR + (url.startsWith("/") ? "" : "/") + url;
    }

    private void agregarFoto() {
        String[] cats = {"antes", "proceso", "despues"};
        new AlertDialog.Builder(app).setTitle("¿Qué foto es?")
                .setItems(new String[]{"Antes (como llegó)", "Proceso", "Después (ya reparado)"}, (d, i) ->
                        app.pedirFotos(fotos -> subirFotos(fotos, cats[i], 0)))
                .show();
    }

    private void subirFotos(List<byte[]> fotos, String categoria, int i) {
        if (i >= fotos.size()) {
            app.aviso(fotos.size() == 1 ? "Foto guardada." : fotos.size() + " fotos guardadas.");
            cargar();
            return;
        }
        Map<String, String> campos = new HashMap<>();
        campos.put("orden_id", String.valueOf(id));
        campos.put("categoria", categoria);
        Api.foto(app, "fotos", fotos.get(i), campos, r -> subirFotos(fotos, categoria, i + 1));
    }

    // ------------------------------------------------------------------ acciones

    private void cambiarEstatus() {
        boolean liberacion = orden.optBoolean("es_liberacion");
        String[] claves = liberacion
                ? new String[]{"recibido", "en_proceso", "reparado", "rechazado"}
                : new String[]{"recibido", "diagnostico", "en_reparacion", "esperando_repuesto", "reparado", "no_quedo", "cancelado"};
        String actual = Ui.s(orden, "estado");
        String[] nombres = new String[claves.length];
        int marcado = -1;
        for (int i = 0; i < claves.length; i++) {
            nombres[i] = Ui.nombreEstado(claves[i]);
            if (claves[i].equals(actual)) marcado = i;
        }
        new AlertDialog.Builder(app).setTitle("Nuevo estatus")
                .setSingleChoiceItems(nombres, marcado, (d, i) -> {
                    d.dismiss();
                    String nuevo = claves[i];
                    if (nuevo.equals(actual)) return;
                    if (nuevo.equals("no_quedo") || nuevo.equals("rechazado")) {
                        pedirTexto(nuevo.equals("no_quedo") ? "¿Por qué no quedó?" : "¿Por qué se rechazó?",
                                motivo -> accion(json("accion", "estatus", "estado", nuevo, "motivo", motivo)));
                    } else {
                        accion(json("accion", "estatus", "estado", nuevo));
                    }
                })
                .setNegativeButton("Cancelar", null)
                .show();
    }

    private void entregar(boolean yaEntregado) {
        JSONArray grupo = orden.optJSONArray("grupo_ordenes");
        boolean varios = grupo != null && grupo.length() > 1;
        double saldo = Ui.n(orden, "saldo");
        if (yaEntregado) {
            app.confirmar("Quitar entrega", "¿Marcar la orden #" + Ui.s(orden, "folio") + " como NO entregada?", "Quitar",
                    () -> accion(json("accion", "quitar_entrega")));
            return;
        }
        String msg = "¿Entregar el equipo al cliente?" + (saldo > 0.009 ? "\n\nOjo: aún debe " + Ui.dinero(saldo) + "." : "");
        AlertDialog.Builder b = new AlertDialog.Builder(app).setTitle("Entregar").setMessage(msg)
                .setPositiveButton(varios ? "Solo este" : "Entregar", (d, i) -> accion(json("accion", "entregar")))
                .setNegativeButton("Cancelar", null);
        if (varios) b.setNeutralButton("Todos (" + grupo.length() + ")", (d, i) -> accion(json("accion", "entregar", "todo", true)));
        b.show();
    }

    private void abonar() {
        LinearLayout caja = Ui.vertical(app);
        int p = Ui.dp(app, 20);
        caja.setPadding(p, Ui.dp(app, 8), p, 0);
        EditText monto = Ui.campo(app, "0.00", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        caja.addView(Ui.etiquetado(app, "Monto", monto));
        JSONArray grupo = orden.optJSONArray("grupo_ordenes");
        CheckBox todo = new CheckBox(app);
        todo.setText("Abonar a toda la orden (" + (grupo == null ? 1 : grupo.length()) + " teléfonos)");
        if (grupo != null && grupo.length() > 1) caja.addView(todo);
        AlertDialog d = new AlertDialog.Builder(app).setTitle("Abono").setView(caja)
                .setPositiveButton("Siguiente", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(x -> {
            monto.requestFocus();
            d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
                double m;
                try {
                    m = Double.parseDouble(monto.getText().toString().replace(",", "").replace("$", ""));
                } catch (Exception e) {
                    m = 0;
                }
                if (m <= 0) {
                    monto.setError("Escribe el monto");
                    return;
                }
                d.dismiss();
                double cuanto = m;
                elegirMetodo(metodo -> accion(json("accion", "abono", "monto", cuanto, "metodo", metodo, "todo", todo.isChecked())));
            });
        });
        d.show();
    }

    private void liquidar(double saldo) {
        JSONArray grupo = orden.optJSONArray("grupo_ordenes");
        boolean varios = grupo != null && grupo.length() > 1;
        elegirMetodo(metodo -> {
            if (!varios) {
                accion(json("accion", "liquidar", "metodo", metodo));
                return;
            }
            new AlertDialog.Builder(app).setTitle("Liquidar")
                    .setItems(new String[]{"Solo este teléfono (" + Ui.dinero(saldo) + ")", "Toda la orden"}, (d, i) ->
                            accion(json("accion", "liquidar", "metodo", metodo, "todo", i == 1)))
                    .show();
        });
    }

    private void elegirMetodo(java.util.function.Consumer<String> listo) {
        new AlertDialog.Builder(app).setTitle("¿Cómo pagó?")
                .setItems(METODOS_TEXTO, (d, i) -> listo.accept(METODOS[i]))
                .setNegativeButton("Cancelar", null)
                .show();
    }

    private void pedirTexto(String titulo, java.util.function.Consumer<String> listo) {
        EditText t = Ui.campo(app, "Escribe el motivo", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        LinearLayout caja = Ui.vertical(app);
        int p = Ui.dp(app, 20);
        caja.setPadding(p, Ui.dp(app, 8), p, 0);
        caja.addView(t);
        AlertDialog d = new AlertDialog.Builder(app).setTitle(titulo).setView(caja)
                .setPositiveButton("Guardar", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(x -> d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String s = t.getText().toString().trim();
            if (s.isEmpty()) {
                t.setError("Escribe el motivo");
                return;
            }
            d.dismiss();
            listo.accept(s);
        }));
        d.show();
    }

    /** POST /api/ordenes/{id}/accion: responde con el mensaje, la orden al día y, si toca, el aviso de WhatsApp. */
    private void accion(JSONObject cuerpo) {
        Api.post(app, "ordenes/" + id + "/accion", cuerpo, r -> {
            JSONObject o = (JSONObject) r;
            if (o.optJSONObject("orden") != null) pintar(o.getJSONObject("orden"));
            String m = Ui.s(o, "message");
            JSONObject aviso = o.optJSONObject("aviso");
            if (aviso != null && !aviso.optBoolean("sin_numero") && !Ui.s(aviso, "url").isEmpty()) {
                new AlertDialog.Builder(app).setTitle(m.isEmpty() ? "Listo" : m)
                        .setMessage(Ui.s(aviso, "texto"))
                        .setPositiveButton("💬 Avisar por WhatsApp", (d, i) -> Sistema.abrirFuera(app, Ui.s(aviso, "url")))
                        .setNegativeButton("Ahora no", null)
                        .show();
            } else if (!m.isEmpty()) {
                app.aviso(m);
            }
        }, (m, c) -> new AlertDialog.Builder(app).setTitle("No se pudo").setMessage(m).setPositiveButton("Entendido", null).show());
    }

    private boolean porSubir() {
        return orden.optBoolean("sin_subir") || Copia.de(app).conCambios("ordenes", orden.optLong("id"));
    }

    private void whatsapp(String url) {
        if (TextUtils.isEmpty(url)) {
            app.aviso(porSubir() ? "El mensaje se arma cuando suban los cambios de esta orden." : "El cliente no tiene teléfono registrado.");
            return;
        }
        Sistema.abrirFuera(app, url);
    }

    private void recibo() {
        String folio = Ui.s(orden, "folio");
        Api.archivo(app, "ordenes/" + id + "/pdf", r -> Sistema.guardarYOfrecer(app, (byte[]) r, "Orden-" + folio + ".pdf", "application/pdf"));
    }

    /** {"accion": "estatus", "estado": "reparado"} a partir de pares. */
    static JSONObject json(Object... pares) {
        JSONObject o = new JSONObject();
        try {
            for (int i = 0; i + 1 < pares.length; i += 2) o.put(String.valueOf(pares[i]), pares[i + 1]);
        } catch (Exception ignorado) {
            // las claves siempre son texto
        }
        return o;
    }

}
