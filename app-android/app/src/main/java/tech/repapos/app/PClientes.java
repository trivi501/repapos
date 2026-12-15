package tech.repapos.app;

import android.os.Handler;
import android.os.Looper;
import android.text.Editable;
import android.text.InputType;
import android.text.TextUtils;
import android.text.TextWatcher;
import android.view.Gravity;
import android.view.View;
import android.view.inputmethod.EditorInfo;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Lista de clientes (GET /api/clientes): buscar por nombre, teléfono o correo. */
class PClientes extends Pantalla {

    private String buscar = "";
    private int pagina = 1, ultima = 1, peticion;
    private LinearLayout filas;
    private TextView pie;
    private final Handler espera = new Handler(Looper.getMainLooper());

    @Override
    String titulo() {
        return "Clientes";
    }

    @Override
    String accion() {
        return Sesion.puede(app, "clientes.crear") ? "＋ Nuevo" : null;
    }

    @Override
    void alAccion() {
        app.abrir(new PClienteForm(null));
    }

    @Override
    View crear() {
        LinearLayout col = Ui.vertical(app);
        LinearLayout arriba = Ui.vertical(app);
        arriba.setBackgroundColor(Ui.BLANCO);
        int p = Ui.dp(app, 12);
        arriba.setPadding(p, p, p, p);
        EditText q = Ui.campo(app, "🔍  Nombre, teléfono o correo", InputType.TYPE_CLASS_TEXT);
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
        Api.get(app, Api.ruta("clientes", "page", pagina, "por_pagina", 40, "buscar", buscar), r -> {
            if (esta != peticion) return;
            JSONObject o = (JSONObject) r;
            if (deNuevo) filas.removeAllViews();
            ultima = o.optInt("last_page", 1);
            JSONArray datos = o.optJSONArray("data");
            if (datos != null) for (int i = 0; i < datos.length(); i++) filas.addView(fila(datos.getJSONObject(i)));
            if (filas.getChildCount() == 0) {
                TextView vacio = Ui.texto(app, TextUtils.isEmpty(buscar) ? "Aún no hay clientes." : "Nada coincide con “" + buscar + "”.", 15, Ui.SUAVE, false);
                vacio.setGravity(Gravity.CENTER);
                vacio.setPadding(0, Ui.dp(app, 40), 0, 0);
                filas.addView(vacio);
            }
            pie.setVisibility(pagina < ultima ? View.VISIBLE : View.GONE);
        });
    }

    private View fila(JSONObject c) {
        LinearLayout t = Ui.tarjeta(app);
        t.setBackground(Ui.tocable(app, Ui.BLANCO, 12, Ui.BORDE));
        t.addView(Ui.texto(app, Ui.nombreCliente(c), 16, Ui.TEXTO, true));
        String det = Ui.s(c, "telefono") + (Ui.s(c, "email").isEmpty() ? "" : "  ·  " + Ui.s(c, "email"));
        if (!det.trim().isEmpty()) t.addView(Ui.texto(app, det, 14, Ui.SUAVE, false));
        long id = c.optLong("id");
        t.setOnClickListener(v -> app.abrir(new PCliente(id)));
        return t;
    }
}
