package tech.repapos.app;

import android.app.AlertDialog;
import android.app.DatePickerDialog;
import android.net.Uri;
import android.text.Editable;
import android.text.InputType;
import android.text.TextWatcher;
import android.view.Gravity;
import android.view.View;
import android.widget.EditText;
import android.widget.HorizontalScrollView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.Calendar;
import java.util.Iterator;
import java.util.Locale;

/**
 * Corte del día y caja (GET /api/cortes): turnos, cuadre (fondo + efectivo − salidas), cobros por área y por empleado,
 * ganancia (solo el dueño), entradas y salidas. Abrir y cerrar la caja (POST /api/cortes/abrir y /cerrar).
 */
class PCorte extends Pantalla {

    private static final SimpleDateFormat ISO = new SimpleDateFormat("yyyy-MM-dd", Locale.US);

    private String dia;          // null = hoy (el día del servidor)
    private Integer turno;       // null = el abierto (o el último si el día ya cerró)
    private JSONObject datos;
    private LinearLayout cuerpo;

    @Override
    String titulo() {
        return "Corte de caja";
    }

    @Override
    String accion() {
        return datos == null ? null : "💬";
    }

    @Override
    void alAccion() {
        if (datos != null) Sistema.abrirFuera(app, "https://wa.me/?text=" + Uri.encode(textoWhatsApp()));
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        cuerpo = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        cuerpo.setPadding(p, p, p, p * 3);
        sv.addView(cuerpo);
        cargar();
        return sv;
    }

    @Override
    void alVolver() {
        cargar();
    }

    private void cargar() {
        Api.get(app, Api.ruta("cortes", "fecha", dia, "turno", turno), r -> pintar((JSONObject) r));
    }

    private boolean esHoy() {
        return dia == null || dia.equals(ISO.format(Calendar.getInstance().getTime()));
    }

    private void mover(int dias) {
        try {
            Calendar c = Calendar.getInstance();
            c.setTime(ISO.parse(Ui.s(datos, "dia")));
            c.add(Calendar.DAY_OF_MONTH, dias);
            dia = ISO.format(c.getTime());
        } catch (Exception e) {
            return;
        }
        turno = null;
        cargar();
    }

    // ------------------------------------------------------------------ pintar

    private void pintar(JSONObject x) {
        datos = x;
        app.refrescarBarra();
        cuerpo.removeAllViews();

        // día
        LinearLayout nav = Ui.horizontal(app);
        nav.setGravity(Gravity.CENTER_VERTICAL);
        nav.addView(paso("‹", v -> mover(-1)));
        TextView fecha = Ui.texto(app, diaLargo(Ui.s(x, "dia")), 16, Ui.TEXTO, true);
        fecha.setGravity(Gravity.CENTER);
        fecha.setPadding(0, Ui.dp(app, 10), 0, Ui.dp(app, 10));
        fecha.setBackground(Ui.tocable(app, Ui.BLANCO, 10, Ui.BORDE));
        fecha.setOnClickListener(v -> elegirDia());
        LinearLayout.LayoutParams lf = new LinearLayout.LayoutParams(0, Ui.WC, 1);
        lf.setMargins(Ui.dp(app, 6), 0, Ui.dp(app, 6), 0);
        nav.addView(fecha, lf);
        nav.addView(paso("›", v -> mover(1)));
        cuerpo.addView(nav);
        if (dia != null && !esHoy()) {
            TextView hoy = Ui.texto(app, "Ir a hoy", 14, Ui.AZUL, true);
            hoy.setGravity(Gravity.CENTER);
            hoy.setPadding(0, Ui.dp(app, 8), 0, 0);
            hoy.setOnClickListener(v -> {
                dia = null;
                turno = null;
                cargar();
            });
            cuerpo.addView(hoy);
        }

        // turnos
        JSONArray turnos = x.optJSONArray("turnos");
        if (turnos != null && (turnos.length() > 1 || (turnos.length() == 1 && x.optBoolean("hay_abierto")))) {
            HorizontalScrollView hs = new HorizontalScrollView(app);
            hs.setHorizontalScrollBarEnabled(false);
            LinearLayout chips = Ui.horizontal(app);
            chips.setPadding(0, Ui.dp(app, 10), 0, 0);
            View elegido = null;
            for (int i = 0; i < turnos.length(); i++) {
                JSONObject t = turnos.optJSONObject(i);
                int n = t.optInt("turno");
                TextView c = Dialogos.chipFiltro(app, "Turno " + n + " · " + horario(t, false), v -> {
                    turno = n;
                    cargar();
                });
                chips.addView(c, margen());
                if (!x.optBoolean("abierto") && x.optInt("turno") == n) elegido = c;
            }
            if (x.optBoolean("hay_abierto")) {
                TextView c = Dialogos.chipFiltro(app, "Turno " + (turnos.length() + 1) + " · abierto", v -> {
                    turno = null;
                    cargar();
                });
                chips.addView(c, margen());
                if (x.optBoolean("abierto")) elegido = c;
            }
            Dialogos.marcar(app, chips, elegido);
            hs.addView(chips);
            cuerpo.addView(hs);
        }

        pintarCaja(x);
        pintarCuadre(x);
        pintarDesglose(x);
        pintarEmpleados(x);
        pintarGanancia(x);
        pintarMovimientos(x);
    }

    private LinearLayout.LayoutParams margen() {
        LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
        lp.rightMargin = Ui.dp(app, 8);
        return lp;
    }

    private TextView paso(String s, View.OnClickListener clic) {
        TextView t = Ui.texto(app, s, 24, Ui.TEXTO, true);
        t.setGravity(Gravity.CENTER);
        t.setBackground(Ui.tocable(app, Ui.BLANCO, 10, Ui.BORDE));
        t.setLayoutParams(Ui.lp(Ui.dp(app, 52), Ui.dp(app, 48)));
        t.setOnClickListener(clic);
        return t;
    }

    /** Estado de la caja de la sucursal: abrirla o cerrarla. */
    private void pintarCaja(JSONObject x) {
        if (!Sesion.puede(app, "cortes.guardar")) return;
        JSONObject ap = x.optJSONObject("apertura");
        LinearLayout t = Ui.tarjeta(app);
        LinearLayout.LayoutParams lp = (LinearLayout.LayoutParams) t.getLayoutParams();
        lp.topMargin = Ui.dp(app, 12);
        if (ap == null) {
            t.addView(Ui.texto(app, "🔒 La caja está cerrada", 17, Ui.TEXTO, true));
            t.addView(Ui.texto(app, "Ábrela contando el fondo con que empiezas.", 14, Ui.SUAVE, false));
            View sep = new View(app);
            t.addView(sep, Ui.lp(Ui.MW, Ui.dp(app, 10)));
            t.addView(Ui.boton(app, "🔓 Abrir caja", Ui.PRINCIPAL, v -> abrirCaja(x.optDouble("fondo_sugerido", 0))));
        } else {
            JSONObject u = ap.optJSONObject("user");
            t.addView(Ui.texto(app, "🟢 Caja abierta", 17, Ui.VERDE, true));
            t.addView(Ui.texto(app, "Desde " + Ui.fecha(Ui.s(ap, "abierta_at")) + (u == null ? "" : " · " + Ui.s(u, "name"))
                    + "\nFondo: " + Ui.dinero(Ui.n(ap, "fondo")), 14, Ui.SUAVE, false));
            View sep = new View(app);
            t.addView(sep, Ui.lp(Ui.MW, Ui.dp(app, 10)));
            t.addView(Ui.boton(app, "🔒 Cerrar caja (hacer el corte)", Ui.PRINCIPAL, v -> cerrarCaja()));
        }
        cuerpo.addView(t);
    }

    private double esperado(JSONObject x, double fondo) {
        return Math.round((fondo + x.optDouble("entradas", 0) - x.optDouble("total_salidas", 0)) * 100) / 100.0;
    }

    static String textoDiferencia(double dif) {
        if (Math.abs(dif) < 0.005) return "$0.00 ✓ Cuadra";
        return dif > 0 ? Ui.dinero(dif) + " Sobra" : Ui.dinero(-dif) + " Falta";
    }

    private void pintarCuadre(JSONObject x) {
        boolean abierto = x.optBoolean("abierto");
        cuerpo.addView(Ui.titulo(app, "Cuadre del turno " + x.optInt("turno") + (abierto ? (x.optJSONObject("apertura") != null ? " (abierto)" : " (siguiente)") : "")));
        LinearLayout t = Ui.tarjeta(app);
        double fondo = x.optDouble("fondo", 0);
        monto(t, "Fondo inicial", fondo, false, Ui.TEXTO);
        monto(t, "+ Efectivo (" + x.optInt("cobros_efectivo") + " cobros)", x.optDouble("entradas", 0), false, Ui.VERDE);
        JSONArray sal = x.optJSONArray("salidas");
        monto(t, "− Salidas (" + (sal == null ? 0 : sal.length()) + ")", x.optDouble("total_salidas", 0), false, Ui.ROJO);
        double deb = esperado(x, fondo);
        monto(t, "= Debe haber en caja", deb, true, Ui.TEXTO);
        JSONObject otros = x.optJSONObject("otros_metodos");
        if (otros != null) {
            Iterator<String> k = otros.keys();
            while (k.hasNext()) {
                String m = k.next();
                TextView o = Ui.texto(app, Dialogos.metodoTexto(m) + ": " + Ui.dinero(otros.optDouble(m, 0)) + " (no está en la caja)", 13, Ui.SUAVE, false);
                o.setPadding(0, Ui.dp(app, 2), 0, 0);
                t.addView(o);
            }
        }
        JSONObject c = x.optJSONObject("corte");
        if (c != null) {
            View linea = new View(app);
            linea.setBackgroundColor(Ui.BORDE);
            LinearLayout.LayoutParams ll = Ui.lp(Ui.MW, 1);
            ll.setMargins(0, Ui.dp(app, 8), 0, Ui.dp(app, 8));
            t.addView(linea, ll);
            double contado = Ui.n(c, "contado"), retiro = Ui.n(c, "retiro");
            double dif = Math.round((contado - deb) * 100) / 100.0;
            monto(t, "Efectivo contado", contado, false, Ui.TEXTO);
            LinearLayout f = Ui.horizontal(app);
            f.setPadding(0, Ui.dp(app, 4), 0, Ui.dp(app, 4));
            f.addView(Ui.texto(app, "Diferencia", 16, Ui.TEXTO, true), new LinearLayout.LayoutParams(0, Ui.WC, 1));
            f.addView(Ui.texto(app, textoDiferencia(dif), 17, Math.abs(dif) < 0.005 ? Ui.VERDE : dif < 0 ? Ui.ROJO : Ui.AMARILLO, true));
            t.addView(f);
            monto(t, "Se retiró", retiro, false, Ui.TEXTO);
            monto(t, "Quedó de fondo", contado - retiro, false, Ui.TEXTO);
            JSONObject u = c.optJSONObject("user");
            String det = (Ui.s(c, "notas").isEmpty() ? "" : "Notas: " + Ui.s(c, "notas") + "\n") + (u == null ? "" : "Hizo el corte: " + Ui.s(u, "name"));
            if (!det.isEmpty()) {
                TextView n = Ui.texto(app, det, 13, Ui.SUAVE, false);
                n.setPadding(0, Ui.dp(app, 6), 0, 0);
                t.addView(n);
            }
            if (x.optBoolean("cambios_despues")) {
                TextView a = Ui.texto(app, "⚠ Hubo cobros o salidas después de guardar este corte: los totales de arriba ya los incluyen.", 13, Ui.AMARILLO, true);
                a.setPadding(0, Ui.dp(app, 6), 0, 0);
                t.addView(a);
            }
        } else if (abierto) {
            TextView n = Ui.texto(app, "El turno sigue abierto: el conteo, el retiro y la diferencia se ven al cerrar la caja.", 13, Ui.SUAVE, false);
            n.setPadding(0, Ui.dp(app, 6), 0, 0);
            t.addView(n);
        }
        cuerpo.addView(t);
    }

    private void pintarDesglose(JSONObject x) {
        JSONArray d = x.optJSONArray("desglose");
        if (d == null || d.length() == 0) return;
        cuerpo.addView(Ui.titulo(app, "Cobros por área"));
        LinearLayout l = Dialogos.lista(app);
        for (int i = 0; i < d.length(); i++) {
            JSONObject a = d.optJSONObject(i);
            StringBuilder det = new StringBuilder(a.optInt("cobros") + " cobro(s)");
            for (String m : Dialogos.METODOS) {
                double v = a.optDouble(m, 0);
                if (v != 0) det.append("  ·  ").append(Dialogos.metodoTexto(m)).append(" ").append(Ui.dinero(v));
            }
            l.addView(Dialogos.fila(app, Ui.s(a, "texto"), det, Ui.texto(app, Ui.dinero(a.optDouble("total", 0)), 15, Ui.TEXTO, true), null));
        }
        cuerpo.addView(l);
    }

    private void pintarEmpleados(JSONObject x) {
        JSONArray e = x.optJSONArray("por_empleado");
        if (e == null || e.length() < 2) return;
        cuerpo.addView(Ui.titulo(app, "Por empleado"));
        LinearLayout l = Dialogos.lista(app);
        for (int i = 0; i < e.length(); i++) {
            JSONObject p = e.optJSONObject(i);
            String det = p.optInt("cobros") + " cobro(s)  ·  efectivo " + Ui.dinero(p.optDouble("efectivo", 0))
                    + (p.optDouble("otros", 0) != 0 ? "  ·  otros " + Ui.dinero(p.optDouble("otros", 0)) : "")
                    + (p.optDouble("salidas", 0) != 0 ? "  ·  salidas " + Ui.dinero(p.optDouble("salidas", 0)) : "");
            l.addView(Dialogos.fila(app, Ui.s(p, "nombre"), det,
                    Ui.texto(app, Ui.dinero(p.optDouble("efectivo", 0) + p.optDouble("otros", 0)), 15, Ui.TEXTO, true), null));
        }
        cuerpo.addView(l);
    }

    private void pintarGanancia(JSONObject x) {
        JSONObject g = x.optJSONObject("ganancia");
        if (g == null) return;
        cuerpo.addView(Ui.titulo(app, "Ganancia del turno 🔒 solo el dueño"));
        LinearLayout t = Ui.tarjeta(app);
        JSONObject r = g.optJSONObject("reparaciones"), v = g.optJSONObject("ventas"), te = g.optJSONObject("telefonos");
        if (r != null) monto(t, "Reparaciones (" + r.optInt("cantidad") + ")", r.optDouble("ganancia", 0), false, Ui.TEXTO);
        if (v != null) monto(t, "Ventas (" + v.optInt("cantidad") + ")", v.optDouble("ganancia", 0), false, Ui.TEXTO);
        if (te != null) monto(t, "Teléfonos entregados (" + te.optInt("cantidad") + ")", te.optDouble("ganancia", 0), false, Ui.TEXTO);
        monto(t, "Total", g.optDouble("total", 0), true, Ui.VERDE);
        if (r != null && r.optInt("sin_costos") > 0) {
            TextView a = Ui.texto(app, r.optInt("sin_costos") + " reparación(es) sin costos capturados: su ganancia sale completa.", 13, Ui.SUAVE, false);
            a.setPadding(0, Ui.dp(app, 4), 0, 0);
            t.addView(a);
        }
        cuerpo.addView(t);
    }

    private void pintarMovimientos(JSONObject x) {
        JSONArray pagos = x.optJSONArray("pagos");
        cuerpo.addView(Ui.titulo(app, "Entradas: cobros (" + (pagos == null ? 0 : pagos.length()) + ")"));
        if (pagos == null || pagos.length() == 0) {
            cuerpo.addView(Dialogos.vacio(app, "Sin cobros en este turno."));
        } else {
            LinearLayout l = Dialogos.lista(app);
            for (int i = 0; i < pagos.length(); i++) {
                JSONObject p = pagos.optJSONObject(i);
                double m = Ui.n(p, "monto");
                String titulo = Ui.s(p, "descripcion").isEmpty() ? Ui.s(p, "concepto") : Ui.s(p, "descripcion");
                l.addView(Dialogos.fila(app, titulo, Ui.hora(Ui.s(p, "fecha")) + "  ·  " + Ui.s(p, "concepto") + "  ·  " + Dialogos.metodoTexto(Ui.s(p, "metodo")),
                        Ui.texto(app, Ui.dinero(m), 15, m < 0 ? Ui.ROJO : Ui.TEXTO, true), null));
            }
            cuerpo.addView(l);
        }

        JSONArray sal = x.optJSONArray("salidas");
        cuerpo.addView(Ui.titulo(app, "Salidas de dinero (" + (sal == null ? 0 : sal.length()) + ")"));
        if (sal != null && sal.length() > 0) {
            LinearLayout l = Dialogos.lista(app);
            for (int i = 0; i < sal.length(); i++) {
                JSONObject s = sal.optJSONObject(i);
                l.addView(Dialogos.fila(app, Ui.s(s, "concepto"), Ui.hora(Ui.s(s, "fecha")) + (Ui.s(s, "categoria").isEmpty() ? "" : "  ·  " + Ui.s(s, "categoria")),
                        Ui.texto(app, "−" + Ui.dinero(Ui.n(s, "monto")), 15, Ui.ROJO, true), null));
            }
            cuerpo.addView(l);
        }
        if (Sesion.puede(app, "salidas.ver")) {
            cuerpo.addView(Ui.boton(app, "💸 Agregar o ver salidas", Ui.SECUNDARIO, v -> app.abrir(new PSalidas())));
        }
    }

    private void monto(LinearLayout dentro, String etiqueta, double valor, boolean negrita, int color) {
        LinearLayout f = Ui.horizontal(app);
        f.setPadding(0, Ui.dp(app, 3), 0, Ui.dp(app, 3));
        f.addView(Ui.texto(app, etiqueta, negrita ? 16 : 15, negrita ? Ui.TEXTO : Ui.SUAVE, negrita), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        f.addView(Ui.texto(app, Ui.dinero(valor), negrita ? 19 : 15, color, true));
        dentro.addView(f);
    }

    // ------------------------------------------------------------------ textos

    private static String diaLargo(String dia) {
        try {
            String s = new SimpleDateFormat("EEEE d 'de' MMMM yyyy", new Locale("es", "MX")).format(ISO.parse(dia));
            return s.substring(0, 1).toUpperCase() + s.substring(1);
        } catch (Exception e) {
            return dia;
        }
    }

    /** "08:00 a 15:30" (el fin del día se ve como 24:00). */
    private static String horario(JSONObject t, boolean abierto) {
        String fin = abierto ? "ahora" : Ui.hora(Ui.s(t, "hasta"));
        if ("00:00".equals(fin)) fin = "24:00";
        return Ui.hora(Ui.s(t, "desde")) + " a " + fin;
    }

    private String textoWhatsApp() {
        JSONObject x = datos;
        JSONObject taller = Sesion.usuario(app).optJSONObject("taller");
        double fondo = x.optDouble("fondo", 0);
        JSONObject c = x.optJSONObject("corte");
        double contado = c == null ? 0 : Ui.n(c, "contado"), retiro = c == null ? 0 : Ui.n(c, "retiro");
        double deb = esperado(x, fondo);
        StringBuilder b = new StringBuilder();
        b.append("*Corte de caja").append(taller == null ? "" : " - " + Ui.s(taller, "nombre")).append("*\n");
        b.append(diaLargo(Ui.s(x, "dia"))).append(" · Turno ").append(x.optInt("turno")).append(" (").append(horario(x, x.optBoolean("abierto"))).append(")\n\n");
        b.append("*Cobros*\n");
        JSONArray d = x.optJSONArray("desglose");
        if (d == null || d.length() == 0) b.append("• Sin cobros\n");
        else for (int i = 0; i < d.length(); i++) b.append("• ").append(Ui.s(d.optJSONObject(i), "texto")).append(": ").append(Ui.dinero(d.optJSONObject(i).optDouble("total", 0))).append("\n");
        b.append("Efectivo: ").append(Ui.dinero(x.optDouble("entradas", 0))).append("\n");
        JSONObject otros = x.optJSONObject("otros_metodos");
        if (otros != null) {
            Iterator<String> k = otros.keys();
            while (k.hasNext()) {
                String m = k.next();
                b.append(Dialogos.metodoTexto(m)).append(": ").append(Ui.dinero(otros.optDouble(m, 0))).append(" (no está en caja)\n");
            }
        }
        b.append("\n*Caja*\n");
        b.append("Fondo: ").append(Ui.dinero(fondo)).append("\n");
        b.append("+ Efectivo: ").append(Ui.dinero(x.optDouble("entradas", 0))).append("\n");
        b.append("- Salidas: ").append(Ui.dinero(x.optDouble("total_salidas", 0))).append("\n");
        b.append("= Debe haber: ").append(Ui.dinero(deb)).append("\n");
        if (c != null) {
            b.append("Contado: ").append(Ui.dinero(contado)).append("\n");
            b.append("*").append(textoDiferencia(Math.round((contado - deb) * 100) / 100.0)).append("*\n");
            b.append("Retiro: ").append(Ui.dinero(retiro)).append("\n");
            b.append("Queda de fondo: ").append(Ui.dinero(contado - retiro)).append("\n");
        }
        JSONArray e = x.optJSONArray("por_empleado");
        if (e != null && e.length() > 1) {
            b.append("\n*Por empleado*\n");
            for (int i = 0; i < e.length(); i++) {
                JSONObject p = e.optJSONObject(i);
                b.append("• ").append(Ui.s(p, "nombre")).append(": ").append(Ui.dinero(p.optDouble("efectivo", 0) + p.optDouble("otros", 0)))
                        .append(" (").append(p.optInt("cobros")).append(" cobros)\n");
            }
        }
        JSONObject g = x.optJSONObject("ganancia");
        if (g != null) b.append("\n*Ganancia: ").append(Ui.dinero(g.optDouble("total", 0))).append("*\n");
        return b.toString().trim();
    }

    // ------------------------------------------------------------------ acciones

    private void elegirDia() {
        Calendar c = Calendar.getInstance();
        try {
            c.setTime(ISO.parse(Ui.s(datos, "dia")));
        } catch (Exception ignorado) {
            // hoy
        }
        new DatePickerDialog(app, (v, a, m, d) -> {
            Calendar n = Calendar.getInstance();
            n.set(a, m, d);
            dia = ISO.format(n.getTime());
            turno = null;
            cargar();
        }, c.get(Calendar.YEAR), c.get(Calendar.MONTH), c.get(Calendar.DAY_OF_MONTH)).show();
    }

    private void abrirCaja(double sugerido) {
        LinearLayout caja = Dialogos.caja(app);
        caja.addView(Ui.texto(app, "Cuenta el efectivo con que empieza la caja.", 14, Ui.SUAVE, false));
        EditText fondo = Ui.campo(app, "0.00", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        fondo.setText(Dialogos.sinCeros(sugerido));
        fondo.setSelectAllOnFocus(true);
        caja.addView(Ui.etiquetado(app, "Fondo inicial", fondo));
        EditText notas = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        caja.addView(Ui.etiquetado(app, "Notas", notas));
        AlertDialog d = new AlertDialog.Builder(app).setTitle("Abrir caja").setView(caja)
                .setPositiveButton("Abrir", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(o -> {
            fondo.requestFocus();
            d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
                double f = Dialogos.numero(fondo);
                if (Double.isNaN(f) || f < 0) {
                    fondo.setError("Escribe el fondo (puede ser 0)");
                    return;
                }
                d.dismiss();
                Api.post(app, "cortes/abrir", PReparacion.json("fondo", f, "notas", notas.getText().toString().trim()), r -> {
                    app.aviso(Ui.s((JSONObject) r, "message"));
                    dia = null;
                    turno = null;
                    cargar();
                }, this::error);
            });
        });
        d.show();
    }

    /** Se cuenta el efectivo; por defecto se deja el mismo fondo y se retira lo demás. */
    private void cerrarCaja() {
        JSONObject ap = datos.optJSONObject("apertura");
        if (ap == null) return;
        String diaCaja = Ui.s(ap, "fecha").length() >= 10 ? Ui.s(ap, "fecha").substring(0, 10) : null;
        // si la caja se abrió otro día (se quedó abierta), se cuadra con el turno de ese día
        if (diaCaja != null && !diaCaja.equals(Ui.s(datos, "dia"))) {
            Api.get(app, Api.ruta("cortes", "fecha", diaCaja), r -> dialogoCerrar((JSONObject) r));
        } else if (!datos.optBoolean("abierto")) {
            Api.get(app, Api.ruta("cortes", "fecha", diaCaja), r -> dialogoCerrar((JSONObject) r));
        } else {
            dialogoCerrar(datos);
        }
    }

    private void dialogoCerrar(JSONObject x) {
        JSONObject ap = x.optJSONObject("apertura");
        double fondo = ap == null ? x.optDouble("fondo", 0) : Ui.n(ap, "fondo");
        double deb = esperado(x, fondo);
        LinearLayout caja = Dialogos.caja(app);
        caja.addView(Ui.texto(app, "Fondo " + Ui.dinero(fondo) + " + efectivo " + Ui.dinero(x.optDouble("entradas", 0))
                + " − salidas " + Ui.dinero(x.optDouble("total_salidas", 0)), 14, Ui.SUAVE, false));
        TextView debe = Ui.texto(app, "Debe haber: " + Ui.dinero(deb), 18, Ui.TEXTO, true);
        debe.setPadding(0, Ui.dp(app, 4), 0, Ui.dp(app, 4));
        caja.addView(debe);
        EditText contado = Ui.campo(app, "0.00", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        caja.addView(Ui.etiquetado(app, "Efectivo contado", contado));
        TextView dif = Ui.texto(app, "", 16, Ui.TEXTO, true);
        dif.setPadding(0, Ui.dp(app, 6), 0, 0);
        caja.addView(dif);
        EditText retiro = Ui.campo(app, "0.00", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        caja.addView(Ui.etiquetado(app, "Se retira (lo demás queda de fondo)", retiro));
        TextView queda = Ui.texto(app, "", 14, Ui.SUAVE, false);
        queda.setPadding(0, Ui.dp(app, 4), 0, 0);
        caja.addView(queda);
        EditText notas = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        caja.addView(Ui.etiquetado(app, "Notas", notas));
        ScrollView sv = new ScrollView(app);
        sv.addView(caja);

        boolean[] retiroEscrito = {false};
        boolean[] escribiendo = {false};
        Runnable recalcular = () -> {
            double c = Dialogos.numero(contado);
            if (Double.isNaN(c)) {
                dif.setText("");
                queda.setText("");
                return;
            }
            double d = Math.round((c - deb) * 100) / 100.0;
            dif.setText("Diferencia: " + textoDiferencia(d));
            dif.setTextColor(Math.abs(d) < 0.005 ? Ui.VERDE : d < 0 ? Ui.ROJO : Ui.AMARILLO);
            if (!retiroEscrito[0]) {
                escribiendo[0] = true;
                retiro.setText(Dialogos.sinCeros(Math.max(0, Math.round((c - fondo) * 100) / 100.0)));
                escribiendo[0] = false;
            }
            double r = Dialogos.numero(retiro);
            queda.setText("Queda de fondo: " + Ui.dinero(c - (Double.isNaN(r) ? 0 : r)));
        };
        contado.addTextChangedListener(cambio(recalcular));
        retiro.addTextChangedListener(cambio(() -> {
            if (escribiendo[0]) return;   // lo puso recalcular: no volver a calcular (sería un ciclo sin fin)
            retiroEscrito[0] = true;
            recalcular.run();
        }));

        AlertDialog d = new AlertDialog.Builder(app).setTitle("Cerrar caja · turno " + x.optInt("turno")).setView(sv)
                .setPositiveButton("Cerrar caja", null).setNegativeButton("Cancelar", null).create();
        d.setOnShowListener(o -> {
            contado.requestFocus();
            d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
                double c = Dialogos.numero(contado);
                if (Double.isNaN(c) || c < 0) {
                    contado.setError("Escribe cuánto contaste");
                    return;
                }
                double r = Dialogos.numero(retiro);
                if (Double.isNaN(r)) r = 0;
                if (r > c) {
                    retiro.setError("No puedes retirar más de lo que contaste");
                    return;
                }
                double dd = Math.round((c - deb) * 100) / 100.0;
                double ret = r;
                app.confirmar("Cerrar caja", "¿Cerrar la caja con " + Ui.dinero(c) + " contados?"
                        + (Math.abs(dd) < 0.005 ? "" : "\n\nOjo: " + textoDiferencia(dd) + "."), "Cerrar caja", () -> {
                    d.dismiss();
                    Api.post(app, "cortes/cerrar", PReparacion.json("contado", c, "retiro", ret, "notas", notas.getText().toString().trim()), res -> {
                        JSONObject o2 = (JSONObject) res;
                        JSONObject corte = o2.optJSONObject("corte");
                        String msg = Ui.s(o2, "message");
                        if (corte != null) msg += "\n\nContado: " + Ui.dinero(Ui.n(corte, "contado"))
                                + "\n" + textoDiferencia(Ui.n(corte, "diferencia"))
                                + "\nRetiro: " + Ui.dinero(Ui.n(corte, "retiro"))
                                + "\nQueda de fondo: " + Ui.dinero(Ui.n(corte, "fondo_siguiente"));
                        new AlertDialog.Builder(app).setTitle("✅ Caja cerrada").setMessage(msg)
                                .setPositiveButton("Listo", null)
                                .setNeutralButton("💬 WhatsApp", (a, b) -> Sistema.abrirFuera(app, "https://wa.me/?text=" + Uri.encode(textoWhatsApp())))
                                .show();
                        dia = Ui.s(o2, "fecha").isEmpty() ? null : Ui.s(o2, "fecha");
                        turno = corte == null ? null : corte.optInt("turno");
                        cargar();
                    }, this::error);
                });
            });
        });
        d.show();
    }

    private static TextWatcher cambio(Runnable r) {
        return new TextWatcher() {
            public void beforeTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void onTextChanged(CharSequence s, int a, int b, int c) {
            }

            public void afterTextChanged(Editable s) {
                r.run();
            }
        };
    }

    private void error(String m, int c) {
        new AlertDialog.Builder(app).setTitle("No se pudo").setMessage(m).setPositiveButton("Entendido", null).show();
    }
}
