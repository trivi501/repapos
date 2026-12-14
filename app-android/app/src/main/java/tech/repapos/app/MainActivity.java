package tech.repapos.app;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.Intent;
import android.content.pm.ApplicationInfo;
import android.content.pm.PackageManager;
import android.content.pm.ResolveInfo;
import android.graphics.Color;
import android.graphics.Typeface;
import android.net.Uri;
import android.os.Bundle;
import android.os.CancellationSignal;
import android.os.Message;
import android.os.ParcelFileDescriptor;
import android.print.PageRange;
import android.print.PrintAttributes;
import android.print.PrintDocumentAdapter;
import android.print.PrintDocumentInfo;
import android.print.PrintManager;
import android.provider.MediaStore;
import android.text.TextUtils;
import android.util.Base64;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import android.webkit.MimeTypeMap;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import org.json.JSONObject;

import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.List;
import java.util.Locale;

/**
 * RepaPOS para Android: la web de producción (https://repapos.tech) dentro de una app.
 * Agrega lo que un WebView no trae solo: cámara y galería para subir fotos, enlaces de WhatsApp a la app,
 * imprimir (window.print), abrir/compartir/imprimir los PDF y archivos que arma la web, ventanas nuevas
 * (tickets, recibos) y el botón Atrás.
 */
public class MainActivity extends Activity {

    static final String INICIO = "https://repapos.tech/";
    static final String DOMINIO = "repapos.tech";
    static final String PUENTE = "RepaPOSAndroid";

    private static final int RC_ARCHIVOS = 10;
    private static final int RC_CAMARA = 11;

    /** Se inyecta en cada página: conecta imprimir, descargas de blobs, ventanas nuevas y compartir con la app. */
    private static final String JS = """
        (function(){
          if (window.__repaAndroid) return;
          var A = window.RepaPOSAndroid;
          if (!A) return;
          window.__repaAndroid = true;
          window.print = function(){ A.imprimir(document.title || ''); };
          var revocar = URL.revokeObjectURL.bind(URL);
          URL.revokeObjectURL = function(u){ setTimeout(function(){ revocar(u); }, 120000); };
          window.__repaBlob = function(url, nombre){
            fetch(url).then(function(r){ return r.blob(); }).then(function(b){
              var fr = new FileReader();
              fr.onload = function(){ A.archivo(String(fr.result), b.type || '', nombre || ''); };
              fr.readAsDataURL(b);
            }).catch(function(e){ A.aviso('No se pudo abrir el archivo: ' + e); });
          };
          var esBlob = function(h){ return /^(blob|data):/i.test(h || ''); };
          var clic = HTMLAnchorElement.prototype.click;
          HTMLAnchorElement.prototype.click = function(){
            if (this.hasAttribute('download') && esBlob(this.href)) { window.__repaBlob(this.href, this.getAttribute('download')); return; }
            return clic.apply(this, arguments);
          };
          document.addEventListener('click', function(e){
            var a = e.target && e.target.closest ? e.target.closest('a[download]') : null;
            if (!a || !esBlob(a.href)) return;
            e.preventDefault();
            window.__repaBlob(a.href, a.getAttribute('download'));
          }, true);
          var abrir = window.open;
          window.open = function(u){
            var s = u == null ? '' : String(u);
            if (/^blob:/i.test(s)) { window.__repaBlob(s, ''); return null; }
            var v = abrir.apply(window, arguments);
            if (v) { try { v.print = function(){ A.imprimirVentana(); }; } catch (x) {} }
            return v;
          };
          if (!navigator.share) {
            navigator.share = function(d){ d = d || {}; A.compartir(d.title || '', d.text || '', d.url || ''); return Promise.resolve(); };
            navigator.canShare = function(d){ return !(d && d.files && d.files.length); };
          }
        })();
        """;

    private FrameLayout raiz;
    private WebView web;
    private final List<Ventana> ventanas = new ArrayList<>();

    private ValueCallback<Uri[]> callbackArchivos;
    private Uri fotoUri;
    private File fotoArchivo;

    /** Una ventana abierta por la página (window.open / target=_blank): se muestra encima, con barra para cerrar. */
    private class Ventana {
        final LinearLayout caja;
        final WebView web;
        final TextView titulo;
        boolean cerrada;

        Ventana() {
            web = crearWeb();
            caja = new LinearLayout(MainActivity.this);
            caja.setOrientation(LinearLayout.VERTICAL);
            caja.setBackgroundColor(Color.WHITE);
            caja.setClickable(true);

            LinearLayout barra = new LinearLayout(MainActivity.this);
            barra.setBackgroundColor(0xFF111827);
            barra.setGravity(Gravity.CENTER_VERTICAL);
            barra.addView(boton("✕  Cerrar", v -> cerrarVentana(this)));
            titulo = new TextView(MainActivity.this);
            titulo.setTextColor(0xFFD1D5DB);
            titulo.setSingleLine(true);
            titulo.setEllipsize(TextUtils.TruncateAt.END);
            titulo.setPadding(dp(8), 0, dp(8), 0);
            barra.addView(titulo, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
            barra.addView(boton("Imprimir", v -> imprimirWeb(web, String.valueOf(titulo.getText()))));
            barra.addView(boton("Compartir", v -> compartirTexto(String.valueOf(titulo.getText()), "", web.getUrl())));

            caja.addView(barra, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(48)));
            caja.addView(web, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
        }
    }

    // ------------------------------------------------------------------ ciclo de vida

    @Override
    protected void onCreate(Bundle guardado) {
        super.onCreate(guardado);
        if ((getApplicationInfo().flags & ApplicationInfo.FLAG_DEBUGGABLE) != 0) WebView.setWebContentsDebuggingEnabled(true);

        raiz = new FrameLayout(this);
        raiz.setBackgroundColor(0xFF111827);
        web = crearWeb();
        raiz.addView(web, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        setContentView(raiz);

        if (guardado == null || web.restoreState(guardado) == null) web.loadUrl(INICIO);
    }

    @Override
    protected void onSaveInstanceState(Bundle estado) {
        super.onSaveInstanceState(estado);
        web.saveState(estado);
    }

    @Override
    protected void onPause() {
        super.onPause();
        CookieManager.getInstance().flush();
    }

    @Override
    @SuppressWarnings("deprecation")
    public void onBackPressed() {
        if (!ventanas.isEmpty()) {
            Ventana v = ventanas.get(ventanas.size() - 1);
            if (v.web.canGoBack()) v.web.goBack();
            else cerrarVentana(v);
        } else if (web.canGoBack()) {
            web.goBack();
        } else {
            moveTaskToBack(true);   // no cierra la app: al volver sigue donde estaba
        }
    }

    @Override
    protected void onDestroy() {
        for (Ventana v : new ArrayList<>(ventanas)) cerrarVentana(v);
        web.destroy();
        super.onDestroy();
    }

    // ------------------------------------------------------------------ WebView

    private WebView crearWeb() {
        WebView w = new WebView(this);
        WebSettings s = w.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);          // la sesión (token) vive en localStorage
        s.setDatabaseEnabled(true);
        s.setSupportMultipleWindows(true);
        s.setJavaScriptCanOpenWindowsAutomatically(true);
        s.setMediaPlaybackRequiresUserGesture(false);
        s.setAllowFileAccess(false);
        s.setAllowContentAccess(true);
        s.setUseWideViewPort(true);
        s.setLoadWithOverviewMode(true);
        s.setBuiltInZoomControls(true);
        s.setDisplayZoomControls(false);
        s.setTextZoom(100);
        s.setUserAgentString(s.getUserAgentString() + " RepaPOSAndroid/" + version());

        CookieManager.getInstance().setAcceptCookie(true);
        CookieManager.getInstance().setAcceptThirdPartyCookies(w, true);

        w.addJavascriptInterface(new Puente(w), PUENTE);
        w.setWebViewClient(new Cliente());
        w.setWebChromeClient(new Chrome());
        w.setDownloadListener((url, agente, disposicion, tipo, largo) -> alDescargar(w, url, disposicion, tipo));
        return w;
    }

    private class Cliente extends WebViewClient {
        @Override
        public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) {
            Uri u = r.getUrl();
            if (esPropia(u)) return false;
            abrirFuera(u);
            Ventana vent = ventanaDe(v);
            if (vent != null && !v.canGoBack()) raiz.post(() -> cerrarVentana(vent));   // ventana que solo era para abrir WhatsApp, etc.
            return true;
        }

        @Override
        public void onPageStarted(WebView v, String url, android.graphics.Bitmap icono) {
            v.evaluateJavascript(JS, null);
        }

        @Override
        public void onPageFinished(WebView v, String url) {
            v.evaluateJavascript(JS, null);
            CookieManager.getInstance().flush();
        }

        @Override
        public void onReceivedError(WebView v, WebResourceRequest r, WebResourceError e) {
            if (!r.isForMainFrame()) return;
            paginaError(v, r.getUrl().toString(), "Sin conexión", "No se pudo abrir RepaPOS. Revisa el internet del teléfono.");
        }

        @Override
        public void onReceivedSslError(WebView v, android.webkit.SslErrorHandler h, android.net.http.SslError e) {
            h.cancel();   // nunca se acepta un certificado inválido
            String url = e.getUrl();
            if (url != null && url.equals(v.getUrl()) || v.getProgress() < 100) {
                paginaError(v, url == null ? INICIO : url, "Conexión no segura",
                        "El certificado de repapos.tech no es válido en este teléfono. Revisa que la fecha y hora estén bien, "
                                + "o si la red (Wi‑Fi del local, antivirus) está interceptando la conexión.");
            }
        }
    }

    private void paginaError(WebView v, String direccion, String titulo, String texto) {
        String url = TextUtils.htmlEncode(direccion);
        String html = "<!DOCTYPE html><html><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'>"
                + "<style>body{font-family:sans-serif;background:#111827;color:#fff;display:flex;flex-direction:column;align-items:center;"
                + "justify-content:center;height:100vh;margin:0;text-align:center;padding:24px;box-sizing:border-box}"
                + "a{margin-top:24px;background:#fb923c;color:#111827;padding:14px 28px;border-radius:10px;text-decoration:none;font-weight:bold}</style></head>"
                + "<body><h2>" + TextUtils.htmlEncode(titulo) + "</h2><p>" + TextUtils.htmlEncode(texto) + "</p>"
                + "<a href='" + url + "'>Reintentar</a></body></html>";
        v.loadDataWithBaseURL(null, html, "text/html", "utf-8", direccion);
    }

    private class Chrome extends WebChromeClient {
        @Override
        public boolean onCreateWindow(WebView v, boolean dialogo, boolean gesto, Message resultado) {
            Ventana nueva = new Ventana();
            ventanas.add(nueva);
            // se muestra un momento después: si solo era para abrir WhatsApp se cierra antes y no parpadea
            nueva.caja.setVisibility(View.INVISIBLE);
            raiz.addView(nueva.caja, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
            raiz.postDelayed(() -> { if (!nueva.cerrada) nueva.caja.setVisibility(View.VISIBLE); }, 400);
            WebView.WebViewTransport t = (WebView.WebViewTransport) resultado.obj;
            t.setWebView(nueva.web);
            resultado.sendToTarget();
            return true;
        }

        @Override
        public void onCloseWindow(WebView v) {
            Ventana vent = ventanaDe(v);
            if (vent != null) raiz.post(() -> cerrarVentana(vent));
        }

        @Override
        public void onReceivedTitle(WebView v, String titulo) {
            Ventana vent = ventanaDe(v);
            if (vent != null) vent.titulo.setText(titulo);
        }

        @Override
        public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> cb, FileChooserParams p) {
            if (callbackArchivos != null) callbackArchivos.onReceiveValue(null);
            callbackArchivos = cb;
            elegirArchivos(p);
            return true;
        }
    }

    private Ventana ventanaDe(WebView w) {
        for (Ventana v : ventanas) if (v.web == w) return v;
        return null;
    }

    private void cerrarVentana(Ventana v) {
        if (v.cerrada) return;
        v.cerrada = true;
        ventanas.remove(v);
        raiz.removeView(v.caja);
        v.web.stopLoading();
        v.web.destroy();
    }

    // ------------------------------------------------------------------ enlaces

    static boolean esPropia(Uri u) {
        String esquema = u.getScheme() == null ? "" : u.getScheme().toLowerCase(Locale.ROOT);
        if (esquema.equals("about") || esquema.equals("blob") || esquema.equals("data") || esquema.equals("javascript")) return true;
        if (!esquema.equals("https") && !esquema.equals("http")) return false;
        String host = u.getHost() == null ? "" : u.getHost().toLowerCase(Locale.ROOT);
        return host.equals(DOMINIO) || host.endsWith("." + DOMINIO);
    }

    /** WhatsApp, teléfono, correo, mapas y cualquier otra página se abren en su app. */
    void abrirFuera(Uri u) {
        String esquema = u.getScheme() == null ? "" : u.getScheme().toLowerCase(Locale.ROOT);
        String host = u.getHost() == null ? "" : u.getHost().toLowerCase(Locale.ROOT);

        if (host.equals("localhost") || host.equals("127.0.0.1")) {
            aviso("El conector USB solo funciona en la computadora.");
            return;
        }
        if (esquema.equals("intent")) {
            try {
                Intent i = Intent.parseUri(u.toString(), Intent.URI_INTENT_SCHEME);
                i.addCategory(Intent.CATEGORY_BROWSABLE);
                i.setComponent(null);
                i.setSelector(null);
                try {
                    startActivity(i);
                } catch (ActivityNotFoundException e) {
                    String respaldo = i.getStringExtra("browser_fallback_url");
                    if (respaldo != null) abrirFuera(Uri.parse(respaldo));
                }
            } catch (Exception e) {
                aviso("No se pudo abrir el enlace.");
            }
            return;
        }
        if (host.equals("wa.me") || host.equals("api.whatsapp.com") || host.equals("web.whatsapp.com") || host.equals("whatsapp.com") || host.equals("www.whatsapp.com")) {
            Uri wa = aWhatsApp(u, host);
            if (wa != null) {
                try {
                    startActivity(new Intent(Intent.ACTION_VIEW, wa).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK));
                    return;
                } catch (ActivityNotFoundException e) {
                    // sin WhatsApp instalado: se abre en el navegador
                }
            }
        }
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, u).addCategory(Intent.CATEGORY_BROWSABLE).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK));
        } catch (ActivityNotFoundException e) {
            aviso("No hay una app para abrir este enlace.");
        }
    }

    /** https://wa.me/52155...?text=Hola  →  whatsapp://send?phone=52155...&text=Hola (abre la app directo). */
    static Uri aWhatsApp(Uri u, String host) {
        String telefono = null;
        if (host.equals("wa.me")) {
            List<String> partes = u.getPathSegments();
            if (!partes.isEmpty()) telefono = partes.get(0);
        } else if (u.getPath() != null && u.getPath().startsWith("/send")) {
            telefono = u.getQueryParameter("phone");
        } else {
            return null;
        }
        Uri.Builder b = new Uri.Builder().scheme("whatsapp").authority("send");
        if (telefono != null) {
            telefono = telefono.replaceAll("\\D", "");
            if (!telefono.isEmpty()) b.appendQueryParameter("phone", telefono);
        }
        String texto = u.getQueryParameter("text");
        if (texto != null) b.appendQueryParameter("text", texto);
        return b.build();
    }

    // ------------------------------------------------------------------ fotos y archivos para subir

    private void elegirArchivos(WebChromeClient.FileChooserParams p) {
        String[] tipos = p.getAcceptTypes();
        List<String> lista = new ArrayList<>();
        boolean soloImagenes = true;
        if (tipos != null) for (String t : tipos) {
            for (String x : t.split(",")) {
                x = x.trim().toLowerCase(Locale.ROOT);
                if (x.isEmpty()) continue;
                if (x.startsWith(".")) {
                    String m = MimeTypeMap.getSingleton().getMimeTypeFromExtension(x.substring(1));
                    if (m == null) continue;
                    x = m;
                }
                lista.add(x);
                if (!x.startsWith("image/")) soloImagenes = false;
            }
        }
        if (lista.isEmpty()) soloImagenes = false;
        boolean varios = p.getMode() == WebChromeClient.FileChooserParams.MODE_OPEN_MULTIPLE;

        Intent elegir = new Intent(Intent.ACTION_GET_CONTENT);
        elegir.addCategory(Intent.CATEGORY_OPENABLE);
        if (lista.size() == 1) {
            elegir.setType(lista.get(0));
        } else {
            elegir.setType(soloImagenes ? "image/*" : "*/*");
            if (!lista.isEmpty()) elegir.putExtra(Intent.EXTRA_MIME_TYPES, lista.toArray(new String[0]));
        }
        if (varios) elegir.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, true);

        if (!soloImagenes) {
            lanzar(Intent.createChooser(elegir, "Elegir archivo"), RC_ARCHIVOS);
            return;
        }
        if (p.isCaptureEnabled()) {
            tomarFoto();
            return;
        }
        new AlertDialog.Builder(this)
                .setTitle(varios ? "Agregar fotos" : "Agregar foto")
                .setItems(new String[]{"📷  Tomar foto con la cámara", "🖼  Elegir de la galería"}, (d, i) -> {
                    if (i == 0) tomarFoto();
                    else lanzar(elegir, RC_ARCHIVOS);
                })
                .setOnCancelListener(d -> entregarArchivos(null))
                .show();
    }

    private void tomarFoto() {
        String nombre = "foto-" + new SimpleDateFormat("yyyyMMdd-HHmmss", Locale.US).format(new Date()) + ".jpg";
        fotoArchivo = new File(Archivos.carpeta(this, Archivos.FOTOS), nombre);
        fotoUri = Archivos.uri(this, Archivos.FOTOS, nombre);
        Intent camara = new Intent(MediaStore.ACTION_IMAGE_CAPTURE);
        camara.putExtra(MediaStore.EXTRA_OUTPUT, fotoUri);
        camara.setClipData(ClipData.newRawUri("", fotoUri));
        camara.addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION | Intent.FLAG_GRANT_READ_URI_PERMISSION);
        for (ResolveInfo r : getPackageManager().queryIntentActivities(camara, PackageManager.MATCH_DEFAULT_ONLY)) {
            grantUriPermission(r.activityInfo.packageName, fotoUri, Intent.FLAG_GRANT_WRITE_URI_PERMISSION | Intent.FLAG_GRANT_READ_URI_PERMISSION);
        }
        lanzar(camara, RC_CAMARA);
    }

    private void lanzar(Intent i, int codigo) {
        try {
            startActivityForResult(i, codigo);
        } catch (ActivityNotFoundException e) {
            aviso("No hay una app para eso en este teléfono.");
            entregarArchivos(null);
        }
    }

    private void entregarArchivos(Uri[] uris) {
        if (callbackArchivos != null) callbackArchivos.onReceiveValue(uris);
        callbackArchivos = null;
    }

    @Override
    @SuppressWarnings("deprecation")
    protected void onActivityResult(int codigo, int resultado, Intent datos) {
        super.onActivityResult(codigo, resultado, datos);
        if (codigo == RC_CAMARA) {
            if (resultado == RESULT_OK && fotoArchivo != null && fotoArchivo.length() > 0) entregarArchivos(new Uri[]{fotoUri});
            else entregarArchivos(null);
        } else if (codigo == RC_ARCHIVOS) {
            if (resultado != RESULT_OK || datos == null) {
                entregarArchivos(null);
                return;
            }
            List<Uri> uris = new ArrayList<>();
            ClipData clip = datos.getClipData();
            if (clip != null) for (int i = 0; i < clip.getItemCount(); i++) {
                Uri u = clip.getItemAt(i).getUri();
                if (u != null) uris.add(u);
            }
            if (uris.isEmpty() && datos.getData() != null) uris.add(datos.getData());
            entregarArchivos(uris.isEmpty() ? null : uris.toArray(new Uri[0]));
        }
    }

    // ------------------------------------------------------------------ PDF, descargas, imprimir y compartir

    private void alDescargar(WebView origen, String url, String disposicion, String tipo) {
        Uri u = Uri.parse(url);
        String esquema = u.getScheme() == null ? "" : u.getScheme().toLowerCase(Locale.ROOT);
        if (esquema.equals("blob") || esquema.equals("data")) {
            // el PDF que armó la web (window.open(blob)): lo lee la página principal, que es donde se creó
            String nombre = "application/pdf".equals(tipo) ? "nota.pdf" : "";
            web.evaluateJavascript("window.__repaBlob && window.__repaBlob(" + JSONObject.quote(url) + "," + JSONObject.quote(nombre) + ")", null);
        } else {
            abrirFuera(u);
        }
        Ventana v = ventanaDe(origen);
        if (v != null && !v.web.canGoBack()) raiz.post(() -> cerrarVentana(v));
    }

    /** Lo que llama la página (window.RepaPOSAndroid.*). Cada WebView tiene el suyo. */
    private class Puente {
        private final WebView w;

        Puente(WebView w) {
            this.w = w;
        }

        @JavascriptInterface
        public void imprimir(String titulo) {
            runOnUiThread(() -> imprimirWeb(w, titulo));
        }

        /** window.print() de una ventana que la página abrió y llenó con document.write. */
        @JavascriptInterface
        public void imprimirVentana() {
            runOnUiThread(() -> raiz.postDelayed(() -> {
                WebView destino = ventanas.isEmpty() ? w : ventanas.get(ventanas.size() - 1).web;
                imprimirWeb(destino, "");
            }, 300));
        }

        @JavascriptInterface
        public void archivo(String dataUrl, String tipo, String nombre) {
            new Thread(() -> guardarYMostrar(dataUrl, tipo, nombre)).start();
        }

        @JavascriptInterface
        public void compartir(String titulo, String texto, String url) {
            runOnUiThread(() -> compartirTexto(titulo, texto, url));
        }

        @JavascriptInterface
        public void aviso(String texto) {
            runOnUiThread(() -> MainActivity.this.aviso(texto));
        }

        @JavascriptInterface
        public String version() {
            return MainActivity.this.version();
        }
    }

    void imprimirWeb(WebView w, String titulo) {
        if (w == null) return;
        String nombre = TextUtils.isEmpty(titulo) ? "RepaPOS" : titulo;
        PrintManager pm = (PrintManager) getSystemService(PRINT_SERVICE);
        try {
            pm.print(nombre, w.createPrintDocumentAdapter(nombre), new PrintAttributes.Builder().build());
        } catch (Exception e) {
            aviso("No se pudo imprimir: " + e.getMessage());
        }
    }

    private void guardarYMostrar(String dataUrl, String tipo, String nombre) {
        try {
            int coma = dataUrl.indexOf(',');
            if (coma < 0) throw new IllegalArgumentException("archivo vacío");
            byte[] bytes = Base64.decode(dataUrl.substring(coma + 1), Base64.DEFAULT);
            if (TextUtils.isEmpty(tipo)) tipo = "application/octet-stream";
            nombre = nombre == null ? "" : nombre.replaceAll("[\\\\/:*?\"<>|]", "_").trim();
            if (nombre.isEmpty()) {
                String ext = MimeTypeMap.getSingleton().getExtensionFromMimeType(tipo);
                nombre = "RepaPOS-" + new SimpleDateFormat("yyyyMMdd-HHmmss", Locale.US).format(new Date()) + (ext != null ? "." + ext : "");
            }
            File f = new File(Archivos.carpeta(this, Archivos.ARCHIVOS), nombre);
            try (OutputStream o = new FileOutputStream(f)) {
                o.write(bytes);
            }
            final String t = tipo;
            runOnUiThread(() -> opcionesArchivo(f, t));
        } catch (Exception e) {
            runOnUiThread(() -> aviso("No se pudo abrir el archivo: " + e.getMessage()));
        }
    }

    private void opcionesArchivo(File f, String tipo) {
        Uri u = Archivos.uri(this, Archivos.ARCHIVOS, f.getName());
        boolean pdf = tipo.contains("pdf") || f.getName().toLowerCase(Locale.ROOT).endsWith(".pdf");
        String[] opciones = pdf ? new String[]{"🖨  Imprimir", "📤  Compartir (WhatsApp, correo…)", "📄  Abrir"}
                : new String[]{"📤  Compartir o guardar", "📄  Abrir"};
        new AlertDialog.Builder(this)
                .setTitle(f.getName())
                .setItems(opciones, (d, i) -> {
                    int opcion = pdf ? i : i + 1;
                    if (opcion == 0) {
                        PrintManager pm = (PrintManager) getSystemService(PRINT_SERVICE);
                        pm.print(f.getName(), new AdaptadorPdf(f), null);
                    } else if (opcion == 1) {
                        Intent s = new Intent(Intent.ACTION_SEND).setType(tipo).putExtra(Intent.EXTRA_STREAM, u);
                        s.setClipData(ClipData.newRawUri("", u));
                        s.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                        startActivity(Intent.createChooser(s, "Compartir " + f.getName()));
                    } else {
                        Intent v = new Intent(Intent.ACTION_VIEW).setDataAndType(u, tipo).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                        try {
                            startActivity(v);
                        } catch (ActivityNotFoundException e) {
                            aviso("No hay una app para abrir este archivo. Usa Compartir.");
                        }
                    }
                })
                .show();
    }

    void compartirTexto(String titulo, String texto, String url) {
        String todo = TextUtils.isEmpty(texto) ? (url == null ? "" : url) : (TextUtils.isEmpty(url) ? texto : texto + "\n" + url);
        Intent s = new Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT, todo);
        if (!TextUtils.isEmpty(titulo)) s.putExtra(Intent.EXTRA_SUBJECT, titulo);
        startActivity(Intent.createChooser(s, "Compartir"));
    }

    /** Manda un PDF ya hecho a la impresora tal cual. */
    private static class AdaptadorPdf extends PrintDocumentAdapter {
        private final File f;

        AdaptadorPdf(File f) {
            this.f = f;
        }

        @Override
        public void onLayout(PrintAttributes antes, PrintAttributes nuevos, CancellationSignal cancelar, LayoutResultCallback cb, Bundle extras) {
            if (cancelar.isCanceled()) {
                cb.onLayoutCancelled();
                return;
            }
            cb.onLayoutFinished(new PrintDocumentInfo.Builder(f.getName()).setContentType(PrintDocumentInfo.CONTENT_TYPE_DOCUMENT).build(), true);
        }

        @Override
        public void onWrite(PageRange[] paginas, ParcelFileDescriptor destino, CancellationSignal cancelar, WriteResultCallback cb) {
            try (InputStream in = new FileInputStream(f); OutputStream out = new FileOutputStream(destino.getFileDescriptor())) {
                byte[] buf = new byte[16384];
                int n;
                while ((n = in.read(buf)) > 0) out.write(buf, 0, n);
                cb.onWriteFinished(new PageRange[]{PageRange.ALL_PAGES});
            } catch (Exception e) {
                cb.onWriteFailed(e.getMessage());
            }
        }
    }

    // ------------------------------------------------------------------ utilidades

    void aviso(String texto) {
        Toast.makeText(this, texto, Toast.LENGTH_LONG).show();
    }

    String version() {
        try {
            return getPackageManager().getPackageInfo(getPackageName(), 0).versionName;
        } catch (PackageManager.NameNotFoundException e) {
            return "?";
        }
    }

    int dp(int v) {
        return Math.round(TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, getResources().getDisplayMetrics()));
    }

    private TextView boton(String texto, View.OnClickListener alClic) {
        TextView b = new TextView(this);
        b.setText(texto);
        b.setTextColor(Color.WHITE);
        b.setTypeface(Typeface.DEFAULT_BOLD);
        b.setGravity(Gravity.CENTER);
        b.setPadding(dp(14), 0, dp(14), 0);
        TypedValue fondo = new TypedValue();
        getTheme().resolveAttribute(android.R.attr.selectableItemBackground, fondo, true);
        b.setBackgroundResource(fondo.resourceId);
        b.setOnClickListener(alClic);
        b.setLayoutParams(new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.MATCH_PARENT));
        return b;
    }
}
