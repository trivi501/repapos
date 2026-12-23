package tech.repapos.app;

import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.database.sqlite.SQLiteOpenHelper;
import android.util.Base64;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;
import org.json.JSONTokener;

import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.text.Normalizer;
import java.util.ArrayList;
import java.util.HashMap;
import java.util.Iterator;
import java.util.List;
import java.util.Locale;
import java.util.Map;

/**
 * Lo que la tablet guarda para trabajar sin internet, todo cifrado: la copia de los datos que el usuario puede ver,
 * los cambios que faltan por subir y los avisos. La copia se puede tirar y volver a bajar; los pendientes no.
 *
 * Cuando un cambio sin subir toca un registro, se aparta su versión original ("originales"): así se puede volver a
 * la del servidor, traer lo nuevo y poner otra vez encima lo que todavía no sube, sin sumar dos veces un abono.
 */
final class Copia extends SQLiteOpenHelper {

    static final String PENDIENTE = "pendiente", ESPERA = "espera", ERROR = "error",
            /** Ya está en el servidor, pero la copia aún no baja su versión: se sigue mostrando la de aquí. */
            SUBIDO = "subido";
    /** Días que se puede consultar sin haber hablado con el servidor. */
    static final int DIAS = 7;

    /** Un cambio que falta por subir. */
    static final class Pendiente {
        long n, capturado, registro, temporal;
        int usuario, sucursal, intentos;
        String clave, metodo, ruta, titulo, folio, estado, error, foto, recurso, base;
        boolean choque;
        JSONObject cuerpo;
    }

    /** Un renglón del índice: lo necesario para buscar y ordenar sin abrir el registro completo. */
    static final class Fila {
        long id, orden;
        JSONObject x;
    }

    private static Copia yo;
    private final Context c;
    private final Map<String, List<Fila>> indices = new HashMap<>();

    static synchronized Copia de(Context c) {
        if (yo == null) {
            Context a = c.getApplicationContext();
            if (!Cifrado.sirve(a)) {
                // el aparato perdió su llave (por ejemplo, se restauró): lo anterior ya no se puede leer
                a.deleteDatabase("copia.db");
                Cifrado.olvidar(a);
            }
            yo = new Copia(a);
        }
        return yo;
    }

    private Copia(Context c) {
        super(c, "copia.db", null, 1);
        this.c = c;
    }

    @Override
    public void onCreate(SQLiteDatabase d) {
        d.execSQL("CREATE TABLE registros (recurso TEXT, id INTEGER, orden INTEGER, indice BLOB, datos BLOB, PRIMARY KEY (recurso, id))");
        d.execSQL("CREATE TABLE originales (recurso TEXT, id INTEGER, datos BLOB, PRIMARY KEY (recurso, id))");
        d.execSQL("CREATE TABLE respuestas (ruta TEXT PRIMARY KEY, datos BLOB)");
        d.execSQL("CREATE TABLE pendientes (n INTEGER PRIMARY KEY AUTOINCREMENT, clave TEXT UNIQUE, usuario INTEGER, sucursal INTEGER, metodo TEXT,"
                + " ruta TEXT, titulo BLOB, cuerpo BLOB, base BLOB, folio TEXT, temporal INTEGER, capturado INTEGER, estado TEXT, error BLOB,"
                + " choque INTEGER DEFAULT 0, intentos INTEGER DEFAULT 0, foto TEXT, recurso TEXT, registro INTEGER)");
        d.execSQL("CREATE TABLE mapa (temporal INTEGER PRIMARY KEY, real INTEGER)");
        d.execSQL("CREATE TABLE avisos (n INTEGER PRIMARY KEY AUTOINCREMENT, usuario INTEGER, texto BLOB, hora INTEGER)");
        d.execSQL("CREATE TABLE meta (k TEXT PRIMARY KEY, v TEXT)");
    }

    @Override
    public void onUpgrade(SQLiteDatabase d, int antes, int ahora) {
        // primera versión: nada que cambiar
    }

    // ------------------------------------------------------------------ meta

    synchronized String meta(String k) {
        try (Cursor q = getReadableDatabase().rawQuery("SELECT v FROM meta WHERE k = ?", new String[]{k})) {
            return q.moveToFirst() ? q.getString(0) : null;
        }
    }

    synchronized void meta(String k, String v) {
        if (v == null) getWritableDatabase().delete("meta", "k = ?", new String[]{k});
        else getWritableDatabase().execSQL("INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)", new Object[]{k, v});
    }

    long numero(String k) {
        String v = meta(k);
        return v == null ? 0 : Long.parseLong(v);
    }

    /** La hora del servidor, aunque el reloj de la tablet esté mal. */
    long ahora() {
        return System.currentTimeMillis() + numero("desfase");
    }

    /** Se habló con el servidor: cuenta para los 7 días y corrige el reloj. */
    void contacto(long horaServidor) {
        long yo = System.currentTimeMillis();
        meta("contacto", String.valueOf(yo));
        if (horaServidor > 0) meta("desfase", Math.abs(horaServidor - yo) > 60000 ? String.valueOf(horaServidor - yo) : "0");
    }

    /** Pasaron los 7 días sin conexión (o movieron el reloj hacia atrás para alargarlos). */
    boolean vencida() {
        long ultimo = numero("contacto"), hoy = System.currentTimeMillis();
        return ultimo > 0 && (hoy - ultimo > DIAS * 86400000L || ultimo - hoy > 86400000L);
    }

    // ------------------------------------------------------------------ registros

    synchronized JSONObject registro(String recurso, long id) {
        try (Cursor q = getReadableDatabase().rawQuery("SELECT datos FROM registros WHERE recurso = ? AND id = ?",
                new String[]{recurso, String.valueOf(id)})) {
            return q.moveToFirst() ? objeto(Cifrado.texto(c, q.getBlob(0))) : null;
        }
    }

    /** Varios registros del mismo recurso, en el orden pedido. */
    synchronized JSONArray registros(String recurso, List<Fila> filas) {
        JSONArray a = new JSONArray();
        for (Fila f : filas) {
            JSONObject o = registro(recurso, f.id);
            if (o != null) a.put(o);
        }
        return a;
    }

    synchronized List<Fila> indice(String recurso) {
        List<Fila> l = indices.get(recurso);
        if (l != null) return l;
        l = new ArrayList<>();
        try (Cursor q = getReadableDatabase().rawQuery("SELECT id, orden, indice FROM registros WHERE recurso = ? ORDER BY orden DESC, id DESC",
                new String[]{recurso})) {
            while (q.moveToNext()) {
                Fila f = new Fila();
                f.id = q.getLong(0);
                f.orden = q.getLong(1);
                f.x = objeto(Cifrado.texto(c, q.getBlob(2)));
                l.add(f);
            }
        }
        indices.put(recurso, l);
        return l;
    }

    /** Listo para guardarse (se cifra antes de abrir la transacción, para no detener la pantalla). */
    ContentValues preparar(String recurso, JSONObject o) {
        ContentValues v = new ContentValues();
        v.put("recurso", recurso);
        v.put("id", o.optLong("id"));
        v.put("orden", Fuera.orden(recurso, o));
        v.put("indice", Cifrado.texto(c, Fuera.indice(recurso, o).toString()));
        v.put("datos", Cifrado.texto(c, o.toString()));
        return v;
    }

    synchronized void poner(ContentValues v) {
        getWritableDatabase().insertWithOnConflict("registros", null, v, SQLiteDatabase.CONFLICT_REPLACE);
        indices.remove(v.getAsString("recurso"));
    }

    /** Cambia un registro por algo que aún no sube: primero aparta cómo estaba en el servidor. */
    synchronized void ponerLocal(String recurso, JSONObject o) {
        getWritableDatabase().execSQL("INSERT OR IGNORE INTO originales (recurso, id, datos) SELECT recurso, id, datos FROM registros WHERE recurso = ? AND id = ?",
                new Object[]{recurso, o.optLong("id")});
        poner(preparar(recurso, o));
    }

    /** Vuelve a la última versión del servidor: quita lo que solo existe en la tablet y los cambios sin subir. */
    private void restaurar(SQLiteDatabase d) {
        d.execSQL("DELETE FROM registros WHERE id < 0");
        List<ContentValues> l = new ArrayList<>();
        try (Cursor q = d.rawQuery("SELECT recurso, datos FROM originales WHERE id > 0", null)) {
            while (q.moveToNext()) l.add(preparar(q.getString(0), objeto(Cifrado.texto(c, q.getBlob(1)))));
        }
        for (ContentValues v : l) d.insertWithOnConflict("registros", null, v, SQLiteDatabase.CONFLICT_REPLACE);
        d.execSQL("DELETE FROM originales");
        indices.clear();
    }

    /** Se acaba de ver o cambiar con internet: la copia queda igual, si no hay nada sin subir encima. */
    synchronized void visto(String recurso, JSONObject o) {
        long id = o.optLong("id");
        if (id <= 0 || meta("desde:" + recurso) == null || conCambios(recurso, id)) return;
        limpiar(o);
        poner(preparar(recurso, o));
    }

    /** Tiene cambios que todavía no suben (o que subieron y aún no bajan). */
    synchronized boolean conCambios(String recurso, long id) {
        try (Cursor q = getReadableDatabase().rawQuery("SELECT 1 FROM originales WHERE recurso = ? AND id = ?", new String[]{recurso, String.valueOf(id)})) {
            return q.moveToFirst();
        }
    }

    /** Lo que bajó de un recurso. ids = los que siguen existiendo en el servidor (null = no se sabe). */
    static final class Bajada {
        final String recurso;
        final List<ContentValues> filas = new ArrayList<>();
        java.util.Set<Long> ids;
        String hora;

        Bajada(String recurso) {
            this.recurso = recurso;
        }
    }

    /** Guarda todo lo que bajó de una vez y vuelve a poner encima lo que no ha subido. */
    synchronized void recibir(List<Bajada> bajadas, int usuario) {
        SQLiteDatabase d = getWritableDatabase();
        d.beginTransaction();
        try {
            restaurar(d);
            if (!bajadas.isEmpty()) d.delete("pendientes", "estado = ?", new String[]{SUBIDO});
            for (Bajada b : bajadas) {
                for (ContentValues v : b.filas) d.insertWithOnConflict("registros", null, v, SQLiteDatabase.CONFLICT_REPLACE);
                if (b.ids != null) {
                    List<Long> sobran = new ArrayList<>();
                    try (Cursor q = d.rawQuery("SELECT id FROM registros WHERE recurso = ?", new String[]{b.recurso})) {
                        while (q.moveToNext()) if (!b.ids.contains(q.getLong(0))) sobran.add(q.getLong(0));
                    }
                    for (Long id : sobran) d.delete("registros", "recurso = ? AND id = ?", new String[]{b.recurso, String.valueOf(id)});
                }
                if (b.hora != null) meta("desde:" + b.recurso, b.hora);
                // falta alguno que sí está en el servidor (se borró algo mientras bajaba por páginas): la próxima se baja completo
                if (b.ids != null && b.hora != null) try (Cursor q = d.rawQuery("SELECT COUNT(*) FROM registros WHERE recurso = ? AND id > 0", new String[]{b.recurso})) {
                    if (q.moveToFirst() && q.getInt(0) < b.ids.size()) meta("desde:" + b.recurso, "2000-01-01T00:00:00Z");
                }
            }
            reponer(usuario);
            if (!bajadas.isEmpty()) meta("actualizada", String.valueOf(System.currentTimeMillis()));
            d.setTransactionSuccessful();
        } finally {
            d.endTransaction();
            indices.clear();
        }
        if (!bajadas.isEmpty()) limpiarFotos();
    }

    /** Sin bajar nada: quita y vuelve a poner los cambios pendientes (al descartar uno o al rechazarlo el servidor). */
    synchronized void rehacer(int usuario) {
        recibir(new ArrayList<>(), usuario);
    }

    private void reponer(int usuario) {
        for (Pendiente p : todos(usuario)) {
            if (ERROR.equals(p.estado)) continue;
            try {
                Captura.aplicar(c, this, p);
            } catch (Exception ignorado) {
                // el registro ya no está en la copia: el cambio sigue en la cola y lo resuelve el servidor
            }
        }
    }

    // ------------------------------------------------------------------ respuestas completas (panel, corte, saldos…)

    synchronized void respuesta(String ruta, Object r) {
        byte[] b = Cifrado.texto(c, String.valueOf(r));
        if (b.length > 1500000) return;   // más grande no cabe en un renglón de la base
        getWritableDatabase().execSQL("INSERT OR REPLACE INTO respuestas (ruta, datos) VALUES (?, ?)", new Object[]{huella(ruta), b});
    }

    synchronized Object respuesta(String ruta) {
        try (Cursor q = getReadableDatabase().rawQuery("SELECT datos FROM respuestas WHERE ruta = ?", new String[]{huella(ruta)})) {
            if (!q.moveToFirst()) return null;
            return new JSONTokener(Cifrado.texto(c, q.getBlob(0))).nextValue();
        } catch (JSONException e) {
            return null;
        }
    }

    /** Las rutas pueden traer lo que se buscó (nombres, teléfonos): solo se guarda su huella. */
    static String huella(String s) {
        try {
            return Base64.encodeToString(MessageDigest.getInstance("SHA-256").digest(s.getBytes(StandardCharsets.UTF_8)), Base64.NO_WRAP);
        } catch (Exception e) {
            throw new IllegalStateException(e);
        }
    }

    /** Quita de la copia PIN, patrones y contraseñas, en cualquier nivel. */
    static Object limpiar(Object o) {
        if (o instanceof JSONObject) {
            JSONObject x = (JSONObject) o;
            for (String k : new String[]{"pin", "patron_desbloqueo", "bloqueo_valor", "bloqueo_pin", "firma_imagen", "password", "token_api"}) x.remove(k);
            Iterator<String> it = x.keys();
            while (it.hasNext()) limpiar(x.opt(it.next()));
        } else if (o instanceof JSONArray) {
            JSONArray a = (JSONArray) o;
            for (int i = 0; i < a.length(); i++) limpiar(a.opt(i));
        }
        return o;
    }

    // ------------------------------------------------------------------ pendientes

    /** Guarda el cambio y lo pone en la copia, todo o nada. */
    synchronized void capturar(Pendiente p) throws Exception {
        SQLiteDatabase d = getWritableDatabase();
        d.beginTransaction();
        try {
            ContentValues v = new ContentValues();
            v.put("clave", p.clave);
            v.put("usuario", p.usuario);
            v.put("sucursal", p.sucursal);
            v.put("metodo", p.metodo);
            v.put("ruta", p.ruta);
            v.put("titulo", Cifrado.texto(c, p.titulo));
            v.put("cuerpo", Cifrado.texto(c, p.cuerpo.toString()));
            v.put("base", Cifrado.texto(c, p.base));
            v.put("folio", p.folio);
            v.put("temporal", p.temporal);
            v.put("capturado", p.capturado);
            v.put("estado", PENDIENTE);
            v.put("foto", p.foto);
            v.put("recurso", p.recurso);
            v.put("registro", p.registro);
            p.n = d.insertOrThrow("pendientes", null, v);
            Captura.aplicar(c, this, p);
            d.setTransactionSuccessful();
        } finally {
            d.endTransaction();
            indices.clear();
        }
    }

    /** Los que faltan por subir (incluidos los que hay que corregir), en el orden en que se hicieron. */
    List<Pendiente> pendientes(int usuario) {
        List<Pendiente> l = todos(usuario);
        l.removeIf(p -> SUBIDO.equals(p.estado));
        return l;
    }

    synchronized List<Pendiente> todos(int usuario) {
        List<Pendiente> l = new ArrayList<>();
        try (Cursor q = getReadableDatabase().rawQuery("SELECT n, clave, usuario, sucursal, metodo, ruta, titulo, cuerpo, base, folio, temporal, capturado,"
                + " estado, error, choque, intentos, foto, recurso, registro FROM pendientes WHERE usuario = ? ORDER BY n", new String[]{String.valueOf(usuario)})) {
            while (q.moveToNext()) {
                Pendiente p = new Pendiente();
                p.n = q.getLong(0);
                p.clave = q.getString(1);
                p.usuario = q.getInt(2);
                p.sucursal = q.getInt(3);
                p.metodo = q.getString(4);
                p.ruta = q.getString(5);
                p.titulo = Cifrado.texto(c, q.getBlob(6));
                p.cuerpo = objeto(Cifrado.texto(c, q.getBlob(7)));
                p.base = Cifrado.texto(c, q.getBlob(8));
                p.folio = q.getString(9);
                p.temporal = q.getLong(10);
                p.capturado = q.getLong(11);
                p.estado = q.getString(12);
                p.error = Cifrado.texto(c, q.getBlob(13));
                p.choque = q.getInt(14) == 1;
                p.intentos = q.getInt(15);
                p.foto = q.getString(16);
                p.recurso = q.getString(17);
                p.registro = q.getLong(18);
                l.add(p);
            }
        }
        return l;
    }

    /** {por subir, por corregir} */
    synchronized int[] cuenta(int usuario) {
        int[] n = new int[2];
        try (Cursor q = getReadableDatabase().rawQuery("SELECT estado = 'error', COUNT(*) FROM pendientes WHERE usuario = ? AND estado <> 'subido' GROUP BY estado = 'error'",
                new String[]{String.valueOf(usuario)})) {
            while (q.moveToNext()) n[q.getInt(0)] = q.getInt(1);
        }
        return n;
    }

    synchronized int deOtros(int usuario) {
        try (Cursor q = getReadableDatabase().rawQuery("SELECT COUNT(*) FROM pendientes WHERE usuario <> ? AND estado <> 'subido'", new String[]{String.valueOf(usuario)})) {
            return q.moveToFirst() ? q.getInt(0) : 0;
        }
    }

    synchronized void marcar(long n, String estado, String error, boolean choque, int intentos, String base) {
        ContentValues v = new ContentValues();
        v.put("estado", estado);
        v.put("error", Cifrado.texto(c, error));
        v.put("choque", choque ? 1 : 0);
        v.put("intentos", intentos);
        if (base != null) v.put("base", Cifrado.texto(c, base));
        getWritableDatabase().update("pendientes", v, "n = ?", new String[]{String.valueOf(n)});
    }

    /** Corregido por el usuario: vuelve a la cola con la misma clave (el servidor no llegó a guardarlo). */
    synchronized void corregir(Pendiente p) {
        ContentValues v = new ContentValues();
        v.put("cuerpo", Cifrado.texto(c, p.cuerpo.toString()));
        v.put("base", Cifrado.texto(c, p.base));
        v.put("estado", PENDIENTE);
        v.putNull("error");
        v.put("choque", 0);
        v.put("intentos", 0);
        getWritableDatabase().update("pendientes", v, "n = ?", new String[]{String.valueOf(p.n)});
        rehacer(p.usuario);
    }

    /** Ya subió: se anota a qué número real corresponde lo que tenía número provisional. */
    synchronized void subido(Pendiente p, Map<Long, Long> reales, List<String> avisos) {
        SQLiteDatabase d = getWritableDatabase();
        d.beginTransaction();
        try {
            for (Map.Entry<Long, Long> e : reales.entrySet()) {
                d.execSQL("INSERT OR REPLACE INTO mapa (temporal, real) VALUES (?, ?)", new Object[]{e.getKey(), e.getValue()});
            }
            ContentValues v = new ContentValues();
            v.put("estado", SUBIDO);
            d.update("pendientes", v, "n = ?", new String[]{String.valueOf(p.n)});
            for (String s : avisos) {
                d.execSQL("INSERT INTO avisos (usuario, texto, hora) VALUES (?, ?, ?)", new Object[]{p.usuario, Cifrado.texto(c, s), ahora()});
            }
            d.setTransactionSuccessful();
        } finally {
            d.endTransaction();
        }
    }

    /** Los que dependen de este (por ejemplo, el abono de una orden que no ha subido). */
    List<Pendiente> dependientes(Pendiente p) {
        List<Pendiente> l = new ArrayList<>();
        if (p.temporal == 0) return l;
        for (Pendiente q : pendientes(p.usuario)) {
            if (q.n == p.n) continue;
            for (long t : Captura.provisionales(q)) if (t <= p.temporal && t > p.temporal - 100) {
                l.add(q);
                break;
            }
        }
        return l;
    }

    synchronized void descartar(Pendiente p) {
        List<Pendiente> todos = dependientes(p);
        todos.add(p);
        for (Pendiente q : todos) {
            getWritableDatabase().delete("pendientes", "n = ?", new String[]{String.valueOf(q.n)});
            borrarFoto(q.foto);
        }
        rehacer(p.usuario);
    }

    /** Números provisionales: negativos y de cien en cien (la orden, su cliente, su equipo y los demás teléfonos). */
    synchronized long provisional() {
        long t = numero("provisional") + 1;
        meta("provisional", String.valueOf(t));
        return -t * 100;
    }

    /** SC-K7-0001: dos letras de esta tablet y el consecutivo, para que no se repita entre tablets. */
    synchronized String folio() {
        String letras = meta("tablet");
        if (letras == null) {
            String abc = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
            java.security.SecureRandom r = new java.security.SecureRandom();
            letras = "" + abc.charAt(r.nextInt(24)) + abc.charAt(r.nextInt(abc.length()));
            meta("tablet", letras);
        }
        long f = numero("folio") + 1;
        meta("folio", String.valueOf(f));
        return String.format(Locale.US, "SC-%s-%04d", letras, f);
    }

    synchronized Long real(long temporal) {
        try (Cursor q = getReadableDatabase().rawQuery("SELECT real FROM mapa WHERE temporal = ?", new String[]{String.valueOf(temporal)})) {
            return q.moveToFirst() ? q.getLong(0) : null;
        }
    }

    // ------------------------------------------------------------------ fotos por subir

    private File carpetaFotos() {
        File f = new File(c.getFilesDir(), "por-subir");
        f.mkdirs();
        return f;
    }

    String guardarFoto(String clave, byte[] jpeg) throws Exception {
        try (FileOutputStream s = new FileOutputStream(new File(carpetaFotos(), clave))) {
            s.write(Cifrado.cifrar(c, jpeg));
            s.getFD().sync();
        }
        return clave;
    }

    byte[] foto(String nombre) throws Exception {
        File f = new File(carpetaFotos(), nombre);
        byte[] b = new byte[(int) f.length()];
        try (java.io.DataInputStream s = new java.io.DataInputStream(new FileInputStream(f))) {
            s.readFully(b);
        }
        return Cifrado.descifrar(c, b);
    }

    void borrarFoto(String nombre) {
        if (nombre != null) new File(carpetaFotos(), nombre).delete();
    }

    /** Borra las que ya subieron (ningún cambio pendiente, de ningún usuario, las usa). */
    private void limpiarFotos() {
        java.util.Set<String> usadas = new java.util.HashSet<>();
        try (Cursor q = getReadableDatabase().rawQuery("SELECT foto FROM pendientes WHERE foto IS NOT NULL", null)) {
            while (q.moveToNext()) usadas.add(q.getString(0));
        }
        File[] fs = carpetaFotos().listFiles();
        long hace = System.currentTimeMillis() - 600000;   // una recién tomada puede estar a punto de entrar a la cola
        if (fs != null) for (File f : fs) if (!usadas.contains(f.getName()) && f.lastModified() < hace) f.delete();
    }

    // ------------------------------------------------------------------ avisos

    /** Pares {número, texto}. */
    synchronized List<Object[]> avisos(int usuario) {
        List<Object[]> l = new ArrayList<>();
        try (Cursor q = getReadableDatabase().rawQuery("SELECT n, texto FROM avisos WHERE usuario = ? ORDER BY n DESC", new String[]{String.valueOf(usuario)})) {
            while (q.moveToNext()) l.add(new Object[]{q.getLong(0), Cifrado.texto(c, q.getBlob(1))});
        }
        return l;
    }

    synchronized void avisoVisto(long n) {
        getWritableDatabase().delete("avisos", "n = ?", new String[]{String.valueOf(n)});
    }

    // ------------------------------------------------------------------ borrar

    /** Tira la copia de los datos. Los cambios sin subir y sus fotos se quedan. */
    synchronized void borrarCopia() {
        Modelos.olvidar();
        SQLiteDatabase d = getWritableDatabase();
        d.execSQL("DELETE FROM registros");
        d.execSQL("DELETE FROM originales");
        d.execSQL("DELETE FROM respuestas");
        d.execSQL("DELETE FROM meta WHERE k LIKE 'desde:%' OR k LIKE 'pagina:%' OR k LIKE 'hora:%' OR k IN ('dueno', 'completa', 'actualizada', 'pantallas')");
        indices.clear();
        try {
            d.execSQL("VACUUM");   // que no quede nada en el archivo
        } catch (Exception ignorado) {
            // se compacta la próxima vez
        }
    }

    synchronized void borrarPendientes(int usuario) {
        for (Pendiente p : pendientes(usuario)) borrarFoto(p.foto);
        getWritableDatabase().delete("pendientes", "usuario = ?", new String[]{String.valueOf(usuario)});
        getWritableDatabase().delete("avisos", "usuario = ?", new String[]{String.valueOf(usuario)});
    }

    // ------------------------------------------------------------------ utilidades

    static JSONObject objeto(String s) {
        try {
            return s == null ? new JSONObject() : new JSONObject(s);
        } catch (JSONException e) {
            return new JSONObject();
        }
    }

    /** Minúsculas y sin acentos, para buscar. */
    static String plano(String s) {
        return s == null ? "" : Normalizer.normalize(s, Normalizer.Form.NFD).replaceAll("\\p{M}", "").toLowerCase(Locale.ROOT).trim();
    }
}
