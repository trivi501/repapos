package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.text.TextUtils;
import android.view.Gravity;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.RadioButton;
import android.widget.RadioGroup;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/**
 * Ficha de una venta (GET /api/ventas/{id}): productos, totales y pagos. Ticket PDF, ticket por WhatsApp,
 * abonar (si es a crédito), devolver piezas y cancelar.
 */
class PVenta extends Pantalla {

    private final long id;
    private JSONObject venta;
    private LinearLayout cuerpo;

    PVenta(long id) {
        this.id = id;
    }

    @Override
    String titulo() {
        return venta == null ? "Venta" : "Venta N° " + Ui.s(venta, "folio");
    }

    @Override
    String accion() {
        return Sesion.puede(app, "ventas.crear") ? "＋ Nueva" : null;
    }

    @Override
    void alAccion() {
        app.abrir(new PNuevaVenta());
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

    private void cargar() {
        Api.get(app, "ventas/" + id, r -> pintar((JSONObject) r));
    }

    private void pintar(JSONObject v) {
        venta = v;
        app.refrescarBarra();
        cuerpo.removeAllViews();
        boolean cancelada = "CANCELADA".equals(Ui.s(v, "estatus"));
        double saldo = Ui.n(v, "saldo");

        LinearLayout cab = Ui.tarjeta(app);
        LinearLayout f = Ui.horizontal(app);
        f.setGravity(Gravity.CENTER_VERTICAL);
        f.addView(Ui.texto(app, "N° " + Ui.s(v, "folio"), 22, Ui.TEXTO, true), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        boolean locatario = "LOCATARIO".equals(Ui.s(v, "tipo"));
        f.addView(Ui.chip(app, locatario ? "LOCATARIO" : "CLIENTE FINAL", locatario ? Ui.MORADO : Ui.AMARILLO));
        cab.addView(f);
        if (cancelada) cab.addView(espaciado(Ui.chip(app, "CANCELADA", Ui.ROJO)));
        else if (saldo > 0) cab.addView(espaciado(Ui.chip(app, "A CRÉDITO · DEBE " + Ui.dinero(saldo), Ui.ROJO)));
        String prov = Ui.s(v, "folio_provisional");
        if (!prov.isEmpty() && !prov.equals(Ui.s(v, "folio"))) Ui.dato(app, cab, "Folio sin conexión", prov);
        if (v.optBoolean("sin_subir")) Ui.dato(app, cab, "Estado", "Guardada en la tablet, por subir");
        JSONObject u = v.optJSONObject("user");
        Ui.dato(app, cab, "Fecha", Ui.fecha(Ui.s(v, "created_at")));
        Ui.dato(app, cab, "Vendió", u == null ? "" : Ui.s(u, "name"));
        Ui.dato(app, cab, locatario ? "Locatario" : "Cliente", Ui.s(v, "cliente_nombre"));
        Ui.dato(app, cab, "Teléfono", Ui.s(v, "cliente_telefono"));
        cuerpo.addView(cab);

        cuerpo.addView(Ui.filaBotones(app,
                Ui.boton(app, "🧾 Ticket PDF", Ui.SECUNDARIO, x -> pdf()),
                !Ui.s(v, "whatsapp").isEmpty() ? Ui.boton(app, "💬 Ticket WhatsApp", Ui.WHATSAPP, x -> Sistema.abrirFuera(app, Ui.s(v, "whatsapp"))) : null));
        if (!cancelada && saldo > 0 && Sesion.puede(app, "ventas.cobrar")) {
            cuerpo.addView(Ui.boton(app, "💵 Registrar abono", Ui.PRINCIPAL, x -> abonar(saldo)));
        }

        cuerpo.addView(Ui.titulo(app, "Productos"));
        LinearLayout lista = Dialogos.lista(app);
        JSONArray det = v.optJSONArray("detalles");
        boolean devolvibles = false;
        if (det != null) for (int i = 0; i < det.length(); i++) {
            JSONObject d = det.optJSONObject(i);
            int dev = d.optInt("devuelto");
            if (d.optInt("cantidad") - dev > 0) devolvibles = true;
            String detalle = d.optInt("cantidad") + " × " + Ui.dinero(Ui.n(d, "precio")) + (dev > 0 ? "   ·   " + dev + " devuelta(s)" : "");
            lista.addView(Dialogos.fila(app, Ui.s(d, "nombre"), detalle, Ui.texto(app, Ui.dinero(Ui.n(d, "importe")), 15, Ui.TEXTO, true), null));
        }
        cuerpo.addView(lista);

        LinearLayout tot = Ui.tarjeta(app);
        monto(tot, "Subtotal", Ui.n(v, "subtotal"), false, Ui.TEXTO);
        if (Ui.n(v, "descuento") > 0) monto(tot, "Descuento", -Ui.n(v, "descuento"), false, Ui.TEXTO);
        monto(tot, "Total", Ui.n(v, "total"), true, Ui.TEXTO);
        if (Ui.n(v, "devuelto") > 0) {
            monto(tot, "Devuelto", -Ui.n(v, "devuelto"), false, Ui.TEXTO);
            monto(tot, "Vale ahora", Ui.n(v, "neto"), true, Ui.TEXTO);
        }
        Ui.dato(app, tot, "Forma de pago", Dialogos.metodoTexto(Ui.s(v, "metodo")));
        monto(tot, "Pagado", Ui.n(v, "pagado"), false, Ui.TEXTO);
        if (saldo > 0) monto(tot, "Debe", saldo, true, Ui.ROJO);
        if (!v.isNull("recibido")) {
            monto(tot, "Pagó con", Ui.n(v, "recibido"), false, Ui.TEXTO);
            monto(tot, "Cambio", Ui.n(v, "cambio"), true, Ui.VERDE);
        }
        if (v.has("ganancia")) monto(tot, "Ganancia", Ui.n(v, "ganancia"), false, Ui.VERDE);
        cuerpo.addView(tot);

        JSONArray pagos = v.optJSONArray("pagos");
        if (pagos != null && pagos.length() > 0) {
            cuerpo.addView(Ui.titulo(app, "Movimientos de dinero"));
            LinearLayout lp = Dialogos.lista(app);
            for (int i = 0; i < pagos.length(); i++) {
                JSONObject p = pagos.optJSONObject(i);
                double m = Ui.n(p, "monto");
                lp.addView(Dialogos.fila(app, Ui.s(p, "concepto"), Ui.fecha(Ui.s(p, "fecha")) + "  ·  " + Dialogos.metodoTexto(Ui.s(p, "metodo")),
                        Ui.texto(app, Ui.dinero(m), 15, m < 0 ? Ui.ROJO : Ui.TEXTO, true), null));
            }
            cuerpo.addView(lp);
        }

        if (!cancelada) {
            View sep = new View(app);
            cuerpo.addView(sep, Ui.lp(Ui.MW, Ui.dp(app, 10)));
            if (devolvibles && Sesion.puede(app, "ventas.devolver")) {
                cuerpo.addView(Ui.boton(app, "↩ Registrar devolución", Ui.SECUNDARIO, x -> devolver()));
            }
            if (Sesion.puede(app, "ventas.cancelar")) {
                View sep2 = new View(app);
                cuerpo.addView(sep2, Ui.lp(Ui.MW, Ui.dp(app, 8)));
                cuerpo.addView(Ui.boton(app, "✖ Cancelar venta completa", Ui.PELIGRO, x -> cancelar()));
            }
        }
    }

    private View espaciado(View v) {
        LinearLayout l = Ui.horizontal(app);
        l.setPadding(0, Ui.dp(app, 6), 0, Ui.dp(app, 4));
        l.addView(v);
        return l;
    }

    private void monto(LinearLayout dentro, String etiqueta, double valor, boolean negrita, int color) {
        LinearLayout f = Ui.horizontal(app);
        f.setPadding(0, Ui.dp(app, 3), 0, Ui.dp(app, 3));
        f.addView(Ui.texto(app, etiqueta, negrita ? 16 : 15, negrita ? color : Ui.SUAVE, negrita), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        f.addView(Ui.texto(app, Ui.dinero(valor), negrita ? 17 : 15, color, negrita));
        dentro.addView(f);
    }

    private void pdf() {
        String folio = Ui.s(venta, "folio");
        Api.archivo(app, "ventas/" + id + "/pdf", r -> Sistema.guardarYOfrecer(app, (byte[]) r, "Venta-" + folio + ".pdf", "application/pdf"));
    }

    private void abonar(double saldo) {
        Dialogos.pedirNumero(app, "Abono", "Monto", Dialogos.sinCeros(saldo), true, 0.01, "Debe " + Ui.dinero(saldo) + ". El abono entra a la caja de hoy.",
                monto -> Dialogos.elegirMetodo(app, metodo ->
                        accion("abonar", PReparacion.json("monto", monto, "metodo", metodo))));
    }

    /** Cuántas piezas regresa de cada renglón y qué pasa con el dinero. */
    private void devolver() {
        LinearLayout caja = Dialogos.caja(app);
        JSONArray det = venta.optJSONArray("detalles");
        java.util.List<EditText> lista = new java.util.ArrayList<>();
        java.util.List<Long> ids = new java.util.ArrayList<>();
        for (int i = 0; det != null && i < det.length(); i++) {
            JSONObject d = det.optJSONObject(i);
            int puede = d.optInt("cantidad") - d.optInt("devuelto");
            if (puede <= 0) continue;
            EditText e = Ui.campo(app, "0 (máx. " + puede + ")", InputType.TYPE_CLASS_NUMBER);
            caja.addView(Ui.etiquetado(app, Ui.s(d, "nombre"), e));
            lista.add(e);
            ids.add(d.optLong("id"));
        }
        TextView t = Ui.texto(app, "Si ya pagó, la diferencia:", 13, Ui.SUAVE, true);
        t.setPadding(0, Ui.dp(app, 12), 0, 0);
        caja.addView(t);
        RadioGroup destino = new RadioGroup(app);
        RadioButton efectivo = new RadioButton(app);
        efectivo.setText("Se le devuelve en efectivo");
        efectivo.setId(View.generateViewId());
        destino.addView(efectivo);
        RadioButton saldoFavor = new RadioButton(app);
        saldoFavor.setText("Queda como su saldo a favor");
        saldoFavor.setId(View.generateViewId());
        if (!venta.isNull("locatario_id")) destino.addView(saldoFavor);
        destino.check(efectivo.getId());
        caja.addView(destino);
        EditText nota = Ui.campo(app, "Motivo (opcional)", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        caja.addView(Ui.etiquetado(app, "Motivo", nota));
        ScrollView sv = new ScrollView(app);
        sv.addView(caja);

        AlertDialog d = new AlertDialog.Builder(app).setTitle("Devolución").setView(sv)
                .setPositiveButton("Registrar", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(x -> d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(b -> {
            JSONObject piezas = new JSONObject();
            boolean alguna = false;
            try {
                for (int i = 0; i < lista.size(); i++) {
                    double n = Dialogos.numero(lista.get(i));
                    if (Double.isNaN(n) || n <= 0) continue;
                    piezas.put(String.valueOf(ids.get(i)), (int) n);
                    alguna = true;
                }
            } catch (Exception ignorado) {
                // claves de texto
            }
            if (!alguna) {
                app.aviso("Indica cuántas piezas regresa.");
                return;
            }
            d.dismiss();
            String dest = destino.getCheckedRadioButtonId() == saldoFavor.getId() ? "saldo_favor" : "efectivo";
            accion("devolver", PReparacion.json("piezas", piezas, "destino", dest, "nota", nota.getText().toString().trim()));
        }));
        d.show();
    }

    private void cancelar() {
        double pagado = Ui.n(venta, "pagado");
        app.confirmar("Cancelar venta", "¿Cancelar la venta N° " + Ui.s(venta, "folio") + "? Las piezas regresan al inventario"
                        + (pagado > 0 ? " y se restan " + Ui.dinero(pagado) + " de la caja de hoy" : "") + ".", "Sí, cancelar venta",
                () -> accion("cancelar", new JSONObject()));
    }

    private void accion(String que, JSONObject cuerpoPeticion) {
        Api.post(app, "ventas/" + id + "/" + que, cuerpoPeticion, r -> {
            String m = Ui.s((JSONObject) r, "message");
            if (!TextUtils.isEmpty(m)) new AlertDialog.Builder(app).setMessage(m).setPositiveButton("Listo", null).show();
            cargar();
        }, (m, c) -> new AlertDialog.Builder(app).setTitle("No se pudo").setMessage(m).setPositiveButton("Entendido", null).show());
    }
}
