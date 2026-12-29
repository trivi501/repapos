package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

/**
 * Usuarios del taller (GET/POST/PUT/DELETE /api/usuarios): nombre, usuario o correo, contraseña, roles y sucursal.
 * Las gráficas del panel de cada usuario se eligen en la web (aquí no se tocan).
 */
class PUsuarios extends Pantalla {

    private LinearLayout cuerpo;
    private JSONArray roles = new JSONArray(), sucursales = new JSONArray();

    @Override
    boolean soloConInternet() {
        return true;
    }

    @Override
    String titulo() {
        return "Usuarios";
    }

    @Override
    String accion() {
        return Sesion.puede(app, "usuarios.crear") ? "＋" : null;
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
        if (Sesion.puede(app, "roles.ver")) Api.get(app, "roles", r -> roles = (JSONArray) r, (m, k) -> { });
        Api.get(app, "sucursales", r -> sucursales = (JSONArray) r, (m, k) -> { });
        return sv;
    }

    private void cargar() {
        Api.get(app, Api.ruta("usuarios", "por_pagina", 100), r -> pintar((JSONObject) r));
    }

    private static String nombresRoles(JSONObject u) {
        JSONArray r = u.optJSONArray("roles");
        StringBuilder b = new StringBuilder();
        for (int i = 0; r != null && i < r.length(); i++) b.append(b.length() == 0 ? "" : ", ").append(Ui.s(r.optJSONObject(i), "name"));
        return b.toString();
    }

    private void pintar(JSONObject r) {
        cuerpo.removeAllViews();
        JSONArray l = r.optJSONArray("data");
        if (l == null || l.length() == 0) {
            cuerpo.addView(Dialogos.vacio(app, "Sin usuarios."));
            return;
        }
        LinearLayout lista = Dialogos.lista(app);
        int yo = Sesion.usuario(app).optInt("id");
        for (int i = 0; i < l.length(); i++) {
            JSONObject u = l.optJSONObject(i);
            JSONObject suc = u.optJSONObject("sucursal");
            String acceso = Ui.s(u, "usuario"), mail = Ui.s(u, "email");
            String det = acceso + (acceso.isEmpty() || mail.isEmpty() ? "" : "  ·  ") + mail + "\n" + (nombresRoles(u).isEmpty() ? "Sin rol" : nombresRoles(u))
                    + (suc == null ? "" : "  ·  🏪 " + Ui.s(suc, "nombre"));
            lista.addView(Dialogos.fila(app, "👤 " + Ui.s(u, "name") + (u.optInt("id") == yo ? " (tú)" : ""), det, null, v -> opciones(u, yo)));
        }
        cuerpo.addView(lista);
    }

    private void opciones(JSONObject u, int yo) {
        List<String> op = new ArrayList<>();
        if (Sesion.puede(app, "usuarios.editar")) op.add("✏️ Editar");
        if (Sesion.puede(app, "usuarios.eliminar") && u.optInt("id") != yo) op.add("🗑 Eliminar");
        if (op.isEmpty()) return;
        String[] a = op.toArray(new String[0]);
        new AlertDialog.Builder(app).setTitle(Ui.s(u, "name")).setItems(a, (d, i) -> {
            if (a[i].contains("Editar")) editar(u);
            else app.confirmar("Eliminar usuario", "¿Eliminar a " + Ui.s(u, "name") + "? Ya no podrá entrar.", "Eliminar",
                    () -> Api.delete(app, "usuarios/" + u.optInt("id"), r -> {
                        app.aviso("Usuario eliminado.");
                        cargar();
                    }));
        }).show();
    }

    /** Alta (u == null) o cambio de un usuario. */
    private void editar(JSONObject u) {
        LinearLayout caja = Dialogos.caja(app);
        EditText nombre = Ui.campo(app, "Nombre", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        EditText usuario = Ui.campo(app, "Ej. juan.centro", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
        EditText correo = Ui.campo(app, "correo@ejemplo.com", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
        EditText clave = Ui.campo(app, u == null ? "Mínimo 8 caracteres" : "Déjala vacía para no cambiarla",
                InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);
        caja.addView(Ui.etiquetado(app, "Nombre *", nombre));
        caja.addView(Ui.etiquetado(app, "Usuario para entrar", usuario));
        caja.addView(Ui.etiquetado(app, "Correo (opcional si tiene usuario)", correo));
        caja.addView(Ui.etiquetado(app, u == null ? "Contraseña *" : "Contraseña nueva", clave));

        // roles: los que tiene (o ninguno si es nuevo)
        List<String> elegidos = new ArrayList<>();
        JSONArray tiene = u == null ? null : u.optJSONArray("roles");
        for (int i = 0; tiene != null && i < tiene.length(); i++) elegidos.add(Ui.s(tiene.optJSONObject(i), "name"));
        TextView bRoles = Ui.boton(app, "", Ui.SECUNDARIO, null);
        Runnable verRoles = () -> bRoles.setText(elegidos.isEmpty() ? "Elegir roles ▾" : String.join(", ", elegidos) + " ▾");
        verRoles.run();
        bRoles.setOnClickListener(v -> {
            if (roles.length() == 0) {
                app.aviso("No tienes permiso para ver los roles.");
                return;
            }
            String[] n = new String[roles.length()];
            boolean[] m = new boolean[n.length];
            for (int i = 0; i < n.length; i++) {
                n[i] = Ui.s(roles.optJSONObject(i), "name");
                m[i] = elegidos.contains(n[i]);
            }
            new AlertDialog.Builder(app).setTitle("Roles").setMultiChoiceItems(n, m, (d, i, si) -> m[i] = si)
                    .setPositiveButton("Listo", (d, w) -> {
                        // conserva los que no se pueden ver aquí (p. ej. Superadmin)
                        List<String> nuevos = new ArrayList<>();
                        for (String e : elegidos) {
                            boolean visible = false;
                            for (String x : n) if (x.equals(e)) visible = true;
                            if (!visible) nuevos.add(e);
                        }
                        for (int i = 0; i < n.length; i++) if (m[i]) nuevos.add(n[i]);
                        elegidos.clear();
                        elegidos.addAll(nuevos);
                        verRoles.run();
                    }).setNegativeButton("Cancelar", null).show();
        });
        caja.addView(Ui.etiquetado(app, "Roles", bRoles));

        // sucursal (0 = todas / sin asignar)
        int[] suc = {u == null || u.isNull("sucursal_id") ? 0 : u.optInt("sucursal_id")};
        TextView bSuc = Ui.boton(app, "", Ui.SECUNDARIO, null);
        Runnable verSuc = () -> {
            String n = "Sin sucursal fija";
            for (int i = 0; i < sucursales.length(); i++) if (sucursales.optJSONObject(i).optInt("id") == suc[0]) n = Ui.s(sucursales.optJSONObject(i), "nombre");
            bSuc.setText("🏪 " + n + " ▾");
        };
        verSuc.run();
        bSuc.setOnClickListener(v -> {
            String[] n = new String[sucursales.length() + 1];
            n[0] = "Sin sucursal fija";
            for (int i = 0; i < sucursales.length(); i++) n[i + 1] = Ui.s(sucursales.optJSONObject(i), "nombre");
            new AlertDialog.Builder(app).setTitle("Sucursal").setItems(n, (d, i) -> {
                suc[0] = i == 0 ? 0 : sucursales.optJSONObject(i - 1).optInt("id");
                verSuc.run();
            }).show();
        });
        caja.addView(Ui.etiquetado(app, "Sucursal", bSuc));

        if (u != null) {
            nombre.setText(Ui.s(u, "name"));
            usuario.setText(Ui.s(u, "usuario"));
            correo.setText(Ui.s(u, "email"));
        }
        ScrollView sv = new ScrollView(app);
        sv.addView(caja);
        AlertDialog d = new AlertDialog.Builder(app).setTitle(u == null ? "Nuevo usuario" : "Editar usuario").setView(sv)
                .setPositiveButton("Guardar", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(o -> d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String n = nombre.getText().toString().trim(), a = usuario.getText().toString().trim(),
                    c = correo.getText().toString().trim(), k = clave.getText().toString();
            if (n.isEmpty()) {
                nombre.setError("Escribe el nombre");
                return;
            }
            if (a.isEmpty() && c.isEmpty()) {
                usuario.setError("Escribe un usuario o un correo");
                usuario.requestFocus();
                return;
            }
            if ((u == null || !k.isEmpty()) && k.length() < 8) {
                clave.setError("Mínimo 8 caracteres");
                return;
            }
            JSONObject j = PReparacion.json("name", n, "usuario", a, "email", c, "roles", new JSONArray(elegidos),
                    "sucursal_id", suc[0] == 0 ? JSONObject.NULL : suc[0]);
            if (!k.isEmpty()) {
                try {
                    j.put("password", k);
                } catch (Exception ignorado) {
                    // no pasa
                }
            }
            Api.Ok ok = r -> {
                d.dismiss();
                app.aviso(u == null ? "Usuario creado." : "Cambios guardados.");
                cargar();
            };
            Api.Falla falla = (m, kk) -> new AlertDialog.Builder(app).setTitle("No se pudo guardar").setMessage(m).setPositiveButton("Entendido", null).show();
            if (u == null) Api.post(app, "usuarios", j, ok, falla);
            else Api.put(app, "usuarios/" + u.optInt("id"), j, ok, falla);
        }));
        d.show();
    }
}
