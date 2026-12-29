package tech.repapos.app;

import android.content.Context;
import android.content.SharedPreferences;
import android.util.Base64;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

/**
 * Ventas apartadas para atender a otro cliente mientras tanto. Todavía no son ventas: viven solo en este aparato, cifradas
 * (traen nombre y teléfono), no pasan por la cola de cambios por subir y cada usuario ve las suyas, por sucursal.
 */
final class Apartadas {

    private Apartadas() {
    }

    private static SharedPreferences p(Context c) {
        return c.getSharedPreferences("apartadas", Context.MODE_PRIVATE);
    }

    /** De quién son: usuario, taller y sucursal. */
    static String clave(Context c) {
        JSONObject taller = Sesion.usuario(c).optJSONObject("taller");
        return Sesion.usuarioId(c) + ":" + (taller == null ? 0 : taller.optInt("id")) + ":" + Sesion.sucursalReal(c);
    }

    static List<JSONObject> leer(Context c, String clave) {
        List<JSONObject> l = new ArrayList<>();
        String s = p(c).getString(clave, null);
        if (s == null) return l;
        try {
            JSONArray a = new JSONArray(Cifrado.texto(c, Base64.decode(s, Base64.NO_WRAP)));
            for (int i = 0; i < a.length(); i++) l.add(a.getJSONObject(i));
        } catch (Exception e) {
            l.clear();   // el aparato perdió su llave: ya no se pueden leer
        }
        return l;
    }

    /** false si no se pudo guardar: entonces lo que se ve en pantalla no se debe borrar. */
    static boolean guardar(Context c, String clave, List<JSONObject> l) {
        try {
            SharedPreferences.Editor e = p(c).edit();
            if (l.isEmpty()) e.remove(clave);
            else e.putString(clave, Base64.encodeToString(Cifrado.texto(c, new JSONArray(l).toString()), Base64.NO_WRAP));
            return e.commit();
        } catch (RuntimeException e) {
            return false;
        }
    }

    /** Las que tiene el usuario en todas sus sucursales. */
    static int cuantas(Context c, int usuario) {
        int n = 0;
        for (String k : p(c).getAll().keySet()) if (k.startsWith(usuario + ":")) n += leer(c, k).size();
        return n;
    }

    static void borrar(Context c, int usuario) {
        SharedPreferences.Editor e = p(c).edit();
        for (String k : p(c).getAll().keySet()) if (k.startsWith(usuario + ":")) e.remove(k);
        e.commit();
    }
}
