package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.LinkedHashSet;

/** Alta (POST /api/inventario) o cambio (PUT /api/inventario/{id}) de un producto. */
class PProductoForm extends Pantalla {

    private static final String[] CALIDADES = {"Original", "Original con marco", "OLED", "Incell", "TFT", "AAA", "Genérica", "Service Pack"};
    private static final String[] CATEGORIAS = {"Pantallas", "Baterías", "Centros de carga", "Tapas", "Cámaras", "Flex", "Accesorios", "Micas",
            "Fundas", "Cargadores", "Otro"};

    private final JSONObject producto;   // null = nuevo
    private EditText nombre, categoria, marca, calidad, modelos, codigo, costo, precio, locatario, minimo, inicial;

    PProductoForm(JSONObject producto) {
        this.producto = producto;
    }

    @Override
    boolean soloConInternet() {
        return true;
    }

    @Override
    String titulo() {
        return producto == null ? "Nuevo producto" : "Editar producto";
    }

    @Override
    String accion() {
        return "Guardar";
    }

    @Override
    void alAccion() {
        guardar();
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        LinearLayout c = Ui.vertical(app);
        int p = Ui.dp(app, 16);
        c.setPadding(p, Ui.dp(app, 6), p, p * 3);
        int texto = InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES;
        int dinero = InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL;

        nombre = Ui.campo(app, "Ej. Pantalla Moto G54", texto);
        c.addView(Ui.etiquetado(app, "Nombre *", nombre));
        categoria = selector("Elige o escribe", categorias(), "Categoría");
        c.addView(Ui.etiquetado(app, "Categoría", categoria));
        calidad = selector("OLED, Incell, Original…", CALIDADES, "Calidad");
        c.addView(Ui.etiquetado(app, "Calidad", calidad));
        marca = Ui.campo(app, "Motorola, Samsung…", texto);
        c.addView(Ui.etiquetado(app, "Marca", marca));
        modelos = Ui.campo(app, "Ej. G54, G64 (para encontrarla al buscar)", texto | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        c.addView(Ui.etiquetado(app, "Modelos compatibles", modelos));
        codigo = Ui.campo(app, "Código de barras o interno", InputType.TYPE_CLASS_TEXT);
        c.addView(Ui.etiquetado(app, "Código", codigo));

        costo = Ui.campo(app, "0.00", dinero);
        precio = Ui.campo(app, "0.00", dinero);
        LinearLayout f = Ui.horizontal(app);
        f.addView(Ui.etiquetado(app, "Costo *", costo), Ui.lp(app, 0, Ui.WC, 1, 0));
        View sep = new View(app);
        f.addView(sep, Ui.lp(Ui.dp(app, 10), 1));
        f.addView(Ui.etiquetado(app, "Precio público *", precio), Ui.lp(app, 0, Ui.WC, 1, 0));
        c.addView(f);
        locatario = Ui.campo(app, "Vacío = igual al público", dinero);
        c.addView(Ui.etiquetado(app, "Precio a locatarios", locatario));
        minimo = Ui.campo(app, "0", InputType.TYPE_CLASS_NUMBER);
        c.addView(Ui.etiquetado(app, "Mínimo (avisa para resurtir)", minimo));
        if (producto == null) {
            inicial = Ui.campo(app, "0", InputType.TYPE_CLASS_NUMBER);
            c.addView(Ui.etiquetado(app, "Piezas que tienes ahora", inicial));
        }

        if (producto != null) {
            nombre.setText(Ui.s(producto, "nombre"));
            categoria.setText(Ui.s(producto, "categoria"));
            calidad.setText(Ui.s(producto, "calidad"));
            marca.setText(Ui.s(producto, "marca"));
            modelos.setText(Ui.s(producto, "modelos"));
            codigo.setText(Ui.s(producto, "codigo"));
            costo.setText(Dialogos.sinCeros(Ui.n(producto, "costo")));
            precio.setText(Dialogos.sinCeros(Ui.n(producto, "precio")));
            if (!producto.isNull("precio_locatario")) locatario.setText(Dialogos.sinCeros(Ui.n(producto, "precio_locatario")));
            minimo.setText(String.valueOf(producto.optInt("minimo")));
        }

        View esp = new View(app);
        c.addView(esp, Ui.lp(Ui.MW, Ui.dp(app, 16)));
        c.addView(Ui.boton(app, "Guardar", Ui.PRINCIPAL, v -> guardar()));
        sv.addView(c);
        return sv;
    }

    private String[] categorias() {
        LinkedHashSet<String> todas = new LinkedHashSet<>();
        JSONArray c = PInventario.categorias;
        for (int i = 0; i < c.length(); i++) if (!c.optString(i).isEmpty()) todas.add(c.optString(i));
        for (String s : CATEGORIAS) todas.add(s);
        return todas.toArray(new String[0]);
    }

    /** Campo de texto libre con un botón ▾ que ofrece la lista. */
    private EditText selector(String pista, String[] opciones, String titulo) {
        EditText e = Ui.campo(app, pista + "  ▾", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        e.setOnLongClickListener(v -> {
            lista(e, opciones, titulo);
            return true;
        });
        e.setOnFocusChangeListener((v, si) -> {
            if (si && e.getText().length() == 0) lista(e, opciones, titulo);
        });
        return e;
    }

    private void lista(EditText e, String[] opciones, String titulo) {
        new AlertDialog.Builder(app).setTitle(titulo)
                .setItems(opciones, (d, i) -> e.setText(opciones[i]))
                .setNegativeButton("Escribir otra", null)
                .show();
    }

    private void guardar() {
        app.ocultarTeclado();
        if (nombre.getText().toString().trim().isEmpty()) {
            nombre.setError("Escribe el nombre");
            nombre.requestFocus();
            return;
        }
        double vCosto = Dialogos.numero(costo), vPrecio = Dialogos.numero(precio);
        if (Double.isNaN(vCosto) || vCosto < 0) {
            costo.setError("Escribe el costo");
            costo.requestFocus();
            return;
        }
        if (Double.isNaN(vPrecio) || vPrecio < 0) {
            precio.setError("Escribe el precio");
            precio.requestFocus();
            return;
        }
        double vMin = Dialogos.numero(minimo), vLoc = Dialogos.numero(locatario);
        JSONObject d = PReparacion.json(
                "nombre", nombre.getText().toString().trim(),
                "categoria", categoria.getText().toString().trim(),
                "calidad", calidad.getText().toString().trim(),
                "marca", marca.getText().toString().trim(),
                "modelos", modelos.getText().toString().trim(),
                "codigo", codigo.getText().toString().trim(),
                "costo", vCosto, "precio", vPrecio,
                "precio_locatario", Double.isNaN(vLoc) ? JSONObject.NULL : vLoc,
                "minimo", Double.isNaN(vMin) ? 0 : (int) vMin);
        if (inicial != null) {
            double n = Dialogos.numero(inicial);
            try {
                d.put("existencia_inicial", Double.isNaN(n) ? 0 : (int) n);
            } catch (Exception ignorado) {
                // clave de texto
            }
        }
        Api.Ok listo = r -> {
            app.aviso(Ui.s((JSONObject) r, "message"));
            if (producto == null) {
                JSONObject nuevo = ((JSONObject) r).optJSONObject("producto");
                if (nuevo != null) {
                    app.reemplazar(new PProducto(nuevo.optLong("id")));
                    return;
                }
            }
            app.cerrar();
        };
        Api.Falla falla = (m, c) -> new AlertDialog.Builder(app).setTitle("No se pudo guardar").setMessage(m).setPositiveButton("Entendido", null).show();
        if (producto == null) Api.post(app, "inventario", d, listo, falla);
        else Api.put(app, "inventario/" + producto.optLong("id"), d, listo, falla);
    }
}
