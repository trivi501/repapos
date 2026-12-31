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
import android.widget.HorizontalScrollView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

/** Lista de órdenes de reparación (GET /api/ordenes): buscar, filtrar por estatus y cargar más. */
class PReparaciones extends Pantalla {

    private static final String[][] FILTROS = {
            {"abiertas", "Abiertas"}, {"", "Todas"}, {"recibido", "Recibido"}, {"diagnostico", "Diagnóstico"},
            {"en_reparacion", "En reparación"}, {"esperando_repuesto", "Espera refacción"}, {"en_proceso", "En proceso"},
            {"reparado", "Listas"}, {"no_quedo", "No quedó"}, {"rechazado", "Rechazado"}, {"entregadas", "Entregadas"},
            {"cancelado", "Canceladas"},
    };

    private String estado;
    private final long clienteId;
    private String buscar = "";
    private int pagina = 1;
    private int ultima = 1;
    private int peticion;

    private EditText campoBuscar;
    private LinearLayout filas;
    private TextView pie;
    private final List<TextView> chips = new ArrayList<>();
    private final Handler espera = new Handler(Looper.getMainLooper());

    PReparaciones(String estado, long clienteId) {
        this.estado = estado == null ? "abiertas" : estado;
        this.clienteId = clienteId;
    }

    /** Abre la lista ya buscando algo (lo que leyó el escáner). */
    PReparaciones conBusqueda(String texto) {
        buscar = texto;
        return this;
    }

    @Override
    String titulo() {
        return clienteId > 0 ? "Reparaciones del cliente" : "Reparaciones";
    }

    @Override
    String accion() {
        return Sesion.puede(app, "ordenes.crear") ? "＋ Nueva" : null;
    }

    @Override
    void alAccion() {
        app.abrir(new PNuevaReparacion(null));
    }

    @Override
    View crear() {
        LinearLayout col = Ui.vertical(app);

        LinearLayout arriba = Ui.vertical(app);
        arriba.setBackgroundColor(Ui.BLANCO);
        int p = Ui.dp(app, 12);
        arriba.setPadding(p, p, p, Ui.dp(app, 6));
        campoBuscar = Ui.campo(app, "🔍  Folio, cliente, teléfono, modelo o IMEI", InputType.TYPE_CLASS_TEXT);
        campoBuscar.setImeOptions(EditorInfo.IME_ACTION_SEARCH);
        campoBuscar.setOnEditorActionListener((v, a, e) -> {
            app.ocultarTeclado();
            espera.removeCallbacksAndMessages(null);
            buscar = campoBuscar.getText().toString().trim();
            cargar(true);
            return true;
        });
        campoBuscar.addTextChangedListener(new TextWatcher() {
            public void beforeTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void onTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void afterTextChanged(Editable s) {
                espera.removeCallbacksAndMessages(null);
                espera.postDelayed(() -> {
                    String t = s.toString().trim();
                    if (t.equals(buscar)) return;
                    buscar = t;
                    cargar(true);
                }, 450);
            }
        });
        if (!buscar.isEmpty()) campoBuscar.setText(buscar);
        arriba.addView(Ui.conEscaner(app, campoBuscar, "Escanear con la cámara", () -> Escaner.buscar(app)));

        HorizontalScrollView hs = new HorizontalScrollView(app);
        hs.setHorizontalScrollBarEnabled(false);
        LinearLayout fila = Ui.horizontal(app);
        fila.setPadding(0, Ui.dp(app, 8), 0, Ui.dp(app, 2));
        for (String[] f : FILTROS) {
            TextView c = Ui.texto(app, f[1], 14, Ui.TEXTO, true);
            c.setTag(f[0]);
            c.setPadding(Ui.dp(app, 14), Ui.dp(app, 7), Ui.dp(app, 14), Ui.dp(app, 7));
            c.setOnClickListener(v -> {
                estado = (String) v.getTag();
                pintarChips();
                cargar(true);
            });
            LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
            lp.rightMargin = Ui.dp(app, 6);
            fila.addView(c, lp);
            chips.add(c);
        }
        hs.addView(fila);
        arriba.addView(hs);
        col.addView(arriba);
        pintarChips();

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

    private void pintarChips() {
        for (TextView c : chips) {
            boolean activo = estado.equals(c.getTag());
            c.setTextColor(activo ? Ui.BLANCO : Ui.TEXTO);
            c.setBackground(Ui.tocable(app, activo ? Ui.OSCURO : 0xFFF3F4F6, 20, activo ? 0 : Ui.BORDE));
        }
    }

    private void cargar(boolean deNuevo) {
        if (deNuevo) pagina = 1;
        int esta = ++peticion;
        String ruta = Api.ruta("ordenes", "page", pagina, "por_pagina", 30, "estado", estado, "q", buscar,
                "cliente_id", clienteId > 0 ? clienteId : null);
        Api.get(app, ruta, r -> {
            if (esta != peticion) return;   // llegó tarde: ya se pidió otra búsqueda
            JSONObject o = (JSONObject) r;
            if (deNuevo) filas.removeAllViews();
            ultima = o.optInt("last_page", 1);
            JSONArray datos = o.optJSONArray("data");
            if (datos != null) for (int i = 0; i < datos.length(); i++) filas.addView(fila(datos.getJSONObject(i)));
            if (filas.getChildCount() == 0) {
                TextView vacio = Ui.texto(app, TextUtils.isEmpty(buscar) ? "No hay reparaciones aquí." : "Nada coincide con “" + buscar + "”.", 15, Ui.SUAVE, false);
                vacio.setGravity(Gravity.CENTER);
                vacio.setPadding(0, Ui.dp(app, 40), 0, 0);
                filas.addView(vacio);
            }
            pie.setVisibility(pagina < ultima ? View.VISIBLE : View.GONE);
            pie.setText("Cargar más (" + (o.optInt("total") - filasDeOrden()) + " más)");
        });
    }

    private int filasDeOrden() {
        int n = 0;
        for (int i = 0; i < filas.getChildCount(); i++) if (filas.getChildAt(i).getTag() != null) n++;
        return n;
    }

    private View fila(JSONObject o) {
        LinearLayout t = Ui.tarjeta(app);
        t.setTag(o.optLong("id"));
        t.setBackground(Ui.tocable(app, Ui.BLANCO, 12, Ui.BORDE));

        LinearLayout f1 = Ui.horizontal(app);
        f1.addView(Ui.texto(app, "#" + Ui.s(o, "folio"), 17, Ui.TEXTO, true));
        int total = o.optInt("grupo_total", 1);
        if (total > 1) {
            TextView g = Ui.texto(app, "  · " + total + " teléfonos", 13, Ui.SUAVE, false);
            f1.addView(g);
        }
        View hueco = new View(app);
        f1.addView(hueco, new LinearLayout.LayoutParams(0, 1, 1));
        String est = Ui.s(o, "estado");
        if (o.optBoolean("entregado")) {
            f1.addView(Ui.chip(app, "ENTREGADO", Ui.GRIS));
            View sep = new View(app);
            f1.addView(sep, Ui.lp(Ui.dp(app, 6), 1));
        }
        f1.addView(Ui.chip(app, Ui.nombreEstado(est).toUpperCase(), Ui.colorEstado(est)));
        t.addView(f1);

        String cliente = Ui.nombreCliente(o.optJSONObject("cliente"));
        TextView c = Ui.texto(app, cliente, 15, Ui.TEXTO, false);
        c.setPadding(0, Ui.dp(app, 4), 0, 0);
        t.addView(c);
        JSONObject eq = o.optJSONObject("equipo");
        String equipo = Ui.nombreEquipo(eq);
        String color = Ui.s(eq, "color");
        t.addView(Ui.texto(app, "📱 " + equipo + (color.isEmpty() ? "" : " · " + color), 14, Ui.SUAVE, false));
        String falla = Ui.s(o, "falla_reportada");
        if (!falla.isEmpty()) {
            TextView fa = Ui.texto(app, falla, 14, Ui.SUAVE, false);
            fa.setMaxLines(2);
            fa.setEllipsize(TextUtils.TruncateAt.END);
            t.addView(fa);
        }

        LinearLayout f3 = Ui.horizontal(app);
        f3.setPadding(0, Ui.dp(app, 6), 0, 0);
        f3.addView(Ui.texto(app, Ui.fecha(Ui.s(o, "fecha_recepcion")), 13, Ui.SUAVE, false), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        double saldo = Ui.n(o, "saldo");
        double tot = Ui.n(o, "total");
        if (tot > 0) {
            f3.addView(Ui.texto(app, saldo > 0.009 ? "Debe " + Ui.dinero(saldo) : "Pagado " + Ui.dinero(tot), 14, saldo > 0.009 ? Ui.ROJO : Ui.VERDE, true));
        }
        t.addView(f3);

        long id = o.optLong("id");
        t.setOnClickListener(v -> app.abrir(new PReparacion(id)));
        return t;
    }
}
