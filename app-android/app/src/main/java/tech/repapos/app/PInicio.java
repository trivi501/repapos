package tech.repapos.app;

import android.view.Gravity;
import android.view.View;
import android.widget.HorizontalScrollView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Inicio: accesos rápidos y el resumen de los últimos 7 días (GET /api/panel), solo lo que el usuario puede ver. */
class PInicio extends Pantalla {

    private LinearLayout lista;
    private LinearLayout resumen;

    @Override
    String titulo() {
        JSONObject t = Sesion.usuario(app).optJSONObject("taller");
        String n = t == null ? "" : Ui.s(t, "nombre");
        return n.isEmpty() ? "RepaPOS" : n;
    }

    private LinearLayout version;

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        lista = Ui.vertical(app);
        int p = Ui.dp(app, 14);
        lista.setPadding(p, p, p, p * 2);
        sv.addView(lista);

        JSONObject u = Sesion.usuario(app);
        String nombre = Ui.s(u, "name");
        if (nombre.contains(" ")) nombre = nombre.substring(0, nombre.indexOf(' '));
        TextView hola = Ui.texto(app, "Hola, " + nombre, 24, Ui.TEXTO, true);
        hola.setPadding(Ui.dp(app, 4), Ui.dp(app, 4), 0, Ui.dp(app, 8));
        lista.addView(hola);

        version = Ui.vertical(app);
        lista.addView(version);
        sv.post(this::pintarVersion);

        JSONObject taller = u.optJSONObject("taller");
        if (taller != null && !taller.optBoolean("vigente", true)) {
            LinearLayout aviso = Ui.tarjeta(app);
            aviso.setBackground(Ui.fondo(app, 0xFFFEF2F2, 12, 0xFFFCA5A5));
            aviso.addView(Ui.texto(app, "Suscripción: " + Ui.s(taller, "estado_texto"), 15, Ui.ROJO, true));
            aviso.addView(Ui.texto(app, "Toca aquí para renovarla.", 14, Ui.TEXTO, false));
            aviso.setOnClickListener(v -> app.abrirWeb("/ajustes/suscripcion"));
            lista.addView(aviso);
        }

        // accesos rápidos
        LinearLayout f1 = Ui.filaBotones(app,
                Sesion.puede(app, "ordenes.crear") ? Ui.boton(app, "＋ Nueva reparación", Ui.PRINCIPAL, v -> app.abrir(new PNuevaReparacion(null))) : null,
                Sesion.puede(app, "ordenes.ver") ? Ui.boton(app, "🔧 Reparaciones", Ui.SECUNDARIO, v -> app.abrir(new PReparaciones(null, 0))) : null);
        lista.addView(f1);
        LinearLayout f3 = Ui.filaBotones(app,
                Sesion.puede(app, "ventas.crear") ? Ui.boton(app, "🛒 Nueva venta", Ui.PRINCIPAL, v -> app.abrir(new PNuevaVenta())) : null,
                Sesion.puede(app, "ventas.ver") ? Ui.boton(app, "🧾 Ventas", Ui.SECUNDARIO, v -> app.abrir(new PVentas())) : null);
        if (f3.getChildCount() > 0) lista.addView(f3);
        if (Sesion.puede(app, "inventario.ver") || Sesion.puede(app, "ordenes.ver")) {
            lista.addView(Ui.filaBotones(app, Ui.boton(app, "📷 Escanear código o QR", Ui.SECUNDARIO, v -> Escaner.buscar(app))));
        }
        LinearLayout f2 = Ui.filaBotones(app,
                Sesion.puede(app, "clientes.ver") ? Ui.boton(app, "👥 Clientes", Ui.SECUNDARIO, v -> app.abrir(new PClientes())) : null,
                Sesion.puede(app, "inventario.ver") ? Ui.boton(app, "📦 Inventario", Ui.SECUNDARIO, v -> app.abrir(new PInventario())) : null);
        if (f2.getChildCount() > 0) lista.addView(f2);
        LinearLayout f5 = Ui.filaBotones(app,
                Sesion.puede(app, "cortes.ver") ? Ui.boton(app, "💵 Corte y caja", Ui.SECUNDARIO, v -> app.abrir(new PCorte())) : null,
                Sesion.puede(app, "telefonos.ver") ? Ui.boton(app, "☎ Locatarios", Ui.SECUNDARIO, v -> app.abrir(new PTelefonos())) : null);
        if (f5.getChildCount() > 0) lista.addView(f5);
        LinearLayout f4 = Ui.filaBotones(app,
                Sesion.puede(app, "equipos.ver") ? Ui.boton(app, "📱 Equipos", Ui.SECUNDARIO, v -> app.abrir(new PEquipos())) : null,
                Sesion.puede(app, "consolas.ver") ? Ui.boton(app, "🎮 Consolas", Ui.SECUNDARIO, v -> app.abrir(new PConsolas())) : null);
        if (f4.getChildCount() > 0) lista.addView(f4);
        lista.addView(Ui.boton(app, "☰ Más módulos", Ui.SECUNDARIO, v -> app.abrirMenu()));

        resumen = Ui.vertical(app);
        lista.addView(resumen);
        cargar();
        actualizarUsuario();
        return sv;
    }

    @Override
    void alVolver() {
        cargar();
        pintarVersion();
    }

    /** El aviso de versión nueva, solo con Inicio a la vista. */
    void pintarVersion() {
        if (app.arriba() != this || version == null) return;
        NuevaVersion.pintar(app, version);
        NuevaVersion.revisar(app);
    }

    /** Permisos, módulos y taller al día (pueden cambiar desde la web). */
    private void actualizarUsuario() {
        Api.get(app, "me", r -> {
            Sesion.usuario(app, (JSONObject) r);
            app.refrescarBarra();
        }, (m, c) -> {
        });
    }

    private void cargar() {
        Api.get(app, "panel?dias=7", r -> pintar((JSONObject) r), (m, c) -> {
            resumen.removeAllViews();
            if (c != 403) {
                TextView t = Ui.texto(app, m, 14, Ui.ROJO, false);
                t.setPadding(Ui.dp(app, 4), Ui.dp(app, 16), 0, 0);
                resumen.addView(t);
            }
        });
    }

    private void pintar(JSONObject o) {
        resumen.removeAllViews();

        JSONObject rep = o.optJSONObject("reparaciones");
        JSONObject ing = o.optJSONObject("ingresos");
        JSONObject ven = o.optJSONObject("ventas");

        if (rep != null || ing != null || ven != null) {
            resumen.addView(Ui.titulo(app, "Últimos 7 días"));
            LinearLayout cuadros = Ui.horizontal(app);
            if (rep != null) {
                cuadros.addView(cuadro(String.valueOf(rep.optInt("abiertas")), "En el taller", Ui.AZUL, v -> app.abrir(new PReparaciones("abiertas", 0))), Ui.lp(app, 0, Ui.WC, 1, 4));
                cuadros.addView(cuadro(String.valueOf(rep.optInt("recibidas")), "Recibidas", Ui.MORADO, null), Ui.lp(app, 0, Ui.WC, 1, 4));
                cuadros.addView(cuadro(String.valueOf(rep.optInt("entregadas")), "Entregadas", Ui.VERDE, v -> app.abrir(new PReparaciones("entregadas", 0))), Ui.lp(app, 0, Ui.WC, 1, 4));
            }
            if (cuadros.getChildCount() > 0) resumen.addView(cuadros);
            LinearLayout dinero = Ui.horizontal(app);
            if (ing != null) dinero.addView(cuadro(Ui.dinero(ing.optDouble("total_cobrado")), "Cobrado", Ui.VERDE, null), Ui.lp(app, 0, Ui.WC, 1, 4));
            if (ven != null) dinero.addView(cuadro(Ui.dinero(ven.optDouble("total")), ven.optInt("numero") + " ventas", Ui.NARANJA, null), Ui.lp(app, 0, Ui.WC, 1, 4));
            if (dinero.getChildCount() > 0) resumen.addView(dinero);
        }

        if (rep != null) {
            JSONArray estados = rep.optJSONArray("estados");
            if (estados != null && estados.length() > 0) {
                resumen.addView(Ui.titulo(app, "Reparaciones abiertas por estatus"));
                HorizontalScrollView hs = new HorizontalScrollView(app);
                hs.setHorizontalScrollBarEnabled(false);
                LinearLayout fila = Ui.horizontal(app);
                for (int i = 0; i < estados.length(); i++) {
                    JSONObject e = estados.optJSONObject(i);
                    String est = Ui.s(e, "estado");
                    TextView c = Ui.chip(app, Ui.nombreEstado(est) + "  " + e.optInt("valor"), Ui.colorEstado(est));
                    c.setTextSize(15);
                    c.setPadding(Ui.dp(app, 14), Ui.dp(app, 8), Ui.dp(app, 14), Ui.dp(app, 8));
                    c.setOnClickListener(v -> app.abrir(new PReparaciones(est, 0)));
                    LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
                    lp.rightMargin = Ui.dp(app, 8);
                    fila.addView(c, lp);
                }
                hs.addView(fila);
                resumen.addView(hs);
            }

            JSONArray porEntregar = rep.optJSONArray("por_entregar");
            if (porEntregar != null && porEntregar.length() > 0) {
                resumen.addView(Ui.titulo(app, "Listas para entregar"));
                LinearLayout t = Ui.tarjeta(app);
                t.setPadding(0, Ui.dp(app, 4), 0, Ui.dp(app, 4));
                for (int i = 0; i < porEntregar.length(); i++) {
                    JSONObject x = porEntregar.optJSONObject(i);
                    LinearLayout f = Ui.horizontal(app);
                    f.setPadding(Ui.dp(app, 14), Ui.dp(app, 10), Ui.dp(app, 14), Ui.dp(app, 10));
                    f.setBackground(Ui.tocable(app, Ui.BLANCO, 0, 0));
                    LinearLayout izq = Ui.vertical(app);
                    izq.addView(Ui.texto(app, "#" + Ui.s(x, "folio") + "  " + Ui.s(x, "cliente"), 15, Ui.TEXTO, true));
                    izq.addView(Ui.texto(app, Ui.s(x, "equipo"), 14, Ui.SUAVE, false));
                    f.addView(izq, new LinearLayout.LayoutParams(0, Ui.WC, 1));
                    double saldo = x.optDouble("saldo", 0);
                    if (saldo > 0) f.addView(Ui.texto(app, "Debe " + Ui.dinero(saldo), 14, Ui.ROJO, true));
                    long id = x.optLong("id");
                    f.setOnClickListener(v -> app.abrir(new PReparacion(id)));
                    t.addView(f);
                }
                resumen.addView(t);
            }
        }
    }

    private LinearLayout cuadro(String valor, String etiqueta, int color, View.OnClickListener clic) {
        LinearLayout c = Ui.vertical(app);
        c.setGravity(Gravity.CENTER);
        int p = Ui.dp(app, 12);
        c.setPadding(p, p, p, p);
        c.setBackground(Ui.tocable(app, Ui.BLANCO, 12, Ui.BORDE));
        TextView v = Ui.texto(app, valor, 22, color, true);
        v.setGravity(Gravity.CENTER);
        v.setSingleLine(true);
        c.addView(v);
        TextView e = Ui.texto(app, etiqueta, 13, Ui.SUAVE, false);
        e.setGravity(Gravity.CENTER);
        c.addView(e);
        if (clic != null) c.setOnClickListener(clic);
        return c;
    }
}
