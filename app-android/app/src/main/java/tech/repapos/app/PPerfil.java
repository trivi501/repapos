package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Mi perfil (PUT /api/perfil): nombre, correo y cambio de contraseña. */
class PPerfil extends Pantalla {

    private EditText nombre, usuario, correo, actual, nueva, repetir;

    @Override
    boolean soloConInternet() {
        return true;
    }

    @Override
    String titulo() {
        return "Mi perfil";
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
        JSONObject u = Sesion.usuario(app);

        LinearLayout t = Ui.tarjeta(app);
        t.addView(Ui.texto(app, Ui.s(u, "name"), 19, Ui.TEXTO, true));
        JSONObject taller = u.optJSONObject("taller");
        JSONArray roles = u.optJSONArray("roles");
        StringBuilder r = new StringBuilder();
        for (int i = 0; roles != null && i < roles.length(); i++) {
            Object x = roles.opt(i);
            String n = x instanceof JSONObject ? Ui.s((JSONObject) x, "name") : String.valueOf(x);
            r.append(r.length() == 0 ? "" : ", ").append(n);
        }
        t.addView(Ui.texto(app, (taller == null ? "" : Ui.s(taller, "nombre")) + (r.length() == 0 ? "" : "  ·  " + r), 14, Ui.SUAVE, false));
        c.addView(t);

        nombre = Ui.campo(app, "Tu nombre", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        nombre.setText(Ui.s(u, "name"));
        c.addView(Ui.etiquetado(app, "Nombre *", nombre));
        usuario = Ui.campo(app, "Ej. juan.centro", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
        usuario.setText(Ui.s(u, "usuario"));
        c.addView(Ui.etiquetado(app, "Usuario para entrar", usuario));
        correo = Ui.campo(app, "correo@ejemplo.com", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
        correo.setText(Ui.s(u, "email"));
        c.addView(Ui.etiquetado(app, "Correo (opcional si tienes usuario)", correo));

        c.addView(Ui.titulo(app, "Cambiar contraseña (opcional)"));
        int clave = InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD;
        actual = Ui.campo(app, "", clave);
        c.addView(Ui.etiquetado(app, "Contraseña actual", actual));
        nueva = Ui.campo(app, "Mínimo 8 caracteres", clave);
        c.addView(Ui.etiquetado(app, "Contraseña nueva", nueva));
        repetir = Ui.campo(app, "", clave);
        c.addView(Ui.etiquetado(app, "Repite la contraseña nueva", repetir));

        View sep = new View(app);
        c.addView(sep, Ui.lp(Ui.MW, Ui.dp(app, 12)));
        c.addView(Ui.boton(app, "💾 Guardar cambios", Ui.PRINCIPAL, v -> guardar()));
        sv.addView(c);
        return sv;
    }

    private static String t(EditText e) {
        return e.getText().toString().trim();
    }

    private void guardar() {
        app.ocultarTeclado();
        if (t(nombre).isEmpty()) {
            nombre.setError("Escribe tu nombre");
            return;
        }
        if (t(usuario).isEmpty() && t(correo).isEmpty()) {
            usuario.setError("Escribe un usuario o un correo");
            usuario.requestFocus();
            return;
        }
        String n = nueva.getText().toString();
        JSONObject j = PReparacion.json("name", t(nombre), "email", t(correo));
        // si la sesión guardada es de antes de que hubiera usuario, no se manda vacío: lo borraría en el servidor
        if (!t(usuario).isEmpty() || Sesion.usuario(app).has("usuario")) {
            try {
                j.put("usuario", t(usuario));
            } catch (Exception ignorado) {
                // no pasa
            }
        }
        if (!n.isEmpty()) {
            if (n.length() < 8) {
                nueva.setError("Mínimo 8 caracteres");
                return;
            }
            if (!n.equals(repetir.getText().toString())) {
                repetir.setError("No coincide con la nueva");
                return;
            }
            if (actual.getText().toString().isEmpty()) {
                actual.setError("Escribe tu contraseña actual");
                return;
            }
            try {
                j.put("password_actual", actual.getText().toString());
                j.put("password", n);
                j.put("password_confirmation", repetir.getText().toString());
            } catch (Exception ignorado) {
                // no pasa
            }
        }
        Api.put(app, "perfil", j, r -> {
            JSONObject o = (JSONObject) r;
            JSONObject u = o.optJSONObject("user");
            if (u != null) Sesion.usuario(app, u);
            actual.setText("");
            nueva.setText("");
            repetir.setText("");
            app.aviso(Ui.s(o, "message"));
            app.refrescarBarra();
        }, (m, c) -> new AlertDialog.Builder(app).setTitle("No se pudo guardar").setMessage(m).setPositiveButton("Entendido", null).show());
    }
}
