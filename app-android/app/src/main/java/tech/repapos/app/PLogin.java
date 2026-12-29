package tech.repapos.app;

import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.view.inputmethod.EditorInfo;
import android.widget.EditText;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONObject;

/** Entrar con correo y contraseña (POST /api/login). El token queda guardado en el teléfono. */
class PLogin extends Pantalla {

    private EditText correo, clave;
    private TextView error, entrar;

    @Override
    String titulo() {
        return "Entrar";
    }

    @Override
    boolean conBarra() {
        return false;
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        sv.setFillViewport(true);
        sv.setBackgroundColor(Ui.OSCURO);

        LinearLayout centro = Ui.vertical(app);
        centro.setGravity(Gravity.CENTER);
        int p = Ui.dp(app, 20);
        centro.setPadding(p, p * 2, p, p * 2);

        ImageView logo = new ImageView(app);
        logo.setImageResource(R.mipmap.ic_launcher);
        centro.addView(logo, Ui.lp(Ui.dp(app, 88), Ui.dp(app, 88)));
        TextView nombre = Ui.texto(app, "RepaPOS", 30, Ui.BLANCO, true);
        nombre.setGravity(Gravity.CENTER);
        nombre.setPadding(0, Ui.dp(app, 8), 0, 0);
        centro.addView(nombre);
        TextView lema = Ui.texto(app, "Tu taller en el teléfono", 15, 0xFF9CA3AF, false);
        lema.setGravity(Gravity.CENTER);
        lema.setPadding(0, 0, 0, Ui.dp(app, 20));
        centro.addView(lema);

        LinearLayout t = Ui.tarjeta(app);
        correo = Ui.campo(app, "Tu usuario o tu correo", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
        t.addView(Ui.etiquetado(app, "Usuario o correo", correo));
        clave = Ui.campo(app, "Contraseña", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);
        clave.setTypeface(android.graphics.Typeface.DEFAULT);
        clave.setImeOptions(EditorInfo.IME_ACTION_GO);
        clave.setOnEditorActionListener((v, a, e) -> {
            entrar();
            return true;
        });
        t.addView(Ui.etiquetado(app, "Contraseña", clave));

        error = Ui.texto(app, "", 14, Ui.ROJO, false);
        error.setPadding(0, Ui.dp(app, 8), 0, 0);
        error.setVisibility(View.GONE);
        t.addView(error);

        entrar = Ui.boton(app, "Entrar", Ui.PRINCIPAL, v -> entrar());
        LinearLayout.LayoutParams lp = Ui.lp(Ui.MW, Ui.WC);
        lp.topMargin = Ui.dp(app, 16);
        t.addView(entrar, lp);

        TextView olvide = Ui.texto(app, "¿Olvidaste tu contraseña?", 14, Ui.AZUL, true);
        olvide.setGravity(Gravity.CENTER);
        olvide.setPadding(0, Ui.dp(app, 14), 0, Ui.dp(app, 4));
        olvide.setOnClickListener(v -> Sistema.abrirFuera(app, Api.SERVIDOR + "/olvide-contrasena"));
        t.addView(olvide);
        centro.addView(t, Ui.lp(Math.min(Ui.dp(app, 420), app.getResources().getDisplayMetrics().widthPixels - p * 2), Ui.WC));

        TextView registro = Ui.texto(app, "¿Aún no tienes cuenta? Regístrate en repapos.tech", 14, 0xFF9CA3AF, false);
        registro.setGravity(Gravity.CENTER);
        registro.setPadding(0, Ui.dp(app, 12), 0, 0);
        registro.setOnClickListener(v -> Sistema.abrirFuera(app, Api.SERVIDOR + "/registro"));
        centro.addView(registro);

        sv.addView(centro);
        return sv;
    }

    private void entrar() {
        String c = correo.getText().toString().trim();
        String k = clave.getText().toString();
        if (c.isEmpty() || k.isEmpty()) {
            mostrarError("Escribe tu usuario o correo y tu contraseña.");
            return;
        }
        app.ocultarTeclado();
        entrar.setEnabled(false);
        entrar.setText("Entrando…");
        error.setVisibility(View.GONE);
        try {
            JSONObject cuerpo = new JSONObject().put("email", c).put("password", k);
            Api.post(app, "login", cuerpo, r -> {
                JSONObject o = (JSONObject) r;
                Sesion.guardar(app, o.getString("token"), o.getJSONObject("user"));
                Sesion.sucursal(app, 0);
                Sincro.ya();
                app.inicio();
            }, (m, codigo) -> {
                entrar.setEnabled(true);
                entrar.setText("Entrar");
                mostrarError(m);
            });
        } catch (Exception e) {
            mostrarError(e.getMessage());
        }
    }

    private void mostrarError(String m) {
        error.setText(m);
        error.setVisibility(View.VISIBLE);
    }
}
