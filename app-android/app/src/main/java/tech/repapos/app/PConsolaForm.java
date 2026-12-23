package tech.repapos.app;

import android.app.AlertDialog;
import android.app.DatePickerDialog;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.Calendar;
import java.util.Locale;

/**
 * Recibir (POST /api/consolas) o editar (PUT /api/consolas/{id}) una consola.
 * Los campos propios del taller (extras) se conservan tal cual; se capturan en la web.
 */
class PConsolaForm extends Pantalla {

    private static final SimpleDateFormat ISO = new SimpleDateFormat("yyyy-MM-dd", Locale.US);

    private final JSONObject c;   // null = nueva
    private String fechaEntrega;
    private EditText cliente, telefono, servicio, modelo, serie, monto, anticipo, recibio, entregaCon, observaciones, garantia;
    private TextView bFecha;

    PConsolaForm(JSONObject c) {
        this.c = c;
    }

    @Override
    boolean soloConInternet() {
        return true;
    }

    @Override
    String titulo() {
        return c == null ? "Recibir consola" : "Editar folio " + PConsolas.folio(c);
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
        LinearLayout v = Ui.vertical(app);
        int p = Ui.dp(app, 16);
        v.setPadding(p, Ui.dp(app, 6), p, p * 3);
        int texto = InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES;
        int largo = texto | InputType.TYPE_TEXT_FLAG_MULTI_LINE;
        int dinero = InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL;

        cliente = Ui.campo(app, "Nombre del cliente", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        v.addView(Ui.etiquetado(app, "Cliente *", cliente));
        telefono = Ui.campo(app, "10 dígitos", InputType.TYPE_CLASS_PHONE);
        v.addView(Ui.etiquetado(app, "WhatsApp del cliente", telefono));
        modelo = Ui.campo(app, "Ej. PS5 blanca", texto);
        v.addView(Ui.etiquetado(app, "Consola: modelo y color", modelo));
        serie = Ui.campo(app, "", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_CHARACTERS);
        v.addView(Ui.etiquetado(app, "Número de serie", serie));
        servicio = Ui.campo(app, "Ej. Limpieza y cambio de pasta térmica", largo);
        v.addView(Ui.etiquetado(app, "Servicio *", servicio));
        monto = Ui.campo(app, "0.00", dinero);
        anticipo = Ui.campo(app, "0.00", dinero);
        LinearLayout m = Ui.horizontal(app);
        m.addView(Ui.etiquetado(app, "Monto", monto), Ui.lp(app, 0, Ui.WC, 1, 0));
        m.addView(new View(app), Ui.lp(Ui.dp(app, 10), 1));
        m.addView(Ui.etiquetado(app, "Anticipo", anticipo), Ui.lp(app, 0, Ui.WC, 1, 0));
        v.addView(m);
        bFecha = Ui.boton(app, "", Ui.SECUNDARIO, x -> elegirFecha());
        v.addView(Ui.etiquetado(app, "Fecha de entrega", bFecha));
        entregaCon = Ui.campo(app, "Ej. Control, cable HDMI", largo);
        v.addView(Ui.etiquetado(app, "Se entrega con", entregaCon));
        observaciones = Ui.campo(app, "Rayones, golpes…", largo);
        v.addView(Ui.etiquetado(app, "Observaciones", observaciones));
        garantia = Ui.campo(app, "Ej. 30 días", texto);
        v.addView(Ui.etiquetado(app, "Garantía", garantia));
        recibio = Ui.campo(app, "Tu nombre si lo dejas vacío", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        v.addView(Ui.etiquetado(app, "Recibió", recibio));

        if (c != null) {
            cliente.setText(Ui.s(c, "cliente"));
            telefono.setText(Ui.s(c, "telefono"));
            modelo.setText(Ui.s(c, "modelo_color"));
            serie.setText(Ui.s(c, "serie"));
            servicio.setText(Ui.s(c, "servicio"));
            monto.setText(Dialogos.sinCeros(Ui.n(c, "monto")));
            anticipo.setText(Dialogos.sinCeros(Ui.n(c, "anticipo")));
            entregaCon.setText(Ui.s(c, "entrega_con"));
            observaciones.setText(Ui.s(c, "observaciones"));
            garantia.setText(Ui.s(c, "garantia"));
            recibio.setText(Ui.s(c, "recibio"));
            String f = Ui.s(c, "fecha_entrega");
            fechaEntrega = f.length() >= 10 ? f.substring(0, 10) : null;
        }
        pintarFecha();
        sv.addView(v);
        return sv;
    }

    private void pintarFecha() {
        bFecha.setText(fechaEntrega == null ? "📅 Sin fecha (tocar para elegir)" : "📅 " + Ui.fecha(fechaEntrega));
    }

    private void elegirFecha() {
        Calendar k = Calendar.getInstance();
        try {
            if (fechaEntrega != null) k.setTime(ISO.parse(fechaEntrega));
        } catch (Exception ignorado) {
            // hoy
        }
        DatePickerDialog d = new DatePickerDialog(app, (x, a, mm, dd) -> {
            Calendar n = Calendar.getInstance();
            n.set(a, mm, dd);
            fechaEntrega = ISO.format(n.getTime());
            pintarFecha();
        }, k.get(Calendar.YEAR), k.get(Calendar.MONTH), k.get(Calendar.DAY_OF_MONTH));
        d.setButton(DatePickerDialog.BUTTON_NEUTRAL, "Sin fecha", (x, w) -> {
            fechaEntrega = null;
            pintarFecha();
        });
        d.show();
    }

    private static String t(EditText e) {
        return e.getText().toString().trim();
    }

    private void guardar() {
        app.ocultarTeclado();
        if (t(cliente).isEmpty()) {
            cliente.setError("Escribe el cliente");
            cliente.requestFocus();
            return;
        }
        if (t(servicio).isEmpty()) {
            servicio.setError("Escribe el servicio");
            servicio.requestFocus();
            return;
        }
        double mo = Dialogos.numero(monto), an = Dialogos.numero(anticipo);
        if (Double.isNaN(mo)) mo = 0;
        if (Double.isNaN(an)) an = 0;
        if (an > mo) {
            anticipo.setError("El anticipo no puede ser mayor que el monto");
            anticipo.requestFocus();
            return;
        }
        JSONObject j = PReparacion.json("cliente", t(cliente), "telefono", t(telefono), "servicio", t(servicio),
                "modelo_color", t(modelo), "serie", t(serie), "monto", mo, "anticipo", an, "recibio", t(recibio),
                "entrega_con", t(entregaCon), "observaciones", t(observaciones),
                "fecha_entrega", fechaEntrega == null ? JSONObject.NULL : fechaEntrega, "garantia", t(garantia));
        if (c != null && c.optJSONObject("extras") != null) {
            try {
                j.put("extras", c.optJSONObject("extras"));
            } catch (Exception ignorado) {
                // no pasa
            }
        }
        Api.Ok ok = r -> {
            JSONObject o = (JSONObject) r;
            JSONObject rec = o.optJSONObject("recepcion");
            app.cerrar();
            if (c == null && rec != null) app.abrir(new PConsola(rec.optInt("id")));
            app.aviso(Ui.s(o, "message"));
        };
        Api.Falla falla = (msg, k) -> new AlertDialog.Builder(app).setTitle("No se pudo guardar").setMessage(msg).setPositiveButton("Entendido", null).show();
        if (c == null) Api.post(app, "consolas", j, ok, falla);
        else Api.put(app, "consolas/" + c.optInt("id"), j, ok, falla);
    }
}
