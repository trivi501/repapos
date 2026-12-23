package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.LinkedHashMap;
import java.util.Map;

/**
 * Mensajes y datos del taller (GET/POST /api/configuracion): nombre del taller, lada, avisos a locatarios y los textos
 * que reciben los clientes. El logo se cambia en la web. Un texto vacío regresa al de fábrica.
 */
class PConfiguracion extends Pantalla {

    private EditText nombre, lada, listo, noQuedo, cobro;
    private final Map<String, EditText> textos = new LinkedHashMap<>();
    private LinearLayout cuerpo;
    private boolean edita;

    @Override
    boolean soloConInternet() {
        return true;
    }

    @Override
    String titulo() {
        return "Mensajes y datos";
    }

    @Override
    String accion() {
        return edita && lada != null ? "Guardar" : null;
    }

    @Override
    void alAccion() {
        guardar();
    }

    @Override
    View crear() {
        edita = Sesion.puede(app, "configuracion.editar");
        ScrollView sv = new ScrollView(app);
        cuerpo = Ui.vertical(app);
        int p = Ui.dp(app, 16);
        cuerpo.setPadding(p, Ui.dp(app, 6), p, p * 3);
        sv.addView(cuerpo);
        Api.get(app, "configuracion", r -> pintar((JSONObject) r));
        return sv;
    }

    private EditText largo(String valor, int renglones) {
        EditText e = Ui.campo(app, "", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        e.setSingleLine(false);
        e.setMinLines(Math.max(2, Math.min(renglones, 8)));
        e.setGravity(Gravity.TOP | Gravity.START);
        e.setText(valor);
        e.setEnabled(edita);
        return e;
    }

    private void pintar(JSONObject c) {
        cuerpo.removeAllViews();
        textos.clear();
        JSONObject taller = c.optJSONObject("taller");
        if (Sesion.puede(app, "taller.editar")) {
            nombre = Ui.campo(app, "Nombre del taller", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
            nombre.setText(taller == null ? "" : Ui.s(taller, "nombre"));
            cuerpo.addView(Ui.etiquetado(app, "Nombre del taller", nombre));
        }
        lada = Ui.campo(app, "52", InputType.TYPE_CLASS_NUMBER);
        lada.setText(Ui.s(c, "lada"));
        lada.setEnabled(edita);
        cuerpo.addView(Ui.etiquetado(app, "Lada del país para WhatsApp", lada));

        cuerpo.addView(Ui.titulo(app, "Avisos a locatarios"));
        listo = largo(Ui.s(c, "mensaje_listo"), 4);
        cuerpo.addView(Ui.etiquetado(app, "Teléfono LISTO", listo));
        noQuedo = largo(Ui.s(c, "mensaje_no_quedo"), 4);
        cuerpo.addView(Ui.etiquetado(app, "Teléfono NO QUEDÓ", noQuedo));
        cobro = largo(Ui.s(c, "mensaje_cobro"), 5);
        cuerpo.addView(Ui.etiquetado(app, "Cuenta / cobro", cobro));

        cuerpo.addView(Ui.titulo(app, "Textos para los clientes"));
        JSONArray t = c.optJSONArray("textos");
        for (int i = 0; t != null && i < t.length(); i++) {
            JSONObject x = t.optJSONObject(i);
            EditText e = largo(Ui.s(x, "valor"), x.optInt("renglones", 3));
            textos.put(Ui.s(x, "clave"), e);
            cuerpo.addView(Ui.etiquetado(app, Ui.s(x, "titulo"), e));
        }
        cuerpo.addView(Ui.texto(app, "Si dejas un texto vacío, regresa al de fábrica. El logo se cambia en la vista web.", 13, Ui.SUAVE, false));
        if (edita) {
            View sep = new View(app);
            cuerpo.addView(sep, Ui.lp(Ui.MW, Ui.dp(app, 12)));
            cuerpo.addView(Ui.boton(app, "💾 Guardar", Ui.PRINCIPAL, v -> guardar()));
        }
        app.refrescarBarra();
    }

    private void guardar() {
        app.ocultarTeclado();
        JSONObject tx = new JSONObject();
        try {
            for (Map.Entry<String, EditText> e : textos.entrySet()) tx.put(e.getKey(), e.getValue().getText().toString());
        } catch (Exception ignorado) {
            // claves de texto
        }
        JSONObject j = PReparacion.json("lada", lada.getText().toString().trim(), "mensaje_listo", listo.getText().toString(),
                "mensaje_no_quedo", noQuedo.getText().toString(), "mensaje_cobro", cobro.getText().toString(), "textos", tx);
        if (nombre != null) {
            try {
                j.put("nombre_taller", nombre.getText().toString().trim());
            } catch (Exception ignorado) {
                // no pasa
            }
        }
        Api.post(app, "configuracion", j, r -> {
            app.aviso(Ui.s((JSONObject) r, "message").isEmpty() ? "Cambios guardados." : Ui.s((JSONObject) r, "message"));
            // el nombre del taller sale en la barra y el menú
            Api.get(app, "me", u -> {
                Sesion.usuario(app, (JSONObject) u);
                app.refrescarBarra();
            }, (m, k) -> { });
        }, (m, k) -> new AlertDialog.Builder(app).setTitle("No se pudo guardar").setMessage(m).setPositiveButton("Entendido", null).show());
    }
}
