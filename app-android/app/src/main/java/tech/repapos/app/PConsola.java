package tech.repapos.app;

import android.app.AlertDialog;
import android.view.View;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;

import org.json.JSONObject;

/** Ficha de una consola recibida (GET /api/consolas/{id}): nota en PDF, WhatsApp, firma y entrega. */
class PConsola extends Pantalla {

    private final int id;
    private JSONObject c;
    private LinearLayout cuerpo;

    PConsola(int id) {
        this.id = id;
    }

    @Override
    String titulo() {
        return c == null ? "Consola" : "Folio " + PConsolas.folio(c);
    }

    @Override
    String accion() {
        return c != null && Sesion.puede(app, "consolas.editar") ? "✏️" : null;
    }

    @Override
    void alAccion() {
        if (c != null) app.abrir(new PConsolaForm(c));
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
        Api.get(app, "consolas/" + id, r -> pintar((JSONObject) r));
    }

    private void pintar(JSONObject x) {
        c = x;
        app.refrescarBarra();
        cuerpo.removeAllViews();
        boolean entregada = !Ui.s(x, "entregado_at").isEmpty();
        boolean edita = Sesion.puede(app, "consolas.editar");

        LinearLayout cab = Ui.tarjeta(app);
        cab.addView(Ui.texto(app, Ui.s(x, "cliente"), 20, Ui.TEXTO, true));
        cab.addView(Ui.texto(app, (Ui.s(x, "modelo_color").isEmpty() ? "" : Ui.s(x, "modelo_color") + "  ·  ")
                + (entregada ? "✅ Entregada el " + Ui.fecha(Ui.s(x, "entregado_at")) : "🔧 Por entregar"), 15, Ui.SUAVE, false));
        LinearLayout montos = Ui.horizontal(app);
        montos.setPadding(0, Ui.dp(app, 10), 0, 0);
        montos.addView(cifra("Monto", Ui.dinero(Ui.n(x, "monto")), Ui.TEXTO), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        montos.addView(cifra("Anticipo", Ui.dinero(Ui.n(x, "anticipo")), Ui.VERDE), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        double resta = x.optDouble("resta", 0);
        montos.addView(cifra("Resta", Ui.dinero(resta), resta > 0 ? Ui.ROJO : Ui.TEXTO), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        cab.addView(montos);
        cuerpo.addView(cab);

        cuerpo.addView(Ui.filaBotones(app,
                Ui.boton(app, "📄 Nota PDF", Ui.SECUNDARIO, v -> Api.archivo(app, "consolas/" + id + "/pdf",
                        r -> Sistema.guardarYOfrecer(app, (byte[]) r, "Consola-" + PConsolas.folio(x) + ".pdf", "application/pdf"))),
                Ui.s(x, "whatsapp").isEmpty() ? null : Ui.boton(app, "💬 WhatsApp", Ui.WHATSAPP, v -> Sistema.abrirFuera(app, Ui.s(x, "whatsapp")))));

        if (edita) {
            cuerpo.addView(Ui.boton(app, entregada ? "↩ Quitar entrega" : "📦 Marcar entregada", entregada ? Ui.SECUNDARIO : Ui.PRINCIPAL, v -> {
                if (entregada) entregar(false, null);
                else Dialogos.pedirTexto(app, "Entregar consola", "Garantía (ej. 30 días) — opcional", false, g -> entregar(true, g));
            }));
        }

        // firma de enterado del cliente
        cuerpo.addView(Ui.titulo(app, "Firma del cliente"));
        LinearLayout f = Ui.tarjeta(app);
        String firmado = Ui.s(x, "firmado_at");
        if (!firmado.isEmpty()) {
            f.addView(Ui.texto(app, "✅ Firmó el " + Ui.fecha(firmado), 15, Ui.VERDE, true));
            String img = Ui.s(x, "firma_imagen");
            if (img.startsWith("data:image")) {
                try {
                    byte[] b = android.util.Base64.decode(img.substring(img.indexOf(',') + 1), android.util.Base64.DEFAULT);
                    ImageView iv = new ImageView(app);
                    iv.setImageBitmap(android.graphics.BitmapFactory.decodeByteArray(b, 0, b.length));
                    iv.setAdjustViewBounds(true);
                    f.addView(iv, Ui.lp(Ui.MW, Ui.dp(app, 120)));
                } catch (Exception ignorado) {
                    // sin imagen
                }
            }
            if (edita) f.addView(Ui.boton(app, "Quitar firma", Ui.SECUNDARIO, v -> app.confirmar("Quitar firma",
                    "¿Quitar la firma para que el cliente vuelva a firmar?", "Quitar", () -> Api.delete(app, "consolas/" + id + "/firma", r -> {
                        app.aviso("Firma quitada.");
                        cargar();
                    }))));
        } else {
            f.addView(Ui.texto(app, "Sin firmar. Mándale el enlace para que firme de enterado.", 14, Ui.SUAVE, false));
            String wf = Ui.s(x, "whatsapp_firma");
            String enlace = Ui.s(x, "firma");
            f.addView(Ui.filaBotones(app,
                    wf.isEmpty() ? null : Ui.boton(app, "💬 Pedir firma", Ui.WHATSAPP, v -> Sistema.abrirFuera(app, wf)),
                    enlace.isEmpty() ? null : Ui.boton(app, "✍ Firmar aquí", Ui.SECUNDARIO, v -> Sistema.abrirFuera(app, enlace))));
        }
        cuerpo.addView(f);

        cuerpo.addView(Ui.titulo(app, "Datos"));
        LinearLayout d = Ui.tarjeta(app);
        Ui.dato(app, d, "Recibida", Ui.fecha(Ui.s(x, "created_at")));
        Ui.dato(app, d, "WhatsApp", Ui.s(x, "telefono"));
        Ui.dato(app, d, "Servicio", Ui.s(x, "servicio"));
        Ui.dato(app, d, "Serie", Ui.s(x, "serie"));
        Ui.dato(app, d, "Se entrega con", Ui.s(x, "entrega_con"));
        Ui.dato(app, d, "Observaciones", Ui.s(x, "observaciones"));
        Ui.dato(app, d, "Fecha de entrega", Ui.dia(Ui.s(x, "fecha_entrega")));
        Ui.dato(app, d, "Garantía", Ui.s(x, "garantia"));
        Ui.dato(app, d, "Recibió", Ui.s(x, "recibio"));
        Ui.dato(app, d, "Entregó", Ui.s(x, "entrego"));
        cuerpo.addView(d);

        if (Sesion.puede(app, "consolas.eliminar")) {
            cuerpo.addView(Ui.boton(app, "🗑 Eliminar", Ui.PELIGRO, v -> app.confirmar("Eliminar", "¿Eliminar la consola con folio "
                    + PConsolas.folio(x) + "?", "Eliminar", () -> Api.delete(app, "consolas/" + id, r -> {
                app.aviso("Consola eliminada.");
                app.cerrar();
            }))));
        }
    }

    private View cifra(String etiqueta, String valor, int color) {
        LinearLayout v = Ui.vertical(app);
        v.addView(Ui.texto(app, valor, 16, color, true));
        v.addView(Ui.texto(app, etiqueta, 12, Ui.SUAVE, false));
        return v;
    }

    private void entregar(boolean si, String garantia) {
        Api.post(app, "consolas/" + id + "/entregar", PReparacion.json("entregada", si, "garantia", garantia == null || garantia.isEmpty() ? null : garantia), r -> {
            app.aviso(Ui.s((JSONObject) r, "message"));
            cargar();
        }, (m, k) -> new AlertDialog.Builder(app).setTitle("No se pudo").setMessage(m).setPositiveButton("Entendido", null).show());
    }
}
