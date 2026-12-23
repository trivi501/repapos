package tech.repapos.app;

import java.text.Normalizer;
import java.util.ArrayList;
import java.util.Collection;
import java.util.HashMap;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;

/**
 * Marcas y modelos ya ingresados: junta los que son el mismo aunque se hayan escrito distinto y busca en marca
 * y modelo a la vez. No usa nada de Android.
 */
final class Historial {

    private static final String[] MARCAS = {"Samsung", "Motorola", "Apple", "Xiaomi", "Huawei", "Honor", "Oppo", "Vivo", "Realme", "ZTE",
            "Nokia", "LG", "Alcatel", "TCL", "Infinix", "Tecno", "OnePlus", "Google", "Sony", "Lenovo", "Hisense", "Lanix"};

    static final class Modelo {
        String marca = "", modelo = "";
        int veces;
        private String claveMarca = "", claveModelo = "", todo = "";

        /** «Samsung A15», pero «Moto G54» o «iPhone 13» sin repetir la marca. */
        String completo() {
            if (modelo.isEmpty()) return marca;
            String m = clave(modelo);
            boolean sola = marca.isEmpty() || m.startsWith(clave(marca)) || m.startsWith("moto") || m.startsWith("iphone") || m.startsWith("ipad");
            return sola ? modelo : marca + " " + modelo;
        }
    }

    private static final class Grupo {
        final Map<String, Integer> escrito = new LinkedHashMap<>();
        String marca, modelo;
        int veces;
    }

    private Historial() {
    }

    /** Minúsculas, sin acentos, espacios ni signos: «Moto G-54» = «MOTO G54». */
    static String clave(String s) {
        return Normalizer.normalize(s == null ? "" : s, Normalizer.Form.NFD).toLowerCase(Locale.ROOT).replaceAll("[^a-z0-9+]", "");
    }

    static String claveMarca(String s) {
        String k = clave(s);
        if (k.equals("moto")) return "motorola";
        if (k.equals("iphone") || k.equals("ipad")) return "apple";
        return k;
    }

    private static String claveModelo(String marca, String modelo) {
        String k = clave(modelo);
        String sobra = marca.equals("motorola") ? "moto" : marca.equals("apple") ? "iphone" : "";
        return !sobra.isEmpty() && k.startsWith(sobra) && k.length() > sobra.length() ? k.substring(sobra.length()) : k;
    }

    private static String limpio(String s) {
        return s == null ? "" : s.trim().replaceAll("\\s+", " ");
    }

    private static void sumar(Map<String, Integer> m, String k) {
        Integer n = m.get(k);
        m.put(k, n == null ? 1 : n + 1);
    }

    private static String masUsado(Map<String, Integer> m) {
        String mejor = "";
        int n = 0;
        for (Map.Entry<String, Integer> e : m.entrySet()) {
            if (e.getValue() > n || e.getValue() == n && presentable(e.getKey()) > presentable(mejor)) {
                mejor = e.getKey();
                n = e.getValue();
            }
        }
        return mejor;
    }

    /** Con el mismo uso, mejor «Moto G54» que «MOTO G54» o «moto g54». */
    private static int presentable(String s) {
        int altas = 0, bajas = 0;
        for (char x : s.toCharArray()) {
            if (Character.isUpperCase(x)) altas++;
            if (Character.isLowerCase(x)) bajas++;
        }
        return bajas == 0 ? 0 : altas + 1;
    }

    /** @param equipos {marca, modelo} de las reparaciones; @param telefonos el modelo de los de locatarios, con la marca adentro o sin ella */
    static List<Modelo> juntar(Collection<String[]> equipos, Collection<String> telefonos) {
        Map<String, Map<String, Integer>> marcas = new HashMap<>();
        Map<String, Grupo> grupos = new LinkedHashMap<>();
        for (String[] e : equipos) {
            String marca = limpio(e[0]), modelo = limpio(e[1]), km = claveMarca(marca);
            if (km.isEmpty() && clave(modelo).isEmpty()) continue;
            if (!km.isEmpty()) {
                if (!marcas.containsKey(km)) marcas.put(km, new LinkedHashMap<>());
                sumar(marcas.get(km), marca);
            }
            int i = modelo.indexOf(' ');
            if (i > 0 && clave(modelo.substring(0, i)).equals(clave(marca))) modelo = modelo.substring(i + 1);
            agregar(grupos, km, modelo);
        }
        Map<String, String> nombres = new HashMap<>();
        for (String m : MARCAS) nombres.put(clave(m), m);
        for (Map.Entry<String, Map<String, Integer>> e : marcas.entrySet()) nombres.put(e.getKey(), masUsado(e.getValue()));
        // un modelo sin marca toma la de las reparaciones donde ya está
        Map<String, Grupo> conocidos = new HashMap<>();
        for (Grupo g : grupos.values()) {
            String k = claveModelo(g.marca, g.modelo);
            Grupo otro = conocidos.get(k);
            if (!g.marca.isEmpty() && (otro == null || g.veces > otro.veces)) conocidos.put(k, g);
        }
        for (String s : telefonos) {
            String t = limpio(s), marca = "";
            if (clave(t).isEmpty()) continue;
            int i = t.indexOf(' ');
            String primera = clave(i > 0 ? t.substring(0, i) : t);
            if (primera.startsWith("moto") && !primera.equals("motorola")) marca = "motorola";
            else if (primera.startsWith("iphone") || primera.startsWith("ipad")) marca = "apple";
            else if (i > 0 && nombres.containsKey(primera)) {
                marca = primera;
                t = t.substring(i + 1);
            } else {
                Grupo g = conocidos.get(clave(t));
                if (g != null) marca = g.marca;
            }
            agregar(grupos, marca, t);
        }
        List<Modelo> r = new ArrayList<>();
        for (Grupo g : grupos.values()) {
            String nombre = nombres.get(g.marca);
            r.add(modelo(g.marca, nombre == null ? "" : nombre, masUsado(g.escrito), g.veces));
        }
        // las marcas solas, para el campo de marca
        for (Map.Entry<String, String> e : nombres.entrySet()) {
            int n = 0;
            if (marcas.containsKey(e.getKey())) for (int v : marcas.get(e.getKey()).values()) n += v;
            r.add(modelo(e.getKey(), e.getValue(), "", n));
        }
        return r;
    }

    private static void agregar(Map<String, Grupo> grupos, String marca, String modelo) {
        if (clave(modelo).isEmpty()) return;
        String k = marca + "|" + claveModelo(marca, modelo);
        Grupo g = grupos.get(k);
        if (g == null) {
            g = new Grupo();
            g.marca = marca;
            g.modelo = modelo;
            grupos.put(k, g);
        }
        g.veces++;
        sumar(g.escrito, modelo);
    }

    private static Modelo modelo(String claveMarca, String marca, String modelo, int veces) {
        Modelo m = new Modelo();
        m.marca = marca;
        m.modelo = modelo;
        m.veces = veces;
        m.claveMarca = claveMarca;
        m.claveModelo = claveModelo(claveMarca, modelo);
        m.todo = claveMarca + " " + clave(marca) + (claveMarca.equals("motorola") ? " moto" : claveMarca.equals("apple") ? " iphone" : "") + " " + m.claveModelo + " " + clave(modelo);
        return m;
    }

    /**
     * Los que tienen todas las palabras escritas, en la marca o en el modelo.
     *
     * @param marca lo escrito en el campo de marca: si ya hay de esa marca, solo se ofrecen esos
     * @param conMarcas true en el campo de marca: ofrece también las marcas solas, primero
     */
    static List<Modelo> buscar(List<Modelo> todos, String texto, String marca, boolean conMarcas, int maximo) {
        List<String> palabras = new ArrayList<>();
        for (String p : limpio(texto).split(" ")) if (!clave(p).isEmpty()) palabras.add(clave(p));
        List<Modelo> r = new ArrayList<>();
        if (palabras.isEmpty()) return r;
        String km = claveMarca(marca), junto = clave(texto);
        List<Modelo> otras = new ArrayList<>();
        for (Modelo m : todos) {
            boolean sola = m.modelo.isEmpty();
            if (sola ? !conMarcas || !clave(m.marca).startsWith(junto) : !tiene(m, palabras, junto)) continue;
            (km.isEmpty() || m.claveMarca.equals(km) ? r : otras).add(m);
        }
        if (r.isEmpty()) r = otras;
        r.sort((a, b) -> {
            int d = lugar(a, palabras, junto) - lugar(b, palabras, junto);
            if (d == 0) d = b.veces - a.veces;
            return d == 0 ? a.completo().compareToIgnoreCase(b.completo()) : d;
        });
        return r.size() > maximo ? new ArrayList<>(r.subList(0, maximo)) : r;
    }

    private static boolean tiene(Modelo m, List<String> palabras, String junto) {
        boolean todas = true;
        // la marca, desde el principio («sam», no una letra suelta de en medio); el modelo, en cualquier parte
        for (String p : palabras) if (!(" " + m.todo).contains(" " + p) && !clave(m.modelo).contains(p)) todas = false;
        return todas || junto.length() > 2 && m.todo.replace(" ", "").contains(junto);
    }

    private static int lugar(Modelo m, List<String> palabras, String junto) {
        if (m.modelo.isEmpty()) return m.veces > 0 ? 0 : 5;
        String mo = clave(m.modelo);
        if (mo.equals(junto) || m.claveModelo.equals(junto)) return 1;
        String ultima = palabras.get(palabras.size() - 1);
        if (mo.startsWith(junto) || m.claveModelo.startsWith(ultima)) return 2;
        return 3;
    }
}
