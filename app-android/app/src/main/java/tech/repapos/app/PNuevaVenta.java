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
import java.util.List;
import java.util.Locale;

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
        LinearLayout c = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        c.setPadding(p, p, p, p * 3);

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
        c.addView(buscar, lpb);
        resultados = Ui.vertical(app);
        c.addView(resultados);

        c.addView(Ui.titulo(app, "Productos de la venta"));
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
        recalcular();
        Api.get(app, "ventas/catalogo", r -> {
            JSONObject o = (JSONObject) r;
            catalogo = o.optJSONArray("productos") == null ? new JSONArray() : o.getJSONArray("productos");
            JSONArray l = o.optJSONArray("locatarios");
            locatarios = new String[l == null ? 0 : l.length()];
            for (int i = 0; i < locatarios.length; i++) locatarios[i] = l.optString(i);
            if (catalogo.length() == 0) {
                vacio.setText("No hay productos en el inventario. Agrégalos en Inventario para poder venderlos.");
            }
            buscar.requestFocus();
        });
        return sv;
    }

    @Override
    boolean alAtras() {
        if (carrito.isEmpty() || guardando) return false;
        app.confirmar("Salir sin cobrar", "La venta tiene " + carrito.size() + " producto(s) y no se ha cobrado. ¿Salir y descartarla?", "Descartar", () -> {
            carrito.clear();
            app.cerrar();
        });
        return true;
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
        for (Linea l : carrito) l.precio = precioDe(l.producto);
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
            t.addView(Dialogos.fila(app, Ui.s(p, "nombre"), det, der, v -> agregar(p)));
        }
        resultados.addView(t);
    }

    /** Enter (o el lector de códigos): el producto con ese código exacto, o el primer resultado. */
    private void agregarPrimero() {
        String q = normal(buscar.getText().toString());
        if (q.isEmpty()) return;
        for (int i = 0; i < catalogo.length(); i++) {
            JSONObject p = catalogo.optJSONObject(i);
            if (!Ui.s(p, "codigo").isEmpty() && normal(Ui.s(p, "codigo")).equals(q)) {
                agregar(p);
                return;
            }
        }
        List<JSONObject> r = buscarEnCatalogo(q);
        if (!r.isEmpty()) agregar(r.get(0));
        else app.aviso("No hay un producto con “" + buscar.getText().toString().trim() + "”.");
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
        for (Linea l : carrito) ls.put(PReparacion.json("producto_id", l.producto.optLong("id"), "cantidad", l.cantidad, "precio", l.precio));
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
