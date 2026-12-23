package tech.repapos.app;

import android.text.Editable;
import android.text.InputType;
import android.text.TextWatcher;
import android.view.View;
import android.view.inputmethod.EditorInfo;
import android.widget.EditText;
import android.widget.HorizontalScrollView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Teléfonos de locatarios (GET /api/telefonos): filtros por estado y búsqueda, resumen y la cuenta del locatario. */
class PTelefonos extends Pantalla {

    private static final String[][] ESTADOS = {
            {"", "Todos"}, {"taller", "En taller"}, {"listos", "Listos"}, {"noquedo", "No quedó"},
            {"saldo", "Deben"}, {"entregados_deben", "Entregados que deben"}, {"entregados_pagados", "Entregados pagados"},
    };

    private final Integer locatario;
    private final String nombre;
    private String estado = "";
    private String buscar = "";
    private int pagina = 1;
    private LinearLayout cuerpo, lista, chips;
    private TextView mas;
    private final android.os.Handler espera = new android.os.Handler(android.os.Looper.getMainLooper());

    PTelefonos() {
        this(null, null);
    }

    PTelefonos(Integer locatario, String nombre) {
        this.locatario = locatario;
        this.nombre = nombre;
    }

    @Override
    String titulo() {
        return nombre == null ? "Teléfonos (locatarios)" : nombre;
    }

    @Override
    String accion() {
        return Sesion.puede(app, "telefonos.crear") ? "＋" : null;
    }

    @Override
    void alAccion() {
        app.abrir(new PTelefonoForm(null, nombre));
    }

    @Override
    View crear() {
        LinearLayout raiz = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        EditText q = Ui.campo(app, "Buscar modelo, trabajo, IMEI, locatario…", InputType.TYPE_CLASS_TEXT);
        q.setImeOptions(EditorInfo.IME_ACTION_SEARCH);
        LinearLayout.LayoutParams lq = Ui.lp(Ui.MW, Ui.WC);
        lq.setMargins(p, p, p, 0);
        raiz.addView(q, lq);
        q.addTextChangedListener(new TextWatcher() {
            public void beforeTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void onTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void afterTextChanged(Editable s) {
                espera.removeCallbacksAndMessages(null);
                espera.postDelayed(() -> {
                    buscar = s.toString().trim();
                    recargar();
                }, 400);
            }
        });

        HorizontalScrollView hs = new HorizontalScrollView(app);
        hs.setHorizontalScrollBarEnabled(false);
        chips = Ui.horizontal(app);
        chips.setPadding(p, Ui.dp(app, 10), p, 0);
        View primero = null;
        for (String[] e : ESTADOS) {
            TextView c = Dialogos.chipFiltro(app, e[1], null);
            c.setOnClickListener(v -> {
                estado = e[0];
                Dialogos.marcar(app, chips, c);
                recargar();
            });
            LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
            lp.rightMargin = Ui.dp(app, 8);
            chips.addView(c, lp);
            if (primero == null) primero = c;
        }
        Dialogos.marcar(app, chips, primero);
        hs.addView(chips);
        raiz.addView(hs);

        ScrollView sv = new ScrollView(app);
        cuerpo = Ui.vertical(app);
        cuerpo.setPadding(p, p, p, p * 3);
        sv.addView(cuerpo);
        raiz.addView(sv, new LinearLayout.LayoutParams(Ui.MW, 0, 1));
        recargar();
        return raiz;
    }

    @Override
    void alVolver() {
        recargar();
    }

    private void recargar() {
        pagina = 1;
        cargar();
    }

    private void cargar() {
        Api.get(app, Api.ruta("telefonos", "locatario", locatario, "estado", estado, "q", buscar, "page", pagina, "por_pagina", 30),
                r -> pintar((JSONObject) r));
    }

    private void pintar(JSONObject r) {
        if (pagina == 1) {
            cuerpo.removeAllViews();
            pintarResumen(r.optJSONObject("resumen"));
            pintarCuenta(r.optJSONObject("cuenta"));
            lista = Dialogos.lista(app);
            cuerpo.addView(lista);
            mas = Ui.boton(app, "Ver más", Ui.SECUNDARIO, v -> {
                pagina++;
                cargar();
            });
            cuerpo.addView(mas);
        }
        JSONArray datos = r.optJSONArray("data");
        if (pagina == 1 && (datos == null || datos.length() == 0)) {
            lista.setVisibility(View.GONE);
            cuerpo.addView(Dialogos.vacio(app, "Sin teléfonos con este filtro."), cuerpo.getChildCount() - 1);
        }
        for (int i = 0; datos != null && i < datos.length(); i++) lista.addView(fila(datos.optJSONObject(i)));
        mas.setVisibility(r.optInt("current_page") < r.optInt("last_page") ? View.VISIBLE : View.GONE);
    }

    private void pintarResumen(JSONObject s) {
        if (s == null) return;
        LinearLayout a = Ui.horizontal(app);
        a.addView(Dialogos.cifra(app, String.valueOf(s.optInt("en_taller")), "En taller", Ui.AZUL), Ui.lp(app, 0, Ui.WC, 1, 0));
        a.addView(new View(app), Ui.lp(Ui.dp(app, 8), 1));
        a.addView(Dialogos.cifra(app, String.valueOf(s.optInt("listos")), "Listos", Ui.VERDE), Ui.lp(app, 0, Ui.WC, 1, 0));
        a.addView(new View(app), Ui.lp(Ui.dp(app, 8), 1));
        a.addView(Dialogos.cifra(app, String.valueOf(s.optInt("no_quedaron")), "No quedó", Ui.GRIS), Ui.lp(app, 0, Ui.WC, 1, 0));
        cuerpo.addView(a);
        LinearLayout b = Ui.horizontal(app);
        b.addView(Dialogos.cifra(app, Ui.dinero(s.optDouble("cobrado", 0)), "Cobrado", Ui.TEXTO), Ui.lp(app, 0, Ui.WC, 1, 0));
        b.addView(new View(app), Ui.lp(Ui.dp(app, 8), 1));
        b.addView(Dialogos.cifra(app, Ui.dinero(s.optDouble("deuda_total", 0)), "Deben (listos)", Ui.ROJO), Ui.lp(app, 0, Ui.WC, 1, 0));
        cuerpo.addView(b);
        if (s.has("ganancia")) {
            cuerpo.addView(Dialogos.cifra(app, Ui.dinero(s.optDouble("ganancia", 0)), "Ganancia (total − gasto) 🔒", Ui.VERDE));
        }
    }

    /** El locatario elegido debe teléfonos entregados: mandarle su cuenta o cobrarle un abono. */
    private void pintarCuenta(JSONObject c) {
        if (locatario == null) return;
        if (c != null) {
            LinearLayout t = Ui.tarjeta(app);
            t.addView(Ui.texto(app, Ui.s(c, "nombre") + " debe " + Ui.dinero(c.optDouble("debe", 0)), 16, Ui.ROJO, true));
            t.addView(Ui.texto(app, c.optInt("telefonos") + " entregado(s) sin pagar"
                    + (c.optDouble("a_pagar", 0) != c.optDouble("debe", 0) ? "  ·  a pagar con su saldo a favor: " + Ui.dinero(c.optDouble("a_pagar", 0)) : ""),
                    14, Ui.SUAVE, false));
            View sep = new View(app);
            t.addView(sep, Ui.lp(Ui.MW, Ui.dp(app, 8)));
            String url = Ui.s(c, "url");
            t.addView(Ui.filaBotones(app,
                    url.isEmpty() ? null : Ui.boton(app, "💬 Mandar cuenta", Ui.WHATSAPP, v -> Sistema.abrirFuera(app, url)),
                    Sesion.puede(app, "telefonos.cobrar") ? Ui.boton(app, "💵 Abono", Ui.EXITO, v -> PResumen.abonoCuenta(app, locatario, nombre, this::recargar)) : null));
            cuerpo.addView(t);
        } else if (Sesion.puede(app, "telefonos.cobrar")) {
            cuerpo.addView(Ui.boton(app, "💵 Abono a cuenta", Ui.SECUNDARIO, v -> PResumen.abonoCuenta(app, locatario, nombre, this::recargar)));
        }
    }

    private View fila(JSONObject t) {
        LinearLayout der = Ui.vertical(app);
        der.setGravity(android.view.Gravity.END);
        String pago = Ui.s(t, "estado_pago");
        double saldo = t.optDouble("saldo", 0);
        der.addView(Ui.texto(app, Ui.dinero(Ui.n(t, "total")), 15, Ui.TEXTO, true));
        der.addView(Ui.texto(app, "DEBE".equals(pago) ? "Debe " + Ui.dinero(saldo) : pago.equals("PAGADO") ? "Pagado" : "No se cobra",
                12, "DEBE".equals(pago) ? Ui.ROJO : Ui.VERDE, true));
        JSONObject loc = t.optJSONObject("locatario");
        String det = (locatario == null && loc != null ? Ui.s(loc, "nombre") + "  ·  " : "")
                + estadoTexto(t) + "  ·  " + Ui.dia(Ui.s(t, "fecha_recibido"))
                + (Ui.s(t, "trabajo").isEmpty() ? "" : "\n" + Ui.s(t, "trabajo"));
        String titulo = (prioridadMarca(Ui.s(t, "prioridad"))) + (t.optInt("id") < 0 ? Ui.s(t, "folio_provisional") : "#" + t.optInt("id")) + " " + Ui.s(t, "modelo");
        return Dialogos.fila(app, titulo, det, der, v -> app.abrir(new PTelefono(t.optInt("id"))));
    }

    static String prioridadMarca(String p) {
        return "ALTA".equals(p) ? "🔴 " : "MEDIA".equals(p) ? "🟡 " : "";
    }

    static String estadoTexto(JSONObject t) {
        String r = Ui.s(t, "resultado");
        String base = "LISTO".equals(r) ? "✅ Listo" : "EN TALLER".equals(r) ? "🔧 En taller" : "❌ No quedó";
        return t.optBoolean("entregado") ? base + " · entregado" : base;
    }
}
