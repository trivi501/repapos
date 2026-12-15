package tech.repapos.app;

import android.view.View;
import android.widget.LinearLayout;
import android.widget.ScrollView;

import org.json.JSONArray;
import org.json.JSONObject;

/** Ficha de un equipo (GET /api/equipos/{id}): sus datos, el dueño y sus reparaciones. */
class PEquipo extends Pantalla {

    private final long id;
    private JSONObject equipo;
    private LinearLayout cuerpo;

    PEquipo(long id) {
        this.id = id;
    }

    @Override
    String titulo() {
        return equipo == null ? "Equipo" : Ui.nombreEquipo(equipo);
    }

    @Override
    String accion() {
        return Sesion.puede(app, "equipos.editar") ? "Editar" : null;
    }

    @Override
    void alAccion() {
        if (equipo != null) app.abrir(new PEquipoForm(equipo, equipo.optJSONObject("cliente")));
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
        Api.get(app, "equipos/" + id, r -> pintar((JSONObject) r));
    }

    private void pintar(JSONObject e) {
        equipo = e;
        app.refrescarBarra();
        cuerpo.removeAllViews();

        LinearLayout t = Ui.tarjeta(app);
        t.addView(Ui.texto(app, PEquipos.icono(Ui.s(e, "tipo")) + "  " + Ui.nombreEquipo(e), 20, Ui.TEXTO, true));
        Ui.dato(app, t, "Tipo", Ui.s(e, "tipo"));
        Ui.dato(app, t, "IMEI / serie", Ui.s(e, "imei"));
        Ui.dato(app, t, "Color", Ui.s(e, "color"));
        Ui.dato(app, t, "Accesorios", Ui.s(e, "accesorios"));
        Ui.dato(app, t, "Desbloqueo", Ui.s(e, "patron_desbloqueo"));
        Ui.dato(app, t, "Cómo llegó", Ui.s(e, "condicion_inicial"));
        Ui.dato(app, t, "Registrado", Ui.fecha(Ui.s(e, "created_at")));
        cuerpo.addView(t);

        JSONObject c = e.optJSONObject("cliente");
        if (c != null) {
            cuerpo.addView(Ui.titulo(app, "Dueño"));
            LinearLayout tc = Dialogos.lista(app);
            long cid = c.optLong("id");
            tc.addView(Dialogos.fila(app, "👤 " + Ui.nombreCliente(c), Ui.s(c, "telefono"), Ui.texto(app, "›", 22, Ui.SUAVE, false),
                    Sesion.puede(app, "clientes.ver") ? v -> app.abrir(new PCliente(cid)) : null));
            cuerpo.addView(tc);
            if (Sesion.puede(app, "ordenes.crear")) {
                cuerpo.addView(Ui.boton(app, "＋ Nueva reparación para este cliente", Ui.PRINCIPAL, v -> app.abrir(new PNuevaReparacion(c))));
            }
        }

        JSONArray ordenes = e.optJSONArray("ordenes_reparacion");
        cuerpo.addView(Ui.titulo(app, "Reparaciones (" + (ordenes == null ? 0 : ordenes.length()) + ")"));
        if (ordenes == null || ordenes.length() == 0) {
            cuerpo.addView(Dialogos.vacio(app, "Este equipo no tiene reparaciones."));
        } else {
            LinearLayout to = Dialogos.lista(app);
            for (int i = ordenes.length() - 1; i >= 0; i--) {
                JSONObject o = ordenes.optJSONObject(i);
                String est = Ui.s(o, "estado");
                long oid = o.optLong("id");
                to.addView(Dialogos.fila(app, "#" + Ui.s(o, "folio") + "  " + Ui.fecha(Ui.s(o, "fecha_recepcion")), Ui.s(o, "falla_reportada"),
                        Ui.chip(app, Ui.nombreEstado(est), Ui.colorEstado(est)),
                        Sesion.puede(app, "ordenes.ver") ? v -> app.abrir(new PReparacion(oid)) : null));
            }
            cuerpo.addView(to);
        }

        if (Sesion.puede(app, "equipos.eliminar")) {
            View sep = new View(app);
            cuerpo.addView(sep, Ui.lp(Ui.MW, Ui.dp(app, 12)));
            cuerpo.addView(Ui.boton(app, "🗑 Eliminar equipo", Ui.PELIGRO, v -> app.confirmar("Eliminar equipo",
                    "¿Eliminar " + Ui.nombreEquipo(e) + "? No se puede deshacer.", "Eliminar",
                    () -> Api.delete(app, "equipos/" + id, r -> {
                        app.aviso("Equipo eliminado.");
                        app.cerrar();
                    }))));
        }
    }
}
