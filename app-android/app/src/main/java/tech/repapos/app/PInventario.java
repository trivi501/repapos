package tech.repapos.app;

import android.app.AlertDialog;
import android.net.Uri;
import android.os.Handler;
import android.os.Looper;
import android.text.Editable;
import android.text.InputType;
import android.text.TextUtils;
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

/**
 * Inventario de la sucursal (GET /api/inventario): búsqueda aproximada ("moto g54"), categorías, solo los que están en
 * su mínimo y la lista para resurtir por WhatsApp. El servidor manda todo el catálogo; aquí se pinta de 60 en 60.
 */
class PInventario extends Pantalla {

    private static final int BLOQUE = 60;

    private String buscar = "", categoria = "";
    private boolean bajos, porCompletar;
    private int sinCompletar;
    private int peticion, mostrados;
    private JSONArray productos = new JSONArray();
    static JSONArray sucursales = new JSONArray();   // las otras sucursales del taller, para traspasar
    static JSONArray categorias = new JSONArray();

    private LinearLayout filas, chips, resumen;
    private TextView mas;
    private final Handler espera = new Handler(Looper.getMainLooper());

    @Override
    String titulo() {
        return "Inventario";
    }

    @Override
    String accion() {
        return Sesion.puede(app, "inventario.crear") ? "＋ Nuevo" : null;
    }

    @Override
    void alAccion() {
        app.abrir(new PProductoForm(null));
    }

    @Override
    View crear() {
        LinearLayout col = Ui.vertical(app);
        LinearLayout arriba = Ui.vertical(app);
        arriba.setBackgroundColor(Ui.BLANCO);
        int p = Ui.dp(app, 12);
        arriba.setPadding(p, p, p, Ui.dp(app, 6));
        EditText q = Ui.campo(app, "🔍  Pieza, modelo o código", InputType.TYPE_CLASS_TEXT);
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
                    cargar();
                }, 450);
            }
        });
        arriba.addView(Ui.conEscaner(app, q, "Escanear con la cámara", () -> Escaner.buscar(app)));
        HorizontalScrollView hs = new HorizontalScrollView(app);
        hs.setHorizontalScrollBarEnabled(false);
        chips = Ui.horizontal(app);
        chips.setPadding(0, Ui.dp(app, 8), 0, Ui.dp(app, 4));
        hs.addView(chips);
        arriba.addView(hs);
        col.addView(arriba);

        ScrollView sv = new ScrollView(app);
        LinearLayout cuerpo = Ui.vertical(app);
        cuerpo.setPadding(p, p, p, p * 3);
        resumen = Ui.vertical(app);
        cuerpo.addView(resumen);
        filas = Ui.vertical(app);
        cuerpo.addView(filas);
        mas = Ui.boton(app, "Mostrar más", Ui.SECUNDARIO, v -> pintarMas());
        mas.setVisibility(View.GONE);
        cuerpo.addView(mas);
        sv.addView(cuerpo);
        col.addView(sv, new LinearLayout.LayoutParams(Ui.MW, 0, 1));
        cargar();
        return col;
    }

    @Override
    void alVolver() {
        cargar();
    }

    private void cargar() {
        int esta = ++peticion;
        Api.get(app, Api.ruta("inventario", "q", buscar, "categoria", categoria, "bajos", bajos ? 1 : null, "por_completar", porCompletar ? 1 : null), r -> {
            if (esta != peticion) return;
            JSONObject o = (JSONObject) r;
            productos = o.optJSONArray("productos");
            if (productos == null) productos = new JSONArray();
            if (o.optJSONArray("sucursales") != null) sucursales = o.getJSONArray("sucursales");
            if (o.optJSONArray("categorias") != null) categorias = o.getJSONArray("categorias");
            sinCompletar = o.optInt("por_completar");
            pintarChips();
            pintarResumen(o);
            filas.removeAllViews();
            mostrados = 0;
            if (productos.length() == 0) {
                filas.addView(Dialogos.vacio(app, !TextUtils.isEmpty(buscar) ? "Nada coincide con “" + buscar + "”."
                        : porCompletar ? "No falta completar ningún producto. 👍" : bajos ? "Ninguna pieza está en su mínimo. 👍" : "Aún no hay productos en el inventario."));
            }
            pintarMas();
        });
    }

    private void pintarChips() {
        chips.removeAllViews();
        TextView todas = Dialogos.chipFiltro(app, "Todas", v -> {
            categoria = "";
            bajos = false;
            porCompletar = false;
            cargar();
        });
        chips.addView(todas);
        TextView enMinimo = Dialogos.chipFiltro(app, "⚠ En su mínimo", v -> {
            bajos = !bajos;
            porCompletar = false;
            cargar();
        });
        chips.addView(enMinimo);
        TextView elegido = bajos ? enMinimo : todas;
        for (int i = 0; i < categorias.length(); i++) {
            String c = categorias.optString(i);
            if (c.isEmpty()) continue;
            TextView t = Dialogos.chipFiltro(app, c, v -> {
                categoria = c.equals(categoria) ? "" : c;
                porCompletar = false;
                cargar();
            });
            chips.addView(t);
            if (c.equals(categoria) && !bajos) elegido = t;
        }
        if (porCompletar || sinCompletar > 0 && !Sincro.fuera()) {
            TextView t = Dialogos.chipFiltro(app, "🏷 Por completar (" + sinCompletar + ")", v -> {
                porCompletar = !porCompletar;
                bajos = false;
                categoria = "";
                cargar();
            });
            chips.addView(t, 1);
            if (porCompletar) elegido = t;
        }
        for (int i = 0; i < chips.getChildCount(); i++) ((LinearLayout.LayoutParams) chips.getChildAt(i).getLayoutParams()).rightMargin = Ui.dp(app, 8);
        Dialogos.marcar(app, chips, elegido);
        if (bajos && !categoria.isEmpty()) {
            // los dos filtros a la vez: también se marca la categoría
            for (int i = 2; i < chips.getChildCount(); i++) {
                TextView t = (TextView) chips.getChildAt(i);
                if (t.getText().toString().equals(categoria)) {
                    t.setBackground(Ui.tocable(app, Ui.OSCURO, 20, 0));
                    t.setTextColor(Ui.BLANCO);
                }
            }
        }
    }

    private void pintarResumen(JSONObject o) {
        resumen.removeAllViews();
        int nBajos = o.optInt("bajos");
        LinearLayout f = Ui.horizontal(app);
        f.addView(Dialogos.cifra(app, String.valueOf(productos.length()), "Productos", Ui.AZUL), Ui.lp(app, 0, Ui.WC, 1, 4));
        f.addView(Dialogos.cifra(app, String.valueOf(nBajos), "En su mínimo", nBajos > 0 ? Ui.ROJO : Ui.VERDE), Ui.lp(app, 0, Ui.WC, 1, 4));
        if (o.has("valor")) f.addView(Dialogos.cifra(app, Ui.dinero(o.optDouble("valor", 0)), "Valor (costo)", Ui.TEXTO), Ui.lp(app, 0, Ui.WC, 1.4f, 4));
        resumen.addView(f);
        if (nBajos > 0) {
            resumen.addView(Ui.boton(app, "💬 Lista para resurtir por WhatsApp", Ui.WHATSAPP, v -> resurtir()));
            View sep = new View(app);
            resumen.addView(sep, Ui.lp(Ui.MW, Ui.dp(app, 10)));
        }
    }

    private void pintarMas() {
        int hasta = Math.min(productos.length(), mostrados + BLOQUE);
        for (int i = mostrados; i < hasta; i++) filas.addView(fila(productos.optJSONObject(i)));
        mostrados = hasta;
        mas.setVisibility(mostrados < productos.length() ? View.VISIBLE : View.GONE);
        mas.setText("Mostrar más (" + (productos.length() - mostrados) + ")");
    }

    private View fila(JSONObject pr) {
        LinearLayout t = Ui.tarjeta(app);
        t.setBackground(Ui.tocable(app, Ui.BLANCO, 12, Ui.BORDE));
        LinearLayout f = Ui.horizontal(app);
        android.widget.ImageView img = Imagenes.producto(app, pr, 52);
        if (img != null) {
            LinearLayout.LayoutParams li = Ui.lp(Ui.dp(app, 52), Ui.dp(app, 52));
            li.rightMargin = Ui.dp(app, 12);
            f.addView(img, li);
        }
        LinearLayout izq = Ui.vertical(app);
        izq.addView(Ui.texto(app, Ui.s(pr, "nombre"), 16, Ui.TEXTO, true));
        String det = detalle(pr);
        if (!det.isEmpty()) izq.addView(Ui.texto(app, det, 13, Ui.SUAVE, false));
        if (pr.optBoolean("por_completar")) izq.addView(Ui.texto(app, "🏷 Por completar: falta su costo", 13, Ui.NARANJA, true));
        f.addView(izq, new LinearLayout.LayoutParams(0, Ui.WC, 1));
        LinearLayout der = Ui.vertical(app);
        der.setGravity(android.view.Gravity.END);
        int hay = pr.optInt("hay");
        boolean bajo = hay <= pr.optInt("minimo") && pr.optInt("minimo") > 0 || hay <= 0;
        der.addView(Ui.chip(app, hay + (hay == 1 ? " pieza" : " piezas"), bajo ? Ui.ROJO : Ui.VERDE));
        TextView precio = Ui.texto(app, Ui.dinero(Ui.n(pr, "precio")), 15, Ui.TEXTO, true);
        precio.setGravity(android.view.Gravity.END);
        precio.setPadding(0, Ui.dp(app, 4), 0, 0);
        der.addView(precio);
        LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
        lp.leftMargin = Ui.dp(app, 10);
        f.addView(der, lp);
        t.addView(f);
        long id = pr.optLong("id");
        t.setOnClickListener(v -> app.abrir(new PProducto(id)));
        return t;
    }

    static String detalle(JSONObject pr) {
        StringBuilder b = new StringBuilder();
        for (String k : new String[]{"categoria", "calidad", "marca", "codigo"}) {
            String v = Ui.s(pr, k);
            if (v.isEmpty()) continue;
            if (b.length() > 0) b.append("  ·  ");
            b.append(v);
        }
        String m = Ui.s(pr, "modelos");
        if (!m.isEmpty()) b.append(b.length() > 0 ? "\n" : "").append("Para: ").append(m);
        return b.toString();
    }

    /** GET /api/inventario-resurtir: el mensaje para el proveedor, editable antes de mandarlo. */
    private void resurtir() {
        Api.get(app, "inventario-resurtir", r -> {
            JSONObject o = (JSONObject) r;
            LinearLayout caja = Dialogos.caja(app);
            int n = o.optJSONArray("productos") == null ? 0 : o.getJSONArray("productos").length();
            caja.addView(Ui.texto(app, n + " pieza(s) en su mínimo. Se sugiere pedir lo que falta para tener el doble del mínimo. Costo estimado: "
                    + Ui.dinero(o.optDouble("costo_estimado", 0)) + ".", 14, Ui.SUAVE, false));
            EditText texto = Ui.campo(app, "", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
            texto.setText(Ui.s(o, "texto"));
            texto.setMaxLines(10);
            LinearLayout.LayoutParams lp = Ui.lp(Ui.MW, Ui.WC);
            lp.topMargin = Ui.dp(app, 8);
            caja.addView(texto, lp);
            ScrollView sv = new ScrollView(app);
            sv.addView(caja);
            new AlertDialog.Builder(app).setTitle("Lista para resurtir").setView(sv)
                    .setPositiveButton("💬 WhatsApp", (d, i) -> Sistema.abrirFuera(app,
                            "https://wa.me/?text=" + Uri.encode(texto.getText().toString())))
                    .setNeutralButton("Compartir", (d, i) -> Sistema.compartirTexto(app, "Lista para resurtir", texto.getText().toString(), null))
                    .setNegativeButton("Cerrar", null)
                    .show();
        });
    }
}
