package tech.repapos.app;

import android.os.Handler;
import android.os.Looper;
import android.text.Editable;
import android.text.InputType;
import android.text.TextUtils;
import android.text.TextWatcher;
import android.view.View;
import android.view.inputmethod.EditorInfo;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Equipos de los clientes (GET /api/equipos): buscar por marca, modelo o IMEI. */
class PEquipos extends Pantalla {

    private String buscar = "";
    private int pagina = 1, ultima = 1, peticion;
    private LinearLayout filas;
    private TextView pie;
    private final Handler espera = new Handler(Looper.getMainLooper());

    @Override
    String titulo() {
        return "Equipos";
    }

    @Override
    String accion() {
        return Sesion.puede(app, "equipos.crear") ? "＋ Nuevo" : null;
    }

    @Override
    void alAccion() {
        Dialogos.buscarCliente(app, cliente -> app.abrir(new PEquipoForm(null, cliente)));
    }

    @Override
    View crear() {
        LinearLayout col = Ui.vertical(app);
        LinearLayout arriba = Ui.vertical(app);
        arriba.setBackgroundColor(Ui.BLANCO);
        int p = Ui.dp(app, 12);
        arriba.setPadding(p, p, p, p);
        EditText q = Ui.campo(app, "🔍  Marca, modelo o IMEI", InputType.TYPE_CLASS_TEXT);
        q.setImeOptions(EditorInfo.IME_ACTION_SEARCH);
        q.setOnEditorActionListener((v, a, e) -> {
            app.ocultarTeclado();
            return true;
        });
        q.addTextChangedListener(new TextWatcher() {
            public void beforeTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void onTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void afterTextChanged(Editable s) {
                espera.removeCallbacksAndMessages(null);
                espera.postDelayed(() -> {
                    buscar = s.toString().trim();
                    cargar(true);
                }, 400);
            }
        });
        arriba.addView(q);
        col.addView(arriba);

        ScrollView sv = new ScrollView(app);
        LinearLayout cuerpo = Ui.vertical(app);
        cuerpo.setPadding(p, p, p, p * 3);
        filas = Ui.vertical(app);
        cuerpo.addView(filas);
        pie = Ui.boton(app, "Cargar más", Ui.SECUNDARIO, v -> {
            if (pagina < ultima) {
                pagina++;
                cargar(false);
            }
        });
        pie.setVisibility(View.GONE);
        cuerpo.addView(pie);
        sv.addView(cuerpo);
        col.addView(sv, new LinearLayout.LayoutParams(Ui.MW, 0, 1));
        cargar(true);
        return col;
    }

    @Override
    void alVolver() {
        cargar(true);
    }

    private void cargar(boolean deNuevo) {
        if (deNuevo) pagina = 1;
        int esta = ++peticion;
        Api.get(app, Api.ruta("equipos", "page", pagina, "por_pagina", 40, "buscar", buscar), r -> {
            if (esta != peticion) return;
            JSONObject o = (JSONObject) r;
            if (deNuevo) filas.removeAllViews();
            ultima = o.optInt("last_page", 1);
            JSONArray datos = o.optJSONArray("data");
            if (datos != null) for (int i = 0; i < datos.length(); i++) filas.addView(fila(datos.getJSONObject(i)));
            if (filas.getChildCount() == 0) {
                filas.addView(Dialogos.vacio(app, TextUtils.isEmpty(buscar) ? "Aún no hay equipos." : "Nada coincide con “" + buscar + "”."));
            }
            pie.setVisibility(pagina < ultima ? View.VISIBLE : View.GONE);
        });
    }

    static String icono(String tipo) {
        switch (tipo == null ? "" : tipo.toLowerCase()) {
            case "tablet":
                return "📲";
            case "laptop":
                return "💻";
            case "celular":
                return "📱";
            default:
                return "🔌";
        }
    }

    private View fila(JSONObject e) {
        LinearLayout t = Ui.tarjeta(app);
        t.setBackground(Ui.tocable(app, Ui.BLANCO, 12, Ui.BORDE));
        t.addView(Ui.texto(app, icono(Ui.s(e, "tipo")) + "  " + Ui.nombreEquipo(e), 16, Ui.TEXTO, true));
        JSONObject c = e.optJSONObject("cliente");
        StringBuilder det = new StringBuilder();
        if (c != null) det.append("👤 ").append(Ui.nombreCliente(c));
        if (!Ui.s(e, "color").isEmpty()) det.append(det.length() > 0 ? "  ·  " : "").append(Ui.s(e, "color"));
        if (!Ui.s(e, "imei").isEmpty()) det.append(det.length() > 0 ? "\n" : "").append("IMEI ").append(Ui.s(e, "imei"));
        if (det.length() > 0) t.addView(Ui.texto(app, det, 14, Ui.SUAVE, false));
        long id = e.optLong("id");
        t.setOnClickListener(v -> app.abrir(new PEquipo(id)));
        return t;
    }
}
