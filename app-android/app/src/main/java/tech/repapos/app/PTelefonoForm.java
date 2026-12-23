package tech.repapos.app;

import android.app.AlertDialog;
import android.app.DatePickerDialog;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.widget.ArrayAdapter;
import android.widget.AutoCompleteTextView;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.Calendar;
import java.util.Locale;

/** Alta (POST /api/telefonos) o cambio (PUT /api/telefonos/{id}) de un teléfono de locatario. */
class PTelefonoForm extends Pantalla {

    private static final String[] PRIORIDADES = {"ALTA", "MEDIA", "BAJA"};
    private static final String[] PRIORIDADES_TEXTO = {"🔴 Alta", "🟡 Media", "⚪ Baja"};
    private static final String[] RESULTADOS = {"EN TALLER", "LISTO", "NO QUEDÓ"};
    private static final String[] RESULTADOS_TEXTO = {"🔧 En taller", "✅ Listo", "❌ No quedó"};
    private static final SimpleDateFormat ISO = new SimpleDateFormat("yyyy-MM-dd", Locale.US);

    private final JSONObject t;       // null = nuevo
    private final String locatarioInicial;
    private JSONArray locatarios = new JSONArray();
    private String prioridad = "MEDIA", resultado = "EN TALLER", fecha;
    private AutoCompleteTextView locatario, modelo;
    private EditText whatsapp, serie, imei, pin, trabajo, notas, total, costo, pagado, motivo;
    private LinearLayout prioridades, resultados, cajaMotivo;
    private TextView bFecha;
    private CheckBox entregado;

    PTelefonoForm(JSONObject t, String locatario) {
        this.t = t;
        this.locatarioInicial = locatario;
    }

    @Override
    boolean soloConInternet() {
        return t != null;
    }

    @Override
    String titulo() {
        return t == null ? "Nuevo teléfono" : "Editar #" + t.optInt("id");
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

        locatario = new AutoCompleteTextView(app);
        locatario.setHint("Nombre del locatario");
        locatario.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        locatario.setThreshold(1);
        locatario.setTextSize(16);
        locatario.setBackground(Ui.fondo(app, Ui.BLANCO, 8, Ui.BORDE));
        locatario.setPadding(Ui.dp(app, 12), Ui.dp(app, 12), Ui.dp(app, 12), Ui.dp(app, 12));
        locatario.setOnItemClickListener((a, v, i, id) -> ponerWhatsApp());
        c.addView(Ui.etiquetado(app, "Locatario *", locatario));
        whatsapp = Ui.campo(app, "10 dígitos", InputType.TYPE_CLASS_PHONE);
        c.addView(Ui.etiquetado(app, "WhatsApp del locatario", whatsapp));

        prioridades = Ui.horizontal(app);
        for (int i = 0; i < PRIORIDADES.length; i++) {
            String v0 = PRIORIDADES[i];
            prioridades.addView(opcion(PRIORIDADES_TEXTO[i], v -> {
                prioridad = v0;
                Dialogos.marcar(app, prioridades, v);
            }), Ui.lp(app, 0, Ui.WC, 1, 3));
        }
        c.addView(Ui.etiquetado(app, "Prioridad", prioridades));

        bFecha = Ui.boton(app, "", Ui.SECUNDARIO, v -> elegirFecha());
        c.addView(Ui.etiquetado(app, "Recibido", bFecha));

        modelo = Ui.campoSugerido(app, "Ej. Moto G54", texto);
        Modelos.sugerir(modelo);
        c.addView(Ui.etiquetado(app, "Modelo *", modelo));
        trabajo = Ui.campo(app, "Ej. Cambio de centro de carga", texto);
        c.addView(Ui.etiquetado(app, "Trabajo", trabajo));
        serie = Ui.campo(app, "", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_CHARACTERS);
        imei = Ui.campo(app, "", InputType.TYPE_CLASS_NUMBER);
        LinearLayout f = Ui.horizontal(app);
        f.addView(Ui.etiquetado(app, "Serie", serie), Ui.lp(app, 0, Ui.WC, 1, 0));
        f.addView(new View(app), Ui.lp(Ui.dp(app, 10), 1));
        f.addView(Ui.etiquetado(app, "IMEI", imei), Ui.lp(app, 0, Ui.WC, 1, 0));
        c.addView(f);
        pin = Ui.campo(app, "", InputType.TYPE_CLASS_TEXT);
        c.addView(Ui.etiquetado(app, "PIN / patrón", pin));
        notas = Ui.campo(app, "", texto);
        c.addView(Ui.etiquetado(app, "Notas", notas));

        total = Ui.campo(app, "0.00", dinero);
        pagado = Ui.campo(app, "0.00", dinero);
        LinearLayout m = Ui.horizontal(app);
        m.addView(Ui.etiquetado(app, "Total *", total), Ui.lp(app, 0, Ui.WC, 1, 0));
        m.addView(new View(app), Ui.lp(Ui.dp(app, 10), 1));
        m.addView(Ui.etiquetado(app, t == null ? "Anticipo" : "Pagado", pagado), Ui.lp(app, 0, Ui.WC, 1, 0));
        c.addView(m);
        if (Sesion.puede(app, "ordenes.ver_costos")) {
            costo = Ui.campo(app, "Créditos, servidor o pieza", dinero);
            c.addView(Ui.etiquetado(app, "Gasto 🔒 (solo el dueño)", costo));
        }

        resultados = Ui.horizontal(app);
        for (int i = 0; i < RESULTADOS.length; i++) {
            String v0 = RESULTADOS[i];
            resultados.addView(opcion(RESULTADOS_TEXTO[i], v -> {
                resultado = v0;
                Dialogos.marcar(app, resultados, v);
                cajaMotivo.setVisibility("NO QUEDÓ".equals(v0) ? View.VISIBLE : View.GONE);
            }), Ui.lp(app, 0, Ui.WC, 1, 3));
        }
        c.addView(Ui.etiquetado(app, "Estatus", resultados));
        motivo = Ui.campo(app, "¿Por qué no quedó?", texto);
        cajaMotivo = Ui.etiquetado(app, "Motivo *", motivo);
        c.addView(cajaMotivo);
        entregado = new CheckBox(app);
        entregado.setText("Ya se entregó");
        entregado.setTextSize(16);
        c.addView(entregado);

        llenar();
        sv.addView(c);
        // los nombres de los locatarios para autocompletar
        Api.get(app, Api.ruta("telefonos", "por_pagina", 1), r -> {
            JSONArray l = ((JSONObject) r).optJSONArray("locatarios");
            if (l == null) return;
            locatarios = l;
            String[] n = new String[l.length()];
            for (int i = 0; i < n.length; i++) n[i] = Ui.s(l.optJSONObject(i), "nombre");
            locatario.setAdapter(new ArrayAdapter<>(app, android.R.layout.simple_dropdown_item_1line, n));
            if (t == null && locatarioInicial != null) ponerWhatsApp();
        });
        return sv;
    }

    private TextView opcion(String s, View.OnClickListener clic) {
        TextView chip = Dialogos.chipFiltro(app, s, clic);
        chip.setGravity(Gravity.CENTER);
        chip.setPadding(Ui.dp(app, 2), Ui.dp(app, 10), Ui.dp(app, 2), Ui.dp(app, 10));
        return chip;
    }

    private void llenar() {
        if (t == null) {
            fecha = ISO.format(Calendar.getInstance().getTime());
            if (locatarioInicial != null) locatario.setText(locatarioInicial);
        } else {
            JSONObject loc = t.optJSONObject("locatario");
            if (loc != null) {
                locatario.setText(Ui.s(loc, "nombre"));
                whatsapp.setText(Ui.s(loc, "whatsapp"));
            }
            prioridad = Ui.s(t, "prioridad");
            resultado = Ui.s(t, "resultado");
            String fr = Ui.s(t, "fecha_recibido");
            fecha = fr.length() >= 10 ? fr.substring(0, 10) : ISO.format(Calendar.getInstance().getTime());
            modelo.setText(Ui.s(t, "modelo"));
            trabajo.setText(Ui.s(t, "trabajo"));
            serie.setText(Ui.s(t, "serie"));
            imei.setText(Ui.s(t, "imei"));
            pin.setText(Ui.s(t, "pin"));
            notas.setText(Ui.s(t, "notas"));
            total.setText(Dialogos.sinCeros(Ui.n(t, "total")));
            pagado.setText(Dialogos.sinCeros(Ui.n(t, "pagado")));
            if (costo != null && t.has("costo") && !t.isNull("costo")) costo.setText(Dialogos.sinCeros(Ui.n(t, "costo")));
            motivo.setText(Ui.s(t, "motivo_no_quedo"));
            entregado.setChecked(t.optBoolean("entregado"));
        }
        for (int i = 0; i < PRIORIDADES.length; i++) if (PRIORIDADES[i].equals(prioridad)) Dialogos.marcar(app, prioridades, prioridades.getChildAt(i));
        for (int i = 0; i < RESULTADOS.length; i++) if (RESULTADOS[i].equals(resultado)) Dialogos.marcar(app, resultados, resultados.getChildAt(i));
        cajaMotivo.setVisibility("NO QUEDÓ".equals(resultado) ? View.VISIBLE : View.GONE);
        pintarFecha();
    }

    /** Al elegir un locatario conocido se pone su WhatsApp. */
    private void ponerWhatsApp() {
        String n = locatario.getText().toString().trim();
        for (int i = 0; i < locatarios.length(); i++) {
            JSONObject l = locatarios.optJSONObject(i);
            if (Ui.s(l, "nombre").equalsIgnoreCase(n)) {
                whatsapp.setText(Ui.s(l, "whatsapp"));
                return;
            }
        }
    }

    private void pintarFecha() {
        bFecha.setText("📅 " + Ui.fecha(fecha));
    }

    private void elegirFecha() {
        Calendar c = Calendar.getInstance();
        try {
            c.setTime(ISO.parse(fecha));
        } catch (Exception ignorado) {
            // hoy
        }
        new DatePickerDialog(app, (v, a, m, d) -> {
            Calendar n = Calendar.getInstance();
            n.set(a, m, d);
            fecha = ISO.format(n.getTime());
            pintarFecha();
        }, c.get(Calendar.YEAR), c.get(Calendar.MONTH), c.get(Calendar.DAY_OF_MONTH)).show();
    }

    private void guardar() {
        app.ocultarTeclado();
        String loc = locatario.getText().toString().trim();
        if (loc.isEmpty()) {
            locatario.setError("Escribe el locatario");
            locatario.requestFocus();
            return;
        }
        if (modelo.getText().toString().trim().isEmpty()) {
            modelo.setError("Escribe el modelo");
            modelo.requestFocus();
            return;
        }
        double tot = Dialogos.numero(total), pag = Dialogos.numero(pagado);
        if (Double.isNaN(tot) || tot < 0) {
            total.setError("Escribe el total (puede ser 0)");
            total.requestFocus();
            return;
        }
        if (Double.isNaN(pag)) pag = 0;
        if ("NO QUEDÓ".equals(resultado) && motivo.getText().toString().trim().isEmpty()) {
            motivo.setError("Escribe por qué no quedó");
            motivo.requestFocus();
            return;
        }
        JSONObject j = PReparacion.json(
                "locatario", loc, "whatsapp", whatsapp.getText().toString().trim(), "prioridad", prioridad, "fecha_recibido", fecha,
                "modelo", modelo.getText().toString().trim(), "serie", serie.getText().toString().trim(), "imei", imei.getText().toString().trim(),
                "pin", pin.getText().toString().trim(), "trabajo", trabajo.getText().toString().trim(), "notas", notas.getText().toString().trim(),
                "total", tot, "pagado", pag, "resultado", resultado, "motivo_no_quedo", motivo.getText().toString().trim(),
                "entregado", entregado.isChecked());
        if (costo != null) {
            double co = Dialogos.numero(costo);
            try {
                j.put("costo", Double.isNaN(co) ? JSONObject.NULL : co);
            } catch (Exception ignorado) {
                // no pasa
            }
        }
        Api.Ok ok = r -> {
            JSONObject o = (JSONObject) r;
            JSONObject aviso = o.optJSONObject("aviso");
            JSONObject nuevo = o.optJSONObject("telefono");
            app.cerrar();
            if (t == null && nuevo != null) app.abrir(new PTelefono(nuevo.optInt("id")));
            if (aviso != null && !Ui.s(aviso, "url").isEmpty()) {
                new AlertDialog.Builder(app).setTitle(Ui.s(o, "message")).setMessage(Ui.s(aviso, "texto"))
                        .setPositiveButton("💬 Avisar", (a, b) -> Sistema.abrirFuera(app, Ui.s(aviso, "url")))
                        .setNegativeButton("Ahora no", null).show();
            } else {
                app.aviso(Ui.s(o, "message"));
            }
        };
        Api.Falla falla = (msg, c) -> new AlertDialog.Builder(app).setTitle("No se pudo guardar").setMessage(msg).setPositiveButton("Entendido", null).show();
        if (t == null) Api.post(app, "telefonos", j, ok, falla);
        else Api.put(app, "telefonos/" + t.optInt("id"), j, ok, falla);
    }
}
