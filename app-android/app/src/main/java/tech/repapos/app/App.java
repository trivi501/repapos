package tech.repapos.app;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.content.pm.ResolveInfo;
import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.graphics.Matrix;
import android.media.ExifInterface;
import android.net.Uri;
import android.os.Bundle;
import android.provider.MediaStore;
import android.text.TextUtils;
import android.view.Gravity;
import android.view.View;
import android.view.inputmethod.InputMethodManager;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.File;
import java.io.InputStream;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.List;
import java.util.Locale;
import java.util.function.Consumer;

/**
 * RepaPOS nativo: la actividad principal. Muestra una pantalla a la vez (Inicio, Reparaciones, Clientes…)
 * con la barra de arriba y el menú. Los módulos que aún no son nativos se abren en la vista web (MainActivity)
 * con la misma sesión.
 */
public class App extends Activity {

    private static final int RC_CAMARA = 21;
    private static final int RC_GALERIA = 22;
    private static final int RC_PERMISO = 23;

    private final List<Pantalla> pila = new ArrayList<>();

    private LinearLayout barra;
    private TextView botonIzq, tituloBarra, botonDer;
    private FrameLayout contenido;
    private ProgressBar progreso;
    private FrameLayout menu;
    private int pendientes;
    private TextView conexion;
    private int vueltaVista;
    private android.net.ConnectivityManager.NetworkCallback red;

    /** La actividad abierta (para mandarla a la entrada si el servidor cierra la sesión). */
    static App viva;

    private Runnable alTenerCamara;
    private Consumer<List<byte[]>> alTenerFotos;
    private File fotoArchivo;

    /** Módulos que siguen en la web: nombre, ruta y permiso (null = todos). */
    private static final String[][] WEB = {
            {"🤖  Autocontestador", "/autocontestador", "inventario.ver"},
    };

    // ------------------------------------------------------------------ ciclo de vida

    @Override
    protected void onCreate(Bundle guardado) {
        super.onCreate(guardado);
        viva = this;

        FrameLayout raiz = new FrameLayout(this);
        raiz.setBackgroundColor(Ui.FONDO);

        LinearLayout columna = Ui.vertical(this);
        barra = Ui.horizontal(this);
        barra.setBackgroundColor(Ui.OSCURO);
        botonIzq = botonBarra("☰", v -> izquierda());
        tituloBarra = Ui.texto(this, "RepaPOS", 19, Ui.BLANCO, true);
        tituloBarra.setSingleLine(true);
        tituloBarra.setEllipsize(TextUtils.TruncateAt.END);
        botonDer = botonBarra("", v -> {
            Pantalla p = arriba();
            if (p != null) p.alAccion();
        });
        botonDer.setTextColor(Ui.NARANJA);
        botonDer.setTextSize(17);
        barra.addView(botonIzq, Ui.lp(Ui.dp(this, 56), Ui.MW));
        barra.addView(tituloBarra, new LinearLayout.LayoutParams(0, Ui.WC, 1));
        barra.addView(botonDer, Ui.lp(Ui.WC, Ui.MW));
        columna.addView(barra, Ui.lp(Ui.MW, Ui.dp(this, 56)));

        // sin conexión, cambios por subir o por corregir: siempre a la vista mientras haya algo que decir
        conexion = Ui.texto(this, "", 14, Ui.BLANCO, true);
        conexion.setPadding(Ui.dp(this, 16), Ui.dp(this, 9), Ui.dp(this, 16), Ui.dp(this, 9));
        conexion.setVisibility(View.GONE);
        conexion.setOnClickListener(v -> {
            if (Sesion.activa(this) && !(arriba() instanceof PPorSubir)) abrir(new PPorSubir());
        });
        columna.addView(conexion, Ui.lp(Ui.MW, Ui.WC));

        contenido = new FrameLayout(this);
        columna.addView(contenido, new LinearLayout.LayoutParams(Ui.MW, 0, 1));
        raiz.addView(columna);

        // barra de "cargando" encima del contenido (no ocupa lugar cuando no hay nada cargando)
        progreso = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        progreso.setIndeterminate(true);
        progreso.setVisibility(View.INVISIBLE);
        FrameLayout.LayoutParams lpProgreso = new FrameLayout.LayoutParams(FrameLayout.LayoutParams.MATCH_PARENT, Ui.dp(this, 6), Gravity.TOP);
        raiz.addView(progreso, lpProgreso);

        menu = new FrameLayout(this);
        menu.setVisibility(View.GONE);
        raiz.addView(menu);

        setContentView(raiz);
        ajustarAncho();

        if (Sesion.activa(this)) inicio();
        else irLogin();
    }

    @Override
    protected void onStart() {
        super.onStart();
        Sincro.abrir(this, this::cambioConexion);
        if (arriba() instanceof PInicio) ((PInicio) arriba()).pintarVersion();   // al regresar a la app también pregunta
        if (red == null) {
            red = new android.net.ConnectivityManager.NetworkCallback() {
                @Override
                public void onAvailable(android.net.Network n) {
                    if (Sincro.fuera()) Sincro.ya();
                }

                @Override
                public void onLost(android.net.Network n) {
                    Sincro.sinRed();
                    Sincro.ya();
                }
            };
            try {
                getSystemService(android.net.ConnectivityManager.class).registerDefaultNetworkCallback(red);
            } catch (RuntimeException e) {
                red = null;   // sin el aviso del sistema, se revisa cada 15 segundos
            }
        }
    }

    @Override
    protected void onStop() {
        super.onStop();
        Escaner.cerrar();
        Sincro.ocultar();
        if (red != null) getSystemService(android.net.ConnectivityManager.class).unregisterNetworkCallback(red);
        red = null;
    }

    @Override
    protected void onDestroy() {
        if (viva == this) viva = null;
        super.onDestroy();
    }

    /** Se fue o volvió el internet, o subió algo. */
    private void cambioConexion() {
        if (isFinishing() || isDestroyed()) return;
        pintarConexion();
        Pantalla p = arriba();
        if (p instanceof PPorSubir) ((PPorSubir) p).pintar();
        else if (p != null && vueltaVista != Sincro.vuelta) p.alVolver();   // lo que se ve ya tiene su folio definitivo
        vueltaVista = Sincro.vuelta;
    }

    void pintarConexion() {
        if (!Sesion.activa(this)) {
            conexion.setVisibility(View.GONE);
            return;
        }
        long[] n = Sincro.estado;
        long avisos = n[2];
        List<String> l = new ArrayList<>();
        int color = Ui.AZUL;
        if (Sincro.fuera()) {
            color = 0xFFB45309;
            String hora = cuando(n[3]);
            l.add("📴 Sin conexión" + (hora.isEmpty() ? " · aún no hay copia en la tablet" : " · datos de " + hora));
        } else if (Sincro.haciendo != null) {
            l.add("🔄 " + Sincro.haciendo);
        }
        if (n[0] > 0) l.add(n[0] == 1 ? "1 cambio por subir" : n[0] + " cambios por subir");
        if (n[1] > 0) {
            color = Ui.ROJO;
            l.add("⚠ " + n[1] + " por corregir");
        }
        if (avisos > 0) l.add("ℹ " + avisos + " para revisar");
        if (Sincro.detenido != null && n[0] > 0) l.add(Sincro.detenido);
        conexion.setVisibility(l.isEmpty() ? View.GONE : View.VISIBLE);
        if (l.isEmpty()) return;
        conexion.setText(TextUtils.join("  ·  ", l) + "  ›");
        conexion.setBackgroundColor(color);
    }

    /** "hoy 14:30" o "21/12/2026 14:30"; vacío si nunca. */
    static String cuando(long ms) {
        if (ms <= 0) return "";
        SimpleDateFormat dia = new SimpleDateFormat("dd/MM/yyyy", Locale.US), hora = new SimpleDateFormat("HH:mm", Locale.US);
        Date d = new Date(ms);
        return (dia.format(d).equals(dia.format(new Date())) ? "hoy" : dia.format(d)) + " " + hora.format(d);
    }

    @Override
    @SuppressWarnings("deprecation")
    public void onBackPressed() {
        if (menu.getVisibility() == View.VISIBLE) {
            cerrarMenu();
            return;
        }
        Pantalla p = arriba();
        if (p != null && p.alAtras()) return;
        if (pila.size() > 1) cerrar();
        else moveTaskToBack(true);   // no cierra la app: al volver sigue donde estaba
    }


    @Override
    public void onConfigurationChanged(android.content.res.Configuration nueva) {
        super.onConfigurationChanged(nueva);
        ajustarAncho();
        if (menu.getVisibility() == View.VISIBLE) abrirMenu();   // el panel se vuelve a medir
    }

    /** En tablets y en horizontal el contenido no pasa de 820 dp de ancho: queda centrado y se lee mejor. */
    private void ajustarAncho() {
        int ancho = getResources().getDisplayMetrics().widthPixels;
        int maximo = Ui.dp(this, 820);
        int margen = ancho > maximo ? (ancho - maximo) / 2 : 0;
        contenido.setPadding(margen, 0, margen, 0);
    }
    // ------------------------------------------------------------------ navegación

    Pantalla arriba() {
        return pila.isEmpty() ? null : pila.get(pila.size() - 1);
    }

    /** Pone una pantalla encima de la actual. */
    void abrir(Pantalla p) {
        if (Sincro.fuera() && p.soloConInternet()) {
            sinInternet();
            return;
        }
        Pantalla antes = arriba();
        if (antes != null) antes.ocultar();
        p.app = this;
        p.vista = p.crear();
        pila.add(p);
        mostrar(p);
    }

    /** Cambia la pantalla actual por otra (por ejemplo: al guardar una orden nueva se abre su ficha). */
    void reemplazar(Pantalla p) {
        if (!pila.isEmpty()) pila.remove(pila.size() - 1);
        p.app = this;
        p.vista = p.crear();
        pila.add(p);
        mostrar(p);
    }

    /** Cierra la pantalla actual y regresa a la anterior (que se recarga). */
    void cerrar() {
        ocultarTeclado();
        if (pila.size() <= 1) return;
        pila.remove(pila.size() - 1);
        Pantalla p = arriba();
        mostrar(p);
        if (p.volvio()) p.alVolver();
    }

    void inicio() {
        pila.clear();
        abrir(new PInicio());
    }

    void irLogin() {
        pila.clear();
        abrir(new PLogin());
        pintarConexion();
    }

    private void mostrar(Pantalla p) {
        ocultarTeclado();
        contenido.removeAllViews();
        contenido.addView(p.vista);
        barra.setVisibility(p.conBarra() ? View.VISIBLE : View.GONE);
        FrameLayout.LayoutParams lpProgreso = (FrameLayout.LayoutParams) progreso.getLayoutParams();
        lpProgreso.topMargin = p.conBarra() ? Ui.dp(this, 53) : 0;
        progreso.setLayoutParams(lpProgreso);
        tituloBarra.setText(p.titulo());
        botonIzq.setText(pila.size() > 1 ? "←" : "☰");
        String accion = p.accion();
        botonDer.setText(accion == null ? "" : accion);
        botonDer.setVisibility(accion == null ? View.GONE : View.VISIBLE);
    }

    /** Vuelve a leer el título y el botón de la barra (cuando cambian después de cargar). */
    void refrescarBarra() {
        Pantalla p = arriba();
        if (p != null) mostrar(p);
    }

    private void izquierda() {
        if (pila.size() > 1) onBackPressed();
        else abrirMenu();
    }

    /** Un módulo que aún no es nativo: se abre en la vista web con la misma sesión. */
    void abrirWeb(String ruta) {
        if (Sincro.fuera()) {
            sinInternet();
            return;
        }
        startActivity(new Intent(this, MainActivity.class).putExtra(MainActivity.RUTA, ruta));
    }

    void sinInternet() {
        new AlertDialog.Builder(this).setTitle("Sin conexión").setMessage("Esta parte solo funciona con internet.")
                .setPositiveButton("Entendido", null).show();
    }

    // ------------------------------------------------------------------ menú

    void abrirMenu() {
        ocultarTeclado();
        menu.removeAllViews();
        menu.setBackgroundColor(0x88000000);
        menu.setOnClickListener(v -> cerrarMenu());

        LinearLayout panel = Ui.vertical(this);
        panel.setBackgroundColor(Ui.BLANCO);
        panel.setClickable(true);

        JSONObject u = Sesion.usuario(this);
        JSONObject taller = u.optJSONObject("taller");
        LinearLayout cabeza = Ui.vertical(this);
        cabeza.setBackgroundColor(Ui.OSCURO);
        int p = Ui.dp(this, 18);
        cabeza.setPadding(p, p * 2, p, p);
        cabeza.addView(Ui.texto(this, taller != null ? Ui.s(taller, "nombre") : "RepaPOS", 20, Ui.NARANJA, true));
        cabeza.addView(Ui.texto(this, Ui.s(u, "name"), 15, Ui.BLANCO, false));
        cabeza.addView(Ui.texto(this, Ui.s(u, Ui.s(u, "email").isEmpty() ? "usuario" : "email"), 13, 0xFF9CA3AF, false));
        panel.addView(cabeza);

        LinearLayout lista = Ui.vertical(this);
        lista.setPadding(0, Ui.dp(this, 6), 0, Ui.dp(this, 24));
        lista.addView(itemMenu("🏠  Inicio", v -> {
            cerrarMenu();
            inicio();
        }));
        if (Sesion.puede(this, "ordenes.ver")) lista.addView(itemMenu("🔧  Reparaciones", v -> {
            cerrarMenu();
            inicio();
            abrir(new PReparaciones(null, 0));
        }));
        if (Sesion.puede(this, "ordenes.crear")) lista.addView(itemMenu("➕  Nueva reparación", v -> {
            cerrarMenu();
            inicio();
            abrir(new PNuevaReparacion(null));
        }));
        if (Sesion.puede(this, "clientes.ver")) lista.addView(itemMenu("👥  Clientes", v -> {
            cerrarMenu();
            inicio();
            abrir(new PClientes());
        }));
        if (Sesion.puede(this, "ventas.crear")) lista.addView(itemMenu("🛒  Nueva venta", v -> {
            cerrarMenu();
            inicio();
            abrir(new PNuevaVenta());
        }));
        if (Sesion.puede(this, "ventas.ver")) lista.addView(itemMenu("🧾  Ventas", v -> {
            cerrarMenu();
            inicio();
            abrir(new PVentas());
        }));
        if (Sesion.puede(this, "inventario.ver")) lista.addView(itemMenu("📦  Inventario", v -> {
            cerrarMenu();
            inicio();
            abrir(new PInventario());
        }));
        if (Sesion.puede(this, "equipos.ver")) lista.addView(itemMenu("📱  Equipos", v -> {
            cerrarMenu();
            inicio();
            abrir(new PEquipos());
        }));
        // fase 3: caja, locatarios y consolas
        menuNativo(lista, "💵  Corte y caja", "cortes.ver", PCorte::new);
        menuNativo(lista, "💸  Salidas", "salidas.ver", PSalidas::new);
        menuNativo(lista, "☎  Teléfonos (locatarios)", "telefonos.ver", PTelefonos::new);
        menuNativo(lista, "📊  Resumen de locatarios", "resumen.ver", PResumen::new);
        menuNativo(lista, "📒  Saldos a favor", "saldos.ver", PSaldos::new);
        menuNativo(lista, "🎮  Consolas", "consolas.ver", PConsolas::new);
        // fase 4: ajustes y perfil (cualquiera los abre; adentro cada sección pide su permiso)
        lista.addView(itemMenu("⚙  Ajustes", v -> {
            cerrarMenu();
            inicio();
            abrir(new PAjustes());
        }));
        lista.addView(itemMenu("👤  Mi perfil", v -> {
            cerrarMenu();
            inicio();
            abrir(new PPerfil());
        }));

        lista.addView(itemMenu("🔄  Copia y cambios por subir", v -> {
            cerrarMenu();
            inicio();
            abrir(new PPorSubir());
        }));
        lista.addView(itemMenu("⬇  Buscar actualización", v -> {
            cerrarMenu();
            NuevaVersion.buscar(this);
        }));

        JSONArray sucursales = u.optJSONArray("sucursales");
        if (sucursales != null && sucursales.length() > 1) {
            lista.addView(Ui.titulo(this, "  Sucursal"));
            String actual = "";
            int elegida = Sesion.sucursal(this) > 0 ? Sesion.sucursal(this) : u.optInt("sucursal_id");
            for (int i = 0; i < sucursales.length(); i++) {
                JSONObject s = sucursales.optJSONObject(i);
                if (s != null && s.optInt("id") == elegida) actual = Ui.s(s, "nombre");
            }
            lista.addView(itemMenu("🏪  " + (actual.isEmpty() ? "Elegir sucursal" : actual) + "  ›", v -> elegirSucursal(sucursales)));
        }

        lista.addView(Ui.titulo(this, "  Más módulos (vista web)"));
        for (String[] m : WEB) {
            if (m[2] != null && !Sesion.puede(this, m[2])) continue;
            lista.addView(itemMenu(m[0], v -> {
                cerrarMenu();
                abrirWeb(m[1]);
            }));
        }
        lista.addView(itemMenu("🌐  RepaPOS completo (web)", v -> {
            cerrarMenu();
            abrirWeb("/dashboard");
        }));
        lista.addView(Ui.titulo(this, " "));
        lista.addView(itemMenu("🚪  Cerrar sesión", v -> {
            cerrarMenu();
            cerrarSesion();
        }));
        TextView version = Ui.texto(this, "RepaPOS para Android " + version(), 12, Ui.SUAVE, false);
        version.setPadding(Ui.dp(this, 20), Ui.dp(this, 12), 0, 0);
        lista.addView(version);

        ScrollView sv = new ScrollView(this);
        sv.addView(lista);
        panel.addView(sv, new LinearLayout.LayoutParams(Ui.MW, 0, 1));

        int ancho = Math.min(Ui.dp(this, 320), (int) (getResources().getDisplayMetrics().widthPixels * 0.85));
        menu.addView(panel, new FrameLayout.LayoutParams(ancho, FrameLayout.LayoutParams.MATCH_PARENT, Gravity.START));
        menu.setVisibility(View.VISIBLE);
        panel.setTranslationX(-ancho);
        panel.animate().translationX(0).setDuration(180).start();
    }

    void cerrarMenu() {
        menu.setVisibility(View.GONE);
        menu.removeAllViews();
    }

    /** Un módulo nativo del menú, si el usuario tiene el permiso. */
    private void menuNativo(LinearLayout lista, String texto, String permiso, java.util.function.Supplier<Pantalla> pantalla) {
        if (!Sesion.puede(this, permiso)) return;
        lista.addView(itemMenu(texto, v -> {
            cerrarMenu();
            inicio();
            abrir(pantalla.get());
        }));
    }

    private TextView itemMenu(String texto, View.OnClickListener clic) {
        TextView t = Ui.texto(this, texto, 16, Ui.TEXTO, false);
        t.setGravity(Gravity.CENTER_VERTICAL);
        t.setMinHeight(Ui.dp(this, 50));
        t.setPadding(Ui.dp(this, 20), 0, Ui.dp(this, 16), 0);
        t.setBackground(Ui.tocable(this, Ui.BLANCO, 0, 0));
        t.setOnClickListener(clic);
        return t;
    }

    private void elegirSucursal(JSONArray sucursales) {
        if (Sincro.fuera()) {
            aviso("La copia de la tablet es de esta sucursal. Para cambiar hace falta internet.");
            return;
        }
        String[] nombres = new String[sucursales.length()];
        for (int i = 0; i < nombres.length; i++) nombres[i] = Ui.s(sucursales.optJSONObject(i), "nombre");
        new AlertDialog.Builder(this).setTitle("Sucursal").setItems(nombres, (d, i) -> {
            Sesion.sucursal(this, sucursales.optJSONObject(i).optInt("id"));
            cerrarMenu();
            Sincro.ya();
            aviso("Ahora ves la sucursal " + nombres[i] + ".");
            inicio();
        }).show();
    }

    private void cerrarSesion() {
        int[] n = Copia.de(this).cuenta(Sesion.usuarioId(this));
        int faltan = n[0] + n[1];
        int apartadas = Apartadas.cuantas(this, Sesion.usuarioId(this));
        String tambien = apartadas == 0 ? "" : apartadas == 1 ? "\n\nTambién se borra 1 venta abierta que no se ha cobrado."
                : "\n\nTambién se borran " + apartadas + " ventas abiertas que no se han cobrado.";
        if (faltan == 0) {
            confirmar("Cerrar sesión", "¿Salir de RepaPOS en este aparato? Se borra la copia que guarda para trabajar sin internet." + tambien, "Salir", this::salir);
            return;
        }
        String cuantos = faltan == 1 ? "1 cambio que todavía no sube" : faltan + " cambios que todavía no suben";
        new AlertDialog.Builder(this)
                .setTitle("Hay cambios sin subir")
                .setMessage("Tienes " + cuantos + ". Si sales ahora se pierden.")
                .setPositiveButton("Subirlos primero", (d, i) -> {
                    Sincro.ya();
                    abrir(new PPorSubir());
                })
                .setNeutralButton("Perderlos y salir", (d, i) -> confirmar("¿Seguro?", "Se van a borrar " + cuantos
                        + ". No se pueden recuperar." + tambien, "Sí, perderlos", () -> {
                    Copia.de(this).borrarPendientes(Sesion.usuarioId(this));
                    salir();
                }))
                .setNegativeButton("Cancelar", null)
                .show();
    }

    private void salir() {
        Api.post(this, "logout", new JSONObject(), r -> {
        }, (m, c) -> {
        });
        Apartadas.borrar(this, Sesion.usuarioId(this));
        Sesion.cerrar(this);
        Copia.de(this).borrarCopia();
        android.webkit.CookieManager.getInstance().removeAllCookies(null);
        android.webkit.WebStorage.getInstance().deleteAllData();
        irLogin();
    }

    // ------------------------------------------------------------------ fotos

    /** Pide fotos (cámara o galería) y las entrega ya reducidas a JPEG de máximo 1600 px. */
    void pedirFotos(Consumer<List<byte[]>> listo) {
        alTenerFotos = listo;
        new AlertDialog.Builder(this)
                .setTitle("Agregar foto")
                .setItems(new String[]{"📷  Tomar foto con la cámara", "🖼  Elegir de la galería"}, (d, i) -> {
                    if (i == 0) conCamara(this::tomarFoto);
                    else {
                        Intent g = new Intent(Intent.ACTION_GET_CONTENT).setType("image/*").addCategory(Intent.CATEGORY_OPENABLE);
                        g.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, true);
                        lanzar(g, RC_GALERIA);
                    }
                })
                .show();
    }

    /**
     * Con el permiso de la cámara, hace lo que se pidió; si falta, primero lo pide. Las fotos también lo necesitan:
     * desde que la app declara CAMERA (por el lector de códigos), Android no abre la app de cámara sin él.
     */
    void conCamara(Runnable hacer) {
        if (checkSelfPermission(android.Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) {
            hacer.run();
            return;
        }
        alTenerCamara = hacer;
        requestPermissions(new String[]{android.Manifest.permission.CAMERA}, RC_PERMISO);
    }

    @Override
    public void onRequestPermissionsResult(int codigo, String[] permisos, int[] dados) {
        super.onRequestPermissionsResult(codigo, permisos, dados);
        if (codigo != RC_PERMISO || dados.length == 0) return;
        Runnable hacer = alTenerCamara;
        alTenerCamara = null;
        if (dados[0] == PackageManager.PERMISSION_GRANTED) {
            if (hacer != null) hacer.run();
        } else {
            Sistema.sinCamara(this);
        }
    }

    private void tomarFoto() {
        String nombre = "foto-" + new SimpleDateFormat("yyyyMMdd-HHmmss", Locale.US).format(new Date()) + ".jpg";
        fotoArchivo = new File(Archivos.carpeta(this, Archivos.FOTOS), nombre);
        Uri uri = Archivos.uri(this, Archivos.FOTOS, nombre);
        Intent camara = new Intent(MediaStore.ACTION_IMAGE_CAPTURE);
        camara.putExtra(MediaStore.EXTRA_OUTPUT, uri);
        camara.setClipData(ClipData.newRawUri("", uri));
        camara.addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION | Intent.FLAG_GRANT_READ_URI_PERMISSION);
        for (ResolveInfo r : getPackageManager().queryIntentActivities(camara, PackageManager.MATCH_DEFAULT_ONLY)) {
            grantUriPermission(r.activityInfo.packageName, uri, Intent.FLAG_GRANT_WRITE_URI_PERMISSION | Intent.FLAG_GRANT_READ_URI_PERMISSION);
        }
        lanzar(camara, RC_CAMARA);
    }

    private void lanzar(Intent i, int codigo) {
        try {
            startActivityForResult(i, codigo);
        } catch (ActivityNotFoundException e) {
            aviso("No hay una app para eso en este teléfono.");
        }
    }

    @Override
    @SuppressWarnings("deprecation")
    protected void onActivityResult(int codigo, int resultado, Intent datos) {
        super.onActivityResult(codigo, resultado, datos);
        if (resultado != RESULT_OK || alTenerFotos == null) return;
        List<Uri> uris = new ArrayList<>();
        if (codigo == RC_CAMARA) {
            if (fotoArchivo != null && fotoArchivo.length() > 0) uris.add(Uri.fromFile(fotoArchivo));
        } else if (codigo == RC_GALERIA && datos != null) {
            ClipData clip = datos.getClipData();
            if (clip != null) for (int i = 0; i < clip.getItemCount(); i++) {
                Uri u = clip.getItemAt(i).getUri();
                if (u != null) uris.add(u);
            }
            if (uris.isEmpty() && datos.getData() != null) uris.add(datos.getData());
        }
        if (uris.isEmpty()) return;
        Consumer<List<byte[]>> listo = alTenerFotos;
        cargando(+1);
        new Thread(() -> {
            List<byte[]> fotos = new ArrayList<>();
            for (Uri u : uris) {
                byte[] b = reducir(u);
                if (b != null) fotos.add(b);
            }
            runOnUiThread(() -> {
                cargando(-1);
                if (fotos.isEmpty()) aviso("No se pudo leer la foto.");
                else listo.accept(fotos);
            });
        }).start();
    }

    /** JPEG de máximo 1600 px, girada según su EXIF (las fotos de cámara pesan varios MB). */
    private byte[] reducir(Uri u) {
        try {
            BitmapFactory.Options o = new BitmapFactory.Options();
            o.inJustDecodeBounds = true;
            try (InputStream in = abrir(u)) {
                BitmapFactory.decodeStream(in, null, o);
            }
            int lado = Math.max(o.outWidth, o.outHeight);
            if (lado <= 0) return null;
            int muestra = 1;
            while (lado / (muestra * 2) >= 1600) muestra *= 2;
            BitmapFactory.Options o2 = new BitmapFactory.Options();
            o2.inSampleSize = muestra;
            Bitmap b;
            try (InputStream in = abrir(u)) {
                b = BitmapFactory.decodeStream(in, null, o2);
            }
            if (b == null) return null;
            int giro = 0;
            try (InputStream in = abrir(u)) {
                int or = new ExifInterface(in).getAttributeInt(ExifInterface.TAG_ORIENTATION, ExifInterface.ORIENTATION_NORMAL);
                giro = or == ExifInterface.ORIENTATION_ROTATE_90 ? 90 : or == ExifInterface.ORIENTATION_ROTATE_180 ? 180 : or == ExifInterface.ORIENTATION_ROTATE_270 ? 270 : 0;
            } catch (Exception ignorado) {
                // sin EXIF
            }
            float escala = Math.min(1f, 1600f / Math.max(b.getWidth(), b.getHeight()));
            if (escala < 1f || giro != 0) {
                Matrix m = new Matrix();
                m.postScale(escala, escala);
                m.postRotate(giro);
                Bitmap r = Bitmap.createBitmap(b, 0, 0, b.getWidth(), b.getHeight(), m, true);
                if (r != b) b.recycle();
                b = r;
            }
            ByteArrayOutputStream s = new ByteArrayOutputStream();
            b.compress(Bitmap.CompressFormat.JPEG, 82, s);
            b.recycle();
            return s.toByteArray();
        } catch (Exception e) {
            return null;
        }
    }

    private InputStream abrir(Uri u) throws Exception {
        if ("file".equals(u.getScheme())) return new java.io.FileInputStream(new File(u.getPath()));
        return getContentResolver().openInputStream(u);
    }

    // ------------------------------------------------------------------ utilidades

    /** Barra de progreso arriba mientras haya peticiones en curso. */
    void cargando(int cambio) {
        pendientes = Math.max(0, pendientes + cambio);
        progreso.setVisibility(pendientes > 0 ? View.VISIBLE : View.INVISIBLE);
    }

    void aviso(String texto) {
        Sistema.aviso(this, texto);
    }

    void confirmar(String titulo, String mensaje, String si, Runnable alAceptar) {
        new AlertDialog.Builder(this).setTitle(titulo).setMessage(mensaje)
                .setPositiveButton(si, (d, i) -> alAceptar.run())
                .setNegativeButton("Cancelar", null).show();
    }

    String version() {
        try {
            return getPackageManager().getPackageInfo(getPackageName(), 0).versionName;
        } catch (PackageManager.NameNotFoundException e) {
            return "?";
        }
    }

    void ocultarTeclado() {
        View v = getCurrentFocus();
        if (v != null) ((InputMethodManager) getSystemService(INPUT_METHOD_SERVICE)).hideSoftInputFromWindow(v.getWindowToken(), 0);
    }

    private TextView botonBarra(String texto, View.OnClickListener clic) {
        TextView b = Ui.texto(this, texto, 22, Ui.BLANCO, true);
        b.setGravity(Gravity.CENTER);
        b.setPadding(Ui.dp(this, 14), 0, Ui.dp(this, 14), 0);
        b.setBackground(Ui.tocable(this, Ui.OSCURO, 0, 0));
        b.setOnClickListener(clic);
        return b;
    }
}
