package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.HashMap;
import java.util.LinkedHashSet;

/** Alta (POST /api/inventario) o cambio (PUT /api/inventario/{id}) de un producto. */
class PProductoForm extends Pantalla {

    private static final String[] CALIDADES = {"Original", "Original con marco", "OLED", "Incell", "TFT", "AAA", "Genérica", "Service Pack"};
    private static final String[] CATEGORIAS = {"Pantallas", "Baterías", "Centros de carga", "Tapas", "Cámaras", "Flex", "Accesorios", "Micas",
            "Fundas", "Cargadores", "Otro"};

    private final JSONObject producto;   // null = nuevo
    private EditText nombre, categoria, marca, calidad, modelos, codigo, costo, precio, locatario, minimo, inicial;

    private TextView avisoCodigo;
    private String codigoInicial = "";
    private final Runnable revisarCodigo = this::revisarCodigo;
    private LinearLayout seccionImagen;
    /** La que se acaba de elegir; se sube al guardar. */
    private byte[] imagenNueva;
    private boolean quitarImagen, guardando;

    PProductoForm(JSONObject producto) {
        this.producto = producto;
    }

    /** Producto nuevo con el código que se acaba de escanear. */
    PProductoForm conCodigo(String c) {
        codigoInicial = c;
        return this;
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

        seccionImagen = Ui.vertical(app);
        c.addView(seccionImagen);
        pintarImagen();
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
        codigo.setFilters(new android.text.InputFilter[]{new android.text.InputFilter.LengthFilter(60)});
        c.addView(Ui.etiquetado(app, "Código de barras", Ui.conEscaner(app, codigo, "Escanear el código",
                () -> Escaner.paraCampo(app, "Escanea el código del producto", codigo, 60))));
        avisoCodigo = Ui.texto(app, "", 14, Ui.ROJO, true);
        avisoCodigo.setPadding(Ui.dp(app, 2), Ui.dp(app, 4), 0, 0);
        avisoCodigo.setVisibility(View.GONE);
        c.addView(avisoCodigo);

        boolean conCosto = producto == null || Sesion.puede(app, "ordenes.ver_costos");
        costo = Ui.campo(app, "Opcional", dinero);
        precio = Ui.campo(app, "0.00", dinero);
        LinearLayout f = Ui.horizontal(app);
        if (conCosto) {
            f.addView(Ui.etiquetado(app, "Costo", costo), Ui.lp(app, 0, Ui.WC, 1, 0));
            View sep = new View(app);
            f.addView(sep, Ui.lp(Ui.dp(app, 10), 1));
        }
        f.addView(Ui.etiquetado(app, "Precio público *", precio), Ui.lp(app, 0, Ui.WC, 1, 0));
        c.addView(f);
        if (conCosto) c.addView(Ui.texto(app, Sesion.puede(app, "ordenes.ver_costos") ? "Sin costo queda «por completar»." : "Si no sabes el costo, déjalo vacío: el dueño lo pone después.", 13, Ui.SUAVE, false));
        locatario = Ui.campo(app, "Vacío = igual al público", dinero);
        c.addView(Ui.etiquetado(app, "Precio a locatarios", locatario));
        minimo = Ui.campo(app, "0", InputType.TYPE_CLASS_NUMBER);
        c.addView(Ui.etiquetado(app, "Mínimo (avisa para resurtir)", minimo));
        if (producto == null) {
            inicial = Ui.campo(app, "0", InputType.TYPE_CLASS_NUMBER);
            c.addView(Ui.etiquetado(app, "Piezas que tienes ahora", inicial));
        }

        codigo.setText(codigoInicial);
        if (producto != null) {
            nombre.setText(Ui.s(producto, "nombre"));
            categoria.setText(Ui.s(producto, "categoria"));
            calidad.setText(Ui.s(producto, "calidad"));
            marca.setText(Ui.s(producto, "marca"));
            modelos.setText(Ui.s(producto, "modelos"));
            codigo.setText(Ui.s(producto, "codigo"));
            if (!producto.optBoolean("por_completar") || Ui.n(producto, "costo") > 0) costo.setText(Dialogos.sinCeros(Ui.n(producto, "costo")));
            precio.setText(Dialogos.sinCeros(Ui.n(producto, "precio")));
            if (!producto.isNull("precio_locatario")) locatario.setText(Dialogos.sinCeros(Ui.n(producto, "precio_locatario")));
            minimo.setText(String.valueOf(producto.optInt("minimo")));
        }

        codigo.addTextChangedListener(new android.text.TextWatcher() {
            public void beforeTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void onTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void afterTextChanged(android.text.Editable s) {
                esperarCodigo(400);
            }
        });
        esperarCodigo(0);

        View esp = new View(app);
        c.addView(esp, Ui.lp(Ui.MW, Ui.dp(app, 16)));
        c.addView(Ui.boton(app, "Guardar", Ui.PRINCIPAL, v -> guardar()));
        sv.addView(c);
        return sv;
    }

    /** Avisa si otro producto ya tiene el código que se está capturando (al guardar el servidor lo vuelve a revisar). */
    private void esperarCodigo(long ms) {
        codigo.removeCallbacks(revisarCodigo);
        avisoCodigo.setVisibility(View.GONE);
        if (!codigo.getText().toString().trim().isEmpty()) codigo.postDelayed(revisarCodigo, ms);
    }

    private void revisarCodigo() {
        String c = codigo.getText().toString().trim();
        if (c.isEmpty() || !codigo.isAttachedToWindow()) return;
        String ruta = producto == null ? Api.ruta("inventario-codigo", "codigo", c) : Api.ruta("inventario-codigo", "codigo", c, "menos", producto.optLong("id"));
        Api.get(app, ruta, r -> {
            JSONObject otro = ((JSONObject) r).optJSONObject("producto");
            if (otro == null || !c.equals(codigo.getText().toString().trim())) return;
            avisoCodigo.setText("⚠ Ese código ya lo tiene «" + Ui.s(otro, "nombre") + "».");
            avisoCodigo.setVisibility(View.VISIBLE);
        }, (m, k) -> {
        });
    }

    // ------------------------------------------------------------------ imagen

    private void pintarImagen() {
        seccionImagen.removeAllViews();
        String url = producto == null || quitarImagen ? "" : Ui.s(producto, "imagen_url");
        boolean hay = imagenNueva != null || !url.isEmpty();
        LinearLayout c = Ui.vertical(app);
        if (hay) {
            ImageView v = Imagenes.marco(app);
            v.setContentDescription("Imagen del producto");
            if (imagenNueva != null) v.setImageBitmap(Imagenes.reducida(imagenNueva, Ui.dp(app, 180)));
            else Imagenes.cargar(v, PReparacion.urlFoto(url), Ui.dp(app, 180));
            LinearLayout.LayoutParams lp = Ui.lp(Ui.MW, Ui.dp(app, 180));
            lp.bottomMargin = Ui.dp(app, 6);
            c.addView(v, lp);
        }
        c.addView(Ui.filaBotones(app,
                Ui.boton(app, hay ? "📷 Cambiar imagen" : "📷 Agregar imagen", Ui.SECUNDARIO, v -> app.pedirFotos(fotos -> {
                    imagenNueva = Imagenes.achicar(fotos.get(0), 1000);
                    quitarImagen = false;
                    pintarImagen();
                })),
                hay ? Ui.boton(app, "Quitar", Ui.SECUNDARIO, v -> {
                    imagenNueva = null;
                    quitarImagen = true;
                    pintarImagen();
                }) : null));
        seccionImagen.addView(Ui.etiquetado(app, "Imagen (opcional)", c));
    }

    /** La imagen va aparte de los datos, ya con el producto guardado. */
    private void guardarImagen(long id, Runnable listo) {
        Api.Falla falla = (m, c) -> {
            new AlertDialog.Builder(app).setTitle("El producto se guardó, pero la imagen no").setMessage(m + "\n\nPuedes intentarlo otra vez en Editar.")
                    .setPositiveButton("Entendido", null).show();
            listo.run();
        };
        if (imagenNueva != null) Api.foto(app, "inventario/" + id + "/imagen", imagenNueva, new HashMap<>(), r -> listo.run(), falla);
        else if (quitarImagen && producto != null && !Ui.s(producto, "imagen_url").isEmpty()) Api.delete(app, "inventario/" + id + "/imagen", r -> listo.run(), falla);
        else listo.run();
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
        if (guardando) return;
        app.ocultarTeclado();
        if (nombre.getText().toString().trim().isEmpty()) {
            nombre.setError("Escribe el nombre");
            nombre.requestFocus();
            return;
        }
        double vCosto = Dialogos.numero(costo), vPrecio = Dialogos.numero(precio);
        if (!Double.isNaN(vCosto) && vCosto < 0) {
            costo.setError("El costo no puede ser negativo");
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
                "costo", Double.isNaN(vCosto) ? JSONObject.NULL : vCosto, "precio", vPrecio,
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
        guardando = true;
        Api.Ok listo = r -> {
            JSONObject guardado = ((JSONObject) r).optJSONObject("producto");
            long id = producto != null ? producto.optLong("id") : guardado == null ? 0 : guardado.optLong("id");
            guardarImagen(id, () -> {
                if (app.arriba() != this) return;   // ya salió de aquí mientras subía
                app.aviso(Ui.s((JSONObject) r, "message"));
                if (producto == null && id > 0) app.reemplazar(new PProducto(id));
                else app.cerrar();
            });
        };
        Api.Falla falla = (m, c) -> {
            guardando = false;
            new AlertDialog.Builder(app).setTitle("No se pudo guardar").setMessage(m).setPositiveButton("Entendido", null).show();
        };
        if (producto == null) Api.post(app, "inventario", d, listo, falla);
        else Api.put(app, "inventario/" + producto.optLong("id"), d, listo, falla);
    }
}
