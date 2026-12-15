package tech.repapos.app;

import android.content.Context;
import android.content.SharedPreferences;

import org.json.JSONArray;
import org.json.JSONObject;

/** El token de la API y los datos del usuario (permisos, taller, sucursal). Quedan guardados aunque se cierre la app. */
final class Sesion {

    private static JSONObject usuario;

    private Sesion() {
    }

    private static SharedPreferences p(Context c) {
        return c.getSharedPreferences("sesion", Context.MODE_PRIVATE);
    }

    static String token(Context c) {
        return p(c).getString("token", null);
    }

    static boolean activa(Context c) {
        return token(c) != null;
    }

    static void guardar(Context c, String token, JSONObject u) {
        p(c).edit().putString("token", token).putString("usuario", u.toString()).apply();
        usuario = u;
    }

    static void usuario(Context c, JSONObject u) {
        p(c).edit().putString("usuario", u.toString()).apply();
        usuario = u;
    }

    static JSONObject usuario(Context c) {
        if (usuario == null) {
            try {
                usuario = new JSONObject(p(c).getString("usuario", "{}"));
            } catch (Exception e) {
                usuario = new JSONObject();
            }
        }
        return usuario;
    }

    static void cerrar(Context c) {
        p(c).edit().clear().apply();
        usuario = null;
    }

    /** true si tiene alguno de los permisos. */
    static boolean puede(Context c, String... permisos) {
        JSONObject u = usuario(c);
        if (u.optBoolean("es_superadmin")) return true;
        JSONArray lista = u.optJSONArray("permissions");
        if (lista == null) return false;
        for (int i = 0; i < lista.length(); i++) {
            String tiene = lista.optString(i);
            for (String q : permisos) if (q.equals(tiene)) return true;
        }
        return false;
    }

    /** La sucursal elegida (0 = la del usuario). Se manda en la cabecera X-Sucursal, igual que la web. */
    static int sucursal(Context c) {
        return p(c).getInt("sucursal", 0);
    }

    static void sucursal(Context c, int id) {
        p(c).edit().putInt("sucursal", id).apply();
    }
}
