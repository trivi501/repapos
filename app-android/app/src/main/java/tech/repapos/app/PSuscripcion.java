package tech.repapos.app;

import android.view.View;
import android.widget.LinearLayout;
import android.widget.ScrollView;

import org.json.JSONObject;

/** Suscripción del taller (GET /api/suscripcion): estado, días que quedan, precios y cómo pagar. */
class PSuscripcion extends Pantalla {

    private LinearLayout cuerpo;

    @Override
    boolean soloConInternet() {
        return true;
    }

    @Override
    String titulo() {
        return "Suscripción";
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        cuerpo = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        cuerpo.setPadding(p, p, p, p * 3);
        sv.addView(cuerpo);
        Api.get(app, "suscripcion", r -> pintar((JSONObject) r));
        return sv;
    }

    private void pintar(JSONObject s) {
        cuerpo.removeAllViews();
        boolean vigente = s.optBoolean("vigente");
        JSONObject taller = s.optJSONObject("taller");
        LinearLayout t = Ui.tarjeta(app);
        t.addView(Ui.texto(app, taller == null ? "" : Ui.s(taller, "nombre") + "  ·  cuenta #" + taller.optInt("id"), 15, Ui.SUAVE, false));
        t.addView(Ui.texto(app, (vigente ? "✅ " : "⛔ ") + Ui.s(s, "estado_texto"), 19, vigente ? Ui.VERDE : Ui.ROJO, true));
        if (!s.isNull("dias_restantes")) {
            int d = s.optInt("dias_restantes");
            t.addView(Ui.texto(app, d == 1 ? "Queda 1 día" : "Quedan " + d + " días", 15, d <= 5 ? Ui.AMARILLO : Ui.TEXTO, true));
        }
        cuerpo.addView(t);

        String moneda = Ui.s(s, "moneda");
        LinearLayout f = Ui.horizontal(app);
        f.addView(Dialogos.cifra(app, Ui.dinero(s.optDouble("precio_mensual", 0)), "al mes (" + moneda + ")", Ui.TEXTO), Ui.lp(app, 0, Ui.WC, 1, 0));
        f.addView(new View(app), Ui.lp(Ui.dp(app, 10), 1));
        f.addView(Dialogos.cifra(app, Ui.dinero(s.optDouble("precio_anual", 0)), "al año (" + moneda + ")", Ui.VERDE), Ui.lp(app, 0, Ui.WC, 1, 0));
        cuerpo.addView(f);

        cuerpo.addView(Ui.titulo(app, "Cómo pagar"));
        LinearLayout d = Ui.tarjeta(app);
        d.addView(Ui.texto(app, Ui.s(s, "datos_pago"), 15, Ui.TEXTO, false));
        cuerpo.addView(d);
        String contacto = Ui.s(s, "contacto");
        if (!contacto.isEmpty()) {
            cuerpo.addView(Ui.boton(app, "💬 Activar o renovar por WhatsApp", Ui.WHATSAPP, v -> Sistema.abrirFuera(app, contacto)));
        }
    }
}
