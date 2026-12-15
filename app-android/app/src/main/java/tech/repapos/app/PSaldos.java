package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.view.View;
import android.widget.ArrayAdapter;
import android.widget.AutoCompleteTextView;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/**
 * Saldos a favor de los locatarios (GET /api/saldos). Con un locatario elegido: depósito, usar el saldo en sus
 * teléfonos que deben, devolverlo en efectivo y borrar movimientos (permiso saldos.gestionar).
 */
class PSaldos extends Pantalla {

    private final Integer locatario;   // null = la lista
    private boolean todos;
    private JSONArray nombres = new JSONArray();
    private LinearLayout cuerpo;
    private String titulo = "Saldos a favor";

    PSaldos() {
        this(null);
    }

    PSaldos(Integer locatario) {
        this.locatario = locatario;
    }

    @Override
    String titulo() {
        return titulo;
    }

    @Override
    String accion() {
        return locatario == null && Sesion.puede(app, "saldos.gestionar") ? "＋" : null;
    }

    @Override
    void alAccion() {
        deposito(null);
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
        Api.get(app, Api.ruta("saldos", "todos", todos ? "1" : null, "locatario", locatario), r -> {
            JSONObject o = (JSONObject) r;
            JSONArray n = o.optJSONArray("locatarios");
            if (n != null) nombres = n;
            if (locatario == null) pintarLista(o);
            else pintarElegido(o.optJSONObject("elegido"));
        });
    }

    private void pintarLista(JSONObject o) {
        cuerpo.removeAllViews();
        cuerpo.addView(Dialogos.cifra(app, Ui.dinero(o.optDouble("total", 0)), "Saldo a favor de todos los locatarios", Ui.VERDE));
        TextView ver = Ui.texto(app, todos ? "Ver solo los que tienen saldo" : "Ver todos los locatarios", 14, Ui.AZUL, true);
        ver.setPadding(0, Ui.dp(app, 4), 0, Ui.dp(app, 10));
        ver.setOnClickListener(v -> {
            todos = !todos;
            cargar();
        });
        cuerpo.addView(ver);
        JSONArray lista = o.optJSONArray("lista");
        if (lista == null || lista.length() == 0) {
            cuerpo.addView(Dialogos.vacio(app, "Ningún locatario tiene saldo a favor."));
            return;
        }
        LinearLayout l = Dialogos.lista(app);
        for (int i = 0; i < lista.length(); i++) {
            JSONObject x = lista.optJSONObject(i);
            double af = x.optDouble("a_favor", 0);
            l.addView(Dialogos.fila(app, Ui.s(x, "nombre"), af > 0 ? "A favor" : af < 0 ? "Saldo negativo" : "Sin saldo",
                    Ui.texto(app, Ui.dinero(af), 15, af > 0 ? Ui.VERDE : af < 0 ? Ui.ROJO : Ui.SUAVE, true),
                    v -> app.abrir(new PSaldos(x.optInt("id")))));
        }
        cuerpo.addView(l);
    }

    private void pintarElegido(JSONObject e) {
        cuerpo.removeAllViews();
        if (e == null) {
            cuerpo.addView(Dialogos.vacio(app, "No se encontró el locatario."));
            return;
        }
        titulo = Ui.s(e, "nombre");
        app.refrescarBarra();
        double af = e.optDouble("a_favor", 0), deuda = e.optDouble("deuda", 0);
        LinearLayout fila = Ui.horizontal(app);
        fila.addView(Dialogos.cifra(app, Ui.dinero(af), "A favor", af < 0 ? Ui.ROJO : Ui.VERDE), Ui.lp(app, 0, Ui.WC, 1, 0));
        View sep = new View(app);
        fila.addView(sep, Ui.lp(Ui.dp(app, 10), 1));
        fila.addView(Dialogos.cifra(app, Ui.dinero(deuda), "Debe", deuda > 0 ? Ui.ROJO : Ui.TEXTO), Ui.lp(app, 0, Ui.WC, 1, 0));
        cuerpo.addView(fila);

        boolean gestiona = Sesion.puede(app, "saldos.gestionar");
        if (gestiona) {
            cuerpo.addView(Ui.filaBotones(app,
                    Ui.boton(app, "＋ Depósito", Ui.EXITO, v -> deposito(Ui.s(e, "nombre"))),
                    af > 0 ? Ui.boton(app, "↩ Devolver", Ui.SECUNDARIO, v -> devolver(af)) : null));
        }
        String wa = Ui.s(e, "whatsapp");
        if (!wa.isEmpty()) cuerpo.addView(Ui.boton(app, "💬 Avisarle su saldo por WhatsApp", Ui.WHATSAPP, v -> Sistema.abrirFuera(app, wa)));

        // cómo se repartiría el saldo entre sus teléfonos que deben
        JSONArray plan = e.optJSONArray("plan");
        if (plan != null && plan.length() > 0) {
            cuerpo.addView(Ui.titulo(app, "Se puede usar en sus teléfonos"));
            LinearLayout l = Dialogos.lista(app);
            double suma = 0;
            for (int i = 0; i < plan.length(); i++) {
                JSONObject p = plan.optJSONObject(i);
                suma += p.optDouble("monto", 0);
                l.addView(Dialogos.fila(app, Ui.s(p, "descripcion"),
                        "Debe " + Ui.dinero(p.optDouble("debe", 0)) + (p.optBoolean("parcial") ? "  ·  abono" : "  ·  se liquida"),
                        Ui.texto(app, Ui.dinero(p.optDouble("monto", 0)), 15, Ui.VERDE, true), null));
            }
            cuerpo.addView(l);
            if (gestiona) {
                double total = suma;
                cuerpo.addView(Ui.boton(app, "✅ Usar " + Ui.dinero(total) + " del saldo", Ui.PRINCIPAL, v ->
                        app.confirmar("Usar saldo a favor", "¿Descontar " + Ui.dinero(total) + " del saldo de " + Ui.s(e, "nombre")
                                + " en sus teléfonos que deben?\nNo es dinero nuevo en la caja.", "Usar saldo", () ->
                                Api.post(app, "saldos/" + locatario + "/aplicar", new JSONObject(), r -> {
                                    aviso(Ui.s((JSONObject) r, "message"));
                                    cargar();
                                }, this::error))));
            }
        }

        JSONArray mov = e.optJSONArray("movimientos");
        cuerpo.addView(Ui.titulo(app, "Movimientos"));
        if (mov == null || mov.length() == 0) {
            cuerpo.addView(Dialogos.vacio(app, "Sin movimientos."));
            return;
        }
        LinearLayout l = Dialogos.lista(app);
        for (int i = 0; i < mov.length(); i++) {
            JSONObject m = mov.optJSONObject(i);
            double monto = Ui.n(m, "monto");
            l.addView(Dialogos.fila(app, Ui.s(m, "concepto"), Ui.s(m, "tipo") + "  ·  " + Ui.fecha(Ui.s(m, "fecha")),
                    Ui.texto(app, (monto > 0 ? "+" : "") + Ui.dinero(monto), 15, monto >= 0 ? Ui.VERDE : Ui.ROJO, true),
                    gestiona ? v -> app.confirmar("Eliminar movimiento", "¿Eliminar \"" + Ui.s(m, "concepto") + "\" (" + Ui.dinero(monto) + ")?"
                            + "\nSe deshace también su cobro, salida o descuento.", "Eliminar", () ->
                            Api.delete(app, "saldos/movimiento/" + m.optInt("id"), r -> {
                                app.aviso("Movimiento eliminado.");
                                cargar();
                            })) : null));
        }
        cuerpo.addView(l);
    }

    /** Depósito: entra a la caja de hoy como un cobro. */
    private void deposito(String nombre) {
        LinearLayout caja = Dialogos.caja(app);
        AutoCompleteTextView loc = new AutoCompleteTextView(app);
        loc.setHint("Nombre del locatario");
        loc.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        loc.setThreshold(1);
        loc.setTextSize(16);
        loc.setBackground(Ui.fondo(app, Ui.BLANCO, 8, Ui.BORDE));
        loc.setPadding(Ui.dp(app, 12), Ui.dp(app, 12), Ui.dp(app, 12), Ui.dp(app, 12));
        String[] n = new String[nombres.length()];
        for (int i = 0; i < n.length; i++) n[i] = nombres.optString(i);
        loc.setAdapter(new ArrayAdapter<>(app, android.R.layout.simple_dropdown_item_1line, n));
        if (nombre != null) {
            loc.setText(nombre);
            loc.setEnabled(false);
        }
        EditText monto = Ui.campo(app, "0.00", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        EditText nota = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        caja.addView(Ui.etiquetado(app, "Locatario", loc));
        caja.addView(Ui.etiquetado(app, "Monto", monto));
        caja.addView(Ui.etiquetado(app, "Nota", nota));
        AlertDialog d = new AlertDialog.Builder(app).setTitle("Depósito a saldo a favor").setView(caja)
                .setPositiveButton("Guardar", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(o -> {
            (nombre == null ? loc : monto).requestFocus();
            d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
                String l = loc.getText().toString().trim();
                double m = Dialogos.numero(monto);
                if (l.isEmpty()) {
                    loc.setError("Escribe el locatario");
                    return;
                }
                if (Double.isNaN(m) || m <= 0) {
                    monto.setError("Escribe el monto");
                    return;
                }
                Api.post(app, "saldos/deposito", PReparacion.json("locatario", l, "monto", m, "nota", nota.getText().toString().trim()), r -> {
                    d.dismiss();
                    aviso(Ui.s((JSONObject) r, "message"));
                    if (locatario == null) app.abrir(new PSaldos(((JSONObject) r).optInt("locatario_id")));
                    else cargar();
                }, this::error);
            });
        });
        d.show();
    }

    /** Devolución en efectivo: sale de la caja como salida. */
    private void devolver(double saldo) {
        Dialogos.pedirNumero(app, "Devolver saldo", "¿Cuánto se le regresa en efectivo?", Dialogos.sinCeros(saldo), true, 0.01,
                "Máximo " + Ui.dinero(saldo) + ". Sale de la caja como salida.", m ->
                        Api.post(app, "saldos/" + locatario + "/devolver", PReparacion.json("monto", m), r -> {
                            aviso(Ui.s((JSONObject) r, "message"));
                            cargar();
                        }, this::error));
    }

    private void aviso(String m) {
        new AlertDialog.Builder(app).setMessage(m).setPositiveButton("Listo", null).show();
    }

    private void error(String m, int c) {
        new AlertDialog.Builder(app).setTitle("No se pudo").setMessage(m).setPositiveButton("Entendido", null).show();
    }
}
