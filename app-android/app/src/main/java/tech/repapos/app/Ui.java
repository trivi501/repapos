package tech.repapos.app;

import android.content.Context;
import android.content.res.ColorStateList;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.graphics.drawable.RippleDrawable;
import android.text.InputType;
import android.text.TextUtils;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.AutoCompleteTextView;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.TextView;

import org.json.JSONObject;

import java.text.NumberFormat;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;
import java.util.TimeZone;

/** Colores, textos, botones, tarjetas y formatos que comparten todas las pantallas (hechas en código, sin XML). */
final class Ui {

    static final int FONDO = 0xFFF3F4F6;
    static final int BLANCO = 0xFFFFFFFF;
    static final int TEXTO = 0xFF111827;
    static final int SUAVE = 0xFF6B7280;
    static final int BORDE = 0xFFE5E7EB;
    static final int OSCURO = 0xFF111827;
    static final int NARANJA = 0xFFFB923C;
    static final int VERDE = 0xFF16A34A;
    static final int ROJO = 0xFFDC2626;
    static final int AZUL = 0xFF2563EB;
    static final int AMARILLO = 0xFFD97706;
    static final int MORADO = 0xFF7C3AED;
    static final int GRIS = 0xFF6B7280;

    static final int PRINCIPAL = 0, SECUNDARIO = 1, PELIGRO = 2, EXITO = 3, WHATSAPP = 4;

    static final int MW = ViewGroup.LayoutParams.MATCH_PARENT;
    static final int WC = ViewGroup.LayoutParams.WRAP_CONTENT;

    private Ui() {
    }

    static int dp(Context c, float v) {
        return Math.round(TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, c.getResources().getDisplayMetrics()));
    }

    static GradientDrawable fondo(Context c, int color, float radio, int borde) {
        GradientDrawable g = new GradientDrawable();
        g.setColor(color);
        g.setCornerRadius(dp(c, radio));
        if (borde != 0) g.setStroke(dp(c, 1), borde);
        return g;
    }

    /** Fondo con efecto al tocar. */
    static RippleDrawable tocable(Context c, int color, float radio, int borde) {
        GradientDrawable mascara = fondo(c, 0xFFFFFFFF, radio, 0);
        return new RippleDrawable(ColorStateList.valueOf(0x22000000), fondo(c, color, radio, borde), mascara);
    }

    static TextView texto(Context c, CharSequence s, float sp, int color, boolean negrita) {
        TextView t = new TextView(c);
        t.setText(s);
        t.setTextSize(TypedValue.COMPLEX_UNIT_SP, sp);
        t.setTextColor(color);
        if (negrita) t.setTypeface(Typeface.DEFAULT_BOLD);
        return t;
    }

    static TextView titulo(Context c, CharSequence s) {
        TextView t = texto(c, s, 13, SUAVE, true);
        t.setAllCaps(true);
        t.setLetterSpacing(0.04f);
        t.setPadding(dp(c, 4), dp(c, 14), dp(c, 4), dp(c, 6));
        return t;
    }

    static LinearLayout vertical(Context c) {
        LinearLayout l = new LinearLayout(c);
        l.setOrientation(LinearLayout.VERTICAL);
        return l;
    }

    static LinearLayout horizontal(Context c) {
        LinearLayout l = new LinearLayout(c);
        l.setOrientation(LinearLayout.HORIZONTAL);
        l.setGravity(Gravity.CENTER_VERTICAL);
        return l;
    }

    static LinearLayout.LayoutParams lp(int ancho, int alto) {
        return new LinearLayout.LayoutParams(ancho, alto);
    }

    static LinearLayout.LayoutParams lp(Context c, int ancho, int alto, float peso, int margen) {
        LinearLayout.LayoutParams p = new LinearLayout.LayoutParams(ancho, alto, peso);
        int m = dp(c, margen);
        p.setMargins(m, m, m, m);
        return p;
    }

    /** Tarjeta blanca redondeada; se le agregan vistas encima. */
    static LinearLayout tarjeta(Context c) {
        LinearLayout l = vertical(c);
        l.setBackground(fondo(c, BLANCO, 12, BORDE));
        l.setClipToOutline(true);   // las filas tocables no se salen de las esquinas redondeadas
        int p = dp(c, 14);
        l.setPadding(p, p, p, p);
        LinearLayout.LayoutParams lp = lp(MW, WC);
        lp.bottomMargin = dp(c, 10);
        l.setLayoutParams(lp);
        return l;
    }

    static TextView boton(Context c, String s, int estilo, View.OnClickListener clic) {
        TextView b = texto(c, s, 15, BLANCO, true);
        b.setGravity(Gravity.CENTER);
        b.setMinHeight(dp(c, 46));
        b.setPadding(dp(c, 16), dp(c, 8), dp(c, 16), dp(c, 8));
        int color, borde = 0;
        switch (estilo) {
            case PRINCIPAL:
                color = NARANJA;
                b.setTextColor(OSCURO);
                break;
            case PELIGRO:
                color = BLANCO;
                borde = 0xFFFCA5A5;
                b.setTextColor(ROJO);
                break;
            case EXITO:
                color = VERDE;
                break;
            case WHATSAPP:
                color = 0xFF25D366;
                b.setTextColor(OSCURO);
                break;
            default:
                color = BLANCO;
                borde = 0xFFD1D5DB;
                b.setTextColor(TEXTO);
        }
        b.setBackground(tocable(c, color, 10, borde));
        b.setOnClickListener(clic);
        return b;
    }

    /** Fila de botones del mismo ancho. */
    static LinearLayout filaBotones(Context c, View... botones) {
        LinearLayout f = horizontal(c);
        for (View b : botones) {
            if (b == null) continue;
            f.addView(b, lp(c, 0, WC, 1, 4));
        }
        return f;
    }

    static EditText campo(Context c, String pista, int tipo) {
        return vestir(c, new EditText(c), pista, tipo);
    }

    /** Igual que campo, pero puede ofrecer sugerencias. */
    static AutoCompleteTextView campoSugerido(Context c, String pista, int tipo) {
        return vestir(c, new AutoCompleteTextView(c), pista, tipo);
    }

    private static <T extends EditText> T vestir(Context c, T e, String pista, int tipo) {
        e.setHint(pista);
        e.setInputType(tipo);
        e.setTextColor(TEXTO);
        e.setHintTextColor(0xFF9CA3AF);
        e.setTextSize(TypedValue.COMPLEX_UNIT_SP, 16);
        e.setBackground(fondo(c, BLANCO, 10, 0xFFD1D5DB));
        int p = dp(c, 12);
        e.setPadding(p, p, p, p);
        if ((tipo & InputType.TYPE_TEXT_FLAG_MULTI_LINE) != 0) {
            e.setMinLines(2);
            e.setGravity(Gravity.TOP | Gravity.START);
        } else {
            e.setSingleLine(true);
        }
        // setSingleLine quita el ocultado de las contraseñas: se vuelve a poner (con la letra normal, no monoespaciada)
        int variacion = tipo & InputType.TYPE_MASK_VARIATION;
        if ((tipo & InputType.TYPE_MASK_CLASS) == InputType.TYPE_CLASS_TEXT
                && (variacion == InputType.TYPE_TEXT_VARIATION_PASSWORD || variacion == InputType.TYPE_TEXT_VARIATION_WEB_PASSWORD)) {
            e.setTransformationMethod(android.text.method.PasswordTransformationMethod.getInstance());
            e.setTypeface(android.graphics.Typeface.DEFAULT);
        }
        return e;
    }

    /** Una casilla con el botón de la cámara a la derecha, para llenarla escaneando. */
    static LinearLayout conEscaner(Context c, View campo, String paraQue, Runnable escanear) {
        LinearLayout f = horizontal(c);
        f.addView(campo, new LinearLayout.LayoutParams(0, WC, 1));
        TextView b = boton(c, "📷", SECUNDARIO, v -> escanear.run());
        b.setContentDescription(paraQue);
        LinearLayout.LayoutParams l = lp(dp(c, 56), MW);
        l.leftMargin = dp(c, 8);
        f.addView(b, l);
        return f;
    }

    /** Un campo con su etiqueta arriba. */
    static LinearLayout etiquetado(Context c, String etiqueta, View campo) {
        LinearLayout l = vertical(c);
        TextView t = texto(c, etiqueta, 13, SUAVE, true);
        t.setPadding(dp(c, 2), dp(c, 8), 0, dp(c, 4));
        l.addView(t);
        l.addView(campo, lp(MW, WC));
        return l;
    }

    /** Renglón "Etiqueta: valor" para fichas. No se agrega si el valor está vacío. */
    static void dato(Context c, LinearLayout dentro, String etiqueta, String valor) {
        if (TextUtils.isEmpty(valor)) return;
        LinearLayout f = horizontal(c);
        f.setGravity(Gravity.TOP);
        f.setPadding(0, dp(c, 3), 0, dp(c, 3));
        TextView e = texto(c, etiqueta, 14, SUAVE, false);
        f.addView(e, lp(dp(c, 110), WC));
        TextView v = texto(c, valor, 15, TEXTO, false);
        v.setTextIsSelectable(true);
        f.addView(v, new LinearLayout.LayoutParams(0, WC, 1));
        dentro.addView(f);
    }

    /** Etiqueta de color (estatus, "Entregado", "Liberación"). */
    static TextView chip(Context c, String s, int color) {
        TextView t = texto(c, s, 12, color, true);
        t.setBackground(fondo(c, (color & 0x00FFFFFF) | 0x1F000000, 20, 0));
        t.setPadding(dp(c, 10), dp(c, 3), dp(c, 10), dp(c, 3));
        return t;
    }

    static int colorEstado(String estado) {
        switch (estado == null ? "" : estado) {
            case "recibido":
                return AZUL;
            case "diagnostico":
                return MORADO;
            case "en_reparacion":
            case "en_proceso":
                return AMARILLO;
            case "esperando_repuesto":
                return 0xFFEA580C;
            case "reparado":
                return VERDE;
            case "no_quedo":
            case "rechazado":
                return ROJO;
            default:
                return GRIS;
        }
    }

    static final String[][] ESTADOS = {
            {"recibido", "Recibido"}, {"diagnostico", "Diagnóstico"}, {"en_reparacion", "En reparación"},
            {"esperando_repuesto", "Espera refacción"}, {"en_proceso", "En proceso"}, {"reparado", "Listo"},
            {"no_quedo", "No quedó"}, {"rechazado", "Rechazado"}, {"cancelado", "Cancelado"},
    };

    static String nombreEstado(String estado) {
        for (String[] e : ESTADOS) if (e[0].equals(estado)) return e[1];
        return estado == null ? "" : estado;
    }

    // ------------------------------------------------------------------ datos

    /** optString que devuelve "" en lugar de "null". */
    static String s(JSONObject o, String k) {
        if (o == null || o.isNull(k)) return "";
        return o.optString(k, "").trim();
    }

    static double n(JSONObject o, String k) {
        if (o == null || o.isNull(k)) return 0;
        return o.optDouble(k, 0);
    }

    static String nombreCliente(JSONObject c) {
        if (c == null) return "";
        return (s(c, "nombre") + " " + s(c, "apellido")).trim();
    }

    static String nombreEquipo(JSONObject e) {
        if (e == null) return "";
        return (s(e, "marca") + " " + s(e, "modelo")).trim();
    }

    static String dinero(double v) {
        NumberFormat f = NumberFormat.getCurrencyInstance(new Locale("es", "MX"));
        return f.format(v);
    }

    /** Fecha ISO de Laravel a la hora del teléfono: 14/12/2026 18:30. Solo fecha si no trae hora. */
    static String fecha(String iso) {
        if (TextUtils.isEmpty(iso) || "null".equals(iso)) return "";
        try {
            if (iso.length() <= 10) {
                SimpleDateFormat d = new SimpleDateFormat("yyyy-MM-dd", Locale.US);
                return new SimpleDateFormat("dd/MM/yyyy", Locale.US).format(d.parse(iso));
            }
            return new SimpleDateFormat("dd/MM/yyyy HH:mm", Locale.US).format(instante(iso));
        } catch (Exception e) {
            return iso;
        }
    }

    /** Campo de solo fecha (cast "date" de Laravel llega como medianoche UTC): 14/12/2026 sin mover el día. */
    static String dia(String iso) {
        return TextUtils.isEmpty(iso) || "null".equals(iso) ? "" : fecha(iso.length() > 10 ? iso.substring(0, 10) : iso);
    }

    /** Ahora en la hora del taller (APP_TIMEZONE del servidor), para los campos que el servidor lee como hora local. */
    static String ahoraTaller() {
        SimpleDateFormat f = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss", Locale.US);
        f.setTimeZone(TimeZone.getTimeZone("America/Mexico_City"));
        return f.format(new Date());
    }

    /** Solo la hora: 18:30. */
    static String hora(String iso) {
        try {
            return new SimpleDateFormat("HH:mm", Locale.US).format(instante(iso));
        } catch (Exception e) {
            return "";
        }
    }

    /**
     * "2026-12-14T18:30:00.000000Z" (UTC, como serializa Laravel) o "2026-12-14T12:30:00-06:00" (toIso8601String).
     * Sin zona se toma como UTC.
     */
    static Date instante(String iso) throws Exception {
        SimpleDateFormat d = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss", Locale.US);
        String resto = iso.length() > 19 ? iso.substring(19) : "";
        if (resto.startsWith(".")) {
            int i = 1;
            while (i < resto.length() && Character.isDigit(resto.charAt(i))) i++;
            resto = resto.substring(i);
        }
        String zona = resto.isEmpty() || resto.startsWith("Z") ? "UTC" : "GMT" + resto;
        d.setTimeZone(TimeZone.getTimeZone(zona));
        return d.parse(iso.replace(' ', 'T').substring(0, 19));
    }

    /** Teléfono para WhatsApp: 10 dígitos de México llevan 52 adelante. */
    static String telefonoWhatsApp(String tel) {
        String d = tel == null ? "" : tel.replaceAll("\\D", "");
        if (d.length() == 10) d = "52" + d;
        return d;
    }
}
