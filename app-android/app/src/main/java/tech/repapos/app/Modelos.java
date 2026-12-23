package tech.repapos.app;

import android.content.Context;
import android.util.Log;
import android.view.View;
import android.view.ViewGroup;
import android.widget.AutoCompleteTextView;
import android.widget.BaseAdapter;
import android.widget.EditText;
import android.widget.Filter;
import android.widget.Filterable;
import android.widget.LinearLayout;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Sugerencias de marca y modelo con los equipos y teléfonos ya ingresados. Salen de la copia de la tablet:
 * contestan al momento y también sin internet. En memoria solo hay marcas, modelos y cuántas veces.
 */
final class Modelos {

    private static final ExecutorService HILO = Executors.newSingleThreadExecutor();
    private static volatile List<Historial.Modelo> lista = new ArrayList<>();
    private static volatile String de = "";
    private static long hecha;
    private static int cuantos;

    private Modelos() {
    }

    /** Al borrar la copia. */
    static void olvidar() {
        de = "";
        lista = new ArrayList<>();
    }

    private static void cargar(Context x) {
        Context c = x.getApplicationContext();
        HILO.execute(() -> {
            try {
                String dueno = Sesion.dueno(c);
                if (!Sesion.activa(c)) return;
                Copia k = Copia.de(c);
                int n = k.indice("equipos").size() + k.indice("ordenes").size() + k.indice("telefonos").size();
                if (dueno.equals(de) && n == cuantos && System.currentTimeMillis() - hecha < 30000) return;
                List<String[]> equipos = new ArrayList<>();
                List<String> telefonos = new ArrayList<>();
                // sin permiso de ver equipos, los que vienen en sus reparaciones
                boolean directo = k.meta("desde:equipos") != null || !k.indice("equipos").isEmpty();
                leer(k, directo ? "equipos" : "ordenes", o -> {
                    JSONObject e = directo ? o : o.optJSONObject("equipo");
                    if (e != null) equipos.add(new String[]{Ui.s(e, "marca"), Ui.s(e, "modelo")});
                });
                leer(k, "telefonos", o -> telefonos.add(Ui.s(o, "modelo")));
                List<Historial.Modelo> l = Historial.juntar(equipos, telefonos);
                if (!Sesion.activa(c) || !dueno.equals(Sesion.dueno(c))) return;
                lista = l;
                de = dueno;
                cuantos = n;
                hecha = System.currentTimeMillis();
            } catch (Exception e) {
                Log.w("RepaPOS", "Sin sugerencias de modelos", e);
            }
        });
    }

    private interface Uno {
        void va(JSONObject o);
    }

    /** De cien en cien, para no detener a las pantallas que también leen la copia. */
    private static void leer(Copia k, String recurso, Uno uno) {
        List<Copia.Fila> f = new ArrayList<>(k.indice(recurso));
        for (int i = 0; i < f.size(); i += 100) {
            JSONArray a = k.registros(recurso, f.subList(i, Math.min(f.size(), i + 100)));
            for (int j = 0; j < a.length(); j++) if (a.optJSONObject(j) != null) uno.va(a.optJSONObject(j));
        }
    }

    /** Marca y modelo en dos campos: se busca en los dos a la vez y al elegir se llenan ambos. */
    static void sugerir(AutoCompleteTextView marca, AutoCompleteTextView modelo) {
        cargar(marca.getContext());
        poner(marca, null, true, false);
        poner(modelo, marca, false, false);
        marca.setOnItemClickListener((a, v, i, id) -> {
            Historial.Modelo m = (Historial.Modelo) a.getItemAtPosition(i);
            if (m.modelo.isEmpty()) {
                modelo.requestFocus();
                return;
            }
            escribir(modelo, m.modelo);
            modelo.requestFocus();
        });
        modelo.setOnItemClickListener((a, v, i, id) -> {
            Historial.Modelo m = (Historial.Modelo) a.getItemAtPosition(i);
            if (!m.marca.isEmpty()) escribir(marca, m.marca);
        });
    }

    /** Un solo campo con marca y modelo juntos (teléfonos de locatarios). */
    static void sugerir(AutoCompleteTextView modelo) {
        cargar(modelo.getContext());
        poner(modelo, null, false, true);
    }

    private static void escribir(AutoCompleteTextView e, String s) {
        e.setText(s, false);
        e.setSelection(e.getText().length());
        e.setError(null);
    }

    private static void poner(AutoCompleteTextView e, EditText marca, boolean esMarca, boolean junto) {
        e.setThreshold(1);
        e.setAdapter(new Lista(e.getContext(), marca, esMarca, junto));
        // en los campos angostos la lista sale más ancha, para que quepa el nombre
        e.addOnLayoutChangeListener((v, l, t, r, b, ol, ot, or, ob) -> e.setDropDownWidth(Math.max(r - l, Ui.dp(e.getContext(), 320))));
    }

    private static final class Lista extends BaseAdapter implements Filterable {
        private final Context c;
        private final EditText marca;
        private final boolean esMarca, junto;
        private List<Historial.Modelo> filas = new ArrayList<>();

        Lista(Context c, EditText marca, boolean esMarca, boolean junto) {
            this.c = c;
            this.marca = marca;
            this.esMarca = esMarca;
            this.junto = junto;
        }

        @Override
        public int getCount() {
            return filas.size();
        }

        @Override
        public Historial.Modelo getItem(int i) {
            return filas.get(i);
        }

        @Override
        public long getItemId(int i) {
            return i;
        }

        @Override
        public View getView(int i, View v, ViewGroup p) {
            Historial.Modelo m = filas.get(i);
            LinearLayout f = Ui.horizontal(c);
            f.setGravity(android.view.Gravity.CENTER_VERTICAL);
            f.setPadding(Ui.dp(c, 14), Ui.dp(c, 13), Ui.dp(c, 14), Ui.dp(c, 13));
            f.addView(Ui.texto(c, m.completo(), 16, Ui.TEXTO, m.modelo.isEmpty()), new LinearLayout.LayoutParams(0, Ui.WC, 1));
            if (m.veces > 0) f.addView(Ui.texto(c, m.veces == 1 ? "1 vez" : m.veces + " veces", 13, Ui.SUAVE, false));
            return f;
        }

        @Override
        public Filter getFilter() {
            return new Filter() {
                @Override
                protected FilterResults performFiltering(CharSequence s) {
                    FilterResults r = new FilterResults();
                    List<Historial.Modelo> l = s == null ? new ArrayList<>()
                            : Historial.buscar(lista, s.toString(), marca == null ? "" : marca.getText().toString(), esMarca, 12);
                    // ya está escrito tal cual: no estorbar
                    if (l.size() == 1 && convertResultToString(l.get(0)).toString().contentEquals(s)) l.clear();
                    r.values = l;
                    r.count = l.size();
                    return r;
                }

                @Override
                @SuppressWarnings("unchecked")
                protected void publishResults(CharSequence s, FilterResults r) {
                    filas = r.values == null ? new ArrayList<>() : (List<Historial.Modelo>) r.values;
                    if (filas.isEmpty()) notifyDataSetInvalidated();
                    else notifyDataSetChanged();
                }

                @Override
                public CharSequence convertResultToString(Object o) {
                    Historial.Modelo m = (Historial.Modelo) o;
                    return junto ? m.completo() : esMarca ? m.marca : m.modelo;
                }
            };
        }
    }
}
