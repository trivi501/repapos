package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Sucursales del taller (GET/POST/PUT/DELETE /api/sucursales). */
class PSucursales extends Pantalla {

    private LinearLayout cuerpo;

    @Override
    boolean soloConInternet() {
        return true;
    }

    @Override
    String titulo() {
        return "Sucursales";
    }

    @Override
    String accion() {
        return Sesion.puede(app, "sucursales.crear") ? "＋" : null;
    }

    @Override
    void alAccion() {
        editar(null);
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        cuerpo = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        cuerpo.setPadding(p, p, p, p * 3);
        sv.addView(cuerpo);
        cargar();
        return sv;
    }

    private void cargar() {
        Api.get(app, "sucursales", r -> pintar((JSONArray) r));
    }

    private void pintar(JSONArray l) {
        cuerpo.removeAllViews();
        LinearLayout lista = Dialogos.lista(app);
        boolean ed = Sesion.puede(app, "sucursales.editar"), el = Sesion.puede(app, "sucursales.eliminar");
        for (int i = 0; i < l.length(); i++) {
            JSONObject s = l.optJSONObject(i);
            String det = Ui.s(s, "direccion") + (Ui.s(s, "telefono").isEmpty() ? "" : (Ui.s(s, "direccion").isEmpty() ? "" : "  ·  ") + "☎ " + Ui.s(s, "telefono"));
            lista.addView(Dialogos.fila(app, "🏪 " + Ui.s(s, "nombre"), det, null, ed || el ? v -> opciones(s, ed, el) : null));
        }
        cuerpo.addView(lista);
        cuerpo.addView(Ui.texto(app, "Una sucursal con movimientos no se puede borrar, solo cambiarle el nombre.", 13, Ui.SUAVE, false));
    }

    private void opciones(JSONObject s, boolean ed, boolean el) {
        String[] op = ed && el ? new String[]{"✏️ Editar", "🗑 Eliminar"} : ed ? new String[]{"✏️ Editar"} : new String[]{"🗑 Eliminar"};
        new AlertDialog.Builder(app).setTitle(Ui.s(s, "nombre")).setItems(op, (d, i) -> {
            if (op[i].contains("Editar")) editar(s);
            else app.confirmar("Eliminar sucursal", "¿Eliminar la sucursal " + Ui.s(s, "nombre") + "?", "Eliminar",
                    () -> Api.delete(app, "sucursales/" + s.optInt("id"), r -> {
                        app.aviso("Sucursal eliminada.");
                        cargar();
                    }));
        }).show();
    }

    private void editar(JSONObject s) {
        LinearLayout caja = Dialogos.caja(app);
        EditText nombre = Ui.campo(app, "Ej. Centro", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        EditText dir = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        EditText tel = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_PHONE);
        if (s != null) {
            nombre.setText(Ui.s(s, "nombre"));
            dir.setText(Ui.s(s, "direccion"));
            tel.setText(Ui.s(s, "telefono"));
        }
        caja.addView(Ui.etiquetado(app, "Nombre *", nombre));
        caja.addView(Ui.etiquetado(app, "Dirección", dir));
        caja.addView(Ui.etiquetado(app, "Teléfono", tel));
        ScrollView sv = new ScrollView(app);
        sv.addView(caja);
        AlertDialog d = new AlertDialog.Builder(app).setTitle(s == null ? "Nueva sucursal" : "Editar sucursal").setView(sv)
                .setPositiveButton("Guardar", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(o -> {
            nombre.requestFocus();
            d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
                if (nombre.getText().toString().trim().isEmpty()) {
                    nombre.setError("Escribe el nombre");
                    return;
                }
                JSONObject j = PReparacion.json("nombre", nombre.getText().toString().trim(), "direccion", dir.getText().toString().trim(),
                        "telefono", tel.getText().toString().trim());
                Api.Ok ok = r -> {
                    d.dismiss();
                    app.aviso(Ui.s((JSONObject) r, "message"));
                    cargar();
                    // el menú muestra las sucursales del usuario
                    Api.get(app, "me", u -> Sesion.usuario(app, (JSONObject) u), (m, k) -> { });
                };
                Api.Falla falla = (m, k) -> new AlertDialog.Builder(app).setTitle("No se pudo").setMessage(m).setPositiveButton("Entendido", null).show();
                if (s == null) Api.post(app, "sucursales", j, ok, falla);
                else Api.put(app, "sucursales/" + s.optInt("id"), j, ok, falla);
            });
        });
        d.show();
    }
}
