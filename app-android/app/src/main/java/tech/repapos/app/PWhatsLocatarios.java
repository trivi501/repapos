package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.LinkedHashMap;
import java.util.Map;

/** El WhatsApp de cada locatario (GET/PUT /api/whatsapp/locatarios), para sus avisos y cuentas. */
class PWhatsLocatarios extends Pantalla {

    private final Map<Integer, EditText> numeros = new LinkedHashMap<>();
    private LinearLayout cuerpo;
    private boolean edita;

    @Override
    boolean soloConInternet() {
        return true;
    }

    @Override
    String titulo() {
        return "WhatsApp de locatarios";
    }

    @Override
    String accion() {
        return edita && !numeros.isEmpty() ? "Guardar" : null;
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
        Api.get(app, "whatsapp/locatarios", r -> pintar((JSONArray) r));
        return sv;
    }

    private void pintar(JSONArray l) {
        cuerpo.removeAllViews();
        numeros.clear();
        if (l.length() == 0) {
            cuerpo.addView(Dialogos.vacio(app, "Todavía no hay locatarios. Se crean al recibir su primer teléfono."));
            return;
        }
        cuerpo.addView(Ui.texto(app, "10 dígitos; la lada del país se pone sola.", 13, Ui.SUAVE, false));
        for (int i = 0; i < l.length(); i++) {
            JSONObject x = l.optJSONObject(i);
            EditText e = Ui.campo(app, "Sin número", InputType.TYPE_CLASS_PHONE);
            e.setText(Ui.s(x, "whatsapp"));
            e.setEnabled(edita);
            numeros.put(x.optInt("id"), e);
            cuerpo.addView(Ui.etiquetado(app, Ui.s(x, "nombre"), e));
        }
        if (edita) {
            View sep = new View(app);
            cuerpo.addView(sep, Ui.lp(Ui.MW, Ui.dp(app, 12)));
            cuerpo.addView(Ui.boton(app, "💾 Guardar", Ui.PRINCIPAL, v -> guardar()));
        }
        app.refrescarBarra();
    }

    private void guardar() {
        app.ocultarTeclado();
        JSONObject w = new JSONObject();
        try {
            for (Map.Entry<Integer, EditText> e : numeros.entrySet()) w.put(String.valueOf(e.getKey()), e.getValue().getText().toString().trim());
        } catch (Exception ignorado) {
            // claves de texto
        }
        Api.put(app, "whatsapp/locatarios", PReparacion.json("whatsapp", w), r -> app.aviso(Ui.s((JSONObject) r, "message")),
                (m, k) -> new AlertDialog.Builder(app).setTitle("No se pudo guardar").setMessage(m).setPositiveButton("Entendido", null).show());
    }
}
