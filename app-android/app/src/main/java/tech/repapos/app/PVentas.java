package tech.repapos.app;

import android.app.DatePickerDialog;
import android.view.Gravity;
import android.view.View;
import android.widget.HorizontalScrollView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.Calendar;
import java.util.Locale;

/** Ventas de mostrador de la sucursal (GET /api/ventas): por día o rango, y las de crédito que deben. */
class PVentas extends Pantalla {

    private static final SimpleDateFormat ISO = new SimpleDateFormat("yyyy-MM-dd", Locale.US);
    private static final SimpleDateFormat CORTA = new SimpleDateFormat("d MMM", new Locale("es", "MX"));

    private Calendar desde = Calendar.getInstance(), hasta = Calendar.getInstance();
    private boolean credito;
    private int peticion;
    private LinearLayout chips, resumen, filas;
    private TextView cHoy, cAyer, cSemana, cMes, cFechas, cCredito;

    @Override
    String titulo() {
        return "Ventas";
    }

    @Override
    String accion() {
        return Sesion.puede(app, "ventas.crear") ? "＋ Nueva" : null;
    }

    @Override
    void alAccion() {
        app.abrir(new PNuevaVenta());
    }

    @Override
    View crear() {
        LinearLayout col = Ui.vertical(app);
        HorizontalScrollView hs = new HorizontalScrollView(app);
        hs.setHorizontalScrollBarEnabled(false);
        hs.setBackgroundColor(Ui.BLANCO);
        chips = Ui.horizontal(app);
        int p = Ui.dp(app, 12);
        chips.setPadding(p, Ui.dp(app, 10), p, Ui.dp(app, 10));
        cHoy = chip("Hoy", () -> rango(0, 0));
        cAyer = chip("Ayer", () -> rango(-1, -1));
        cSemana = chip("7 días", () -> rango(-6, 0));
        cMes = chip("Este mes", () -> {
            desde = Calendar.getInstance();
            desde.set(Calendar.DAY_OF_MONTH, 1);
            hasta = Calendar.getInstance();
            credito = false;
            cargar(cMes);
        });
        cFechas = chip("📅 Fechas", this::elegirFechas);
        cCredito = chip("A crédito que deben", () -> {
            credito = true;
            cargar(cCredito);
        });
        hs.addView(chips);
        col.addView(hs);

        ScrollView sv = new ScrollView(app);
        LinearLayout cuerpo = Ui.vertical(app);
        cuerpo.setPadding(p, p, p, p * 3);
        resumen = Ui.vertical(app);
        cuerpo.addView(resumen);
        filas = Ui.vertical(app);
        cuerpo.addView(filas);
        sv.addView(cuerpo);
        col.addView(sv, new LinearLayout.LayoutParams(Ui.MW, 0, 1));
        cargar(cHoy);
        return col;
    }

    private TextView elegido;

    @Override
    void alVolver() {
        cargar(elegido);
    }

    private TextView chip(String texto, Runnable clic) {
        TextView t = Dialogos.chipFiltro(app, texto, v -> clic.run());
        LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
        lp.rightMargin = Ui.dp(app, 8);
        chips.addView(t, lp);
        return t;
    }

    private void rango(int dDesde, int dHasta) {
        desde = Calendar.getInstance();
        desde.add(Calendar.DAY_OF_MONTH, dDesde);
        hasta = Calendar.getInstance();
        hasta.add(Calendar.DAY_OF_MONTH, dHasta);
        credito = false;
        cargar(dDesde == 0 ? cHoy : dDesde == -1 ? cAyer : cSemana);
    }

    private void elegirFechas() {
        new DatePickerDialog(app, (v, a, m, d) -> {
            Calendar ini = Calendar.getInstance();
            ini.set(a, m, d);
            DatePickerDialog fin = new DatePickerDialog(app, (v2, a2, m2, d2) -> {
                desde = ini;
                hasta = Calendar.getInstance();
                hasta.set(a2, m2, d2);
                credito = false;
                cFechas.setText("📅 " + CORTA.format(desde.getTime()) + " – " + CORTA.format(hasta.getTime()));
                cargar(cFechas);
            }, a, m, d);
            fin.getDatePicker().setMinDate(ini.getTimeInMillis() - 1000);
            fin.setTitle("¿Hasta qué día?");
            fin.show();
        }, desde.get(Calendar.YEAR), desde.get(Calendar.MONTH), desde.get(Calendar.DAY_OF_MONTH)) {
            {
                setTitle("¿Desde qué día?");
            }
        }.show();
    }

    private void cargar(TextView chip) {
        elegido = chip;
        Dialogos.marcar(app, chips, chip);
        int esta = ++peticion;
        // "Hoy" sin fechas: el servidor usa su propio día (por si el reloj del teléfono está en otra zona)
        boolean hoy = chip == cHoy;
        Api.get(app, Api.ruta("ventas", "desde", hoy ? null : ISO.format(desde.getTime()), "hasta", hoy ? null : ISO.format(hasta.getTime()),
                "credito", credito ? 1 : null), r -> {
            if (esta != peticion) return;
            JSONObject o = (JSONObject) r;
            pintarResumen(o.optJSONObject("resumen"));
            filas.removeAllViews();
            JSONArray v = o.optJSONArray("ventas");
            if (v == null || v.length() == 0) {
                filas.addView(Dialogos.vacio(app, credito ? "Nadie debe ventas a crédito. 👍" : "Sin ventas en estas fechas."));
                return;
            }
            for (int i = 0; i < v.length(); i++) filas.addView(fila(v.getJSONObject(i)));
        });
    }

    private void pintarResumen(JSONObject r) {
        resumen.removeAllViews();
        if (r == null) return;
        LinearLayout f1 = Ui.horizontal(app);
        f1.addView(Dialogos.cifra(app, String.valueOf(r.optInt("ventas")), "Ventas", Ui.AZUL), Ui.lp(app, 0, Ui.WC, 1, 4));
        f1.addView(Dialogos.cifra(app, Ui.dinero(r.optDouble("total", 0)), "Vendido", Ui.TEXTO), Ui.lp(app, 0, Ui.WC, 1, 4));
        resumen.addView(f1);
        LinearLayout f2 = Ui.horizontal(app);
        f2.addView(Dialogos.cifra(app, Ui.dinero(r.optDouble("ganancia", 0)), "Ganancia", Ui.VERDE), Ui.lp(app, 0, Ui.WC, 1, 4));
        double debe = r.optDouble("por_cobrar", 0);
        f2.addView(Dialogos.cifra(app, Ui.dinero(debe), "Por cobrar", debe > 0 ? Ui.ROJO : Ui.SUAVE), Ui.lp(app, 0, Ui.WC, 1, 4));
        resumen.addView(f2);
        JSONObject m = r.optJSONObject("metodos");
        if (m != null) {
            StringBuilder b = new StringBuilder();
            java.util.Iterator<String> k = m.keys();
            while (k.hasNext()) {
                String clave = k.next();
                double v = m.optDouble(clave, 0);
                if (v == 0) continue;
                if (b.length() > 0) b.append("   ·   ");
                b.append(Dialogos.metodoTexto(clave)).append(" ").append(Ui.dinero(v));
            }
            if (b.length() > 0) {
                TextView t = Ui.texto(app, b, 13, Ui.SUAVE, false);
                t.setGravity(Gravity.CENTER);
                t.setPadding(0, 0, 0, Ui.dp(app, 10));
                resumen.addView(t);
            }
        }
    }

    private View fila(JSONObject v) {
        LinearLayout t = Ui.tarjeta(app);
        t.setBackground(Ui.tocable(app, Ui.BLANCO, 12, Ui.BORDE));
        boolean cancelada = "CANCELADA".equals(Ui.s(v, "estatus"));
        double saldo = Ui.n(v, "saldo");

        LinearLayout f = Ui.horizontal(app);
        f.setGravity(Gravity.CENTER_VERTICAL);
        f.addView(Ui.texto(app, "N° " + Ui.s(v, "folio"), 16, Ui.TEXTO, true), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        if (cancelada) f.addView(Ui.chip(app, "CANCELADA", Ui.ROJO));
        else if (saldo > 0) f.addView(Ui.chip(app, "DEBE " + Ui.dinero(saldo), Ui.ROJO));
        else if ("LOCATARIO".equals(Ui.s(v, "tipo"))) f.addView(Ui.chip(app, "LOCATARIO", Ui.MORADO));
        t.addView(f);

        TextView prods = Ui.texto(app, productos(v), 14, cancelada ? Ui.SUAVE : Ui.TEXTO, false);
        prods.setMaxLines(2);
        prods.setPadding(0, Ui.dp(app, 4), 0, Ui.dp(app, 4));
        t.addView(prods);

        LinearLayout f2 = Ui.horizontal(app);
        JSONObject u = v.optJSONObject("user");
        String det = Ui.fecha(Ui.s(v, "created_at")) + "  ·  " + Dialogos.metodoTexto(Ui.s(v, "metodo"))
                + (Ui.s(v, "cliente_nombre").isEmpty() ? "" : "  ·  " + Ui.s(v, "cliente_nombre"))
                + (u == null ? "" : "  ·  " + Ui.s(u, "name"));
        f2.addView(Ui.texto(app, det, 13, Ui.SUAVE, false), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        TextView total = Ui.texto(app, Ui.dinero(Ui.n(v, "neto")), 16, cancelada ? Ui.SUAVE : Ui.TEXTO, true);
        if (cancelada) total.setPaintFlags(total.getPaintFlags() | android.graphics.Paint.STRIKE_THRU_TEXT_FLAG);
        f2.addView(total);
        t.addView(f2);

        long id = v.optLong("id");
        t.setOnClickListener(x -> app.abrir(new PVenta(id)));
        return t;
    }

    static String productos(JSONObject v) {
        JSONArray d = v.optJSONArray("detalles");
        if (d == null) return "";
        StringBuilder b = new StringBuilder();
        for (int i = 0; i < d.length(); i++) {
            JSONObject x = d.optJSONObject(i);
            if (x == null) continue;
            if (b.length() > 0) b.append(", ");
            int c = x.optInt("cantidad");
            b.append(c > 1 ? c + " × " : "").append(Ui.s(x, "nombre"));
        }
        return b.toString();
    }
}
