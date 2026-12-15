package tech.repapos.app;

import android.app.AlertDialog;
import android.os.Handler;
import android.os.Looper;
import android.text.Editable;
import android.text.InputType;
import android.text.TextUtils;
import android.text.TextWatcher;
import android.view.Gravity;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.function.Consumer;

/** Diálogos y piezas que usan varias pantallas: buscar cliente, pedir un número o un texto, forma de pago, filas de lista. */
final class Dialogos {

    static final String[] METODOS = {"EFECTIVO", "TARJETA", "TRANSFERENCIA"};
    static final String[] METODOS_TEXTO = {"💵 Efectivo", "💳 Tarjeta", "🏦 Transferencia"};

    private Dialogos() {
    }

    /** "CRÉDITO" → "A crédito", "EFECTIVO" → "Efectivo". */
    static String metodoTexto(String m) {
        if (TextUtils.isEmpty(m)) return "";
        if (m.startsWith("CR")) return "A crédito";
        return m.charAt(0) + m.substring(1).toLowerCase();
    }

    /** Lee un número de un campo ("1,250.50", "$300"); NaN si está vacío o no es número. */
    static double numero(EditText e) {
        String s = e.getText().toString().replace(",", "").replace("$", "").trim();
        if (s.isEmpty()) return Double.NaN;
        try {
            return Double.parseDouble(s);
        } catch (Exception x) {
            return Double.NaN;
        }
    }

    /** Número sin ".0" cuando es entero (para precargar campos). */
    static String sinCeros(double v) {
        if (Double.isNaN(v)) return "";
        if (v == Math.rint(v)) return String.valueOf((long) v);
        return String.format(java.util.Locale.US, "%.2f", v);
    }

    static LinearLayout caja(App app) {
        LinearLayout caja = Ui.vertical(app);
        int p = Ui.dp(app, 20);
        caja.setPadding(p, Ui.dp(app, 8), p, 0);
        return caja;
    }

    /** Pide un número (monto o piezas). minimo: el menor permitido (0 para ajustes, 0.01 para montos). */
    static void pedirNumero(App app, String titulo, String etiqueta, String inicial, boolean decimales, double minimo, String mensaje,
                            Consumer<Double> listo) {
        LinearLayout caja = caja(app);
        if (!TextUtils.isEmpty(mensaje)) {
            TextView m = Ui.texto(app, mensaje, 14, Ui.SUAVE, false);
            m.setPadding(0, 0, 0, Ui.dp(app, 6));
            caja.addView(m);
        }
        EditText campo = Ui.campo(app, decimales ? "0.00" : "0",
                InputType.TYPE_CLASS_NUMBER | (decimales ? InputType.TYPE_NUMBER_FLAG_DECIMAL : 0));
        if (inicial != null) campo.setText(inicial);
        campo.setSelectAllOnFocus(true);
        caja.addView(Ui.etiquetado(app, etiqueta, campo));
        AlertDialog d = new AlertDialog.Builder(app).setTitle(titulo).setView(caja)
                .setPositiveButton("Aceptar", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(x -> {
            campo.requestFocus();
            d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
                double n = numero(campo);
                if (Double.isNaN(n) || n < minimo) {
                    campo.setError(minimo > 0 ? "Escribe una cantidad mayor a 0" : "Escribe una cantidad");
                    return;
                }
                d.dismiss();
                listo.accept(n);
            });
        });
        d.show();
    }

    /** Pide un texto; si obligatorio, no deja aceptar vacío. */
    static void pedirTexto(App app, String titulo, String pista, boolean obligatorio, Consumer<String> listo) {
        LinearLayout caja = caja(app);
        EditText t = Ui.campo(app, pista, InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        caja.addView(t);
        AlertDialog d = new AlertDialog.Builder(app).setTitle(titulo).setView(caja)
                .setPositiveButton("Aceptar", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(x -> d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String s = t.getText().toString().trim();
            if (obligatorio && s.isEmpty()) {
                t.setError("Escríbelo");
                return;
            }
            d.dismiss();
            listo.accept(s);
        }));
        d.show();
    }

    static void elegirMetodo(App app, Consumer<String> listo) {
        new AlertDialog.Builder(app).setTitle("¿Cómo pagó?")
                .setItems(METODOS_TEXTO, (d, i) -> listo.accept(METODOS[i]))
                .setNegativeButton("Cancelar", null)
                .show();
    }

    /** Busca un cliente registrado (GET /api/clientes?buscar=). */
    static void buscarCliente(App app, Consumer<JSONObject> elegido) {
        LinearLayout caja = Ui.vertical(app);
        int p = Ui.dp(app, 16);
        caja.setPadding(p, Ui.dp(app, 8), p, 0);
        EditText q = Ui.campo(app, "Nombre o teléfono", InputType.TYPE_CLASS_TEXT);
        caja.addView(q);
        LinearLayout res = Ui.vertical(app);
        ScrollView sv = new ScrollView(app);
        sv.addView(res);
        caja.addView(sv, Ui.lp(Ui.MW, Ui.dp(app, 320)));
        AlertDialog d = new AlertDialog.Builder(app).setTitle("Buscar cliente").setView(caja).setNegativeButton("Cerrar", null).create();
        Handler espera = new Handler(Looper.getMainLooper());
        Runnable buscar = () -> Api.get(app, Api.ruta("clientes", "buscar", q.getText().toString().trim(), "por_pagina", 30), r -> {
            res.removeAllViews();
            JSONArray datos = ((JSONObject) r).optJSONArray("data");
            if (datos == null || datos.length() == 0) {
                res.addView(Ui.texto(app, "Sin resultados.", 14, Ui.SUAVE, false));
                return;
            }
            for (int i = 0; i < datos.length(); i++) {
                JSONObject cl = datos.getJSONObject(i);
                LinearLayout f = Ui.vertical(app);
                f.setPadding(Ui.dp(app, 6), Ui.dp(app, 10), Ui.dp(app, 6), Ui.dp(app, 10));
                f.setBackground(Ui.tocable(app, Ui.BLANCO, 6, 0));
                f.addView(Ui.texto(app, Ui.nombreCliente(cl), 16, Ui.TEXTO, true));
                f.addView(Ui.texto(app, Ui.s(cl, "telefono"), 14, Ui.SUAVE, false));
                f.setOnClickListener(v -> {
                    d.dismiss();
                    elegido.accept(cl);
                });
                res.addView(f);
            }
        });
        q.addTextChangedListener(new TextWatcher() {
            public void beforeTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void onTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void afterTextChanged(Editable s) {
                espera.removeCallbacksAndMessages(null);
                espera.postDelayed(buscar, 400);
            }
        });
        d.show();
        buscar.run();
    }

    /** Renglón de lista dentro de una tarjeta sin relleno: título, detalle y algo a la derecha (monto, chip). */
    static LinearLayout fila(App app, CharSequence titulo, CharSequence detalle, View derecha, View.OnClickListener clic) {
        LinearLayout f = Ui.horizontal(app);
        f.setGravity(Gravity.CENTER_VERTICAL);
        f.setPadding(Ui.dp(app, 14), Ui.dp(app, 10), Ui.dp(app, 14), Ui.dp(app, 10));
        LinearLayout izq = Ui.vertical(app);
        izq.addView(Ui.texto(app, titulo, 15, Ui.TEXTO, true));
        if (!TextUtils.isEmpty(detalle)) {
            TextView t = Ui.texto(app, detalle, 13, Ui.SUAVE, false);
            t.setMaxLines(2);
            izq.addView(t);
        }
        f.addView(izq, new LinearLayout.LayoutParams(0, Ui.WC, 1));
        if (derecha != null) {
            LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
            lp.leftMargin = Ui.dp(app, 10);
            f.addView(derecha, lp);
        }
        if (clic != null) {
            f.setBackground(Ui.tocable(app, Ui.BLANCO, 0, 0));
            f.setOnClickListener(clic);
        }
        return f;
    }

    /** Tarjeta sin relleno para poner filas. */
    static LinearLayout lista(App app) {
        LinearLayout t = Ui.tarjeta(app);
        t.setPadding(0, Ui.dp(app, 4), 0, Ui.dp(app, 4));
        return t;
    }

    /** Texto centrado para listas vacías. */
    static TextView vacio(App app, String texto) {
        TextView v = Ui.texto(app, texto, 15, Ui.SUAVE, false);
        v.setGravity(Gravity.CENTER);
        v.setPadding(0, Ui.dp(app, 40), 0, Ui.dp(app, 20));
        return v;
    }

    /** Recuadro de resumen: número grande y su etiqueta. */
    static LinearLayout cifra(App app, String valor, String etiqueta, int color) {
        LinearLayout t = Ui.tarjeta(app);
        t.setGravity(Gravity.CENTER_HORIZONTAL);
        TextView v = Ui.texto(app, valor, 20, color, true);
        v.setGravity(Gravity.CENTER);
        t.addView(v);
        TextView e = Ui.texto(app, etiqueta, 13, Ui.SUAVE, false);
        e.setGravity(Gravity.CENTER);
        t.addView(e);
        return t;
    }

    /** Fila de chips para filtrar; marca el elegido. */
    static void marcar(App app, LinearLayout fila, View elegido) {
        for (int i = 0; i < fila.getChildCount(); i++) {
            View c = fila.getChildAt(i);
            boolean si = c == elegido;
            c.setBackground(Ui.tocable(app, si ? Ui.OSCURO : Ui.BLANCO, 20, si ? 0 : Ui.BORDE));
            if (c instanceof TextView) ((TextView) c).setTextColor(si ? Ui.BLANCO : Ui.TEXTO);
        }
    }

    static TextView chipFiltro(App app, String texto, View.OnClickListener clic) {
        TextView t = Ui.texto(app, texto, 14, Ui.TEXTO, true);
        t.setPadding(Ui.dp(app, 14), Ui.dp(app, 8), Ui.dp(app, 14), Ui.dp(app, 8));
        t.setBackground(Ui.tocable(app, Ui.BLANCO, 20, Ui.BORDE));
        t.setOnClickListener(clic);
        return t;
    }
}
