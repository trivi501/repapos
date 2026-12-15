package tech.repapos.app;

import android.view.Gravity;
import android.view.View;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Ficha del cliente (GET /api/clientes/{id}): datos, contacto, sus equipos y sus reparaciones. */
class PCliente extends Pantalla {

    private final long id;
    private JSONObject cliente;
    private LinearLayout cuerpo;

    PCliente(long id) {
        this.id = id;
    }

    @Override
    String titulo() {
        return cliente == null ? "Cliente" : Ui.nombreCliente(cliente);
    }

    @Override
    String accion() {
        return cliente != null && Sesion.puede(app, "clientes.editar") ? "Editar" : null;
    }

    @Override
    void alAccion() {
        app.abrir(new PClienteForm(cliente));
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
        cargar();
    }

    private void cargar() {
        Api.get(app, "clientes/" + id, r -> pintar((JSONObject) r));
    }

    private void pintar(JSONObject c) {
        cliente = c;
        app.refrescarBarra();
        cuerpo.removeAllViews();

        LinearLayout t = Ui.tarjeta(app);
        t.addView(Ui.texto(app, Ui.nombreCliente(c), 22, Ui.TEXTO, true));
        String tel = Ui.s(c, "telefono");
        Ui.dato(app, t, "Teléfono", tel);
        Ui.dato(app, t, "Otro teléfono", Ui.s(c, "telefono2"));
        Ui.dato(app, t, "Correo", Ui.s(c, "email"));
        Ui.dato(app, t, "Dirección", Ui.s(c, "direccion"));
        Ui.dato(app, t, "Notas", Ui.s(c, "notas"));
        Ui.dato(app, t, "Cliente desde", Ui.fecha(Ui.s(c, "created_at")));
        if (!tel.isEmpty()) {
            t.addView(Ui.filaBotones(app,
                    Ui.boton(app, "📞 Llamar", Ui.SECUNDARIO, v -> Sistema.abrirFuera(app, "tel:" + tel.replaceAll("[^\\d+]", ""))),
                    Ui.boton(app, "💬 WhatsApp", Ui.WHATSAPP, v -> Sistema.abrirFuera(app, "https://wa.me/" + Ui.telefonoWhatsApp(tel)))));
        }
        if (!Ui.s(c, "email").isEmpty()) {
            t.addView(Ui.filaBotones(app, Ui.boton(app, "✉ Mandar correo", Ui.SECUNDARIO, v -> Sistema.abrirFuera(app, "mailto:" + Ui.s(c, "email")))));
        }
        cuerpo.addView(t);

        if (Sesion.puede(app, "ordenes.crear")) {
            cuerpo.addView(Ui.boton(app, "＋ Nueva reparación para este cliente", Ui.PRINCIPAL, v -> app.abrir(new PNuevaReparacion(c))));
        }

        JSONArray ordenes = c.optJSONArray("ordenes_reparacion");
        cuerpo.addView(Ui.titulo(app, "Reparaciones (" + (ordenes == null ? 0 : ordenes.length()) + ")"));
        if (ordenes != null && ordenes.length() > 0) {
            LinearLayout to = Ui.tarjeta(app);
            to.setPadding(0, Ui.dp(app, 4), 0, Ui.dp(app, 4));
            for (int i = ordenes.length() - 1; i >= 0; i--) {
                JSONObject o = ordenes.optJSONObject(i);
                LinearLayout f = Ui.horizontal(app);
                f.setPadding(Ui.dp(app, 14), Ui.dp(app, 10), Ui.dp(app, 14), Ui.dp(app, 10));
                f.setBackground(Ui.tocable(app, Ui.BLANCO, 0, 0));
                LinearLayout izq = Ui.vertical(app);
                izq.addView(Ui.texto(app, "#" + Ui.s(o, "folio") + "  " + Ui.fecha(Ui.s(o, "fecha_recepcion")), 15, Ui.TEXTO, true));
                TextView falla = Ui.texto(app, Ui.s(o, "falla_reportada"), 13, Ui.SUAVE, false);
                falla.setMaxLines(1);
                izq.addView(falla);
                f.addView(izq, new LinearLayout.LayoutParams(0, Ui.WC, 1));
                String est = Ui.s(o, "estado");
                f.addView(Ui.chip(app, Ui.nombreEstado(est), Ui.colorEstado(est)));
                long oid = o.optLong("id");
                f.setOnClickListener(v -> app.abrir(new PReparacion(oid)));
                to.addView(f);
            }
            cuerpo.addView(to);
        }

        JSONArray equipos = c.optJSONArray("equipos");
        if (equipos != null && equipos.length() > 0) {
            cuerpo.addView(Ui.titulo(app, "Equipos (" + equipos.length() + ")"));
            LinearLayout te = Ui.tarjeta(app);
            for (int i = 0; i < equipos.length(); i++) {
                JSONObject e = equipos.optJSONObject(i);
                TextView x = Ui.texto(app, "📱 " + Ui.nombreEquipo(e) + (Ui.s(e, "color").isEmpty() ? "" : " · " + Ui.s(e, "color"))
                        + (Ui.s(e, "imei").isEmpty() ? "" : "\n     IMEI " + Ui.s(e, "imei")), 15, Ui.TEXTO, false);
                x.setPadding(0, Ui.dp(app, 4), 0, Ui.dp(app, 4));
                x.setTextIsSelectable(true);
                te.addView(x);
            }
            cuerpo.addView(te);
        }

        if (Sesion.puede(app, "clientes.eliminar")) {
            TextView b = Ui.boton(app, "🗑 Eliminar cliente", Ui.PELIGRO, v -> app.confirmar("Eliminar cliente",
                    "¿Eliminar a " + Ui.nombreCliente(c) + "? No se puede deshacer.", "Eliminar",
                    () -> Api.delete(app, "clientes/" + id, r -> {
                        app.aviso("Cliente eliminado.");
                        app.cerrar();
                    })));
            LinearLayout.LayoutParams lp = Ui.lp(Ui.MW, Ui.WC);
            lp.topMargin = Ui.dp(app, 16);
            cuerpo.addView(b, lp);
        }
        TextView fin = new TextView(app);
        fin.setGravity(Gravity.CENTER);
        cuerpo.addView(fin);
    }
}
