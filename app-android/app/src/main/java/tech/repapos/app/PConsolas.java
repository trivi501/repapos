package tech.repapos.app;

import android.text.Editable;
import android.text.InputType;
import android.text.TextWatcher;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Recepción de consolas (GET /api/consolas): búsqueda y filtro de pendientes o entregadas. */
class PConsolas extends Pantalla {

    private String estado = "pendientes", buscar = "";
    private int pagina = 1;
    private LinearLayout cuerpo, lista, chips;
    private TextView mas;
    private final android.os.Handler espera = new android.os.Handler(android.os.Looper.getMainLooper());

    @Override
    String titulo() {
        return "Consolas";
    }

    @Override
    String accion() {
        return Sesion.puede(app, "consolas.crear") ? "＋" : null;
    }

    @Override
    void alAccion() {
        app.abrir(new PConsolaForm(null));
    }

    @Override
    View crear() {
        LinearLayout raiz = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        EditText q = Ui.campo(app, "Buscar folio, cliente, consola, serie…", InputType.TYPE_CLASS_TEXT);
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
        chips = Ui.horizontal(app);
        chips.setPadding(p, Ui.dp(app, 10), p, 0);
        String[][] op = {{"pendientes", "Por entregar"}, {"entregadas", "Entregadas"}, {"", "Todas"}};
        for (String[] e : op) {
            TextView c = Dialogos.chipFiltro(app, e[1], null);
            c.setOnClickListener(v -> {
                estado = e[0];
                Dialogos.marcar(app, chips, c);
                recargar();
            });
            LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
            lp.rightMargin = Ui.dp(app, 8);
            chips.addView(c, lp);
        }
        Dialogos.marcar(app, chips, chips.getChildAt(0));
        raiz.addView(chips);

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
        Api.get(app, Api.ruta("consolas", "estado", estado, "q", buscar, "page", pagina), r -> pintar((JSONObject) r));
    }

    private void pintar(JSONObject r) {
        if (pagina == 1) {
            cuerpo.removeAllViews();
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
            cuerpo.addView(Dialogos.vacio(app, "Sin consolas con este filtro."), 0);
        }
        for (int i = 0; datos != null && i < datos.length(); i++) {
            JSONObject c = datos.optJSONObject(i);
            boolean entregada = !Ui.s(c, "entregado_at").isEmpty();
            double resta = c.optDouble("resta", 0);
            LinearLayout der = Ui.vertical(app);
            der.setGravity(android.view.Gravity.END);
            der.addView(Ui.texto(app, Ui.dinero(Ui.n(c, "monto")), 15, Ui.TEXTO, true));
            der.addView(Ui.texto(app, entregada ? "Entregada" : resta > 0 ? "Resta " + Ui.dinero(resta) : "Por entregar",
                    12, entregada ? Ui.VERDE : resta > 0 ? Ui.ROJO : Ui.AZUL, true));
            String det = Ui.s(c, "cliente") + (Ui.s(c, "modelo_color").isEmpty() ? "" : "  ·  " + Ui.s(c, "modelo_color"))
                    + "\n" + Ui.s(c, "servicio");
            lista.addView(Dialogos.fila(app, "Folio " + folio(c), det, der, v -> app.abrir(new PConsola(c.optInt("id")))));
        }
        mas.setVisibility(r.optInt("current_page") < r.optInt("last_page") ? View.VISIBLE : View.GONE);
    }

    static String folio(JSONObject c) {
        String f = String.valueOf(c.optInt("folio"));
        while (f.length() < 4) f = "0" + f;
        return f;
    }
}
