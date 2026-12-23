package tech.repapos.app;

import android.app.AlertDialog;
import android.view.View;
import android.widget.LinearLayout;
import android.widget.ScrollView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Ficha de un teléfono de locatario (GET /api/telefonos/{id}) con sus botones rápidos (POST .../accion). */
class PTelefono extends Pantalla {

    private final int id;
    private JSONObject t;
    private LinearLayout cuerpo;

    PTelefono(int id) {
        this.id = id;
    }

    @Override
    String titulo() {
        return t != null && t.optLong("id") < 0 ? "Teléfono " + Ui.s(t, "folio_provisional") : "Teléfono #" + (t == null || id > 0 ? id : t.optLong("id"));
    }

    @Override
    String accion() {
        return t != null && Sesion.puede(app, "telefonos.editar") ? "✏️" : null;
    }

    @Override
    void alAccion() {
        if (t != null) app.abrir(new PTelefonoForm(t, null));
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
        Api.get(app, "telefonos/" + id, r -> pintar((JSONObject) r));
    }

    private void pintar(JSONObject x) {
        t = x;
        app.refrescarBarra();
        cuerpo.removeAllViews();
        JSONObject loc = x.optJSONObject("locatario");
        String resultado = Ui.s(x, "resultado");
        boolean entregado = x.optBoolean("entregado");
        double saldo = x.optDouble("saldo", 0);

        LinearLayout cab = Ui.tarjeta(app);
        cab.addView(Ui.texto(app, PTelefonos.prioridadMarca(Ui.s(x, "prioridad")) + Ui.s(x, "modelo"), 20, Ui.TEXTO, true));
        cab.addView(Ui.texto(app, (loc == null ? "" : Ui.s(loc, "nombre") + "  ·  ") + PTelefonos.estadoTexto(x), 15, Ui.SUAVE, false));
        if ("NO QUEDÓ".equals(resultado) && !Ui.s(x, "motivo_no_quedo").isEmpty()) {
            cab.addView(Ui.texto(app, "Motivo: " + Ui.s(x, "motivo_no_quedo"), 14, Ui.ROJO, false));
        }
        LinearLayout montos = Ui.horizontal(app);
        montos.setPadding(0, Ui.dp(app, 10), 0, 0);
        montos.addView(cifra("Total", Ui.dinero(Ui.n(x, "total")), Ui.TEXTO), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        montos.addView(cifra("Pagado", Ui.dinero(Ui.n(x, "pagado")), Ui.VERDE), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        montos.addView(cifra(Ui.s(x, "estado_pago").equals("NO SE COBRA") ? "No se cobra" : "Saldo", Ui.dinero(saldo), saldo > 0 ? Ui.ROJO : Ui.TEXTO),
                new LinearLayout.LayoutParams(0, Ui.WC, 1));
        cab.addView(montos);
        cuerpo.addView(cab);

        // botones rápidos
        boolean edita = Sesion.puede(app, "telefonos.editar"), cobra = Sesion.puede(app, "telefonos.cobrar");
        if (edita) {
            cuerpo.addView(Ui.filaBotones(app,
                    Ui.boton(app, "LISTO".equals(resultado) ? "↩ Quitar listo" : "✅ Listo", "LISTO".equals(resultado) ? Ui.SECUNDARIO : Ui.EXITO,
                            v -> accion(PReparacion.json("accion", "listo"))),
                    Ui.boton(app, "NO QUEDÓ".equals(resultado) ? "↩ Quitar no quedó" : "❌ No quedó", Ui.SECUNDARIO, v -> {
                        if ("NO QUEDÓ".equals(resultado)) accion(PReparacion.json("accion", "noquedo"));
                        else Dialogos.pedirTexto(app, "¿Por qué no quedó?", "Ej. La placa está dañada", true,
                                m -> accion(PReparacion.json("accion", "noquedo", "motivo", m)));
                    })));
            cuerpo.addView(Ui.boton(app, entregado ? "↩ Quitar entrega" : "📦 Marcar entregado", entregado ? Ui.SECUNDARIO : Ui.PRINCIPAL, v -> {
                if (!entregado && saldo > 0) app.confirmar("Entregar", "Aún debe " + Ui.dinero(saldo) + ". ¿Entregarlo de todos modos?", "Entregar",
                        () -> accion(PReparacion.json("accion", "entregado")));
                else accion(PReparacion.json("accion", "entregado"));
            }));
        }
        if (cobra && saldo > 0) {
            cuerpo.addView(Ui.filaBotones(app,
                    Ui.boton(app, "💵 Abono", Ui.SECUNDARIO, v -> Dialogos.pedirNumero(app, "Abono", "¿Cuánto abona?", "", true, 0.01,
                            "Debe " + Ui.dinero(saldo) + ".", m -> accion(PReparacion.json("accion", "abono", "monto", m)))),
                    Ui.boton(app, "✔ Liquidar " + Ui.dinero(saldo), Ui.EXITO, v -> app.confirmar("Liquidar", "¿Cobrar " + Ui.dinero(saldo)
                            + " y dejarlo pagado?", "Liquidar", () -> accion(PReparacion.json("accion", "liquidar"))))));
        }
        String aviso = Ui.s(x, "aviso_url");
        if (!aviso.isEmpty() && !entregado && !"EN TALLER".equals(resultado)) {
            cuerpo.addView(Ui.boton(app, "💬 Avisar por WhatsApp", Ui.WHATSAPP, v -> Sistema.abrirFuera(app, aviso)));
        }

        // datos
        cuerpo.addView(Ui.titulo(app, "Datos"));
        LinearLayout d = Ui.tarjeta(app);
        String prov = Ui.s(x, "folio_provisional");
        if (!prov.isEmpty()) Ui.dato(app, d, "Folio sin conexión", prov);
        if (x.optBoolean("sin_subir")) Ui.dato(app, d, "Estado", "Guardado en la tablet, por subir");
        Ui.dato(app, d, "Recibido", Ui.dia(Ui.s(x, "fecha_recibido")));
        Ui.dato(app, d, "Prioridad", Ui.s(x, "prioridad"));
        Ui.dato(app, d, "Trabajo", Ui.s(x, "trabajo"));
        Ui.dato(app, d, "Serie", Ui.s(x, "serie"));
        Ui.dato(app, d, "IMEI", Ui.s(x, "imei"));
        Ui.dato(app, d, "PIN / patrón", Sincro.fuera() ? "Solo se ve con internet" : Ui.s(x, "pin"));
        Ui.dato(app, d, "Notas", Ui.s(x, "notas"));
        if (entregado) Ui.dato(app, d, "Entregado el", Ui.fecha(Ui.s(x, "fecha_entrega")));
        if (x.has("costo")) {
            Ui.dato(app, d, "Gasto 🔒", Ui.dinero(Ui.n(x, "costo")));
            Ui.dato(app, d, "Ganancia 🔒", Ui.dinero(x.optDouble("ganancia", 0)));
        }
        if (loc != null) Ui.dato(app, d, "WhatsApp del locatario", Ui.s(loc, "whatsapp"));
        cuerpo.addView(d);

        JSONArray pagos = x.optJSONArray("pagos");
        if (pagos != null && pagos.length() > 0) {
            cuerpo.addView(Ui.titulo(app, "Cobros (" + Ui.dinero(x.optDouble("cobros_total", 0)) + ")"));
            LinearLayout l = Dialogos.lista(app);
            for (int i = 0; i < pagos.length(); i++) {
                JSONObject p = pagos.optJSONObject(i);
                double m = Ui.n(p, "monto");
                l.addView(Dialogos.fila(app, Ui.s(p, "concepto"), Ui.fecha(Ui.s(p, "fecha")) + "  ·  " + Dialogos.metodoTexto(Ui.s(p, "metodo")),
                        Ui.texto(app, Ui.dinero(m), 15, m < 0 ? Ui.ROJO : Ui.TEXTO, true), null));
            }
            cuerpo.addView(l);
        }

        if (Sesion.puede(app, "telefonos.eliminar")) {
            cuerpo.addView(Ui.boton(app, "🗑 Eliminar teléfono", Ui.PELIGRO, v -> eliminar(pagos != null && pagos.length() > 0)));
        }
    }

    private View cifra(String etiqueta, String valor, int color) {
        LinearLayout c = Ui.vertical(app);
        c.addView(Ui.texto(app, valor, 16, color, true));
        c.addView(Ui.texto(app, etiqueta, 12, Ui.SUAVE, false));
        return c;
    }

    private void accion(JSONObject cuerpoJson) {
        Api.post(app, "telefonos/" + id + "/accion", cuerpoJson, r -> {
            JSONObject o = (JSONObject) r;
            JSONObject aviso = o.optJSONObject("aviso");
            if (aviso != null && !Ui.s(aviso, "url").isEmpty()) {
                new AlertDialog.Builder(app).setTitle(Ui.s(o, "message")).setMessage(Ui.s(aviso, "texto")
                                + (aviso.optBoolean("sin_numero") ? "\n\n(El locatario no tiene WhatsApp guardado: elige a quién mandarlo.)" : ""))
                        .setPositiveButton("💬 Avisar", (a, b) -> Sistema.abrirFuera(app, Ui.s(aviso, "url")))
                        .setNegativeButton("Ahora no", null).show();
            } else {
                app.aviso(Ui.s(o, "message"));
            }
            JSONObject nuevo = o.optJSONObject("telefono");
            if (nuevo != null) cargar();
        }, (m, c) -> new AlertDialog.Builder(app).setTitle("No se pudo").setMessage(m).setPositiveButton("Entendido", null).show());
    }

    private void eliminar(boolean tieneCobros) {
        if (!tieneCobros) {
            app.confirmar("Eliminar", "¿Eliminar el teléfono #" + id + "?", "Eliminar", () -> borrar(null));
            return;
        }
        new AlertDialog.Builder(app).setTitle("Eliminar teléfono #" + id)
                .setMessage("Tiene cobros registrados. ¿Qué hago con ellos?")
                .setPositiveButton("Quitar cobros (fue error)", (a, b) -> borrar("quitar"))
                .setNeutralButton("Dejar cobros en caja", (a, b) -> borrar(null))
                .setNegativeButton("Cancelar", null).show();
    }

    private void borrar(String cobros) {
        Api.delete(app, Api.ruta("telefonos/" + id, "cobros", cobros), r -> {
            app.aviso("Teléfono eliminado.");
            app.cerrar();
        });
    }
}
