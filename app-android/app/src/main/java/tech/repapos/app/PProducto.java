package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/**
 * Ficha de un producto (GET /api/inventario/{id}/kardex): existencia, precios, y los movimientos de la sucursal.
 * Vender, dar entrada, ajustar a lo contado o traspasar (POST /api/inventario/{id}/movimiento).
 */
class PProducto extends Pantalla {

    private final long id;
    private JSONObject producto;
    private LinearLayout cuerpo;

    PProducto(long id) {
        this.id = id;
    }

    @Override
    String titulo() {
        return "Producto";
    }

    @Override
    String accion() {
        return Sesion.puede(app, "inventario.editar") ? "Editar" : null;
    }

    @Override
    void alAccion() {
        if (producto != null) app.abrir(new PProductoForm(producto));
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        cuerpo = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        cuerpo.setPadding(p, p, p, p * 3);
        sv.addView(cuerpo);
        cargar();
        return sv;
    }

    @Override
    void alVolver() {
        cargar();
    }

    private void cargar() {
        Api.get(app, "inventario/" + id + "/kardex", r -> pintar((JSONObject) r));
    }

    private void pintar(JSONObject o) {
        producto = o.optJSONObject("producto");
        if (producto == null) return;
        cuerpo.removeAllViews();
        int hay = producto.optInt("hay");
        int minimo = producto.optInt("minimo");

        LinearLayout t = Ui.tarjeta(app);
        View img = Imagenes.producto(app, producto, 180);
        if (img != null) {
            img.setContentDescription("Imagen de " + Ui.s(producto, "nombre"));
            LinearLayout.LayoutParams li = Ui.lp(Ui.MW, Ui.dp(app, 180));
            li.bottomMargin = Ui.dp(app, 10);
            t.addView(img, li);
        }
        t.addView(Ui.texto(app, Ui.s(producto, "nombre"), 20, Ui.TEXTO, true));
        String det = PInventario.detalle(producto);
        if (!det.isEmpty()) t.addView(Ui.texto(app, det, 14, Ui.SUAVE, false));
        LinearLayout cifras = Ui.horizontal(app);
        cifras.setPadding(0, Ui.dp(app, 10), 0, 0);
        boolean bajo = hay <= 0 || (minimo > 0 && hay <= minimo);
        cifras.addView(cifra(String.valueOf(hay), "En existencia", bajo ? Ui.ROJO : Ui.VERDE), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        cifras.addView(cifra(Ui.dinero(Ui.n(producto, "precio")), "Precio público", Ui.TEXTO), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        t.addView(cifras);
        if (bajo && minimo > 0) {
            TextView aviso = Ui.texto(app, "⚠ Ya llegó a su mínimo (" + minimo + "). Hay que resurtir.", 14, Ui.ROJO, true);
            aviso.setPadding(0, Ui.dp(app, 8), 0, 0);
            t.addView(aviso);
        }
        cuerpo.addView(t);

        LinearLayout precios = Ui.tarjeta(app);
        // quien no ve costos no los recibe: sin eso saldría $0.00 y una ganancia que no es
        boolean costos = producto.has("costo"), falta = producto.optBoolean("por_completar") && Ui.n(producto, "costo") <= 0;
        if (falta) Ui.dato(app, precios, "Costo", costos ? "Falta ponerlo (Editar)" : "Falta que el dueño lo ponga");
        else if (costos) Ui.dato(app, precios, "Costo", Ui.dinero(Ui.n(producto, "costo")));
        Ui.dato(app, precios, "Precio", Ui.dinero(Ui.n(producto, "precio")));
        if (!producto.isNull("precio_locatario")) Ui.dato(app, precios, "Locatario", Ui.dinero(Ui.n(producto, "precio_locatario")));
        double ganancia = Ui.n(producto, "precio") - Ui.n(producto, "costo");
        if (costos && !falta) Ui.dato(app, precios, "Ganancia", Ui.dinero(ganancia) + " por pieza");
        Ui.dato(app, precios, "Mínimo", minimo > 0 ? minimo + " piezas" : "Sin mínimo");
        Ui.dato(app, precios, "Código", Ui.s(producto, "codigo"));
        cuerpo.addView(precios);
        cuerpo.addView(Ui.boton(app, "🏷 Etiqueta con QR o código de barras", Ui.SECUNDARIO, v -> app.abrirWeb("/inventario/etiquetas?ids=" + id)));

        if (Sesion.puede(app, "inventario.movimiento")) {
            cuerpo.addView(Ui.filaBotones(app,
                    Ui.boton(app, "💵 Vender", Ui.PRINCIPAL, v -> vender()),
                    Ui.boton(app, "📥 Entrada", Ui.SECUNDARIO, v -> entrada())));
            cuerpo.addView(Ui.filaBotones(app,
                    Ui.boton(app, "🔢 Ajustar a lo contado", Ui.SECUNDARIO, v -> ajustar(hay)),
                    PInventario.sucursales.length() > 0 ? Ui.boton(app, "🚚 Traspasar", Ui.SECUNDARIO, v -> traspasar()) : null));
        }

        JSONObject pag = o.optJSONObject("movimientos");
        JSONArray movs = pag == null ? null : pag.optJSONArray("data");
        cuerpo.addView(Ui.titulo(app, "Movimientos en esta sucursal"));
        if (movs == null || movs.length() == 0) {
            cuerpo.addView(Dialogos.vacio(app, "Sin movimientos todavía."));
        } else {
            LinearLayout lista = Dialogos.lista(app);
            for (int i = 0; i < movs.length(); i++) lista.addView(movimiento(movs.optJSONObject(i)));
            cuerpo.addView(lista);
        }

        if (Sesion.puede(app, "inventario.eliminar")) {
            View sep = new View(app);
            cuerpo.addView(sep, Ui.lp(Ui.MW, Ui.dp(app, 12)));
            cuerpo.addView(Ui.boton(app, "🗑 Eliminar producto", Ui.PELIGRO, v -> app.confirmar("Eliminar producto",
                    "¿Eliminar " + Ui.s(producto, "nombre") + " del catálogo?", "Eliminar",
                    () -> Api.delete(app, "inventario/" + id, r -> {
                        app.aviso("Producto eliminado.");
                        app.cerrar();
                    }))));
        }
    }

    private View cifra(String valor, String etiqueta, int color) {
        LinearLayout l = Ui.vertical(app);
        l.setGravity(Gravity.CENTER_HORIZONTAL);
        TextView v = Ui.texto(app, valor, 22, color, true);
        v.setGravity(Gravity.CENTER);
        l.addView(v);
        TextView e = Ui.texto(app, etiqueta, 13, Ui.SUAVE, false);
        e.setGravity(Gravity.CENTER);
        l.addView(e);
        return l;
    }

    private View movimiento(JSONObject m) {
        if (m == null) return new View(app);
        int cant = m.optInt("cantidad");
        String tipo = Ui.s(m, "tipo");
        JSONObject u = m.optJSONObject("user");
        String det = Ui.fecha(Ui.s(m, "created_at")) + (u != null ? "  ·  " + Ui.s(u, "name") : "")
                + (Ui.s(m, "nota").isEmpty() ? "" : "\n" + Ui.s(m, "nota"));
        LinearLayout der = Ui.vertical(app);
        der.setGravity(Gravity.END);
        TextView c = Ui.texto(app, (cant > 0 ? "+" : "") + cant, 16, cant >= 0 ? Ui.VERDE : Ui.ROJO, true);
        c.setGravity(Gravity.END);
        der.addView(c);
        TextView q = Ui.texto(app, "quedan " + m.optInt("existencia"), 12, Ui.SUAVE, false);
        q.setGravity(Gravity.END);
        der.addView(q);
        String titulo = tipo.isEmpty() ? "Movimiento" : tipo.charAt(0) + tipo.substring(1).toLowerCase();
        if (Ui.n(m, "importe") != 0) titulo += "  " + Ui.dinero(Ui.n(m, "importe"));
        return Dialogos.fila(app, titulo, det, der, null);
    }

    // ------------------------------------------------------------------ movimientos

    private void vender() {
        Dialogos.pedirNumero(app, "Vender " + Ui.s(producto, "nombre"), "Piezas", "1", false, 1,
                "Venta rápida de mostrador. El dinero entra a la caja en efectivo. Para cobrar con tarjeta o varias piezas usa Nueva venta.",
                n -> {
                    int piezas = n.intValue();
                    double sugerido = piezas * Ui.n(producto, "precio");
                    Dialogos.pedirNumero(app, "Total cobrado", "Total", Dialogos.sinCeros(sugerido), true, 0, null,
                            total -> mover(PReparacion.json("tipo", "venta", "piezas", piezas, "importe", total)));
                });
    }

    private void entrada() {
        LinearLayout caja = Dialogos.caja(app);
        EditText piezas = Ui.campo(app, "0", InputType.TYPE_CLASS_NUMBER);
        caja.addView(Ui.etiquetado(app, "Piezas que llegaron", piezas));
        EditText costo = Ui.campo(app, "0.00", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        caja.addView(Ui.etiquetado(app, "Costo total (vacío = piezas × costo)", costo));
        CheckBox deCaja = new CheckBox(app);
        deCaja.setText("Se pagó con dinero de la caja (registra la salida)");
        caja.addView(deCaja);
        EditText nota = Ui.campo(app, "Proveedor o nota (opcional)", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        caja.addView(Ui.etiquetado(app, "Nota", nota));
        AlertDialog d = new AlertDialog.Builder(app).setTitle("Entrada de mercancía").setView(caja)
                .setPositiveButton("Guardar", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(x -> {
            piezas.requestFocus();
            d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
                double n = Dialogos.numero(piezas);
                if (Double.isNaN(n) || n < 1) {
                    piezas.setError("Escribe cuántas piezas");
                    return;
                }
                double c = Dialogos.numero(costo);
                d.dismiss();
                mover(PReparacion.json("tipo", "entrada", "piezas", (int) n, "importe", Double.isNaN(c) ? null : c,
                        "de_caja", deCaja.isChecked(), "nota", nota.getText().toString().trim()));
            });
        });
        d.show();
    }

    private void ajustar(int hay) {
        Dialogos.pedirNumero(app, "Ajustar a lo contado", "Piezas que hay físicamente", String.valueOf(hay), false, 0,
                "El sistema dice que hay " + hay + ". Escribe las que contaste.",
                n -> Dialogos.pedirTexto(app, "Motivo del ajuste", "Ej. conteo, pieza dañada (opcional)", false,
                        nota -> mover(PReparacion.json("tipo", "ajuste", "piezas", n.intValue(), "nota", nota))));
    }

    private void traspasar() {
        JSONArray s = PInventario.sucursales;
        String[] nombres = new String[s.length()];
        for (int i = 0; i < s.length(); i++) nombres[i] = Ui.s(s.optJSONObject(i), "nombre");
        new AlertDialog.Builder(app).setTitle("¿A qué sucursal?")
                .setItems(nombres, (d, i) -> {
                    long destino = s.optJSONObject(i).optLong("id");
                    Dialogos.pedirNumero(app, "Traspasar a " + nombres[i], "Piezas", "1", false, 1, null,
                            n -> mover(PReparacion.json("tipo", "traspaso", "piezas", n.intValue(), "destino", destino)));
                })
                .setNegativeButton("Cancelar", null)
                .show();
    }

    private void mover(JSONObject cuerpoPeticion) {
        Api.post(app, "inventario/" + id + "/movimiento", cuerpoPeticion, r -> {
            app.aviso(Ui.s((JSONObject) r, "message"));
            cargar();
        }, (m, c) -> new AlertDialog.Builder(app).setTitle("No se pudo").setMessage(m).setPositiveButton("Entendido", null).show());
    }
}
