package tech.repapos.app;

import android.app.AlertDialog;
import android.app.DatePickerDialog;
import android.app.TimePickerDialog;
import android.graphics.Bitmap;
import android.os.Handler;
import android.os.Looper;
import android.text.Editable;
import android.text.InputType;
import android.text.TextWatcher;
import android.view.Gravity;
import android.view.View;
import android.widget.EditText;
import android.widget.HorizontalScrollView;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Calendar;
import java.util.HashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.TimeZone;
import java.util.UUID;

/**
 * Nueva orden de reparación (POST /api/ordenes): cliente registrado o nuevo, equipo previo o nuevo, falla,
 * costo, técnico, fecha estimada, bloqueo y fotos (se suben antes con un "lote" y se ligan al guardar).
 */
class PNuevaReparacion extends Pantalla {

    private static final String[] TIPOS = {"celular", "tablet", "laptop", "otro"};
    private static final String[] TIPOS_TEXTO = {"📱 Celular", "📲 Tablet", "💻 Laptop", "🔌 Otro"};
    private static final String[] BLOQUEOS = {"ninguno", "pin", "patron", "clave"};
    private static final String[] BLOQUEOS_TEXTO = {"Sin bloqueo", "PIN", "Patrón", "Contraseña"};

    private final String lote = UUID.randomUUID().toString();

    private JSONObject cliente;           // null = cliente nuevo
    private JSONArray equiposCliente = new JSONArray();
    private long equipoId;                // 0 = equipo nuevo
    private String tipo = "celular";
    private String bloqueo = "ninguno";
    private long tecnicoId;
    private Calendar listo;
    private JSONArray tecnicos = new JSONArray();
    private int fotos;

    private LinearLayout seccionCliente, seccionEquipo, filaFotos;
    private EditText cNombre, cApellido, cTel, cTel2, cCorreo;
    private EditText eMarca, eModelo, eImei, eColor, eAccesorios;
    private EditText falla, observaciones, costo, bValor, bPin;
    private TextView bTecnico, bFecha, bTipo, bBloqueo, error, guardar;
    private LinearLayout filaPin;

    PNuevaReparacion(JSONObject cliente) {
        this.cliente = cliente;
    }

    @Override
    String titulo() {
        return "Nueva reparación";
    }

    @Override
    boolean alAtras() {
        if (!hayDatos()) return false;
        app.confirmar("Salir sin guardar", "¿Salir? Se pierde lo que escribiste.", "Salir", app::cerrar);
        return true;
    }

    private boolean hayDatos() {
        return falla != null && (falla.getText().length() > 0 || eModelo.getText().length() > 0 || (cNombre != null && cNombre.getText().length() > 0) || fotos > 0);
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        LinearLayout c = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        c.setPadding(p, p, p, p * 3);
        sv.addView(c);

        // cliente
        c.addView(Ui.titulo(app, "Cliente"));
        seccionCliente = Ui.tarjeta(app);
        c.addView(seccionCliente);
        pintarCliente();

        // equipo
        c.addView(Ui.titulo(app, "Equipo"));
        seccionEquipo = Ui.tarjeta(app);
        c.addView(seccionEquipo);
        eMarca = Ui.campo(app, "Samsung, Apple, Motorola…", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        eModelo = Ui.campo(app, "A54, iPhone 13, G84…", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        eImei = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_TEXT);
        eColor = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        eAccesorios = Ui.campo(app, "Funda, chip, memoria… (opcional)", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        pintarEquipo();

        // trabajo
        c.addView(Ui.titulo(app, "Reparación"));
        LinearLayout t = Ui.tarjeta(app);
        falla = Ui.campo(app, "¿Qué le pasa? Ej.: no carga, pantalla rota", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        t.addView(Ui.etiquetado(app, "Falla que reporta el cliente *", falla));
        observaciones = Ui.campo(app, "Rayones, golpes, cómo llegó… (opcional)", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        t.addView(Ui.etiquetado(app, "Observaciones", observaciones));
        costo = Ui.campo(app, "0.00", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        t.addView(Ui.etiquetado(app, "Costo estimado", costo));

        bTecnico = selector("Sin asignar", v -> elegirTecnico());
        t.addView(Ui.etiquetado(app, "Técnico", bTecnico));
        listo = Calendar.getInstance();
        listo.add(Calendar.DAY_OF_MONTH, 1);
        listo.set(Calendar.HOUR_OF_DAY, 18);
        listo.set(Calendar.MINUTE, 0);
        bFecha = selector("", v -> elegirFecha());
        pintarFecha();
        t.addView(Ui.etiquetado(app, "Listo aproximadamente", bFecha));

        bBloqueo = selector(BLOQUEOS_TEXTO[0], v -> elegirBloqueo());
        t.addView(Ui.etiquetado(app, "Bloqueo de pantalla", bBloqueo));
        bValor = Ui.campo(app, "", InputType.TYPE_CLASS_TEXT);
        bValor.setVisibility(View.GONE);
        t.addView(bValor);
        filaPin = Ui.vertical(app);
        bPin = Ui.campo(app, "PIN de respaldo (opcional)", InputType.TYPE_CLASS_TEXT);
        filaPin.addView(bPin);
        filaPin.setVisibility(View.GONE);
        LinearLayout.LayoutParams lpPin = Ui.lp(Ui.MW, Ui.WC);
        lpPin.topMargin = Ui.dp(app, 6);
        t.addView(filaPin, lpPin);
        c.addView(t);

        // fotos
        c.addView(Ui.titulo(app, "Fotos de cómo llegó"));
        LinearLayout tf = Ui.tarjeta(app);
        HorizontalScrollView hs = new HorizontalScrollView(app);
        filaFotos = Ui.horizontal(app);
        hs.addView(filaFotos);
        tf.addView(hs);
        tf.addView(Ui.boton(app, "📷 Agregar foto", Ui.SECUNDARIO, v -> app.pedirFotos(this::subirFotos)));
        c.addView(tf);

        error = Ui.texto(app, "", 15, Ui.ROJO, true);
        error.setPadding(Ui.dp(app, 4), Ui.dp(app, 8), 0, Ui.dp(app, 8));
        error.setVisibility(View.GONE);
        c.addView(error);
        guardar = Ui.boton(app, "Guardar orden", Ui.PRINCIPAL, v -> guardar());
        c.addView(guardar);

        cargarTecnicos();
        if (cliente != null) elegirCliente(cliente);   // viene de la ficha del cliente
        return sv;
    }

    // ------------------------------------------------------------------ cliente

    private void pintarCliente() {
        seccionCliente.removeAllViews();
        if (cliente != null) {
            LinearLayout f = Ui.horizontal(app);
            LinearLayout izq = Ui.vertical(app);
            izq.addView(Ui.texto(app, Ui.nombreCliente(cliente), 17, Ui.TEXTO, true));
            izq.addView(Ui.texto(app, Ui.s(cliente, "telefono"), 14, Ui.SUAVE, false));
            f.addView(izq, new LinearLayout.LayoutParams(0, Ui.WC, 1));
            f.addView(Ui.boton(app, "Cambiar", Ui.SECUNDARIO, v -> {
                cliente = null;
                equiposCliente = new JSONArray();
                equipoId = 0;
                pintarCliente();
                pintarEquipo();
            }));
            seccionCliente.addView(f);
            return;
        }
        seccionCliente.addView(Ui.boton(app, "🔍 Buscar cliente registrado", Ui.SECUNDARIO, v -> buscarCliente()));
        TextView o = Ui.texto(app, "o registra uno nuevo:", 13, Ui.SUAVE, false);
        o.setPadding(0, Ui.dp(app, 10), 0, 0);
        seccionCliente.addView(o);
        if (cNombre == null) {
            cNombre = Ui.campo(app, "Nombre", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
            cApellido = Ui.campo(app, "Apellido", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
            cTel = Ui.campo(app, "10 dígitos", InputType.TYPE_CLASS_PHONE);
            cTel2 = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_PHONE);
            cCorreo = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
        }
        quitarPadre(cNombre, cApellido, cTel, cTel2, cCorreo);
        seccionCliente.addView(Ui.etiquetado(app, "Nombre *", cNombre));
        seccionCliente.addView(Ui.etiquetado(app, "Apellido", cApellido));
        seccionCliente.addView(Ui.etiquetado(app, "Teléfono (WhatsApp) *", cTel));
        seccionCliente.addView(Ui.etiquetado(app, "Otro teléfono", cTel2));
        seccionCliente.addView(Ui.etiquetado(app, "Correo", cCorreo));
    }

    private void buscarCliente() {
        LinearLayout caja = Ui.vertical(app);
        int p = Ui.dp(app, 16);
        caja.setPadding(p, Ui.dp(app, 8), p, 0);
        EditText q = Ui.campo(app, "Nombre o teléfono", InputType.TYPE_CLASS_TEXT);
        caja.addView(q);
        LinearLayout res = Ui.vertical(app);
        ScrollView sv = new ScrollView(app);
        sv.addView(res);
        caja.addView(sv, Ui.lp(Ui.MW, Ui.dp(app, 320)));
        AlertDialog d = new AlertDialog.Builder(app).setTitle("Buscar cliente").setView(caja).setNegativeButton("Cerrar", null).create();
        Handler espera = new Handler(Looper.getMainLooper());
        Runnable buscar = () -> Api.get(app, Api.ruta("clientes", "buscar", q.getText().toString().trim(), "por_pagina", 30), r -> {
            res.removeAllViews();
            JSONArray datos = ((JSONObject) r).optJSONArray("data");
            if (datos == null || datos.length() == 0) {
                res.addView(Ui.texto(app, "Sin resultados.", 14, Ui.SUAVE, false));
                return;
            }
            for (int i = 0; i < datos.length(); i++) {
                JSONObject cl = datos.getJSONObject(i);
                LinearLayout f = Ui.vertical(app);
                f.setPadding(Ui.dp(app, 6), Ui.dp(app, 10), Ui.dp(app, 6), Ui.dp(app, 10));
                f.setBackground(Ui.tocable(app, Ui.BLANCO, 6, 0));
                f.addView(Ui.texto(app, Ui.nombreCliente(cl), 16, Ui.TEXTO, true));
                f.addView(Ui.texto(app, Ui.s(cl, "telefono"), 14, Ui.SUAVE, false));
                f.setOnClickListener(v -> {
                    d.dismiss();
                    elegirCliente(cl);
                });
                res.addView(f);
            }
        });
        q.addTextChangedListener(new TextWatcher() {
            public void beforeTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void onTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void afterTextChanged(Editable s) {
                espera.removeCallbacksAndMessages(null);
                espera.postDelayed(buscar, 400);
            }
        });
        d.show();
        buscar.run();
    }

    void elegirCliente(JSONObject cl) {
        cliente = cl;
        equipoId = 0;
        pintarCliente();
        Api.get(app, Api.ruta("equipos", "cliente_id", cl.optLong("id"), "por_pagina", 50), r -> {
            JSONArray e = ((JSONObject) r).optJSONArray("data");
            equiposCliente = e == null ? new JSONArray() : e;
            pintarEquipo();
        });
    }

    // ------------------------------------------------------------------ equipo

    private void pintarEquipo() {
        seccionEquipo.removeAllViews();
        if (cliente != null && equiposCliente.length() > 0) {
            TextView t = Ui.texto(app, "Equipos que ya trajo:", 13, Ui.SUAVE, true);
            seccionEquipo.addView(t);
            for (int i = 0; i < equiposCliente.length(); i++) {
                JSONObject e = equiposCliente.optJSONObject(i);
                long eid = e.optLong("id");
                String txt = (equipoId == eid ? "● " : "○ ") + Ui.nombreEquipo(e) + (Ui.s(e, "color").isEmpty() ? "" : " · " + Ui.s(e, "color"));
                TextView op = Ui.texto(app, txt, 16, equipoId == eid ? Ui.NARANJA : Ui.TEXTO, equipoId == eid);
                op.setPadding(Ui.dp(app, 4), Ui.dp(app, 10), 0, Ui.dp(app, 10));
                op.setOnClickListener(v -> {
                    equipoId = eid;
                    pintarEquipo();
                });
                seccionEquipo.addView(op);
            }
            TextView nuevo = Ui.texto(app, (equipoId == 0 ? "● " : "○ ") + "Otro equipo (nuevo)", 16, equipoId == 0 ? Ui.NARANJA : Ui.TEXTO, equipoId == 0);
            nuevo.setPadding(Ui.dp(app, 4), Ui.dp(app, 10), 0, Ui.dp(app, 10));
            nuevo.setOnClickListener(v -> {
                equipoId = 0;
                pintarEquipo();
            });
            seccionEquipo.addView(nuevo);
            if (equipoId != 0) return;
        }
        quitarPadre(eMarca, eModelo, eImei, eColor, eAccesorios);
        if (bTipo == null) bTipo = selector(TIPOS_TEXTO[0], v -> elegirTipo());
        quitarPadre(bTipo);
        seccionEquipo.addView(Ui.etiquetado(app, "Tipo", bTipo));
        seccionEquipo.addView(Ui.etiquetado(app, "Marca *", eMarca));
        seccionEquipo.addView(Ui.etiquetado(app, "Modelo *", eModelo));
        seccionEquipo.addView(Ui.etiquetado(app, "IMEI / serie", eImei));
        seccionEquipo.addView(Ui.etiquetado(app, "Color", eColor));
        seccionEquipo.addView(Ui.etiquetado(app, "Accesorios", eAccesorios));
    }

    private void elegirTipo() {
        new AlertDialog.Builder(app).setTitle("Tipo de equipo").setItems(TIPOS_TEXTO, (d, i) -> {
            tipo = TIPOS[i];
            bTipo.setText(TIPOS_TEXTO[i] + "  ▾");
        }).show();
    }

    // ------------------------------------------------------------------ técnico, fecha y bloqueo

    private void cargarTecnicos() {
        Api.get(app, "ordenes-tecnicos", r -> tecnicos = (JSONArray) r, (m, c) -> {
        });
    }

    private void elegirTecnico() {
        String[] n = new String[tecnicos.length() + 1];
        n[0] = "Sin asignar";
        for (int i = 0; i < tecnicos.length(); i++) n[i + 1] = Ui.s(tecnicos.optJSONObject(i), "name");
        new AlertDialog.Builder(app).setTitle("Técnico").setItems(n, (d, i) -> {
            tecnicoId = i == 0 ? 0 : tecnicos.optJSONObject(i - 1).optLong("id");
            bTecnico.setText(n[i] + "  ▾");
        }).show();
    }

    private void elegirFecha() {
        new DatePickerDialog(app, (v, a, m, d) -> {
            listo.set(a, m, d);
            new TimePickerDialog(app, (t, h, min) -> {
                listo.set(Calendar.HOUR_OF_DAY, h);
                listo.set(Calendar.MINUTE, min);
                pintarFecha();
            }, listo.get(Calendar.HOUR_OF_DAY), listo.get(Calendar.MINUTE), false).show();
        }, listo.get(Calendar.YEAR), listo.get(Calendar.MONTH), listo.get(Calendar.DAY_OF_MONTH)).show();
    }

    private void pintarFecha() {
        bFecha.setText(new SimpleDateFormat("EEE d 'de' MMMM, h:mm a", new Locale("es", "MX")).format(listo.getTime()) + "  ▾");
    }

    private void elegirBloqueo() {
        new AlertDialog.Builder(app).setTitle("Bloqueo de pantalla").setItems(BLOQUEOS_TEXTO, (d, i) -> {
            bloqueo = BLOQUEOS[i];
            bBloqueo.setText(BLOQUEOS_TEXTO[i] + "  ▾");
            bValor.setVisibility(i == 0 ? View.GONE : View.VISIBLE);
            filaPin.setVisibility("patron".equals(bloqueo) ? View.VISIBLE : View.GONE);
            bValor.setHint("patron".equals(bloqueo) ? "Patrón: números del 1 al 9 en orden, ej. 14789" : "pin".equals(bloqueo) ? "PIN" : "Contraseña");
            bValor.setInputType("pin".equals(bloqueo) || "patron".equals(bloqueo) ? InputType.TYPE_CLASS_NUMBER : InputType.TYPE_CLASS_TEXT);
        }).show();
    }

    // ------------------------------------------------------------------ fotos

    private void subirFotos(List<byte[]> lista) {
        subir(lista, 0);
    }

    private void subir(List<byte[]> lista, int i) {
        if (i >= lista.size()) return;
        byte[] jpeg = lista.get(i);
        Map<String, String> campos = new HashMap<>();
        campos.put("lote", lote);
        campos.put("categoria", "antes");
        Api.foto(app, "fotos", jpeg, campos, r -> {
            fotos++;
            JSONObject f = (JSONObject) r;
            miniatura(jpeg, f.optLong("id"));
            subir(lista, i + 1);
        });
    }

    private void miniatura(byte[] jpeg, long fotoId) {
        Bitmap b = Imagenes.reducida(jpeg, 200);
        ImageView img = new ImageView(app);
        img.setScaleType(ImageView.ScaleType.CENTER_CROP);
        img.setImageBitmap(b);
        int lado = Ui.dp(app, 90);
        LinearLayout.LayoutParams lp = Ui.lp(lado, lado);
        lp.rightMargin = Ui.dp(app, 8);
        lp.bottomMargin = Ui.dp(app, 10);
        img.setOnLongClickListener(v -> {
            app.confirmar("Quitar foto", "¿Quitar esta foto?", "Quitar", () -> Api.delete(app, "fotos/" + fotoId, r -> {
                filaFotos.removeView(img);
                fotos--;
            }));
            return true;
        });
        filaFotos.addView(img, lp);
    }

    // ------------------------------------------------------------------ guardar

    private void guardar() {
        app.ocultarTeclado();
        List<String> faltan = new ArrayList<>();
        JSONObject p = new JSONObject();
        try {
            if (cliente != null) {
                p.put("cliente_id", cliente.optLong("id"));
            } else {
                if (texto(cNombre).isEmpty()) faltan.add("el nombre del cliente");
                if (texto(cTel).replaceAll("\\D", "").length() < 10) faltan.add("el teléfono del cliente (10 dígitos)");
                p.put("cliente_nuevo", new JSONObject().put("nombre", texto(cNombre)).put("apellido", nulo(cApellido))
                        .put("telefono", texto(cTel)).put("telefono2", nulo(cTel2)).put("email", nulo(cCorreo)));
            }
            if (cliente != null && equipoId != 0) {
                p.put("equipo_id", equipoId);
            } else {
                if (texto(eMarca).isEmpty()) faltan.add("la marca del equipo");
                if (texto(eModelo).isEmpty()) faltan.add("el modelo del equipo");
                p.put("equipo_nuevo", new JSONObject().put("tipo", tipo).put("marca", texto(eMarca)).put("modelo", texto(eModelo))
                        .put("imei", nulo(eImei)).put("color", nulo(eColor)).put("accesorios", nulo(eAccesorios)));
            }
            if (texto(falla).isEmpty()) faltan.add("la falla");
            if (!faltan.isEmpty()) {
                mostrarError("Falta " + String.join(", ", faltan) + ".");
                return;
            }
            p.put("falla_reportada", texto(falla));
            p.put("observaciones", nulo(observaciones));
            String c = texto(costo).replace(",", "").replace("$", "");
            if (!c.isEmpty()) p.put("costo_estimado", Double.parseDouble(c));
            if (tecnicoId > 0) p.put("tecnico_id", tecnicoId);
            SimpleDateFormat iso = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss'Z'", Locale.US);
            iso.setTimeZone(TimeZone.getTimeZone("UTC"));
            p.put("estimado_listo_at", iso.format(listo.getTime()));
            p.put("tipo_servicio", "reparacion");
            p.put("bloqueo_tipo", bloqueo);
            if (!"ninguno".equals(bloqueo)) {
                String v = texto(bValor);
                if ("patron".equals(bloqueo)) v = String.join("-", v.replaceAll("[^1-9]", "").split(""));
                p.put("bloqueo_valor", v.isEmpty() ? JSONObject.NULL : v);
                if ("patron".equals(bloqueo)) p.put("bloqueo_pin", nulo(bPin));
            }
            p.put("lote", lote);
        } catch (NumberFormatException e) {
            mostrarError("El costo estimado no es un número.");
            return;
        } catch (Exception e) {
            mostrarError(e.getMessage());
            return;
        }

        error.setVisibility(View.GONE);
        guardar.setEnabled(false);
        guardar.setText("Guardando…");
        Api.post(app, "ordenes", p, r -> {
            JSONObject o = (JSONObject) r;
            app.aviso("Orden folio " + Ui.s(o, "folio") + " guardada. Imprime el recibo o mándale el ticket por WhatsApp.");
            app.reemplazar(new PReparacion(o.optLong("id")));
        }, (m, codigo) -> {
            guardar.setEnabled(true);
            guardar.setText("Guardar orden");
            mostrarError(m);
        });
    }

    private void mostrarError(String m) {
        error.setText(m);
        error.setVisibility(View.VISIBLE);
        error.getParent().requestChildFocus(error, error);
    }

    // ------------------------------------------------------------------ utilidades

    private TextView selector(String texto, View.OnClickListener clic) {
        TextView t = Ui.texto(app, texto + "  ▾", 16, Ui.TEXTO, false);
        t.setGravity(Gravity.CENTER_VERTICAL);
        t.setMinHeight(Ui.dp(app, 48));
        t.setPadding(Ui.dp(app, 12), 0, Ui.dp(app, 12), 0);
        t.setBackground(Ui.tocable(app, Ui.BLANCO, 10, 0xFFD1D5DB));
        t.setOnClickListener(clic);
        return t;
    }

    private static String texto(EditText e) {
        return e == null ? "" : e.getText().toString().trim();
    }

    private static Object nulo(EditText e) {
        String s = texto(e);
        return s.isEmpty() ? JSONObject.NULL : s;
    }

    /** Los campos se reusan al cambiar de cliente/equipo: hay que sacarlos de su etiqueta anterior. */
    private static void quitarPadre(View... vistas) {
        for (View v : vistas) {
            if (v != null && v.getParent() instanceof LinearLayout) ((LinearLayout) v.getParent()).removeView(v);
        }
    }
}
