package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.widget.AutoCompleteTextView;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONObject;

/** Alta (POST /api/equipos) o cambio (PUT /api/equipos/{id}) de un equipo de un cliente. */
class PEquipoForm extends Pantalla {

    private static final String[] TIPOS = {"celular", "tablet", "laptop", "otro"};
    private static final String[] TIPOS_TEXTO = {"📱 Celular", "📲 Tablet", "💻 Laptop", "🔌 Otro"};

    private final JSONObject equipo;   // null = nuevo
    private JSONObject cliente;
    private String tipo = "celular";
    private LinearLayout tipos;
    private TextView bCliente;
    private AutoCompleteTextView marca, modelo;
    private EditText imei, color, accesorios, desbloqueo, condicion;

    PEquipoForm(JSONObject equipo, JSONObject cliente) {
        this.equipo = equipo;
        this.cliente = cliente;
    }

    @Override
    boolean soloConInternet() {
        return true;
    }

    @Override
    String titulo() {
        return equipo == null ? "Nuevo equipo" : "Editar equipo";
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

        bCliente = Ui.boton(app, "", Ui.SECUNDARIO, v -> Dialogos.buscarCliente(app, cl -> {
            cliente = cl;
            pintarCliente();
        }));
        c.addView(Ui.etiquetado(app, "Cliente *", bCliente));
        pintarCliente();

        tipos = Ui.horizontal(app);
        for (int i = 0; i < TIPOS.length; i++) {
            String t = TIPOS[i];
            TextView chip = Dialogos.chipFiltro(app, TIPOS_TEXTO[i], v -> {
                tipo = t;
                Dialogos.marcar(app, tipos, v);
            });
            chip.setGravity(Gravity.CENTER);
            chip.setPadding(Ui.dp(app, 2), Ui.dp(app, 10), Ui.dp(app, 2), Ui.dp(app, 10));
            tipos.addView(chip, Ui.lp(app, 0, Ui.WC, 1, 3));
        }
        c.addView(Ui.etiquetado(app, "Tipo", tipos));

        marca = Ui.campoSugerido(app, "Samsung, Motorola…", texto);
        modelo = Ui.campoSugerido(app, "A54, G84…", texto);
        Modelos.sugerir(marca, modelo);
        LinearLayout f = Ui.horizontal(app);
        f.addView(Ui.etiquetado(app, "Marca *", marca), Ui.lp(app, 0, Ui.WC, 1, 0));
        View sep = new View(app);
        f.addView(sep, Ui.lp(Ui.dp(app, 10), 1));
        f.addView(Ui.etiquetado(app, "Modelo *", modelo), Ui.lp(app, 0, Ui.WC, 1, 0));
        c.addView(f);
        imei = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_TEXT);
        c.addView(Ui.etiquetado(app, "IMEI / serie", Ui.conEscaner(app, imei, "Escanear el IMEI", () -> Escaner.paraImei(app, imei, false))));
        color = Ui.campo(app, "Opcional", texto);
        c.addView(Ui.etiquetado(app, "Color", color));
        accesorios = Ui.campo(app, "Funda, cargador, chip…", texto);
        c.addView(Ui.etiquetado(app, "Accesorios", accesorios));
        desbloqueo = Ui.campo(app, "PIN, patrón o contraseña", InputType.TYPE_CLASS_TEXT);
        c.addView(Ui.etiquetado(app, "Desbloqueo", desbloqueo));
        condicion = Ui.campo(app, "Rayones, golpes, cómo llegó…", texto | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        c.addView(Ui.etiquetado(app, "Condición", condicion));

        int elegido = 3;
        if (equipo != null) {
            String t = Ui.s(equipo, "tipo").toLowerCase();
            for (int i = 0; i < TIPOS.length; i++) if (TIPOS[i].equals(t)) elegido = i;
            tipo = elegido == 3 && !t.isEmpty() && !t.equals("otro") ? Ui.s(equipo, "tipo") : TIPOS[elegido];
            marca.setText(Ui.s(equipo, "marca"));
            modelo.setText(Ui.s(equipo, "modelo"));
            imei.setText(Ui.s(equipo, "imei"));
            color.setText(Ui.s(equipo, "color"));
            accesorios.setText(Ui.s(equipo, "accesorios"));
            desbloqueo.setText(Ui.s(equipo, "patron_desbloqueo"));
            condicion.setText(Ui.s(equipo, "condicion_inicial"));
        } else {
            elegido = 0;
        }
        Dialogos.marcar(app, tipos, tipos.getChildAt(elegido));

        View esp = new View(app);
        c.addView(esp, Ui.lp(Ui.MW, Ui.dp(app, 16)));
        c.addView(Ui.boton(app, "Guardar", Ui.PRINCIPAL, v -> guardar()));
        sv.addView(c);
        return sv;
    }

    private void pintarCliente() {
        bCliente.setText(cliente == null ? "🔍 Elegir cliente" : "👤 " + Ui.nombreCliente(cliente) + "  ▾");
    }

    private void guardar() {
        app.ocultarTeclado();
        if (cliente == null) {
            app.aviso("Elige el cliente dueño del equipo.");
            return;
        }
        if (marca.getText().toString().trim().isEmpty()) {
            marca.setError("Escribe la marca");
            marca.requestFocus();
            return;
        }
        if (modelo.getText().toString().trim().isEmpty()) {
            modelo.setError("Escribe el modelo");
            modelo.requestFocus();
            return;
        }
        JSONObject d = PReparacion.json(
                "cliente_id", cliente.optLong("id"),
                "tipo", tipo,
                "marca", marca.getText().toString().trim(),
                "modelo", modelo.getText().toString().trim(),
                "imei", imei.getText().toString().trim(),
                "color", color.getText().toString().trim(),
                "accesorios", accesorios.getText().toString().trim(),
                "patron_desbloqueo", desbloqueo.getText().toString().trim(),
                "condicion_inicial", condicion.getText().toString().trim());
        Api.Ok listo = r -> {
            app.aviso("Equipo guardado.");
            if (equipo == null) app.reemplazar(new PEquipo(((JSONObject) r).optLong("id")));
            else app.cerrar();
        };
        Api.Falla falla = (m, c) -> new AlertDialog.Builder(app).setTitle("No se pudo guardar").setMessage(m).setPositiveButton("Entendido", null).show();
        if (equipo == null) Api.post(app, "equipos", d, listo, falla);
        else Api.put(app, "equipos/" + equipo.optLong("id"), d, listo, falla);
    }
}
