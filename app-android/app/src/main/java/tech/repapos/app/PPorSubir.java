package tech.repapos.app;

import android.app.AlertDialog;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;

import org.json.JSONObject;

import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

/** Copia de la tablet: cuándo se actualizó, lo que falta por subir y lo que el servidor no aceptó, para corregirlo. */
class PPorSubir extends Pantalla {

    /** Nombres de los datos que se pueden corregir. Los que no están aquí no se muestran. */
    private static final String[][] CAMPOS = {
            {"nombre", "Nombre"}, {"apellido", "Apellido"}, {"telefono", "Teléfono"}, {"telefono2", "Otro teléfono"}, {"email", "Correo"},
            {"direccion", "Dirección"}, {"marca", "Marca"}, {"modelo", "Modelo"}, {"imei", "IMEI / serie"}, {"color", "Color"}, {"accesorios", "Accesorios"},
            {"falla_reportada", "Falla"}, {"observaciones", "Observaciones"}, {"costo_estimado", "Costo estimado"}, {"notas_cliente", "Notas para el cliente"},
            {"locatario", "Locatario"}, {"whatsapp", "WhatsApp"}, {"serie", "Serie"}, {"trabajo", "Trabajo"}, {"notas", "Notas"}, {"total", "Total"},
            {"pagado", "Pagado"}, {"monto", "Monto"}, {"motivo", "Motivo"}, {"motivo_no_quedo", "Motivo"}, {"descuento", "Descuento"},
            {"cliente_nombre", "Nombre del cliente"}, {"cliente_telefono", "Teléfono del cliente"},
    };

    private LinearLayout cuerpo;

    @Override
    String titulo() {
        return "Copia y cambios por subir";
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        cuerpo = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        cuerpo.setPadding(p, p, p, p * 3);
        sv.addView(cuerpo);
        pintar();
        return sv;
    }

    @Override
    void alVolver() {
        pintar();
    }

    void pintar() {
        cuerpo.removeAllViews();
        Copia k = Copia.de(app);
        int usuario = Sesion.usuarioId(app);

        LinearLayout t = Ui.tarjeta(app);
        boolean fuera = Sincro.fuera();
        t.addView(Ui.texto(app, fuera ? "📴 Sin conexión" : "🟢 Con conexión", 18, fuera ? Ui.AMARILLO : Ui.VERDE, true));
        String hora = App.cuando(k.numero("actualizada"));
        Ui.dato(app, t, "Última actualización", hora.isEmpty() ? "Todavía no se guarda la copia" : hora);
        if (Sincro.haciendo != null) Ui.dato(app, t, "Ahora", Sincro.haciendo);
        if (Sincro.detenido != null) t.addView(Ui.texto(app, Sincro.detenido, 14, Ui.ROJO, false));
        textoSuave(t, "Sin internet puedes consultar, recibir equipos y teléfonos, cambiar estatus, entregar, cobrar abonos, vender y tomar fotos, hasta "
                + Copia.DIAS + " días seguidos. Al volver la señal todo sube solo.");
        t.addView(Ui.boton(app, "🔄 Actualizar ahora", Ui.SECUNDARIO, v -> {
            Sincro.ya();
            app.aviso("Revisando la conexión…");
        }));
        cuerpo.addView(t);

        List<Copia.Pendiente> mal = new ArrayList<>(), bien = new ArrayList<>();
        for (Copia.Pendiente p : k.pendientes(usuario)) (Copia.ERROR.equals(p.estado) ? mal : bien).add(p);

        if (!mal.isEmpty()) {
            cuerpo.addView(Ui.titulo(app, "Por corregir (" + mal.size() + ")"));
            for (Copia.Pendiente p : mal) cuerpo.addView(tarjeta(k, p));
        }
        if (!bien.isEmpty()) {
            cuerpo.addView(Ui.titulo(app, "Por subir (" + bien.size() + ")"));
            LinearLayout l = Dialogos.lista(app);
            for (Copia.Pendiente p : bien) {
                String detalle = App.cuando(p.capturado) + (p.error != null ? "\n" + p.error : "");
                l.addView(Dialogos.fila(app, p.titulo, detalle, Copia.ESPERA.equals(p.estado) ? Ui.chip(app, "EN ESPERA", Ui.AMARILLO) : null, v -> quitar(k, p)));
            }
            cuerpo.addView(l);
        }
        List<Object[]> avisos = k.avisos(usuario);
        if (!avisos.isEmpty()) {
            cuerpo.addView(Ui.titulo(app, "Para revisar (" + avisos.size() + ")"));
            for (Object[] a : avisos) {
                LinearLayout c = Ui.tarjeta(app);
                c.addView(Ui.texto(app, (String) a[1], 15, Ui.TEXTO, false));
                c.addView(Ui.boton(app, "Ya lo revisé", Ui.SECUNDARIO, v -> {
                    k.avisoVisto((Long) a[0]);
                    cambio();
                }));
                cuerpo.addView(c);
            }
        }
        if (mal.isEmpty() && bien.isEmpty() && avisos.isEmpty()) cuerpo.addView(Dialogos.vacio(app, "No hay cambios por subir."));
        int otros = k.deOtros(usuario);
        if (otros > 0) textoSuave(cuerpo, "En esta tablet hay " + otros + " cambio(s) por subir de otro usuario. Suben cuando esa persona vuelva a entrar aquí.");
    }

    private void textoSuave(LinearLayout l, String s) {
        android.widget.TextView v = Ui.texto(app, s, 14, Ui.SUAVE, false);
        v.setPadding(0, Ui.dp(app, 8), 0, Ui.dp(app, 8));
        l.addView(v);
    }

    private void cambio() {
        pintar();
        Sincro.avisar();
    }

    private View tarjeta(Copia k, Copia.Pendiente p) {
        LinearLayout c = Ui.tarjeta(app);
        c.addView(Ui.texto(app, p.titulo, 16, Ui.TEXTO, true));
        c.addView(Ui.texto(app, "Se hizo el " + Ui.fecha(Captura.iso(p.capturado)), 13, Ui.SUAVE, false));
        android.widget.TextView e = Ui.texto(app, p.error == null ? "El servidor no lo aceptó." : p.error, 15, Ui.ROJO, false);
        e.setPadding(0, Ui.dp(app, 6), 0, Ui.dp(app, 8));
        c.addView(e);
        boolean editable = !campos(p).isEmpty();
        c.addView(Ui.filaBotones(app,
                p.choque ? Ui.boton(app, "Usar lo mío", Ui.PRINCIPAL, v -> app.confirmar("Usar lo mío",
                        "Se va a cambiar lo que puso la otra persona por lo tuyo.", "Cambiar", () -> {
                            try {
                                Captura.imponer(p);
                                reintentar(k, p);
                            } catch (Exception x) {
                                app.aviso("No se pudo: " + x.getMessage());
                            }
                        })) : Ui.boton(app, "Reintentar", Ui.PRINCIPAL, v -> reintentar(k, p)),
                editable && !p.choque ? Ui.boton(app, "Corregir", Ui.SECUNDARIO, v -> corregir(k, p)) : null,
                Ui.boton(app, p.choque ? "Dejar lo de ahora" : "Descartar", p.choque ? Ui.SECUNDARIO : Ui.PELIGRO, v -> quitar(k, p))));
        return c;
    }

    private void reintentar(Copia k, Copia.Pendiente p) {
        k.corregir(p);
        Sincro.ya();
        cambio();
    }

    private void quitar(Copia k, Copia.Pendiente p) {
        int dependen = k.dependientes(p).size();
        app.confirmar("Descartar", "“" + p.titulo + "” no se va a guardar en el sistema."
                + (dependen > 0 ? " También se descartan " + dependen + " cambio(s) que dependen de él (abonos, fotos o estatus)." : "")
                + " No se puede deshacer.", "Descartar", () -> {
            // pudo subir mientras se leía el mensaje
            boolean sigue = false;
            for (Copia.Pendiente q : k.pendientes(p.usuario)) if (q.n == p.n) sigue = true;
            if (sigue) k.descartar(p);
            else app.aviso("Ese cambio ya había subido.");
            cambio();
        });
    }

    /** Los datos sencillos del cambio, también los del cliente y el equipo nuevos: {objeto, campo} → etiqueta. */
    private static Map<Object[], String> campos(Copia.Pendiente p) {
        Map<Object[], String> m = new LinkedHashMap<>();
        if (p.foto != null) return m;
        String[][] partes = {{null, ""}, {"cliente_nuevo", "Cliente: "}, {"equipo_nuevo", "Equipo: "}};
        for (String[] parte : partes) {
            JSONObject o = parte[0] == null ? p.cuerpo : p.cuerpo.optJSONObject(parte[0]);
            if (o == null) continue;
            for (String[] f : CAMPOS) if (o.has(f[0])) m.put(new Object[]{o, f[0]}, parte[1] + f[1]);
        }
        return m;
    }

    private void corregir(Copia k, Copia.Pendiente p) {
        LinearLayout c = Dialogos.caja(app);
        c.addView(Ui.texto(app, p.error == null ? "" : p.error, 14, Ui.ROJO, false));
        Map<Object[], EditText> editores = new LinkedHashMap<>();
        for (Map.Entry<Object[], String> e : campos(p).entrySet()) {
            JSONObject o = (JSONObject) e.getKey()[0];
            String campo = (String) e.getKey()[1];
            boolean numero = o.opt(campo) instanceof Number || campo.matches("costo_estimado|total|pagado|monto|descuento");
            EditText t = Ui.campo(app, "", numero ? InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL
                    : InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
            t.setText(numero && !o.isNull(campo) ? Dialogos.sinCeros(Ui.n(o, campo)) : Ui.s(o, campo));
            c.addView(Ui.etiquetado(app, e.getValue(), t));
            editores.put(e.getKey(), t);
        }
        ScrollView sv = new ScrollView(app);
        sv.addView(c);
        new AlertDialog.Builder(app).setTitle(p.titulo).setView(sv).setNegativeButton("Cancelar", null)
                .setPositiveButton("Guardar y subir", (d, i) -> {
                    try {
                        for (Map.Entry<Object[], EditText> e : editores.entrySet()) {
                            JSONObject o = (JSONObject) e.getKey()[0];
                            String campo = (String) e.getKey()[1], v = e.getValue().getText().toString().trim();
                            boolean numero = (e.getValue().getInputType() & InputType.TYPE_MASK_CLASS) == InputType.TYPE_CLASS_NUMBER;
                            o.put(campo, v.isEmpty() ? JSONObject.NULL : numero ? (Object) Double.parseDouble(v.replace(",", "")) : v);
                        }
                        reintentar(k, p);
                    } catch (Exception x) {
                        app.aviso("Revisa los números.");
                    }
                }).show();
    }
}
