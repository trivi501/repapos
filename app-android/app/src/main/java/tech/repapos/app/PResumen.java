package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Resumen por locatario (GET /api/resumen): teléfonos, lo que debe, saldo a favor y la cuenta por WhatsApp. */
class PResumen extends Pantalla {

    private LinearLayout cuerpo;

    @Override
    String titulo() {
        return "Resumen de locatarios";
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
        Api.get(app, "resumen", r -> pintar((JSONArray) r));
    }

    private void pintar(JSONArray filas) {
        cuerpo.removeAllViews();
        double debe = 0, aFavor = 0;
        int enTaller = 0, listos = 0;
        for (int i = 0; i < filas.length(); i++) {
            JSONObject f = filas.optJSONObject(i);
            debe += f.optDouble("debe", 0);
            aFavor += f.optDouble("a_favor", 0);
            enTaller += f.optInt("en_taller");
            listos += f.optInt("listos");
        }
        LinearLayout a = Ui.horizontal(app);
        a.addView(Dialogos.cifra(app, Ui.dinero(debe), "Te deben", Ui.ROJO), Ui.lp(app, 0, Ui.WC, 1, 0));
        a.addView(new View(app), Ui.lp(Ui.dp(app, 10), 1));
        a.addView(Dialogos.cifra(app, Ui.dinero(aFavor), "Saldo a favor", Ui.VERDE), Ui.lp(app, 0, Ui.WC, 1, 0));
        cuerpo.addView(a);
        LinearLayout b = Ui.horizontal(app);
        b.addView(Dialogos.cifra(app, String.valueOf(enTaller), "En taller", Ui.AZUL), Ui.lp(app, 0, Ui.WC, 1, 0));
        b.addView(new View(app), Ui.lp(Ui.dp(app, 10), 1));
        b.addView(Dialogos.cifra(app, String.valueOf(listos), "Listos sin entregar", Ui.VERDE), Ui.lp(app, 0, Ui.WC, 1, 0));
        cuerpo.addView(b);

        if (filas.length() == 0) {
            cuerpo.addView(Dialogos.vacio(app, "Todavía no hay teléfonos de locatarios."));
            return;
        }
        for (int i = 0; i < filas.length(); i++) cuerpo.addView(tarjeta(filas.optJSONObject(i)));
    }

    private View tarjeta(JSONObject f) {
        JSONObject l = f.optJSONObject("locatario");
        int id = l == null ? 0 : l.optInt("id");
        String nombre = l == null ? "" : Ui.s(l, "nombre");
        LinearLayout t = Ui.tarjeta(app);
        LinearLayout cab = Ui.horizontal(app);
        cab.addView(Ui.texto(app, nombre, 17, Ui.TEXTO, true), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        double debe = f.optDouble("debe", 0);
        cab.addView(Ui.texto(app, debe > 0 ? "Debe " + Ui.dinero(debe) : "Al corriente", 15, debe > 0 ? Ui.ROJO : Ui.VERDE, true));
        t.addView(cab);
        StringBuilder d = new StringBuilder(f.optInt("telefonos") + " teléfono(s)");
        if (f.optInt("en_taller") > 0) d.append("  ·  ").append(f.optInt("en_taller")).append(" en taller");
        if (f.optInt("listos") > 0) d.append("  ·  ").append(f.optInt("listos")).append(" listos");
        if (f.optInt("no_quedaron") > 0) d.append("  ·  ").append(f.optInt("no_quedaron")).append(" no quedaron");
        d.append("\nTotal ").append(Ui.dinero(f.optDouble("total", 0))).append("  ·  pagado ").append(Ui.dinero(f.optDouble("pagado", 0)));
        if (f.optDouble("debe_ventas", 0) > 0) d.append("\nVentas a crédito: ").append(Ui.dinero(f.optDouble("debe_ventas", 0)));
        if (f.optInt("entregados_deben") > 0) d.append("\n").append(f.optInt("entregados_deben")).append(" entregado(s) que deben");
        if (f.optDouble("a_favor", 0) != 0) d.append("\nSaldo a favor: ").append(Ui.dinero(f.optDouble("a_favor", 0)));
        TextView det = Ui.texto(app, d, 14, Ui.SUAVE, false);
        det.setPadding(0, Ui.dp(app, 4), 0, Ui.dp(app, 8));
        t.addView(det);

        String cuenta = Ui.s(f, "cuenta_url");
        t.addView(Ui.filaBotones(app,
                Sesion.puede(app, "telefonos.ver") ? Ui.boton(app, "📱 Teléfonos", Ui.SECUNDARIO, v -> app.abrir(new PTelefonos(id, nombre))) : null,
                cuenta.isEmpty() ? null : Ui.boton(app, "💬 Cuenta", Ui.WHATSAPP, v -> Sistema.abrirFuera(app, cuenta))));
        if (debe > 0 && Sesion.puede(app, "telefonos.cobrar")) {
            t.addView(Ui.boton(app, "💵 Abono a cuenta", Ui.EXITO, v -> abonoCuenta(app, id, nombre, this::cargar)));
        }
        return t;
    }

    /**
     * Abono a la cuenta del locatario (POST /api/abono-locatario/{id}): se reparte entre sus trabajos hechos que deben,
     * del más antiguo al más nuevo; lo que sobra queda de saldo a favor.
     */
    static void abonoCuenta(App app, int locatario, String nombre, Runnable listo) {
        Api.get(app, "abono-locatario/" + locatario, r -> {
            JSONObject p = (JSONObject) r;
            LinearLayout caja = Dialogos.caja(app);
            caja.addView(Ui.texto(app, "Debe de trabajos hechos: " + Ui.dinero(p.optDouble("debe_hechos", 0))
                    + " (" + p.optInt("trabajos") + ")"
                    + (p.optDouble("en_taller", 0) > 0 ? "\nEn taller (aún no se cobra): " + Ui.dinero(p.optDouble("en_taller", 0)) : ""), 14, Ui.SUAVE, false));
            EditText monto = Ui.campo(app, "0.00", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
            monto.setText(Dialogos.sinCeros(p.optDouble("debe_hechos", 0)));
            monto.setSelectAllOnFocus(true);
            caja.addView(Ui.etiquetado(app, "¿Cuánto abona?", monto));
            EditText nota = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
            caja.addView(Ui.etiquetado(app, "Nota", nota));
            AlertDialog d = new AlertDialog.Builder(app).setTitle("Abono a cuenta · " + nombre).setView(caja)
                    .setPositiveButton("Siguiente", null).setNegativeButton("Cancelar", null).create();
            d.setOnShowListener(o -> {
                monto.requestFocus();
                d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
                    double m = Dialogos.numero(monto);
                    if (Double.isNaN(m) || m <= 0) {
                        monto.setError("Escribe cuánto abona");
                        return;
                    }
                    d.dismiss();
                    Dialogos.elegirMetodo(app, metodo -> Api.post(app, "abono-locatario/" + locatario,
                            PReparacion.json("monto", m, "metodo", metodo, "nota", nota.getText().toString().trim()), res -> {
                                JSONObject o2 = (JSONObject) res;
                                JSONObject n = o2.optJSONObject("nota_pago");
                                String wa = n == null ? "" : Ui.s(n, "whatsapp");
                                AlertDialog.Builder b = new AlertDialog.Builder(app).setTitle("✅ Abono guardado")
                                        .setMessage(Ui.s(o2, "message")).setPositiveButton("Listo", null);
                                if (!wa.isEmpty()) b.setNeutralButton("💬 Mandar nota", (x, y) -> Sistema.abrirFuera(app, wa));
                                b.show();
                                if (listo != null) listo.run();
                            }, (msg, c) -> new AlertDialog.Builder(app).setTitle("No se pudo").setMessage(msg).setPositiveButton("Entendido", null).show()));
                });
            });
            d.show();
        });
    }
}
