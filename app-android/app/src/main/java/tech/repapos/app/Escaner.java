package tech.repapos.app;

import android.app.AlertDialog;
import android.app.Dialog;
import android.graphics.Matrix;
import android.graphics.SurfaceTexture;
import android.graphics.drawable.GradientDrawable;
import android.hardware.Camera;
import android.media.AudioManager;
import android.media.ToneGenerator;
import android.os.Handler;
import android.os.HandlerThread;
import android.os.Looper;
import android.os.SystemClock;
import android.view.Gravity;
import android.view.HapticFeedbackConstants;
import android.view.TextureView;
import android.view.View;
import android.view.Window;
import android.view.WindowManager;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.TextView;

import com.google.zxing.BarcodeFormat;
import com.google.zxing.BinaryBitmap;
import com.google.zxing.DecodeHintType;
import com.google.zxing.MultiFormatReader;
import com.google.zxing.PlanarYUVLuminanceSource;
import com.google.zxing.ReaderException;
import com.google.zxing.Result;
import com.google.zxing.common.HybridBinarizer;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.EnumMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * Lector de códigos de barras y QR con la cámara, a pantalla completa. Lee en el aparato (ZXing): no necesita internet
 * ni los servicios de Google. La cámara y la lectura van en su propio hilo.
 */
@SuppressWarnings("deprecation")   // android.hardware.Camera: sirve en todos los Android que usa la app y no pide librerías
final class Escaner extends Dialog implements TextureView.SurfaceTextureListener {

    /** Qué hacer con lo leído. Regresa el texto a mostrar para seguir leyendo, o null para cerrar. */
    interface Leido {
        String alLeer(String codigo);
    }

    /** Sin ver el mismo código este tiempo, volver a verlo cuenta como otra pieza. */
    private static final long OTRA_VEZ = 1200;
    private static Escaner abierto;

    private final App app;
    private final Leido leido;
    private final Handler pantalla = new Handler(Looper.getMainLooper());
    private final HandlerThread hilo = new HandlerThread("escaner");
    private final Handler trabajo;
    private TextureView vista;
    private View guia;
    private int rotacion;
    private android.widget.LinearLayout abajo;
    private TextView mensaje, luz;
    private boolean cerrado, prendida;

    // solo del hilo de trabajo
    private Camera camara;
    private int camaraId, cuadros;
    private int ancho, alto;
    private byte[] girada;
    private final MultiFormatReader lector = new MultiFormatReader();
    private String candidato = "", ultimo = "";
    private long vistoUltimo;
    // los pone la pantalla y los lee el hilo de trabajo
    private volatile int giro;
    private volatile int cuadroAncho = 640, cuadroAlto = 440;   // el cuadro de la pantalla, en pixeles de la foto

    private Escaner(App app, String titulo, Leido leido) {
        super(app, android.R.style.Theme_Black_NoTitleBar_Fullscreen);
        this.app = app;
        this.leido = leido;
        Map<DecodeHintType, Object> h = new EnumMap<>(DecodeHintType.class);
        h.put(DecodeHintType.POSSIBLE_FORMATS, Arrays.asList(BarcodeFormat.QR_CODE, BarcodeFormat.EAN_13, BarcodeFormat.EAN_8, BarcodeFormat.UPC_A,
                BarcodeFormat.UPC_E, BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.CODE_93, BarcodeFormat.ITF, BarcodeFormat.DATA_MATRIX));
        h.put(DecodeHintType.TRY_HARDER, Boolean.TRUE);
        lector.setHints(h);
        hilo.start();
        trabajo = new Handler(hilo.getLooper());
        armar(titulo);
    }

    /** Abre el lector; la primera vez Android pregunta por el permiso de la cámara. */
    static void abrir(App app, String titulo, Leido leido) {
        app.ocultarTeclado();
        app.conCamara(() -> {
            if (abierto != null || app.isFinishing()) return;
            abierto = new Escaner(app, titulo, leido);
            abierto.show();
        });
    }

    /** Al salir de la app se suelta la cámara. */
    static void cerrar() {
        if (abierto != null) abierto.dismiss();
    }

    /** El código como se compara: sin espacios ni mayúsculas. UPC de 12 dígitos y EAN de 13 con cero delante son el mismo. */
    static String clave(String codigo) {
        String c = codigo == null ? "" : codigo.trim().toLowerCase(Locale.ROOT);
        return c.matches("\\d{12}") ? "0" + c : c;
    }

    /** Lee un código para una casilla. "que" es lo que se espera: solo se usa en el texto de arriba. */
    static void paraCampo(App app, String que, EditText campo, int maximo) {
        abrir(app, que, c -> {
            if (c.length() > maximo) return "Ese código es muy largo para esta casilla.";
            campo.setText(c);
            campo.setSelection(campo.length());
            return null;
        });
    }

    /** IMEI de la caja, de la etiqueta o de la pantalla *#06#. Con "estricto" no acepta otra cosa (número de serie). */
    static void paraImei(App app, EditText campo, boolean estricto) {
        abrir(app, estricto ? "Escanea el IMEI" : "Escanea el IMEI o la serie", c -> {
            Matcher m = Pattern.compile("(?<!\\d)\\d{15}(?!\\d)").matcher(c);
            String v = m.find() ? m.group() : c;
            if (estricto && !v.matches("\\d{15}")) return "Eso no es un IMEI (son 15 números). Prueba con otro código de la caja.";
            if (v.length() > 50) return "Ese código no es un IMEI ni una serie.";
            campo.setText(v);
            campo.setSelection(campo.length());
            return null;
        });
    }

    // ------------------------------------------------------------------ buscar con lo leído

    /** QR del ticket → esa reparación. Código de barras → ese producto. IMEI → la reparación de ese equipo. */
    static void buscar(App app) {
        abrir(app, "Escanea un producto, un IMEI o el QR de un ticket", c -> {
            Matcher m = Pattern.compile("/orden/([A-Za-z0-9]{16,64})").matcher(c);
            if (m.find()) porTicket(app, m.group(1));
            else porProducto(app, c);
            return null;
        });
    }

    private static void porTicket(App app, String token) {
        if (!Sesion.puede(app, "ordenes.ver")) {
            app.aviso("No tienes permiso para ver reparaciones.");
            return;
        }
        if (Sincro.fuera()) {
            app.aviso("Sin internet no se abre con el QR. Búscalo por su folio.");
            return;
        }
        // la búsqueda normal acepta la clave del QR; la página pública no se usa porque cuenta como visita del cliente
        Api.get(app, Api.ruta("ordenes", "q", token), r -> {
            JSONArray l = ((JSONObject) r).optJSONArray("data");
            if (l != null && l.length() > 0) app.abrir(new PReparacion(l.getJSONObject(0).optLong("id")));
            else app.aviso("Ese ticket no es de este taller o sucursal.");
        });
    }

    private static void porProducto(App app, String codigo) {
        if (!Sesion.puede(app, "inventario.ver")) {
            porImei(app, codigo);
            return;
        }
        Api.get(app, "inventario", r -> {
            JSONArray l = ((JSONObject) r).optJSONArray("productos");
            List<JSONObject> son = new ArrayList<>();
            for (int i = 0; l != null && i < l.length(); i++) {
                JSONObject p = l.getJSONObject(i);
                if (!Ui.s(p, "codigo").isEmpty() && clave(Ui.s(p, "codigo")).equals(clave(codigo))) son.add(p);
            }
            if (son.isEmpty()) {
                porImei(app, codigo);
                return;
            }
            if (son.size() == 1) {
                app.abrir(new PProducto(son.get(0).optLong("id")));
                return;
            }
            String[] nombres = new String[son.size()];
            for (int i = 0; i < nombres.length; i++) nombres[i] = Ui.s(son.get(i), "nombre");
            new AlertDialog.Builder(app).setTitle(nombres.length + " productos con ese código")
                    .setItems(nombres, (d, i) -> app.abrir(new PProducto(son.get(i).optLong("id"))))
                    .setNegativeButton("Cancelar", null).show();
        });
    }

    private static void porImei(App app, String codigo) {
        if (!Sesion.puede(app, "ordenes.ver") || codigo.length() > 50) {
            nadie(app, codigo);
            return;
        }
        Api.get(app, Api.ruta("ordenes", "q", codigo, "por_pagina", 30), r -> {
            JSONArray l = ((JSONObject) r).optJSONArray("data");
            List<Long> son = new ArrayList<>();
            for (int i = 0; l != null && i < l.length(); i++) {
                JSONObject o = l.getJSONObject(i), e = o.optJSONObject("equipo");
                if (codigo.equalsIgnoreCase(Ui.s(o, "numero_orden")) || e != null && codigo.equalsIgnoreCase(Ui.s(e, "imei"))) son.add(o.optLong("id"));
            }
            if (son.isEmpty()) nadie(app, codigo);
            else if (son.size() == 1) app.abrir(new PReparacion(son.get(0)));
            else app.abrir(new PReparaciones("", 0).conBusqueda(codigo));   // el mismo equipo ha venido varias veces
        });
    }

    private static void nadie(App app, String codigo) {
        AlertDialog.Builder b = new AlertDialog.Builder(app).setTitle("No está registrado")
                .setMessage("Ningún producto ni equipo tiene este código:\n\n" + (codigo.length() > 200 ? codigo.substring(0, 200) + "…" : codigo))
                .setNegativeButton("Cerrar", null);
        if (Sesion.puede(app, "inventario.crear") && codigo.length() <= 60) {
            b.setPositiveButton("Dar de alta el producto", (d, i) -> app.abrir(new PProductoForm(null).conCodigo(codigo)));
        }
        b.show();
    }

    // ------------------------------------------------------------------ pantalla

    private void armar(String titulo) {
        FrameLayout f = new FrameLayout(app);
        f.setBackgroundColor(0xFF000000);
        vista = new TextureView(app);
        vista.setSurfaceTextureListener(this);
        f.addView(vista);

        guia = new View(app);
        GradientDrawable marco = new GradientDrawable();
        marco.setColor(0);
        marco.setCornerRadius(Ui.dp(app, 16));
        marco.setStroke(Ui.dp(app, 3), Ui.NARANJA);
        guia.setBackground(marco);
        f.addView(guia, new FrameLayout.LayoutParams(10, 10, Gravity.CENTER));

        int p = Ui.dp(app, 16);
        TextView t = Ui.texto(app, titulo, 17, Ui.BLANCO, true);
        t.setGravity(Gravity.CENTER);
        t.setBackgroundColor(0x99000000);
        t.setPadding(p, p, p, p);
        f.addView(t, new FrameLayout.LayoutParams(Ui.MW, Ui.WC, Gravity.TOP));

        abajo = Ui.vertical(app);
        abajo.setBackgroundColor(0x99000000);
        abajo.setPadding(p, p, p, p);
        mensaje = Ui.texto(app, "Pon el código dentro del cuadro.", 17, Ui.BLANCO, true);
        mensaje.setGravity(Gravity.CENTER);
        mensaje.setPadding(0, 0, 0, Ui.dp(app, 12));
        abajo.addView(mensaje);
        luz = Ui.boton(app, "💡 Luz", Ui.SECUNDARIO, v -> {
            prendida = !prendida;
            trabajo.post(() -> alumbrar(prendida));
        });
        luz.setVisibility(View.GONE);
        abajo.addView(Ui.filaBotones(app, luz, Ui.boton(app, "Cerrar", Ui.PRINCIPAL, v -> dismiss())));
        f.addView(abajo, new FrameLayout.LayoutParams(Ui.MW, Ui.WC, Gravity.BOTTOM));
        setContentView(f);
        Window w = getWindow();
        if (w != null) {
            w.setLayout(WindowManager.LayoutParams.MATCH_PARENT, WindowManager.LayoutParams.MATCH_PARENT);
            w.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
        }
        // que los botones no queden debajo de la barra del sistema
        f.setFitsSystemWindows(true);
        setOnDismissListener(d -> soltar());
    }

    private void soltar() {
        cerrado = true;
        if (abierto == this) abierto = null;
        pantalla.removeCallbacksAndMessages(null);
        trabajo.post(this::apagar);
        hilo.quitSafely();
    }

    @Override
    public void onSurfaceTextureAvailable(SurfaceTexture s, int w, int h) {
        trabajo.post(() -> encender(s));
    }

    @Override
    public void onSurfaceTextureSizeChanged(SurfaceTexture s, int w, int h) {
        acomodar();
    }

    @Override
    public boolean onSurfaceTextureDestroyed(SurfaceTexture s) {
        // la suelta el hilo de la cámara cuando ya no la usa; si ya terminó, aquí mismo
        return !trabajo.post(() -> {
            apagar();
            s.release();
        });
    }

    @Override
    public void onSurfaceTextureUpdated(SurfaceTexture s) {
        // de un lado acostado al otro la pantalla mide lo mismo y nadie avisa: se nota aquí
        if (rotacion != app.getWindowManager().getDefaultDisplay().getRotation()) acomodar();
    }

    /** Endereza la imagen, llena la pantalla sin deformarla y calcula qué parte de la foto cae dentro del cuadro. */
    private void acomodar() {
        int vw = vista.getWidth(), vh = vista.getHeight();
        if (cerrado || ancho == 0 || vw == 0 || vh == 0) return;
        rotacion = app.getWindowManager().getDefaultDisplay().getRotation();
        int r = rotacion * 90;   // Surface.ROTATION_* van de 0 a 3
        Camera.CameraInfo i = new Camera.CameraInfo();
        Camera.getCameraInfo(camaraId, i);
        boolean frente = i.facing == Camera.CameraInfo.CAMERA_FACING_FRONT;
        int g = frente ? (360 - (i.orientation + r) % 360) % 360 : (i.orientation - r + 360) % 360;
        giro = frente ? (i.orientation + r) % 360 : g;   // la vista de la cámara de enfrente sale en espejo; la foto no
        trabajo.post(() -> {
            try {
                if (camara != null) camara.setDisplayOrientation(g);
            } catch (RuntimeException ignorado) {
                // se cerró mientras tanto
            }
        });
        float iw = g % 180 == 0 ? ancho : alto, ih = g % 180 == 0 ? alto : ancho;
        float escala = Math.max(vw / iw, vh / ih);
        Matrix m = new Matrix();
        m.setScale(iw * escala / vw, ih * escala / vh, vw / 2f, vh / 2f);
        vista.setTransform(m);
        int cw = Math.min(Math.round(vw * 0.86f), Ui.dp(app, 460)), ch = Math.min(Math.round(cw * 0.68f), Math.round(vh * 0.5f));
        // en un teléfono acostado, que los botones de abajo no tapen el cuadro
        ch = Math.max(Math.min(ch, vh - 2 * abajo.getHeight() - Ui.dp(app, 12)), Ui.dp(app, 120));
        FrameLayout.LayoutParams lp = (FrameLayout.LayoutParams) guia.getLayoutParams();
        lp.width = cw;
        lp.height = ch;
        // al girar esto corre mientras Android acomoda la pantalla, y ahí ignora los cambios de tamaño: se pide después
        guia.post(guia::requestLayout);
        // un poco más que el cuadro, por si el código queda justo en la orilla
        cuadroAncho = Math.round(cw * 1.1f / escala);
        cuadroAlto = Math.round(ch * 1.1f / escala);
    }

    // ------------------------------------------------------------------ cámara (hilo de trabajo)

    private void encender(SurfaceTexture s) {
        if (cerrado || camara != null) return;
        try {
            int n = Camera.getNumberOfCameras();
            if (n == 0) throw new RuntimeException("sin cámara");
            camaraId = 0;
            for (int i = n - 1; i >= 0; i--) {
                Camera.CameraInfo x = new Camera.CameraInfo();
                Camera.getCameraInfo(i, x);
                if (x.facing == Camera.CameraInfo.CAMERA_FACING_BACK) camaraId = i;
            }
            camara = Camera.open(camaraId);
            Camera.Parameters p = camara.getParameters();
            Camera.Size mejor = null;
            for (Camera.Size t : p.getSupportedPreviewSizes()) {
                // cerca de 1280 x 720: suficiente para códigos chicos sin hacer lenta la lectura
                if (mejor == null || Math.abs(t.width * t.height - 921600) < Math.abs(mejor.width * mejor.height - 921600)) mejor = t;
            }
            p.setPreviewSize(mejor.width, mejor.height);
            p.setPreviewFormat(android.graphics.ImageFormat.NV21);
            List<String> focos = p.getSupportedFocusModes();
            if (focos.contains(Camera.Parameters.FOCUS_MODE_CONTINUOUS_PICTURE)) p.setFocusMode(Camera.Parameters.FOCUS_MODE_CONTINUOUS_PICTURE);
            else if (focos.contains(Camera.Parameters.FOCUS_MODE_CONTINUOUS_VIDEO)) p.setFocusMode(Camera.Parameters.FOCUS_MODE_CONTINUOUS_VIDEO);
            camara.setParameters(p);
            ancho = mejor.width;
            alto = mejor.height;
            camara.setErrorCallback((e, c) -> falla());
            camara.setPreviewTexture(s);
            byte[] cuadro = new byte[ancho * alto * 3 / 2];
            camara.addCallbackBuffer(cuadro);
            // un solo búfer: mientras se lee un cuadro no llegan más
            camara.setPreviewCallbackWithBuffer((datos, c) -> {
                leer(datos);
                if (camara != null) camara.addCallbackBuffer(datos);
            });
            camara.startPreview();
            boolean conLuz = p.getSupportedFlashModes() != null && p.getSupportedFlashModes().contains(Camera.Parameters.FLASH_MODE_TORCH);
            pantalla.post(() -> {
                luz.setVisibility(conLuz ? View.VISIBLE : View.GONE);
                acomodar();
            });
        } catch (Exception e) {
            apagar();
            falla();
        }
    }

    private void falla() {
        pantalla.post(() -> {
            if (!cerrado) mensaje.setText("No se pudo usar la cámara. Cierra otras apps que la estén usando y vuelve a intentar.");
        });
    }

    private void apagar() {
        if (camara == null) return;
        try {
            camara.setPreviewCallbackWithBuffer(null);
            camara.stopPreview();
        } catch (RuntimeException ignorado) {
            // ya estaba detenida
        }
        camara.release();
        camara = null;
    }

    private void alumbrar(boolean si) {
        if (camara == null) return;
        try {
            Camera.Parameters p = camara.getParameters();
            p.setFlashMode(si ? Camera.Parameters.FLASH_MODE_TORCH : Camera.Parameters.FLASH_MODE_OFF);
            camara.setParameters(p);
        } catch (RuntimeException ignorado) {
            // no todas dejan prenderla
        }
    }

    // ------------------------------------------------------------------ lectura (hilo de trabajo)

    private void leer(byte[] datos) {
        if (cerrado) return;
        // un cuadro derecho y otro de lado: las barras se leen a lo ancho y el código puede venir acostado
        Result r = descifrar(datos, (giro + (cuadros++ % 2 == 0 ? 0 : 90)) % 360);
        long ahora = SystemClock.elapsedRealtime();
        if (r == null) return;
        String c = r.getText() == null ? "" : r.getText().replaceAll("\\p{Cntrl}", "").trim();
        if (c.isEmpty()) return;
        if (c.equals(ultimo) && ahora - vistoUltimo < OTRA_VEZ) {
            vistoUltimo = ahora;   // sigue enfrente: no es otra pieza
            return;
        }
        boolean cuadrado = r.getBarcodeFormat() == BarcodeFormat.QR_CODE || r.getBarcodeFormat() == BarcodeFormat.DATA_MATRIX;
        if (!cuadrado && !c.equals(candidato)) {
            candidato = c;   // las barras se confirman con una segunda lectura igual
            return;
        }
        candidato = "";
        ultimo = c;
        vistoUltimo = ahora;
        pantalla.post(() -> entregar(c));
    }

    private void entregar(String c) {
        if (cerrado) return;
        vista.performHapticFeedback(HapticFeedbackConstants.VIRTUAL_KEY);
        pitar();
        String sigue = leido.alLeer(c);
        if (sigue == null) dismiss();
        else mensaje.setText(sigue);
    }

    private void pitar() {
        try {
            ToneGenerator t = new ToneGenerator(AudioManager.STREAM_MUSIC, 80);
            t.startTone(ToneGenerator.TONE_PROP_BEEP, 120);
            new Handler(Looper.getMainLooper()).postDelayed(t::release, 400);   // en otro Handler: también si ya se cerró
        } catch (RuntimeException ignorado) {
            // sin sonido
        }
    }

    /** Recorta lo que cae en el cuadro, lo gira y busca un código. */
    private Result descifrar(byte[] datos, int grados) {
        // ya girado siempre queda del ancho y alto del cuadro: para un código acostado es el mismo cuadro, acostado también
        boolean cambia = grados % 180 != 0;
        int w = Math.min(cuadroAncho, cambia ? alto : ancho), h = Math.min(cuadroAlto, cambia ? ancho : alto);
        int rw = cambia ? h : w, rh = cambia ? w : h;   // el recorte en la foto tal como la da la cámara
        int x0 = (ancho - rw) / 2, y0 = (alto - rh) / 2;
        if (girada == null || girada.length < rw * rh) girada = new byte[rw * rh];
        for (int y = 0; y < rh; y++) {
            int fila = (y0 + y) * ancho + x0;
            switch (grados) {
                case 90:
                    for (int x = 0; x < rw; x++) girada[x * w + (w - 1 - y)] = datos[fila + x];
                    break;
                case 180:
                    for (int x = 0; x < rw; x++) girada[(h - 1 - y) * w + (w - 1 - x)] = datos[fila + x];
                    break;
                case 270:
                    for (int x = 0; x < rw; x++) girada[(h - 1 - x) * w + y] = datos[fila + x];
                    break;
                default:
                    System.arraycopy(datos, fila, girada, y * w, rw);
                    break;
            }
        }
        try {
            return lector.decodeWithState(new BinaryBitmap(new HybridBinarizer(new PlanarYUVLuminanceSource(girada, w, h, 0, 0, w, h, false))));
        } catch (ReaderException | RuntimeException e) {
            return null;
        } finally {
            lector.reset();
        }
    }
}
