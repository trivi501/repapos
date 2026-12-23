package tech.repapos.app;

import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONObject;

/** Alta o cambios de un cliente (POST / PUT /api/clientes). */
class PClienteForm extends Pantalla {

    private final JSONObject cliente;   // null = nuevo
    private EditText nombre, apellido, tel, tel2, correo, direccion, notas;
    private TextView error, guardar;

    PClienteForm(JSONObject cliente) {
        this.cliente = cliente;
    }

    @Override
    boolean soloConInternet() {
        return cliente != null;
    }

    @Override
    String titulo() {
        return cliente == null ? "Nuevo cliente" : "Editar cliente";
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        LinearLayout c = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        c.setPadding(p, p, p, p * 3);
        sv.addView(c);

        LinearLayout t = Ui.tarjeta(app);
        nombre = campo(t, "Nombre *", "nombre", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        apellido = campo(t, "Apellido", "apellido", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        tel = campo(t, "Teléfono (WhatsApp) *", "telefono", InputType.TYPE_CLASS_PHONE);
        tel2 = campo(t, "Otro teléfono", "telefono2", InputType.TYPE_CLASS_PHONE);
        correo = campo(t, "Correo", "email", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
        direccion = campo(t, "Dirección", "direccion", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        notas = campo(t, "Notas", "notas", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        c.addView(t);

        error = Ui.texto(app, "", 15, Ui.ROJO, true);
        error.setPadding(Ui.dp(app, 4), Ui.dp(app, 4), 0, Ui.dp(app, 8));
        error.setVisibility(View.GONE);
        c.addView(error);
        guardar = Ui.boton(app, "Guardar", Ui.PRINCIPAL, v -> guardar());
        c.addView(guardar);
        return sv;
    }

    private EditText campo(LinearLayout t, String etiqueta, String clave, int tipo) {
        EditText e = Ui.campo(app, "", tipo);
        if (cliente != null) e.setText(Ui.s(cliente, clave));
        t.addView(Ui.etiquetado(app, etiqueta, e));
        return e;
    }

    private void guardar() {
        app.ocultarTeclado();
        if (v(nombre).isEmpty() || v(tel).isEmpty()) {
            mostrarError("Escribe el nombre y el teléfono.");
            return;
        }
        JSONObject d;
        try {
            d = new JSONObject().put("nombre", v(nombre)).put("apellido", n(apellido)).put("telefono", v(tel))
                    .put("telefono2", n(tel2)).put("email", n(correo)).put("direccion", n(direccion)).put("notas", n(notas));
        } catch (Exception e) {
            return;
        }
        guardar.setEnabled(false);
        error.setVisibility(View.GONE);
        Api.Falla falla = (m, codigo) -> {
            guardar.setEnabled(true);
            mostrarError(m);
        };
        if (cliente == null) {
            Api.post(app, "clientes", d, r -> {
                app.aviso("Cliente guardado.");
                app.reemplazar(new PCliente(((JSONObject) r).optLong("id")));
            }, falla);
        } else {
            Api.put(app, "clientes/" + cliente.optLong("id"), d, r -> {
                app.aviso("Cambios guardados.");
                app.cerrar();
            }, falla);
        }
    }

    private void mostrarError(String m) {
        error.setText(m);
        error.setVisibility(View.VISIBLE);
    }

    private static String v(EditText e) {
        return e.getText().toString().trim();
    }

    private static Object n(EditText e) {
        String s = v(e);
        return s.isEmpty() ? JSONObject.NULL : s;
    }
}
