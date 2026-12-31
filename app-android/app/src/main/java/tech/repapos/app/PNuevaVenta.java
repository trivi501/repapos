package tech.repapos.app;

import android.app.AlertDialog;
import android.text.Editable;
import android.text.InputType;
import android.text.TextWatcher;
import android.view.Gravity;
import android.view.KeyEvent;
import android.view.View;
import android.view.inputmethod.EditorInfo;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.Normalizer;
import java.util.ArrayList;
import java.util.HashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;

/**
 * Punto de venta (POST /api/ventas). El catálogo se trae una vez (GET /api/ventas/catalogo) y se busca en el teléfono.
 * Con lector de códigos de barras (Bluetooth/USB): el código + Enter agrega el producto.
 */
class PNuevaVenta extends Pantalla {

    private static final class Linea {
        JSONObject producto;
        int cantidad = 1;
        double precio;
    }

    private JSONArray catalogo = new JSONArray();
    private String[] locatarios = new String[0];
    private final List<Linea> carrito = new ArrayList<>();
    private boolean aLocatario;
    private String metodo = "EFECTIVO", locatario = "";

    private EditText buscar, descuento, recibido, clienteNombre, clienteTel;
    private ScrollView hoja;
    private LinearLayout pestanas;
    private android.widget.HorizontalScrollView tiraPestanas;
    private TextView tActual;
    /** Las otras ventas abiertas, y qué pestaña ocupa la que se ve (para que no cambien de lugar). */
    private List<JSONObject> abiertas = new ArrayList<>();
    private int lugar;
    /** Dónde se guardan las ventas abiertas de este usuario y sucursal. */
    private String claveApartadas;
    /** "Cliente 2": lo conserva mientras no se escriba un nombre. */
    private String apodo = "";
    private LinearLayout resultados, lineas, tipos, metodos, seccionCliente, seccionEfectivo;
    private TextView tSubtotal, tTotal, tCambio, bLocatario, bCobrar, vacio;
    private boolean guardando;

    @Override
    String titulo() {
        return "Nueva venta";
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        hoja = sv;
        claveApartadas = Apartadas.clave(app);
        LinearLayout c = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        c.setPadding(p, p, p, p * 3);

        abiertas = Apartadas.leer(app, claveApartadas);
        lugar = abiertas.size();
        tiraPestanas = new android.widget.HorizontalScrollView(app);
        tiraPestanas.setHorizontalScrollBarEnabled(false);
        pestanas = Ui.horizontal(app);
        tiraPestanas.addView(pestanas);
        LinearLayout.LayoutParams lpp = Ui.lp(Ui.MW, Ui.WC);
        lpp.bottomMargin = Ui.dp(app, 12);
        c.addView(tiraPestanas, lpp);

        tipos = Ui.horizontal(app);
        TextView tCliente = Dialogos.chipFiltro(app, "🧍 Cliente final", v -> cambiarTipo(false));
        TextView tLocatario = Dialogos.chipFiltro(app, "🏪 Locatario", v -> cambiarTipo(true));
        tipos.addView(tCliente, Ui.lp(app, 0, Ui.WC, 1, 3));
        tipos.addView(tLocatario, Ui.lp(app, 0, Ui.WC, 1, 3));
        tCliente.setGravity(Gravity.CENTER);
        tLocatario.setGravity(Gravity.CENTER);
        Dialogos.marcar(app, tipos, tCliente);
        c.addView(tipos);

        buscar = Ui.campo(app, "🔍  Producto o código de barras", InputType.TYPE_CLASS_TEXT);
        buscar.setImeOptions(EditorInfo.IME_ACTION_DONE);
        buscar.setOnEditorActionListener((v, a, e) -> {
            if (a == EditorInfo.IME_ACTION_DONE || (e != null && e.getKeyCode() == KeyEvent.KEYCODE_ENTER && e.getAction() == KeyEvent.ACTION_DOWN)) {
                agregarPrimero();
                return true;
            }
            return false;
        });
        buscar.addTextChangedListener(cambio(this::pintarResultados));
        LinearLayout.LayoutParams lpb = Ui.lp(Ui.MW, Ui.WC);
        lpb.topMargin = Ui.dp(app, 10);
        c.addView(Ui.conEscaner(app, buscar, "Escanear con la cámara", this::escanear), lpb);
        resultados = Ui.vertical(app);
        c.addView(resultados);
        LinearLayout.LayoutParams lpc = Ui.lp(Ui.MW, Ui.WC);
        lpc.topMargin = Ui.dp(app, 8);
        c.addView(Ui.boton(app, "＋ Producto común (recargas y otros)", Ui.SECUNDARIO, v -> productoComun()), lpc);

        LinearLayout encabezado = Ui.horizontal(app);
        encabezado.setPadding(0, Ui.dp(app, 8), 0, Ui.dp(app, 6));
        encabezado.addView(Ui.titulo(app, "Productos de la venta"), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        c.addView(encabezado);
        LinearLayout tarjetaCarrito = Dialogos.lista(app);
        lineas = Ui.vertical(app);
        tarjetaCarrito.addView(lineas);
        vacio = Ui.texto(app, "Busca un producto arriba para agregarlo.", 14, Ui.SUAVE, false);
        vacio.setGravity(Gravity.CENTER);
        vacio.setPadding(p, Ui.dp(app, 18), p, Ui.dp(app, 18));
        tarjetaCarrito.addView(vacio);
        c.addView(tarjetaCarrito);

        LinearLayout tot = Ui.tarjeta(app);
        tSubtotal = renglon(tot, "Subtotal", false);
        descuento = Ui.campo(app, "0.00", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        descuento.addTextChangedListener(cambio(this::recalcular));
        tot.addView(Ui.etiquetado(app, "Descuento", descuento));
        tTotal = renglon(tot, "Total", true);
        c.addView(tot);

        c.addView(Ui.titulo(app, "Forma de pago"));
        metodos = Ui.horizontal(app);
        c.addView(metodos);
        seccionEfectivo = Ui.vertical(app);
        recibido = Ui.campo(app, "¿Con cuánto paga? (opcional)", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        recibido.addTextChangedListener(cambio(this::recalcular));
        seccionEfectivo.addView(Ui.etiquetado(app, "Pagó con", recibido));
        tCambio = Ui.texto(app, "", 17, Ui.VERDE, true);
        tCambio.setPadding(Ui.dp(app, 2), Ui.dp(app, 6), 0, 0);
        seccionEfectivo.addView(tCambio);
        c.addView(seccionEfectivo);

        seccionCliente = Ui.vertical(app);
        c.addView(seccionCliente);

        View sep = new View(app);
        c.addView(sep, Ui.lp(Ui.MW, Ui.dp(app, 16)));
        bCobrar = Ui.boton(app, "Cobrar", Ui.PRINCIPAL, v -> cobrar());
        bCobrar.setTextSize(18);
        bCobrar.setMinHeight(Ui.dp(app, 56));
        c.addView(bCobrar);

        sv.addView(c);
        pintarMetodos();
        pintarCliente();
        pintarCarrito();
        pintarApartadas();
        Api.get(app, "ventas/catalogo", r -> {
            JSONObject o = (JSONObject) r;
            catalogo = o.optJSONArray("productos") == null ? new JSONArray() : o.getJSONArray("productos");
            JSONArray l = o.optJSONArray("locatarios");
            locatarios = new String[l == null ? 0 : l.length()];
            for (int i = 0; i < locatarios.length; i++) locatarios[i] = l.optString(i);
            if (catalogo.length() == 0) {
                vacio.setText("No hay productos en el inventario. Agrégalos en Inventario para poder venderlos.");
            }
            // si se retomó una venta antes de que llegara el catálogo, toma la existencia de ahora
            for (Linea x : carrito) x.producto = delCatalogo(x.producto);
            if (!carrito.isEmpty()) pintarCarrito();
            buscar.requestFocus();
        });
        return sv;
    }

    @Override
    boolean alAtras() {
        if (carrito.isEmpty() || guardando) return false;
        new AlertDialog.Builder(app).setTitle("Salir sin cobrar")
                .setMessage("La venta tiene " + carrito.size() + " producto(s) y no se ha cobrado. Puedes dejarla abierta para seguir después, o descartarla.")
                .setPositiveButton("Dejar abierta", (d, i) -> {
                    if (apartar()) app.cerrar();
                })
                .setNeutralButton("Descartar", (d, i) -> {
                    carrito.clear();
                    app.cerrar();
                })
                .setNegativeButton("Cancelar", null).show();
        return true;
    }

    // ------------------------------------------------------------------ varias ventas abiertas (atender a otro mientras tanto)

    private String nombreApartada(List<JSONObject> otras) {
        String n = aLocatario ? locatario : clienteNombre.getText().toString().trim();
        if (!n.isEmpty()) return n;
        Set<String> usados = new HashSet<>();
        for (JSONObject a : otras) usados.add(Ui.s(a, "nombre"));
        if (!apodo.isEmpty() && !usados.contains(apodo)) return apodo;
        int i = 1;
        while (usados.contains("Cliente " + i)) i++;
        return "Cliente " + i;
    }

    /** La venta que se ve, lista para guardarse. Del producto va solo lo que la pantalla usa. */
    private JSONObject ventaActual(List<JSONObject> otras) {
        JSONArray ls = new JSONArray();
        for (Linea l : carrito) {
            JSONObject p = l.producto;
            ls.put(PReparacion.json("cantidad", l.cantidad, "precio", l.precio, "producto", PReparacion.json(
                    "id", p.optLong("id"), "nombre", Ui.s(p, "nombre"), "codigo", Ui.s(p, "codigo"), "categoria", Ui.s(p, "categoria"),
                    "precio", Ui.n(p, "precio"), "precio_locatario", Ui.n(p, "precio_locatario"), "existencia", p.optInt("existencia"), "imagen_url", Ui.s(p, "imagen_url"),
                    "comun", p.optBoolean("comun"), "costo_comun", p.opt("costo_comun"))));
        }
        double d = Dialogos.numero(descuento);
        return PReparacion.json("id", java.util.UUID.randomUUID().toString(), "nombre", nombreApartada(otras), "guardada", System.currentTimeMillis(),
                "lineas", ls, "locatario_venta", aLocatario, "locatario", locatario, "descuento", Double.isNaN(d) ? 0 : d, "total", total(),
                "cliente_nombre", clienteNombre.getText().toString(), "cliente_telefono", clienteTel.getText().toString());
    }

    private void avisoNoGuardo() {
        new AlertDialog.Builder(app).setTitle("No se pudo guardar").setMessage("El aparato no dejó guardarla. La venta sigue aquí, sin cambios.")
                .setPositiveButton("Entendido", null).show();
    }

    /** Deja abierta la venta que se ve y deja la pantalla en blanco para el siguiente cliente. */
    private boolean apartar() {
        if (guardando) return false;
        if (carrito.isEmpty()) {
            app.aviso("Esta venta todavía está vacía: úsala para el siguiente cliente.");
            return false;
        }
        List<JSONObject> l = Apartadas.leer(app, claveApartadas);
        JSONObject a = ventaActual(l);
        l.add(Math.min(lugar, l.size()), a);
        if (!Apartadas.guardar(app, claveApartadas, l)) {
            avisoNoGuardo();
            return false;
        }
        lugar = l.size();
        ventaEnBlanco();
        pintarApartadas();
        app.aviso("La venta de " + Ui.s(a, "nombre") + " sigue abierta arriba.");
        return true;
    }

    /** Pasa a otra venta abierta; la que se veía queda en su pestaña (las dos cosas de una vez). */
    private void retomar(String id) {
        if (guardando) return;
        List<JSONObject> l = Apartadas.leer(app, claveApartadas);
        JSONObject a = null;
        for (JSONObject x : l) if (Ui.s(x, "id").equals(id)) a = x;
        if (a == null) {
            pintarApartadas();
            return;
        }
        JSONObject actual = carrito.isEmpty() ? null : ventaActual(l);
        if (actual != null) l.add(Math.min(lugar, l.size()), actual);
        int nuevo = l.indexOf(a);
        l.remove(nuevo);
        if (!Apartadas.guardar(app, claveApartadas, l)) {
            avisoNoGuardo();
            return;
        }
        lugar = nuevo;
        ventaEnBlanco();
        if (Ui.s(a, "nombre").matches("Cliente \\d+")) apodo = Ui.s(a, "nombre");
        aLocatario = a.optBoolean("locatario_venta");
        locatario = Ui.s(a, "locatario");
        double d = a.optDouble("descuento", 0);
        descuento.setText(d > 0 ? Dialogos.sinCeros(d) : "");
        clienteNombre.setText(Ui.s(a, "cliente_nombre"));
        clienteTel.setText(Ui.s(a, "cliente_telefono"));
        JSONArray ls = a.optJSONArray("lineas");
        for (int i = 0; ls != null && i < ls.length(); i++) {
            JSONObject o = ls.optJSONObject(i);
            Linea x = new Linea();
            x.producto = delCatalogo(o.optJSONObject("producto"));
            x.cantidad = o.optInt("cantidad", 1);
            x.precio = o.optDouble("precio", 0);   // el que se había acordado, aunque el catálogo haya cambiado
            carrito.add(x);
        }
        pintarTodo();
        pintarApartadas();
    }

    private void borrarApartada(String id, String nombre) {
        app.confirmar("Cerrar sin cobrar", "¿Cerrar la venta de " + nombre + " sin cobrarla?", "Cerrar venta", () -> {
            if (guardando) return;
            List<JSONObject> l = Apartadas.leer(app, claveApartadas);
            int i = 0;
            while (i < l.size() && !Ui.s(l.get(i), "id").equals(id)) i++;
            if (i < l.size()) l.remove(i);
            if (!Apartadas.guardar(app, claveApartadas, l)) app.aviso("No se pudo cerrar. Inténtalo otra vez.");
            else if (i < lugar) lugar--;
            pintarApartadas();
        });
    }

    /** El mismo producto con la existencia de ahora; si ya no está en el catálogo, como se guardó. */
    private JSONObject delCatalogo(JSONObject p) {
        if (p.optBoolean("comun")) return p;
        for (int i = 0; i < catalogo.length(); i++) {
            JSONObject x = catalogo.optJSONObject(i);
            if (x.optLong("id") == p.optLong("id")) return x;
        }
        return p;
    }

    private void ventaEnBlanco() {
        carrito.clear();
        aLocatario = false;
        locatario = "";
        metodo = "EFECTIVO";
        apodo = "";
        for (EditText e : new EditText[]{descuento, recibido, clienteNombre, clienteTel, buscar}) e.setText("");
        pintarTodo();
        buscar.requestFocus();
        hoja.scrollTo(0, 0);
    }

    private void pintarTodo() {
        Dialogos.marcar(app, tipos, tipos.getChildAt(aLocatario ? 1 : 0));
        pintarMetodos();
        pintarCliente();
        pintarCarrito();
    }

    /** Una pestaña por venta abierta, la que se ve resaltada, y el botón para empezar otra. */
    private void pintarApartadas() {
        abiertas = Apartadas.leer(app, claveApartadas);
        lugar = Math.min(lugar, abiertas.size());
        pestanas.removeAllViews();
        for (int i = 0; i <= abiertas.size(); i++) {
            if (i == lugar) {
                tActual = pestana("", Ui.BLANCO);
                tActual.setBackground(Ui.fondo(app, Ui.OSCURO, 10, 0));
                pestanas.addView(tActual, margenPestana());
            }
            if (i < abiertas.size()) {
                JSONObject a = abiertas.get(i);
                String id = Ui.s(a, "id"), nombre = Ui.s(a, "nombre");
                LinearLayout g = Ui.horizontal(app);
                g.setBackground(Ui.fondo(app, Ui.BLANCO, 10, Ui.BORDE));
                TextView t = pestana(corto(nombre) + "\n" + Ui.dinero(a.optDouble("total", 0)), Ui.TEXTO);
                t.setContentDescription("Pasar a la venta de " + nombre);
                t.setOnClickListener(v -> retomar(id));
                g.addView(t);
                TextView x = Ui.texto(app, "✕", 17, Ui.SUAVE, false);
                x.setGravity(Gravity.CENTER);
                x.setContentDescription("Cerrar sin cobrar la venta de " + nombre);
                x.setOnClickListener(v -> borrarApartada(id, nombre));
                g.addView(x, Ui.lp(Ui.dp(app, 44), Ui.dp(app, 52)));
                pestanas.addView(g, margenPestana());
            }
        }
        pestanas.addView(Ui.boton(app, "＋ Nueva venta", Ui.SECUNDARIO, v -> apartar()));
        pintarActual();
        View actual = tActual;
        tiraPestanas.post(() -> tiraPestanas.smoothScrollTo(Math.max(0, actual.getLeft() - Ui.dp(app, 40)), 0));
    }

    private TextView pestana(String s, int color) {
        TextView t = Ui.texto(app, s, 14, color, true);
        t.setGravity(Gravity.CENTER_VERTICAL);
        t.setMaxLines(2);
        t.setMaxWidth(Ui.dp(app, 170));
        t.setEllipsize(android.text.TextUtils.TruncateAt.END);
        t.setMinHeight(Ui.dp(app, 52));
        t.setPadding(Ui.dp(app, 14), Ui.dp(app, 4), Ui.dp(app, 14), Ui.dp(app, 4));
        return t;
    }

    private LinearLayout.LayoutParams margenPestana() {
        LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
        lp.rightMargin = Ui.dp(app, 8);
        return lp;
    }

    /** Para que el total siempre quepa en el segundo renglón. */
    private static String corto(String nombre) {
        return nombre.length() > 16 ? nombre.substring(0, 15).trim() + "…" : nombre;
    }

    /** Nombre y total de la venta que se ve, al día mientras se arma. */
    private void pintarActual() {
        if (tActual != null) tActual.setText(corto(nombreApartada(abiertas)) + "\n" + Ui.dinero(total()));
    }

    // ------------------------------------------------------------------ armar la pantalla

    private TextView renglon(LinearLayout dentro, String etiqueta, boolean grande) {
        LinearLayout f = Ui.horizontal(app);
        f.setPadding(0, Ui.dp(app, grande ? 10 : 2), 0, Ui.dp(app, 2));
        f.addView(Ui.texto(app, etiqueta, grande ? 18 : 15, grande ? Ui.TEXTO : Ui.SUAVE, grande), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        TextView v = Ui.texto(app, "", grande ? 22 : 15, Ui.TEXTO, grande);
        f.addView(v);
        dentro.addView(f);
        return v;
    }

    private static TextWatcher cambio(Runnable r) {
        return new TextWatcher() {
            public void beforeTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void onTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void afterTextChanged(Editable s) {
                r.run();
            }
        };
    }

    private void cambiarTipo(boolean loc) {
        aLocatario = loc;
        Dialogos.marcar(app, tipos, tipos.getChildAt(loc ? 1 : 0));
        if (!loc && metodo.startsWith("CR")) metodo = "EFECTIVO";
        // cada renglón toma el precio del nuevo tipo de venta
        for (Linea l : carrito) if (!l.producto.optBoolean("comun")) l.precio = precioDe(l.producto);
        pintarMetodos();
        pintarCliente();
        pintarCarrito();
        pintarResultados();
    }

    private void pintarMetodos() {
        metodos.removeAllViews();
        String[][] formas = {{"EFECTIVO", "Efectivo"}, {"TARJETA", "Tarjeta"}, {"TRANSFERENCIA", "Transfer."}, {"CRÉDITO", "A crédito"}};
        View elegido = null;
        for (String[] f : formas) {
            if (f[0].startsWith("CR") && !aLocatario) continue;
            TextView t = Dialogos.chipFiltro(app, f[1], v -> {
                metodo = f[0];
                pintarMetodos();
                recalcular();
            });
            t.setGravity(Gravity.CENTER);
            t.setPadding(Ui.dp(app, 4), Ui.dp(app, 10), Ui.dp(app, 4), Ui.dp(app, 10));
            metodos.addView(t, Ui.lp(app, 0, Ui.WC, 1, 3));
            if (f[0].equals(metodo)) elegido = t;
        }
        Dialogos.marcar(app, metodos, elegido);
        seccionEfectivo.setVisibility("EFECTIVO".equals(metodo) ? View.VISIBLE : View.GONE);
    }

    private void pintarCliente() {
        seccionCliente.removeAllViews();
        if (aLocatario) {
            seccionCliente.addView(Ui.titulo(app, "Locatario"));
            bLocatario = Ui.boton(app, locatario.isEmpty() ? "Elegir locatario  ▾" : "🏪 " + locatario + "  ▾", Ui.SECUNDARIO, v -> elegirLocatario());
            seccionCliente.addView(bLocatario);
        } else {
            seccionCliente.addView(Ui.titulo(app, "Cliente (opcional)"));
            String n = clienteNombre == null ? "" : clienteNombre.getText().toString();
            String t = clienteTel == null ? "" : clienteTel.getText().toString();
            clienteNombre = Ui.campo(app, "Nombre, para el ticket", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
            clienteNombre.setText(n);
            clienteNombre.addTextChangedListener(cambio(this::pintarActual));
            seccionCliente.addView(clienteNombre);
            clienteTel = Ui.campo(app, "WhatsApp, para mandarle el ticket", InputType.TYPE_CLASS_PHONE);
            clienteTel.setText(t);
            LinearLayout.LayoutParams lp = Ui.lp(Ui.MW, Ui.WC);
            lp.topMargin = Ui.dp(app, 8);
            seccionCliente.addView(clienteTel, lp);
        }
    }

    private void elegirLocatario() {
        if (locatarios.length == 0) {
            app.aviso("No hay locatarios registrados. Dalos de alta en la web, en Teléfonos.");
            return;
        }
        new AlertDialog.Builder(app).setTitle("¿A qué locatario?")
                .setItems(locatarios, (d, i) -> {
                    locatario = locatarios[i];
                    pintarCliente();
                    recalcular();
                })
                .setNegativeButton("Cancelar", null)
                .show();
    }

    // ------------------------------------------------------------------ catálogo

    private double precioDe(JSONObject p) {
        return Ui.n(p, aLocatario ? "precio_locatario" : "precio");
    }

    private static String normal(String s) {
        String n = Normalizer.normalize(s == null ? "" : s, Normalizer.Form.NFD).replaceAll("\\p{M}", "");
        return n.toLowerCase(Locale.ROOT).trim();
    }

    /** Todas las palabras tienen que aparecer en el nombre, código o categoría ("pant g54" encuentra "Pantalla Moto G54"). */
    private List<JSONObject> buscarEnCatalogo(String q) {
        List<JSONObject> r = new ArrayList<>();
        String[] palabras = normal(q).split("\\s+");
        if (palabras.length == 0 || palabras[0].isEmpty()) return r;
        for (int i = 0; i < catalogo.length() && r.size() < 12; i++) {
            JSONObject p = catalogo.optJSONObject(i);
            String texto = normal(Ui.s(p, "nombre") + " " + Ui.s(p, "codigo") + " " + Ui.s(p, "categoria"));
            boolean todas = true;
            for (String w : palabras) {
                if (!texto.contains(w)) {
                    todas = false;
                    break;
                }
            }
            if (todas) r.add(p);
        }
        return r;
    }

    private void pintarResultados() {
        resultados.removeAllViews();
        String q = buscar.getText().toString();
        if (q.trim().isEmpty()) return;
        List<JSONObject> r = buscarEnCatalogo(q);
        LinearLayout t = Dialogos.lista(app);
        LinearLayout.LayoutParams lp = Ui.lp(Ui.MW, Ui.WC);
        lp.topMargin = Ui.dp(app, 6);
        t.setLayoutParams(lp);
        if (r.isEmpty()) {
            TextView n = Ui.texto(app, "Nada coincide con “" + q.trim() + "”.", 14, Ui.SUAVE, false);
            n.setPadding(Ui.dp(app, 14), Ui.dp(app, 10), Ui.dp(app, 14), Ui.dp(app, 10));
            t.addView(n);
        }
        for (JSONObject p : r) {
            int hay = p.optInt("existencia");
            LinearLayout der = Ui.vertical(app);
            der.setGravity(Gravity.END);
            TextView precio = Ui.texto(app, Ui.dinero(precioDe(p)), 15, Ui.TEXTO, true);
            precio.setGravity(Gravity.END);
            der.addView(precio);
            TextView h = Ui.texto(app, hay > 0 ? "hay " + hay : "sin existencia", 12, hay > 0 ? Ui.VERDE : Ui.ROJO, true);
            h.setGravity(Gravity.END);
            der.addView(h);
            String det = Ui.s(p, "codigo") + (Ui.s(p, "categoria").isEmpty() ? "" : (Ui.s(p, "codigo").isEmpty() ? "" : "  ·  ") + Ui.s(p, "categoria"));
            LinearLayout f = Dialogos.fila(app, Ui.s(p, "nombre"), det, der, v -> agregar(p));
            View img = Imagenes.producto(app, p, 44);
            if (img != null) {
                LinearLayout.LayoutParams li = Ui.lp(Ui.dp(app, 44), Ui.dp(app, 44));
                li.rightMargin = Ui.dp(app, 12);
                f.addView(img, 0, li);
            }
            t.addView(f);
        }
        resultados.addView(t);
    }

    private List<JSONObject> conCodigo(String codigo) {
        List<JSONObject> r = new ArrayList<>();
        String q = Escaner.clave(normal(codigo));
        for (int i = 0; i < catalogo.length(); i++) {
            JSONObject p = catalogo.optJSONObject(i);
            if (!Ui.s(p, "codigo").isEmpty() && Escaner.clave(normal(Ui.s(p, "codigo"))).equals(q)) r.add(p);
        }
        return r;
    }

    /** Con la cámara: cada código que se lee se agrega y el lector sigue abierto para el siguiente. */
    private void escanear() {
        if (catalogo.length() == 0) {
            app.aviso("Todavía no llegan los productos. Espera un momento.");
            return;
        }
        Escaner.abrir(app, "Escanea los productos, uno tras otro", c -> {
            if (guardando) return null;
            List<JSONObject> l = conCodigo(c);
            if (l.isEmpty()) return "No hay un producto con el código " + (c.length() > 40 ? c.substring(0, 40) + "…" : c) + ".";
            if (l.size() > 1) {
                buscar.setText(Ui.s(l.get(0), "codigo"));
                app.aviso(l.size() + " productos con ese código. Toca el correcto.");
                return null;
            }
            JSONObject p = l.get(0);
            agregar(p);
            int van = 0;
            for (Linea x : carrito) if (x.producto.optLong("id") == p.optLong("id")) van = x.cantidad;
            int hay = p.optInt("existencia");
            return (van > hay ? "⚠ " : "✓ ") + Ui.s(p, "nombre") + " · " + van + (van > hay ? " y solo hay " + hay : van == 1 ? " pieza" : " piezas")
                    + "\nTotal " + Ui.dinero(total());
        });
    }

    /** Enter (o el lector de códigos): el producto con ese código exacto, o el primer resultado. */
    private void agregarPrimero() {
        String q = normal(buscar.getText().toString());
        if (q.isEmpty()) return;
        List<JSONObject> exactos = conCodigo(q);
        if (exactos.size() > 1) {
            // no se adivina cuál: quedan en la lista para tocar el correcto
            app.aviso(exactos.size() + " productos con ese código. Toca el correcto.");
            return;
        }
        if (!exactos.isEmpty()) {
            agregar(exactos.get(0));
            return;
        }
        List<JSONObject> r = buscarEnCatalogo(q);
        if (!r.isEmpty()) agregar(r.get(0));
        else app.aviso("No hay un producto con “" + buscar.getText().toString().trim() + "”.");
    }

    /** Algo que no está en el inventario: solo para esta venta. El dinero entra a la caja y las existencias no cambian. */
    private void productoComun() {
        LinearLayout caja = Dialogos.caja(app);
        int dinero = InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL;
        caja.addView(Ui.texto(app, "Solo para esta venta. El dinero entra a la caja y el inventario no cambia.", 14, Ui.SUAVE, false));
        EditText nombre = Ui.campo(app, "Ej. Recarga Telcel", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        nombre.setFilters(new android.text.InputFilter[]{new android.text.InputFilter.LengthFilter(255)});
        EditText precio = Ui.campo(app, "0.00", dinero), costo = Ui.campo(app, "Opcional", dinero);
        nombre.setText(buscar.getText().toString().trim());   // lo que se buscó y no salió ya es el nombre
        caja.addView(Ui.etiquetado(app, "Nombre *", nombre));
        caja.addView(Ui.etiquetado(app, "Precio de venta *", precio));
        caja.addView(Ui.etiquetado(app, "Costo (lo que te costó a ti)", costo));
        ScrollView sv = new ScrollView(app);
        sv.addView(caja);
        AlertDialog d = new AlertDialog.Builder(app).setTitle("Producto común").setView(sv)
                .setPositiveButton("Agregar", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(o -> d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String n = nombre.getText().toString().trim();
            double vp = Dialogos.numero(precio), vc = Dialogos.numero(costo);
            if (n.isEmpty()) {
                nombre.setError("Escribe el nombre");
                return;
            }
            if (Double.isNaN(vp) || vp < 0) {
                precio.setError("Escribe el precio");
                return;
            }
            Linea l = new Linea();
            l.producto = PReparacion.json("id", 0, "nombre", n, "comun", true, "existencia", 1000000,
                    "costo_comun", Double.isNaN(vc) || vc < 0 ? JSONObject.NULL : vc);
            l.precio = vp;
            carrito.add(l);
            d.dismiss();
            buscar.setText("");
            pintarCarrito();
        }));
        d.show();
    }

    private void agregar(JSONObject p) {
        Linea ya = null;
        for (Linea l : carrito) if (l.producto.optLong("id") == p.optLong("id")) ya = l;
        if (ya != null) ya.cantidad++;
        else {
            Linea l = new Linea();
            l.producto = p;
            l.precio = precioDe(p);
            carrito.add(l);
        }
        buscar.setText("");
        buscar.requestFocus();
        pintarCarrito();
    }

    // ------------------------------------------------------------------ carrito

    private void pintarCarrito() {
        lineas.removeAllViews();
        vacio.setVisibility(carrito.isEmpty() ? View.VISIBLE : View.GONE);
        for (Linea l : carrito) lineas.addView(linea(l));
        recalcular();
    }

    private View linea(Linea l) {
        LinearLayout c = Ui.vertical(app);
        int p = Ui.dp(app, 14);
        c.setPadding(p, Ui.dp(app, 10), p, Ui.dp(app, 10));
        LinearLayout f = Ui.horizontal(app);
        f.setGravity(Gravity.CENTER_VERTICAL);
        android.widget.ImageView img = Imagenes.producto(app, l.producto, 44);
        if (img != null) {
            LinearLayout.LayoutParams li = Ui.lp(Ui.dp(app, 44), Ui.dp(app, 44));
            li.rightMargin = Ui.dp(app, 10);
            f.addView(img, li);
        }
        f.addView(Ui.texto(app, Ui.s(l.producto, "nombre"), 15, Ui.TEXTO, true), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        TextView quitar = Ui.texto(app, "✕", 18, Ui.SUAVE, false);
        quitar.setPadding(Ui.dp(app, 12), Ui.dp(app, 2), Ui.dp(app, 4), Ui.dp(app, 2));
        quitar.setOnClickListener(v -> {
            carrito.remove(l);
            pintarCarrito();
        });
        f.addView(quitar);
        c.addView(f);

        LinearLayout g = Ui.horizontal(app);
        g.setGravity(Gravity.CENTER_VERTICAL);
        g.setPadding(0, Ui.dp(app, 6), 0, 0);
        g.addView(paso("−", v -> {
            if (l.cantidad > 1) {
                l.cantidad--;
                pintarCarrito();
            }
        }));
        TextView cant = Ui.texto(app, String.valueOf(l.cantidad), 17, Ui.TEXTO, true);
        cant.setGravity(Gravity.CENTER);
        cant.setMinWidth(Ui.dp(app, 44));
        cant.setOnClickListener(v -> Dialogos.pedirNumero(app, "Cantidad", "Piezas", String.valueOf(l.cantidad), false, 1, null, n -> {
            l.cantidad = n.intValue();
            pintarCarrito();
        }));
        g.addView(cant);
        g.addView(paso("+", v -> {
            l.cantidad++;
            pintarCarrito();
        }));
        TextView precio = Ui.texto(app, "× " + Ui.dinero(l.precio) + " ✎", 14, Ui.AZUL, false);
        precio.setPadding(Ui.dp(app, 10), Ui.dp(app, 6), Ui.dp(app, 6), Ui.dp(app, 6));
        precio.setOnClickListener(v -> Dialogos.pedirNumero(app, "Precio de cada pieza", "Precio", Dialogos.sinCeros(l.precio), true, 0, null, n -> {
            l.precio = n;
            pintarCarrito();
        }));
        g.addView(precio, new LinearLayout.LayoutParams(0, Ui.WC, 1));
        g.addView(Ui.texto(app, Ui.dinero(l.cantidad * l.precio), 16, Ui.TEXTO, true));
        c.addView(g);

        if (l.producto.optBoolean("comun")) c.addView(Ui.texto(app, "Producto común", 13, Ui.SUAVE, false));
        int hay = l.producto.optInt("existencia");
        if (l.cantidad > hay) {
            TextView a = Ui.texto(app, "⚠ Solo hay " + hay + " en existencia", 13, Ui.ROJO, true);
            a.setPadding(0, Ui.dp(app, 4), 0, 0);
            c.addView(a);
        }
        View linea = new View(app);
        linea.setBackgroundColor(Ui.BORDE);
        LinearLayout envoltura = Ui.vertical(app);
        envoltura.addView(c);
        envoltura.addView(linea, Ui.lp(Ui.MW, 1));
        return envoltura;
    }

    private TextView paso(String s, View.OnClickListener clic) {
        TextView t = Ui.texto(app, s, 20, Ui.TEXTO, true);
        t.setGravity(Gravity.CENTER);
        t.setBackground(Ui.tocable(app, Ui.FONDO, 8, Ui.BORDE));
        t.setLayoutParams(Ui.lp(Ui.dp(app, 40), Ui.dp(app, 40)));
        t.setOnClickListener(clic);
        return t;
    }

    private static double redondear(double v) {
        return Math.round(v * 100) / 100.0;
    }

    private double subtotal() {
        double s = 0;
        for (Linea l : carrito) s += l.cantidad * l.precio;
        return redondear(s);
    }

    private double total() {
        double d = Dialogos.numero(descuento);
        return redondear(Math.max(0, subtotal() - (Double.isNaN(d) ? 0 : d)));
    }

    private void recalcular() {
        if (tTotal == null) return;
        tSubtotal.setText(Ui.dinero(subtotal()));
        double total = total();
        tTotal.setText(Ui.dinero(total));
        pintarActual();
        double r = Dialogos.numero(recibido);
        if ("EFECTIVO".equals(metodo) && !Double.isNaN(r) && r > 0) {
            if (r < total) {
                tCambio.setText("Faltan " + Ui.dinero(total - r));
                tCambio.setTextColor(Ui.ROJO);
            } else {
                tCambio.setText("Cambio: " + Ui.dinero(r - total));
                tCambio.setTextColor(Ui.VERDE);
            }
        } else {
            tCambio.setText("");
        }
        bCobrar.setText(metodo.startsWith("CR") ? "Guardar a crédito " + Ui.dinero(total) : "Cobrar " + Ui.dinero(total));
    }

    /** Lo que falta para poder cobrar, o null si ya se puede. */
    private String problema() {
        if (carrito.isEmpty()) return "Agrega al menos un producto.";
        for (Linea l : carrito) {
            if (!Sincro.fuera() && l.cantidad > l.producto.optInt("existencia")) return "No alcanza la existencia de " + Ui.s(l.producto, "nombre") + ".";
        }
        double r = Dialogos.numero(recibido);
        if ("EFECTIVO".equals(metodo) && !Double.isNaN(r) && r > 0 && r < total()) return "El efectivo recibido no alcanza para el total.";
        if (aLocatario && locatario.isEmpty()) return "Elige a qué locatario se le vende.";
        if (!aLocatario) {
            String tel = clienteTel.getText().toString().replaceAll("\\D", "");
            if (!tel.isEmpty() && tel.length() < 10) return "El teléfono del cliente debe tener al menos 10 dígitos.";
        }
        return null;
    }

    private void cobrar() {
        // sin internet la existencia es la de la última copia: se puede vender y queda marcada para revisar
        StringBuilder faltan = new StringBuilder();
        for (Linea l : carrito) {
            int hay = l.producto.optInt("existencia");
            if (l.cantidad > hay) faltan.append("\n• ").append(Ui.s(l.producto, "nombre")).append(": vendes ").append(l.cantidad).append(", había ").append(hay);
        }
        if (Sincro.fuera() && faltan.length() > 0 && problema() == null) {
            app.confirmar("Revisa la existencia", "Según la última actualización no alcanza:" + faltan
                    + "\n\nSi tienes la pieza en la mano puedes venderla. El inventario quedará en negativo para revisarlo.", "Vender", this::cobrarYa);
            return;
        }
        cobrarYa();
    }

    private void cobrarYa() {
        if (guardando) return;
        app.ocultarTeclado();
        String falta = problema();
        if (falta != null) {
            new AlertDialog.Builder(app).setMessage(falta).setPositiveButton("Entendido", null).show();
            return;
        }
        JSONArray ls = new JSONArray();
        for (Linea l : carrito) {
            JSONObject x = PReparacion.json("cantidad", l.cantidad, "precio", l.precio);
            boolean comun = l.producto.optBoolean("comun");
            Object costo = l.producto.isNull("costo_comun") ? JSONObject.NULL : l.producto.opt("costo_comun");
            try {
                if (comun) x.put("comun", PReparacion.json("nombre", Ui.s(l.producto, "nombre"), "costo", costo));
                else x.put("producto_id", l.producto.optLong("id"));
            } catch (Exception ignorado) {
                // claves de texto
            }
            ls.put(x);
        }
        double d = Dialogos.numero(descuento), r = Dialogos.numero(recibido);
        JSONObject cuerpo = PReparacion.json(
                "lineas", ls,
                "descuento", Double.isNaN(d) ? 0 : d,
                "metodo", metodo,
                "tipo", aLocatario ? "LOCATARIO" : "CLIENTE",
                "locatario", aLocatario ? locatario : JSONObject.NULL,
                "recibido", "EFECTIVO".equals(metodo) && !Double.isNaN(r) && r > 0 ? r : JSONObject.NULL,
                "cliente_nombre", aLocatario ? JSONObject.NULL : clienteNombre.getText().toString().trim(),
                "cliente_telefono", aLocatario || clienteTel.getText().toString().trim().isEmpty() ? JSONObject.NULL : clienteTel.getText().toString().trim());
        guardando = true;
        bCobrar.setEnabled(false);
        Api.post(app, "ventas", cuerpo, res -> {
            JSONObject o = (JSONObject) res;
            JSONObject v = o.optJSONObject("venta");
            new AlertDialog.Builder(app).setTitle("✅ Venta guardada").setMessage(Ui.s(o, "message")).setPositiveButton("Listo", null).show();
            carrito.clear();
            if (v != null) app.reemplazar(new PVenta(v.optLong("id")));
            else app.cerrar();
        }, (m, c) -> {
            guardando = false;
            bCobrar.setEnabled(true);
            new AlertDialog.Builder(app).setTitle("No se pudo cobrar").setMessage(m).setPositiveButton("Entendido", null).show();
        });
    }
}
