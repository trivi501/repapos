package tech.repapos.app;

import android.app.AlertDialog;
import android.app.DatePickerDialog;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.HorizontalScrollView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.Calendar;
import java.util.Locale;

/** Salidas de dinero de la caja (GET/POST/PUT/DELETE /api/salidas). Entran en el corte del turno. */
class PSalidas extends Pantalla {

    private static final SimpleDateFormat ISO = new SimpleDateFormat("yyyy-MM-dd", Locale.US);

    private String desde, hasta;   // null = hoy
    private JSONArray categorias = new JSONArray();
    private LinearLayout cuerpo, chips;
    private View chipHoy, chipAyer, chip7, chipMes, chipFechas;

    @Override
    String titulo() {
        return "Salidas de caja";
    }

    @Override
    String accion() {
        return Sesion.puede(app, "salidas.crear") ? "＋" : null;
    }

    @Override
    void alAccion() {
        editar(null);
    }

    @Override
    View crear() {
        LinearLayout raiz = Ui.vertical(app);
        HorizontalScrollView hs = new HorizontalScrollView(app);
        hs.setHorizontalScrollBarEnabled(false);
        chips = Ui.horizontal(app);
        int p = Ui.dp(app, 12);
        chips.setPadding(p, p, p, 0);
        chipHoy = chip("Hoy", 0, 0);
        chipAyer = chip("Ayer", -1, -1);
        chip7 = chip("7 días", -6, 0);
        chipMes = chip("Este mes", -99, 0);
        chipFechas = Dialogos.chipFiltro(app, "Fechas…", v -> elegirFechas());
        chips.addView(chipFechas, margen());
        hs.addView(chips);
        raiz.addView(hs);
        Dialogos.marcar(app, chips, chipHoy);

        ScrollView sv = new ScrollView(app);
        cuerpo = Ui.vertical(app);
        cuerpo.setPadding(p, p, p, p * 3);
        sv.addView(cuerpo);
        raiz.addView(sv, new LinearLayout.LayoutParams(Ui.MW, 0, 1));
        cargar();
        return raiz;
    }

    @Override
    void alVolver() {
        cargar();
    }

    private LinearLayout.LayoutParams margen() {
        LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
        lp.rightMargin = Ui.dp(app, 8);
        return lp;
    }

    /** Chip de rango: días contados desde hoy (-99 = primer día del mes). */
    private View chip(String texto, int ini, int fin) {
        TextView c = Dialogos.chipFiltro(app, texto, null);
        c.setOnClickListener(v -> {
            if (ini == 0 && fin == 0) {
                desde = hasta = null;
            } else {
                Calendar a = Calendar.getInstance(), b = Calendar.getInstance();
                if (ini == -99) a.set(Calendar.DAY_OF_MONTH, 1);
                else a.add(Calendar.DAY_OF_MONTH, ini);
                b.add(Calendar.DAY_OF_MONTH, fin);
                desde = ISO.format(a.getTime());
                hasta = ISO.format(b.getTime());
            }
            Dialogos.marcar(app, chips, c);
            cargar();
        });
        chips.addView(c, margen());
        return c;
    }

    private void elegirFechas() {
        Calendar c = Calendar.getInstance();
        new DatePickerDialog(app, (v1, a1, m1, d1) -> {
            Calendar ini = Calendar.getInstance();
            ini.set(a1, m1, d1);
            DatePickerDialog fin = new DatePickerDialog(app, (v2, a2, m2, d2) -> {
                Calendar f = Calendar.getInstance();
                f.set(a2, m2, d2);
                desde = ISO.format(ini.getTime());
                hasta = ISO.format(f.getTime());
                Dialogos.marcar(app, chips, chipFechas);
                cargar();
            }, a1, m1, d1);
            fin.setTitle("¿Hasta qué día?");
            fin.show();
        }, c.get(Calendar.YEAR), c.get(Calendar.MONTH), c.get(Calendar.DAY_OF_MONTH)).show();
    }

    private void cargar() {
        Api.get(app, Api.ruta("salidas", "desde", desde, "hasta", hasta), r -> pintar((JSONObject) r));
    }

    private void pintar(JSONObject r) {
        JSONArray c = r.optJSONArray("categorias");
        if (c != null) categorias = c;
        JSONArray lista = r.optJSONArray("salidas");
        cuerpo.removeAllViews();
        double total = 0;
        for (int i = 0; lista != null && i < lista.length(); i++) total += Ui.n(lista.optJSONObject(i), "monto");
        String rango = Ui.s(r, "desde").equals(Ui.s(r, "hasta")) ? Ui.fecha(Ui.s(r, "desde"))
                : Ui.fecha(Ui.s(r, "desde")) + " al " + Ui.fecha(Ui.s(r, "hasta"));
        LinearLayout fila = Ui.horizontal(app);
        LinearLayout a = Dialogos.cifra(app, Ui.dinero(total), "Total de salidas", Ui.ROJO);
        LinearLayout b = Dialogos.cifra(app, String.valueOf(lista == null ? 0 : lista.length()), rango, Ui.TEXTO);
        fila.addView(a, Ui.lp(app, 0, Ui.WC, 1, 0));
        View sep = new View(app);
        fila.addView(sep, Ui.lp(Ui.dp(app, 10), 1));
        fila.addView(b, Ui.lp(app, 0, Ui.WC, 1, 0));
        cuerpo.addView(fila);

        if (lista == null || lista.length() == 0) {
            cuerpo.addView(Dialogos.vacio(app, "Sin salidas en estas fechas."));
            return;
        }
        LinearLayout l = Dialogos.lista(app);
        boolean puedeEditar = Sesion.puede(app, "salidas.editar", "salidas.eliminar");
        for (int i = 0; i < lista.length(); i++) {
            JSONObject s = lista.optJSONObject(i);
            String det = Ui.fecha(Ui.s(s, "fecha")) + (Ui.s(s, "categoria").isEmpty() ? "" : "  ·  " + Ui.s(s, "categoria"))
                    + (Ui.s(s, "notas").isEmpty() ? "" : "\n" + Ui.s(s, "notas"));
            l.addView(Dialogos.fila(app, Ui.s(s, "concepto"), det, Ui.texto(app, "−" + Ui.dinero(Ui.n(s, "monto")), 15, Ui.ROJO, true),
                    puedeEditar ? v -> opciones(s) : null));
        }
        cuerpo.addView(l);
    }

    private void opciones(JSONObject s) {
        boolean ed = Sesion.puede(app, "salidas.editar"), el = Sesion.puede(app, "salidas.eliminar");
        String[] op = ed && el ? new String[]{"✏️ Editar", "🗑 Eliminar"} : ed ? new String[]{"✏️ Editar"} : new String[]{"🗑 Eliminar"};
        new AlertDialog.Builder(app).setTitle(Ui.s(s, "concepto")).setItems(op, (d, i) -> {
            if (op[i].contains("Editar")) editar(s);
            else app.confirmar("Eliminar salida", "¿Eliminar \"" + Ui.s(s, "concepto") + "\" de " + Ui.dinero(Ui.n(s, "monto")) + "?\nEl dinero vuelve a contar en la caja.",
                    "Eliminar", () -> Api.delete(app, "salidas/" + s.optInt("id"), r -> {
                        app.aviso("Salida eliminada.");
                        cargar();
                    }));
        }).show();
    }

    /** Alta (s == null) o cambio de una salida. */
    private void editar(JSONObject s) {
        LinearLayout caja = Dialogos.caja(app);
        EditText concepto = Ui.campo(app, "Ej. Pila para el reloj", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        EditText monto = Ui.campo(app, "0.00", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        EditText notas = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        String[] cat = {s == null ? "" : Ui.s(s, "categoria")};
        TextView categoria = Ui.texto(app, "", 16, Ui.TEXTO, false);
        categoria.setPadding(Ui.dp(app, 12), Ui.dp(app, 12), Ui.dp(app, 12), Ui.dp(app, 12));
        categoria.setBackground(Ui.tocable(app, Ui.BLANCO, 8, Ui.BORDE));
        Runnable verCat = () -> categoria.setText(cat[0].isEmpty() ? "Elegir categoría ▾" : cat[0] + " ▾");
        verCat.run();
        categoria.setOnClickListener(v -> {
            String[] op = new String[categorias.length()];
            for (int i = 0; i < op.length; i++) op[i] = categorias.optString(i);
            new AlertDialog.Builder(app).setTitle("Categoría").setItems(op, (d, i) -> {
                cat[0] = op[i];
                verCat.run();
            }).show();
        });
        if (s != null) {
            concepto.setText(Ui.s(s, "concepto"));
            monto.setText(Dialogos.sinCeros(Ui.n(s, "monto")));
            notas.setText(Ui.s(s, "notas"));
        }
        caja.addView(Ui.etiquetado(app, "Concepto", concepto));
        caja.addView(Ui.etiquetado(app, "Monto", monto));
        caja.addView(Ui.etiquetado(app, "Categoría", categoria));
        caja.addView(Ui.etiquetado(app, "Notas", notas));
        ScrollView sv = new ScrollView(app);
        sv.addView(caja);
        AlertDialog d = new AlertDialog.Builder(app).setTitle(s == null ? "Nueva salida" : "Editar salida").setView(sv)
                .setPositiveButton("Guardar", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(o -> {
            concepto.requestFocus();
            d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
                String c = concepto.getText().toString().trim();
                double m = Dialogos.numero(monto);
                if (c.isEmpty()) {
                    concepto.setError("Escribe en qué se gastó");
                    return;
                }
                if (Double.isNaN(m) || m <= 0) {
                    monto.setError("Escribe el monto");
                    return;
                }
                // nueva: ahora, en la hora del taller (el servidor la lee así, sin zona); editada: conserva su fecha
                String fecha = s == null ? Ui.ahoraTaller() : Ui.s(s, "fecha");
                JSONObject cuerpo = PReparacion.json("concepto", c, "monto", m, "categoria", cat[0], "fecha", fecha, "notas", notas.getText().toString().trim());
                Api.Ok ok = r -> {
                    d.dismiss();
                    app.aviso(Ui.s((JSONObject) r, "message"));
                    cargar();
                };
                Api.Falla falla = (msg, codigo) -> new AlertDialog.Builder(app).setTitle("No se pudo").setMessage(msg).setPositiveButton("Entendido", null).show();
                if (s == null) Api.post(app, "salidas", cuerpo, ok, falla);
                else Api.put(app, "salidas/" + s.optInt("id"), cuerpo, ok, falla);
            });
        });
        d.show();
    }
}
