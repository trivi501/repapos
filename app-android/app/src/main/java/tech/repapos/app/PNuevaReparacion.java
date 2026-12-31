package tech.repapos.app;

import android.app.AlertDialog;
import android.app.DatePickerDialog;
import android.app.TimePickerDialog;
import android.graphics.Bitmap;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.widget.AutoCompleteTextView;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.HorizontalScrollView;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Calendar;
import java.util.HashMap;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.TimeZone;
import java.util.UUID;
import java.util.function.Supplier;

/**
 * Nueva orden de reparación (POST /api/ordenes), con lo mismo que pide la web: cliente registrado o nuevo, equipo
 * previo o nuevo (y más teléfonos en la misma orden), tipo de servicio, falla, revisión al recibir, estado físico,
 * bloqueos, campos propios del taller, notas, costos internos, qué ve el cliente y fotos (se suben antes con un
 * "lote" y se ligan al guardar). Lo que el taller ocultó u obligó en Personalizar se respeta.
 */
class PNuevaReparacion extends Pantalla {

    private static final String[] TIPOS = {"celular", "tablet", "laptop", "otro"};
    private static final String[] TIPOS_TEXTO = {"📱 Celular", "📲 Tablet", "💻 Laptop", "🔌 Otro"};
    private static final String[] BLOQUEOS = {"ninguno", "pin", "patron", "clave"};
    private static final String[] BLOQUEOS_TEXTO = {"Sin bloqueo", "PIN", "Patrón", "Contraseña"};
    private static final String[] SERVICIOS = {"reparacion", "diagnostico", "garantia", "mantenimiento"};
    private static final String[] SERVICIOS_TEXTO = {"Reparación", "Diagnóstico", "Garantía", "Mantenimiento"};
    private static final String[][] CUENTAS = {{"operador", "Bloqueo de operador"}, {"frp", "Bloqueo FRP"},
            {"icloud", "Bloqueo iCloud"}, {"mdm", "Bloqueo MDM"}, {"knox", "Bloqueo Knox"}};
    private static final String[] FALLAS = {"Pantalla rota / Sin imagen", "Batería degradada / Se apaga",
            "Centro de carga / No enciende", "Mojado / En corto", "Sin audio / Micrófono", "Cámaras dañadas",
            "Tapa trasera estrellada", "Bloqueo / cuenta / software"};
    private static final String[] FALLAS_LAPTOP = {"No enciende", "Pantalla rota / Sin imagen",
            "Teclado / touchpad no funciona", "Lenta / Formateo", "Batería / No carga", "Bisagras rotas",
            "Derrame de líquido", "Se calienta / Ventilador"};
    private static final String[][] REVISION_FABRICA = {{"bateria", "Batería"}, {"chip", "Chip"}, {"memoria", "Memoria"},
            {"cargador", "Cargador"}, {"senal", "Señal"}, {"receptor_voz", "Receptor de voz"}, {"pantalla", "Pantalla"},
            {"botones", "Botones"}, {"golpes", "Golpes"}, {"mojado", "Mojado"}};
    private static final String[][] FISICO_FABRICA = {{"pantalla", "Pantalla"}, {"bateria", "Batería"}, {"placa", "Placa"},
            {"conectores", "Conectores / puertos"}, {"camaras", "Cámaras"}, {"botones", "Botones"},
            {"carcasa", "Carcasa / tapa"}, {"audio", "Audio / micrófono"}};
    private static final String[] NIVELES = {"bueno", "regular", "danado", "roto", "falta"};
    private static final String[] NIVELES_TEXTO = {"Bueno", "Regular", "Dañado", "Roto", "Falta"};
    private static final int[] NIVELES_COLOR = {Ui.VERDE, Ui.AMARILLO, 0xFFEA580C, Ui.ROJO, Ui.GRIS};
    private static final String[][] VISIBLES = {{"fotos_antes", "Fotos de antes"}, {"fotos_proceso", "Evidencias del proceso"},
            {"fotos_despues", "Fotos de después"}, {"motivo", "Motivo de ingreso"}, {"fechas", "Fechas y tiempos de entrega"},
            {"diagnostico", "Diagnóstico, solución y notas"}, {"costos", "Costo, abonos y saldo"}};

    private final String lote = UUID.randomUUID().toString();
    /** 0 = orden nueva; si no, se edita esa orden (PUT /api/ordenes/{id}). */
    private final long ordenId;
    private JSONObject orden;
    private String estadoOrden = "recibido";
    private boolean sinFecha;
    private final Map<String, Object> extrasIniciales = new HashMap<>();

    private JSONObject cliente;           // null = cliente nuevo
    private JSONArray equiposCliente = new JSONArray();
    private long equipoId;                // 0 = equipo nuevo
    private String tipo = "celular";
    private String servicio = "reparacion";
    private String bloqueo = "ninguno";
    private long tecnicoId;
    private Calendar listo;
    private JSONArray tecnicos = new JSONArray();
    private int fotos;
    /** formularios.orden de la personalización del taller (null mientras carga: todo visible, nada obligatorio). */
    private JSONObject form;

    private final Map<String, String> revision = new HashMap<>();
    private final Map<String, String> fisico = new HashMap<>();
    private final Map<String, CheckBox> cuentas = new LinkedHashMap<>();
    private final Map<String, CheckBox> visibles = new LinkedHashMap<>();
    private final Map<String, Supplier<Object>> extras = new LinkedHashMap<>();
    private final List<Otro> otros = new ArrayList<>();
    /** Campo de Personalizar => [contenedor, etiqueta sin asterisco] para ocultarlo o marcarlo obligatorio. */
    private final Map<String, Object[]> envolturas = new HashMap<>();

    private LinearLayout seccionCliente, seccionEquipo, filaFotos, filaFallas, seccionRevision, seccionOtros, seccionExtras;
    private View tituloExtras, tituloFotos, tarjetaFotos, tituloNotas, tarjetaNotas, tituloBloqueo, tarjetaBloqueo;
    private EditText cNombre, cApellido, cTel, cTel2, cCorreo;
    private AutoCompleteTextView eMarca, eModelo;
    private EditText eImei, eColor, eAccesorios;
    private EditText falla, observaciones, costo, bValor, bPin, notasCliente, notas;
    private EditText cRefaccion, cManoObra, cManoExterna, cExternaDetalle;
    private CheckBox verEnLinea;
    private TextView bTecnico, bFecha, bTipo, bBloqueo, bServicio, error, guardar;
    private LinearLayout filaPin, listaVisibles;
    private EditText diagnostico, solucion, costoFinal, motivo;
    private TextView bEstado;
    private LinearLayout wMotivo;
    private View tituloOtros, tarjetaOtros;

    PNuevaReparacion(JSONObject cliente) {
        this.cliente = cliente;
        this.ordenId = 0;
    }

    /** Editar una orden que ya existe. */
    PNuevaReparacion(long ordenId) {
        this.ordenId = ordenId;
    }

    private boolean edicion() {
        return ordenId > 0;
    }

    @Override
    boolean soloConInternet() {
        return edicion();
    }

    @Override
    String titulo() {
        if (edicion()) return orden == null ? "Editar reparación" : "Editar folio #" + Ui.s(orden, "folio");
        return "Nueva reparación";
    }

    @Override
    boolean alAtras() {
        if (!hayDatos()) return false;
        app.confirmar("Salir sin guardar", "¿Salir? Se pierde lo que escribiste.", "Salir", app::cerrar);
        return true;
    }

    private boolean hayDatos() {
        return falla != null && (falla.getText().length() > 0 || eModelo.getText().length() > 0
                || (cNombre != null && cNombre.getText().length() > 0) || fotos > 0 || !otros.isEmpty());
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        LinearLayout c = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        c.setPadding(p, p, p, p * 3);
        sv.addView(c);

        // cliente
        c.addView(Ui.titulo(app, "Cliente"));
        seccionCliente = Ui.tarjeta(app);
        c.addView(seccionCliente);
        pintarCliente();

        // equipo
        c.addView(Ui.titulo(app, "Equipo"));
        seccionEquipo = Ui.tarjeta(app);
        c.addView(seccionEquipo);
        eMarca = Ui.campoSugerido(app, "Samsung, Apple, Motorola…", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        eModelo = Ui.campoSugerido(app, "A54, iPhone 13, G84…", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        Modelos.sugerir(eMarca, eModelo);
        eImei = Ui.campo(app, "", InputType.TYPE_CLASS_TEXT);
        eColor = Ui.campo(app, "", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        eAccesorios = Ui.campo(app, "Funda, chip, memoria…", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        pintarEquipo();

        // al editar: estatus y cierre del trabajo
        if (edicion()) {
            c.addView(Ui.titulo(app, "Estatus"));
            LinearLayout te = Ui.tarjeta(app);
            bEstado = selector(Ui.nombreEstado(estadoOrden), v -> elegirEstado());
            te.addView(Ui.etiquetado(app, "Estatus *", bEstado));
            motivo = Ui.campo(app, "Va en el aviso al cliente", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
            wMotivo = Ui.etiquetado(app, "¿Por qué? *", motivo);
            wMotivo.setVisibility(View.GONE);
            te.addView(wMotivo);
            diagnostico = Ui.campo(app, "Qué se encontró", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
            te.addView(Ui.etiquetado(app, "Diagnóstico", diagnostico));
            solucion = Ui.campo(app, "Qué se hizo", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
            te.addView(Ui.etiquetado(app, "Solución aplicada", solucion));
            c.addView(te);
        }

        // motivo de ingreso y falla
        c.addView(Ui.titulo(app, "Motivo de ingreso y falla"));
        LinearLayout t = Ui.tarjeta(app);
        bServicio = selector(SERVICIOS_TEXTO[0], v -> elegirServicio());
        t.addView(Ui.etiquetado(app, "Tipo de servicio *", bServicio));
        TextView fc = Ui.texto(app, "Fallas comunes (toca para agregar)", 13, Ui.SUAVE, true);
        fc.setPadding(Ui.dp(app, 2), Ui.dp(app, 10), 0, Ui.dp(app, 4));
        t.addView(fc);
        HorizontalScrollView hsF = new HorizontalScrollView(app);
        hsF.setHorizontalScrollBarEnabled(false);
        filaFallas = Ui.horizontal(app);
        hsF.addView(filaFallas);
        t.addView(hsF);
        falla = Ui.campo(app, "¿Qué le pasa? Ej.: no carga, pantalla rota", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        t.addView(Ui.etiquetado(app, "Falla que reporta el cliente *", falla));
        observaciones = Ui.campo(app, "Rayones, golpes, cómo llegó…", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        t.addView(envuelto("observaciones", "Observaciones", observaciones));
        c.addView(t);

        // control y presupuesto
        c.addView(Ui.titulo(app, "Entrega y presupuesto"));
        LinearLayout ce = Ui.tarjeta(app);
        costo = Ui.campo(app, "0.00", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        ce.addView(envuelto("costo_estimado", "Costo estimado", costo));
        if (edicion()) {
            costoFinal = Ui.campo(app, "Si ya se sabe; si no, se cobra el estimado", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
            ce.addView(Ui.etiquetado(app, "Costo final", costoFinal));
        }
        bTecnico = selector("Sin asignar", v -> elegirTecnico());
        ce.addView(envuelto("tecnico", "Técnico", bTecnico));
        listo = Calendar.getInstance();
        listo.add(Calendar.DAY_OF_MONTH, 1);
        listo.set(Calendar.HOUR_OF_DAY, 18);
        listo.set(Calendar.MINUTE, 0);
        bFecha = selector("", v -> elegirFecha());
        pintarFecha();
        ce.addView(envuelto("estimado_listo", "Listo aproximadamente", bFecha));
        c.addView(ce);

        // bloqueo
        tituloBloqueo = Ui.titulo(app, "Estado de bloqueo");
        c.addView(tituloBloqueo);
        LinearLayout tb = Ui.tarjeta(app);
        tarjetaBloqueo = tb;
        for (String[] b : CUENTAS) {
            CheckBox cb = casilla(b[1], false);
            cuentas.put(b[0], cb);
            tb.addView(cb);
        }
        bBloqueo = selector(BLOQUEOS_TEXTO[0], v -> elegirBloqueo());
        tb.addView(Ui.etiquetado(app, "PIN / patrón de la pantalla", bBloqueo));
        bValor = Ui.campo(app, "", InputType.TYPE_CLASS_TEXT);
        bValor.setVisibility(View.GONE);
        LinearLayout.LayoutParams lpV = Ui.lp(Ui.MW, Ui.WC);
        lpV.topMargin = Ui.dp(app, 6);
        tb.addView(bValor, lpV);
        filaPin = Ui.vertical(app);
        bPin = Ui.campo(app, "PIN / contraseña adicional (opcional)", InputType.TYPE_CLASS_TEXT);
        filaPin.addView(bPin);
        filaPin.setVisibility(View.GONE);
        LinearLayout.LayoutParams lpPin = Ui.lp(Ui.MW, Ui.WC);
        lpPin.topMargin = Ui.dp(app, 6);
        tb.addView(filaPin, lpPin);
        c.addView(tb);

        // revisión al recibir y estado físico (cambian con el tipo de equipo)
        c.addView(Ui.titulo(app, "Revisión y estado físico"));
        seccionRevision = Ui.tarjeta(app);
        c.addView(seccionRevision);

        // más teléfonos en la misma orden
        tituloOtros = Ui.titulo(app, "Más teléfonos en esta orden");
        c.addView(tituloOtros);
        LinearLayout to = Ui.tarjeta(app);
        tarjetaOtros = to;
        seccionOtros = Ui.vertical(app);
        to.addView(seccionOtros);
        to.addView(Ui.boton(app, "＋ Agregar otro teléfono", Ui.SECUNDARIO, v -> agregarOtro()));
        TextView ayudaOtros = Ui.texto(app, "Cada teléfono queda con su folio, su falla y su precio, pero van en el mismo ticket y se cobran juntos.", 13, Ui.SUAVE, false);
        ayudaOtros.setPadding(0, Ui.dp(app, 8), 0, 0);
        to.addView(ayudaOtros);
        c.addView(to);

        // campos propios del taller
        tituloExtras = Ui.titulo(app, "Datos adicionales");
        c.addView(tituloExtras);
        seccionExtras = Ui.tarjeta(app);
        c.addView(seccionExtras);
        tituloExtras.setVisibility(View.GONE);
        seccionExtras.setVisibility(View.GONE);

        // notas
        tituloNotas = Ui.titulo(app, "Notas");
        c.addView(tituloNotas);
        LinearLayout tn = Ui.tarjeta(app);
        tarjetaNotas = tn;
        notasCliente = Ui.campo(app, "Las ve el cliente en su orden", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        tn.addView(Ui.etiquetado(app, "Notas para el cliente", notasCliente));
        notas = Ui.campo(app, "Solo las ve el taller", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        tn.addView(Ui.etiquetado(app, "Notas internas", notas));
        c.addView(tn);

        // costos internos (solo con permiso)
        if (Sesion.puede(app, "ordenes.ver_costos")) {
            c.addView(Ui.titulo(app, "Costos y ganancia (interno)"));
            LinearLayout tc = Ui.tarjeta(app);
            int num = InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL;
            cRefaccion = Ui.campo(app, "0.00", num);
            tc.addView(Ui.etiquetado(app, "Costo de la refacción", cRefaccion));
            cManoObra = Ui.campo(app, "0.00", num);
            tc.addView(Ui.etiquetado(app, "Mano de obra", cManoObra));
            cManoExterna = Ui.campo(app, "0.00", num);
            tc.addView(Ui.etiquetado(app, "Mano externa", cManoExterna));
            cExternaDetalle = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
            tc.addView(Ui.etiquetado(app, "¿A quién se mandó y qué hizo?", cExternaDetalle));
            c.addView(tc);
        }

        // qué ve el cliente en su enlace
        c.addView(Ui.titulo(app, "Qué ve el cliente en línea"));
        LinearLayout tv = Ui.tarjeta(app);
        verEnLinea = casilla("El cliente puede ver su orden en línea", true);
        tv.addView(verEnLinea);
        listaVisibles = Ui.vertical(app);
        listaVisibles.setPadding(Ui.dp(app, 24), 0, 0, 0);
        for (String[] s : VISIBLES) {
            CheckBox cb = casilla(s[1], true);
            visibles.put(s[0], cb);
            listaVisibles.addView(cb);
        }
        tv.addView(listaVisibles);
        verEnLinea.setOnCheckedChangeListener((b, si) -> listaVisibles.setVisibility(si ? View.VISIBLE : View.GONE));
        c.addView(tv);

        // fotos
        tituloFotos = Ui.titulo(app, "Fotos de cómo llegó");
        c.addView(tituloFotos);
        LinearLayout tf = Ui.tarjeta(app);
        tarjetaFotos = tf;
        HorizontalScrollView hs = new HorizontalScrollView(app);
        filaFotos = Ui.horizontal(app);
        hs.addView(filaFotos);
        tf.addView(hs);
        tf.addView(Ui.boton(app, "📷 Agregar foto", Ui.SECUNDARIO, v -> app.pedirFotos(this::subirFotos)));
        c.addView(tf);

        error = Ui.texto(app, "", 15, Ui.ROJO, true);
        error.setPadding(Ui.dp(app, 4), Ui.dp(app, 8), 0, Ui.dp(app, 8));
        error.setVisibility(View.GONE);
        c.addView(error);
        guardar = Ui.boton(app, "Guardar orden", Ui.PRINCIPAL, v -> guardar());
        c.addView(guardar);

        if (edicion()) {
            tituloOtros.setVisibility(View.GONE);
            tarjetaOtros.setVisibility(View.GONE);
            ((TextView) tituloFotos).setText("Agregar fotos");
            guardar.setText("Guardar cambios");
        }
        pintarTipo();
        cargarTecnicos();
        cargarPersonalizacion();
        if (edicion()) cargarOrden();
        else if (cliente != null) elegirCliente(cliente);   // viene de la ficha del cliente
        return sv;
    }

    @Override
    String accion() {
        return edicion() ? "Guardar" : null;
    }

    @Override
    void alAccion() {
        guardar();
    }

    // ------------------------------------------------------------------ editar

    private void cargarOrden() {
        seccionCliente.removeAllViews();
        seccionCliente.addView(Ui.texto(app, "Cargando…", 15, Ui.SUAVE, false));
        Api.get(app, "ordenes/" + ordenId, r -> llenar((JSONObject) r), (m, cod) -> {
            app.aviso(m);
            app.cerrar();
        });
    }

    private void llenar(JSONObject o) {
        orden = o;
        app.refrescarBarra();
        cliente = o.optJSONObject("cliente");
        estadoOrden = Ui.s(o, "estado");
        bEstado.setText(Ui.nombreEstado(estadoOrden) + "  ▾");
        motivo.setText(Ui.s(o, "motivo_rechazo"));
        wMotivo.setVisibility(pideMotivo() ? View.VISIBLE : View.GONE);
        diagnostico.setText(Ui.s(o, "diagnostico"));
        solucion.setText(Ui.s(o, "solucion"));
        servicio = Ui.s(o, "tipo_servicio").isEmpty() ? "reparacion" : Ui.s(o, "tipo_servicio");
        int si = java.util.Arrays.asList(SERVICIOS).indexOf(servicio);
        bServicio.setText((si < 0 ? servicio : SERVICIOS_TEXTO[si]) + "  ▾");
        falla.setText(Ui.s(o, "falla_reportada"));
        observaciones.setText(Ui.s(o, "observaciones"));
        costo.setText(dinero(o, "costo_estimado"));
        costoFinal.setText(dinero(o, "costo_final"));
        tecnicoId = o.optLong("tecnico_id");
        JSONObject tec = o.optJSONObject("tecnico");
        bTecnico.setText((tec == null ? "Sin asignar" : Ui.s(tec, "name")) + "  ▾");
        try {
            listo.setTime(Ui.instante(Ui.s(o, "estimado_listo_at")));
            pintarFecha();
        } catch (Exception e) {
            sinFecha = true;
            bFecha.setText("Sin fecha  ▾");
        }
        // bloqueo
        bloqueo = Ui.s(o, "bloqueo_tipo").isEmpty() ? "ninguno" : Ui.s(o, "bloqueo_tipo");
        int bi = Math.max(0, java.util.Arrays.asList(BLOQUEOS).indexOf(bloqueo));
        bBloqueo.setText(BLOQUEOS_TEXTO[bi] + "  ▾");
        ajustarValorBloqueo(bValor, bloqueo);
        String valor = Ui.s(o, "bloqueo_valor");
        bValor.setText("patron".equals(bloqueo) ? valor.replaceAll("[^1-9]", "") : valor);
        filaPin.setVisibility("patron".equals(bloqueo) ? View.VISIBLE : View.GONE);
        bPin.setText(Ui.s(o, "bloqueo_pin"));
        JSONArray bc = o.optJSONArray("bloqueos");
        for (Map.Entry<String, CheckBox> e : cuentas.entrySet()) {
            boolean marcado = false;
            for (int i = 0; bc != null && i < bc.length(); i++) if (e.getKey().equals(bc.optString(i))) marcado = true;
            e.getValue().setChecked(marcado);
        }
        // revisión, estado físico, extras
        copiar(o.optJSONObject("revision"), revision);
        copiar(o.optJSONObject("estado_fisico"), fisico);
        JSONObject x = o.optJSONObject("extras");
        if (x != null) for (java.util.Iterator<String> it = x.keys(); it.hasNext(); ) {
            String k = it.next();
            extrasIniciales.put(k, x.opt(k));
        }
        notasCliente.setText(Ui.s(o, "notas_cliente"));
        notas.setText(Ui.s(o, "notas"));
        verEnLinea.setChecked(o.optBoolean("visible_cliente", true));
        JSONArray vis = o.optJSONArray("visibilidad");
        if (vis != null) for (Map.Entry<String, CheckBox> e : visibles.entrySet()) {
            boolean marcado = false;
            for (int i = 0; i < vis.length(); i++) if (e.getKey().equals(vis.optString(i))) marcado = true;
            e.getValue().setChecked(marcado);
        }
        if (cRefaccion != null) {
            cRefaccion.setText(dinero(o, "costo_refaccion"));
            cManoObra.setText(dinero(o, "costo_mano_obra"));
            cManoExterna.setText(dinero(o, "costo_mano_externa"));
            cExternaDetalle.setText(Ui.s(o, "mano_externa_detalle"));
            JSONArray ref = o.optJSONArray("refacciones");
            if (ref != null && ref.length() > 0) {
                cRefaccion.setEnabled(false);
                cRefaccion.setText("");
                cRefaccion.setHint("Se suma de las refacciones de la orden");
            }
        }
        pintarCliente();
        pintarEquipo();
        pintarTipo();
        pintarExtras();
    }

    private static void copiar(JSONObject de, Map<String, String> a) {
        a.clear();
        if (de == null) return;
        for (java.util.Iterator<String> it = de.keys(); it.hasNext(); ) {
            String k = it.next();
            if (!de.isNull(k)) a.put(k, de.optString(k));
        }
    }

    private static String dinero(JSONObject o, String k) {
        if (o.isNull(k) || Ui.s(o, k).isEmpty()) return "";
        double v = o.optDouble(k);
        return v == Math.floor(v) ? String.valueOf((long) v) : String.format(Locale.US, "%.2f", v);
    }

    private boolean esLiberacion() {
        for (CheckBox cb : cuentas.values()) if (cb.isChecked()) return true;
        return false;
    }

    private boolean pideMotivo() {
        return "rechazado".equals(estadoOrden) || "no_quedo".equals(estadoOrden);
    }

    private void elegirEstado() {
        String[] claves = esLiberacion() ? new String[]{"recibido", "en_proceso", "reparado", "rechazado"}
                : new String[]{"recibido", "diagnostico", "en_reparacion", "esperando_repuesto", "reparado", "no_quedo", "cancelado"};
        String[] nombres = new String[claves.length];
        for (int i = 0; i < claves.length; i++) nombres[i] = Ui.nombreEstado(claves[i]);
        new AlertDialog.Builder(app).setTitle("Estatus").setItems(nombres, (d, i) -> {
            estadoOrden = claves[i];
            bEstado.setText(nombres[i] + "  ▾");
            wMotivo.setVisibility(pideMotivo() ? View.VISIBLE : View.GONE);
        }).show();
    }

    // ------------------------------------------------------------------ personalización del taller

    private void cargarPersonalizacion() {
        Api.get(app, "personalizacion", r -> {
            JSONObject f = ((JSONObject) r).optJSONObject("formularios");
            form = f == null ? null : f.optJSONObject("orden");
            aplicarPersonalizacion();
        }, (m, cod) -> {
        });
    }

    private String estado(String campo) {
        JSONObject campos = form == null ? null : form.optJSONObject("campos");
        return campos == null ? "visible" : campos.optString(campo, "visible");
    }

    private boolean ve(String campo) {
        return !"oculto".equals(estado(campo));
    }

    private boolean pide(String campo) {
        return "obligatorio".equals(estado(campo));
    }

    private String etiqueta(String campo, String texto) {
        return texto + (pide(campo) ? " *" : "");
    }

    /** Campo con etiqueta que el taller puede ocultar u obligar. */
    private LinearLayout envuelto(String campo, String texto, View vista) {
        LinearLayout l = Ui.etiquetado(app, etiqueta(campo, texto), vista);
        envolturas.put(campo, new Object[]{l, texto});
        return l;
    }

    private void aplicarPersonalizacion() {
        for (Map.Entry<String, Object[]> e : envolturas.entrySet()) {
            LinearLayout l = (LinearLayout) e.getValue()[0];
            l.setVisibility(ve(e.getKey()) ? View.VISIBLE : View.GONE);
            ((TextView) l.getChildAt(0)).setText(etiqueta(e.getKey(), (String) e.getValue()[1]));
        }
        int b = ve("bloqueo") ? View.VISIBLE : View.GONE;
        tituloBloqueo.setVisibility(b);
        tarjetaBloqueo.setVisibility(b);
        int n = ve("notas") ? View.VISIBLE : View.GONE;
        tituloNotas.setVisibility(n);
        tarjetaNotas.setVisibility(n);
        int f = ve("fotos") ? View.VISIBLE : View.GONE;
        tituloFotos.setVisibility(f);
        tarjetaFotos.setVisibility(f);
        pintarCliente();
        pintarEquipo();
        pintarRevision();
        pintarExtras();
    }

    // ------------------------------------------------------------------ cliente

    private void pintarCliente() {
        seccionCliente.removeAllViews();
        if (edicion()) {
            if (orden == null) return;
            seccionCliente.addView(Ui.texto(app, cliente == null ? "" : Ui.nombreCliente(cliente), 17, Ui.TEXTO, true));
            if (cliente != null) seccionCliente.addView(Ui.texto(app, Ui.s(cliente, "telefono"), 14, Ui.SUAVE, false));
            return;
        }
        if (cliente != null) {
            LinearLayout f = Ui.horizontal(app);
            LinearLayout izq = Ui.vertical(app);
            izq.addView(Ui.texto(app, Ui.nombreCliente(cliente), 17, Ui.TEXTO, true));
            izq.addView(Ui.texto(app, Ui.s(cliente, "telefono"), 14, Ui.SUAVE, false));
            f.addView(izq, new LinearLayout.LayoutParams(0, Ui.WC, 1));
            f.addView(Ui.boton(app, "Cambiar", Ui.SECUNDARIO, v -> {
                cliente = null;
                equiposCliente = new JSONArray();
                equipoId = 0;
                pintarCliente();
                pintarEquipo();
                pintarTipo();
            }));
            seccionCliente.addView(f);
            return;
        }
        seccionCliente.addView(Ui.boton(app, "🔍 Buscar cliente registrado", Ui.SECUNDARIO, v -> buscarCliente()));
        TextView o = Ui.texto(app, "o registra uno nuevo:", 13, Ui.SUAVE, false);
        o.setPadding(0, Ui.dp(app, 10), 0, 0);
        seccionCliente.addView(o);
        if (cNombre == null) {
            cNombre = Ui.campo(app, "Nombre", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
            cApellido = Ui.campo(app, "Apellido", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
            cTel = Ui.campo(app, "10 dígitos", InputType.TYPE_CLASS_PHONE);
            cTel2 = Ui.campo(app, "", InputType.TYPE_CLASS_PHONE);
            cCorreo = Ui.campo(app, "", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
        }
        quitarPadre(cNombre, cApellido, cTel, cTel2, cCorreo);
        seccionCliente.addView(Ui.etiquetado(app, "Nombre *", cNombre));
        if (ve("cliente_apellido")) seccionCliente.addView(Ui.etiquetado(app, etiqueta("cliente_apellido", "Apellido"), cApellido));
        seccionCliente.addView(Ui.etiquetado(app, "Teléfono (WhatsApp) *", cTel));
        seccionCliente.addView(Ui.etiquetado(app, etiqueta("cliente_telefono2", "Otro teléfono"), cTel2));
        if (ve("cliente_email")) seccionCliente.addView(Ui.etiquetado(app, etiqueta("cliente_email", "Correo"), cCorreo));
    }

    private void buscarCliente() {
        Dialogos.buscarCliente(app, this::elegirCliente);
    }

    void elegirCliente(JSONObject cl) {
        cliente = cl;
        equipoId = 0;
        pintarCliente();
        Api.get(app, Api.ruta("equipos", "cliente_id", cl.optLong("id"), "por_pagina", 50), r -> {
            JSONArray e = ((JSONObject) r).optJSONArray("data");
            equiposCliente = e == null ? new JSONArray() : e;
            pintarEquipo();
            pintarTipo();
        });
    }

    // ------------------------------------------------------------------ equipo

    private void pintarEquipo() {
        seccionEquipo.removeAllViews();
        if (edicion()) {
            JSONObject e = orden == null ? null : orden.optJSONObject("equipo");
            if (e == null) return;
            seccionEquipo.addView(Ui.texto(app, Ui.nombreEquipo(e), 17, Ui.TEXTO, true));
            String det = (Ui.s(e, "imei").isEmpty() ? "" : "IMEI " + Ui.s(e, "imei")) + (Ui.s(e, "color").isEmpty() ? "" : "  ·  " + Ui.s(e, "color"));
            if (!det.trim().isEmpty()) seccionEquipo.addView(Ui.texto(app, det.replaceFirst("^  ·  ", ""), 14, Ui.SUAVE, false));
            return;
        }
        if (cliente != null && equiposCliente.length() > 0) {
            TextView t = Ui.texto(app, "Equipos que ya trajo:", 13, Ui.SUAVE, true);
            seccionEquipo.addView(t);
            for (int i = 0; i < equiposCliente.length(); i++) {
                JSONObject e = equiposCliente.optJSONObject(i);
                long eid = e.optLong("id");
                String txt = (equipoId == eid ? "● " : "○ ") + Ui.nombreEquipo(e) + (Ui.s(e, "color").isEmpty() ? "" : " · " + Ui.s(e, "color"));
                TextView op = Ui.texto(app, txt, 16, equipoId == eid ? Ui.NARANJA : Ui.TEXTO, equipoId == eid);
                op.setPadding(Ui.dp(app, 4), Ui.dp(app, 10), 0, Ui.dp(app, 10));
                op.setOnClickListener(v -> {
                    equipoId = eid;
                    pintarEquipo();
                    pintarTipo();
                });
                seccionEquipo.addView(op);
            }
            TextView nuevo = Ui.texto(app, (equipoId == 0 ? "● " : "○ ") + "Otro equipo (nuevo)", 16, equipoId == 0 ? Ui.NARANJA : Ui.TEXTO, equipoId == 0);
            nuevo.setPadding(Ui.dp(app, 4), Ui.dp(app, 10), 0, Ui.dp(app, 10));
            nuevo.setOnClickListener(v -> {
                equipoId = 0;
                pintarEquipo();
                pintarTipo();
            });
            seccionEquipo.addView(nuevo);
            if (equipoId != 0) return;
        }
        quitarPadre(eMarca, eModelo, eImei, eColor, eAccesorios);
        if (bTipo == null) bTipo = selector(TIPOS_TEXTO[0], v -> elegirTipo());
        quitarPadre(bTipo);
        seccionEquipo.addView(Ui.etiquetado(app, "Tipo", bTipo));
        seccionEquipo.addView(Ui.etiquetado(app, "Marca *", eMarca));
        seccionEquipo.addView(Ui.etiquetado(app, "Modelo *", eModelo));
        if (ve("equipo_imei")) seccionEquipo.addView(Ui.etiquetado(app, etiqueta("equipo_imei", "IMEI / serie"), Ui.conEscaner(app, eImei, "Escanear el IMEI", () -> Escaner.paraImei(app, eImei, false))));
        if (ve("equipo_color")) seccionEquipo.addView(Ui.etiquetado(app, etiqueta("equipo_color", "Color"), eColor));
        if (ve("equipo_accesorios")) seccionEquipo.addView(Ui.etiquetado(app, etiqueta("equipo_accesorios", "Accesorios"), eAccesorios));
    }

    private void elegirTipo() {
        new AlertDialog.Builder(app).setTitle("Tipo de equipo").setItems(TIPOS_TEXTO, (d, i) -> {
            tipo = TIPOS[i];
            bTipo.setText(TIPOS_TEXTO[i] + "  ▾");
            pintarTipo();
        }).show();
    }

    /** Tipo del equipo de la orden: el elegido para el nuevo o el del equipo que ya trajo. */
    private String tipoActual() {
        if (edicion()) {
            JSONObject e = orden == null ? null : orden.optJSONObject("equipo");
            return e == null || Ui.s(e, "tipo").isEmpty() ? "celular" : Ui.s(e, "tipo");
        }
        if (cliente != null && equipoId != 0) {
            for (int i = 0; i < equiposCliente.length(); i++) {
                JSONObject e = equiposCliente.optJSONObject(i);
                if (e.optLong("id") == equipoId) return Ui.s(e, "tipo").isEmpty() ? "celular" : Ui.s(e, "tipo");
            }
        }
        return tipo;
    }

    /** Lo que depende del tipo de equipo: fallas rápidas, revisión y estado físico. */
    private void pintarTipo() {
        pintarFallas();
        pintarRevision();
    }

    // ------------------------------------------------------------------ servicio y fallas

    private void elegirServicio() {
        new AlertDialog.Builder(app).setTitle("Tipo de servicio").setItems(SERVICIOS_TEXTO, (d, i) -> {
            servicio = SERVICIOS[i];
            bServicio.setText(SERVICIOS_TEXTO[i] + "  ▾");
        }).show();
    }

    private void pintarFallas() {
        filaFallas.removeAllViews();
        for (String f : "laptop".equals(tipoActual()) ? FALLAS_LAPTOP : FALLAS) {
            TextView t = Ui.texto(app, "＋ " + f, 14, Ui.TEXTO, false);
            t.setBackground(Ui.tocable(app, Ui.BLANCO, 18, 0xFFD1D5DB));
            t.setPadding(Ui.dp(app, 12), Ui.dp(app, 8), Ui.dp(app, 12), Ui.dp(app, 8));
            t.setOnClickListener(v -> agregarFalla(f));
            LinearLayout.LayoutParams lp = Ui.lp(Ui.WC, Ui.WC);
            lp.rightMargin = Ui.dp(app, 6);
            lp.bottomMargin = Ui.dp(app, 4);
            filaFallas.addView(t, lp);
        }
    }

    private void agregarFalla(String f) {
        String actual = texto(falla);
        if (actual.contains(f)) return;
        falla.setText(actual.isEmpty() ? f : actual + ", " + f);
        falla.setSelection(falla.getText().length());
    }

    // ------------------------------------------------------------------ revisión y estado físico

    private String[][] lista(String grupo, String[][] fabrica) {
        JSONObject g = form == null ? null : form.optJSONObject(grupo);
        JSONArray a = g == null ? null : g.optJSONArray(tipoActual());
        if (a == null) return fabrica;
        String[][] r = new String[a.length()][];
        for (int i = 0; i < a.length(); i++) {
            JSONObject o = a.optJSONObject(i);
            r[i] = new String[]{Ui.s(o, "clave"), Ui.s(o, "texto")};
        }
        return r;
    }

    private void pintarRevision() {
        if (seccionRevision == null) return;
        seccionRevision.removeAllViews();
        String nombreTipo = TIPOS_TEXTO[Math.max(0, java.util.Arrays.asList(TIPOS).indexOf(tipoActual()))];
        if (ve("revision")) {
            seccionRevision.addView(subtitulo("Revisión al recibir · " + nombreTipo.substring(nombreTipo.indexOf(' ') + 1)));
            for (String[] r : lista("revisiones", REVISION_FABRICA)) seccionRevision.addView(filaRevision(r[0], r[1]));
        }
        seccionRevision.addView(subtitulo("Estado físico"));
        for (String[] c : lista("fisicos", FISICO_FABRICA)) seccionRevision.addView(filaFisico(c[0], c[1]));
    }

    private TextView subtitulo(String s) {
        TextView t = Ui.texto(app, s, 13, Ui.SUAVE, true);
        t.setPadding(Ui.dp(app, 2), Ui.dp(app, 10), 0, Ui.dp(app, 4));
        return t;
    }

    /** Punto de la revisión: Sí / No (tocar el elegido lo quita). */
    private View filaRevision(String clave, String texto) {
        LinearLayout f = Ui.horizontal(app);
        f.setGravity(Gravity.CENTER_VERTICAL);
        f.setPadding(0, Ui.dp(app, 3), 0, Ui.dp(app, 3));
        f.addView(Ui.texto(app, texto, 15, Ui.TEXTO, false), new LinearLayout.LayoutParams(0, Ui.WC, 1));
        TextView si = opcion("Sí"), no = opcion("No");
        Runnable pintar = () -> {
            String v = revision.get(clave);
            marcar(si, "si".equals(v), Ui.VERDE);
            marcar(no, "no".equals(v), Ui.ROJO);
        };
        si.setOnClickListener(v -> {
            if ("si".equals(revision.get(clave))) revision.remove(clave); else revision.put(clave, "si");
            pintar.run();
        });
        no.setOnClickListener(v -> {
            if ("no".equals(revision.get(clave))) revision.remove(clave); else revision.put(clave, "no");
            pintar.run();
        });
        pintar.run();
        LinearLayout.LayoutParams lp = Ui.lp(Ui.dp(app, 64), Ui.dp(app, 40));
        lp.leftMargin = Ui.dp(app, 6);
        f.addView(si, lp);
        f.addView(no, new LinearLayout.LayoutParams(lp));
        return f;
    }

    /** Parte del estado físico: Bueno / Regular / Dañado / Roto / Falta. */
    private View filaFisico(String clave, String texto) {
        LinearLayout l = Ui.vertical(app);
        l.setPadding(0, Ui.dp(app, 4), 0, Ui.dp(app, 4));
        l.addView(Ui.texto(app, texto, 15, Ui.TEXTO, false));
        LinearLayout f = Ui.horizontal(app);
        TextView[] ops = new TextView[NIVELES.length];
        Runnable pintar = () -> {
            for (int i = 0; i < NIVELES.length; i++) marcar(ops[i], NIVELES[i].equals(fisico.get(clave)), NIVELES_COLOR[i]);
        };
        for (int i = 0; i < NIVELES.length; i++) {
            String nivel = NIVELES[i];
            ops[i] = opcion(NIVELES_TEXTO[i]);
            ops[i].setOnClickListener(v -> {
                if (nivel.equals(fisico.get(clave))) fisico.remove(clave); else fisico.put(clave, nivel);
                pintar.run();
            });
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(0, Ui.dp(app, 38), 1);
            if (i > 0) lp.leftMargin = Ui.dp(app, 4);
            f.addView(ops[i], lp);
        }
        pintar.run();
        LinearLayout.LayoutParams lpf = Ui.lp(Ui.MW, Ui.WC);
        lpf.topMargin = Ui.dp(app, 4);
        l.addView(f, lpf);
        return l;
    }

    private TextView opcion(String s) {
        TextView t = Ui.texto(app, s, 13, Ui.TEXTO, true);
        t.setGravity(Gravity.CENTER);
        t.setSingleLine(true);
        return t;
    }

    private void marcar(TextView t, boolean elegido, int color) {
        t.setTextColor(elegido ? Ui.BLANCO : Ui.TEXTO);
        t.setBackground(Ui.tocable(app, elegido ? color : Ui.BLANCO, 8, elegido ? color : 0xFFD1D5DB));
    }

    // ------------------------------------------------------------------ campos propios del taller

    private void pintarExtras() {
        seccionExtras.removeAllViews();
        extras.clear();
        JSONArray lista = form == null ? null : form.optJSONArray("extras");
        boolean hay = lista != null && lista.length() > 0;
        tituloExtras.setVisibility(hay ? View.VISIBLE : View.GONE);
        seccionExtras.setVisibility(hay ? View.VISIBLE : View.GONE);
        if (!hay) return;
        for (int i = 0; i < lista.length(); i++) {
            JSONObject e = lista.optJSONObject(i);
            String clave = Ui.s(e, "clave");
            if (clave.isEmpty()) continue;
            String nombre = Ui.s(e, "etiqueta") + (e.optBoolean("obligatorio") ? " *" : "");
            Object ini = extrasIniciales.get(clave);
            if (ini == JSONObject.NULL || "".equals(ini)) ini = null;
            switch (Ui.s(e, "tipo")) {
                case "si_no": {
                    Object[] valor = {ini instanceof Boolean ? ini : null};
                    String[] ops = {"—", "Sí", "No"};
                    TextView s = selector(valor[0] == null ? "—" : ((Boolean) valor[0] ? "Sí" : "No"), null);
                    s.setOnClickListener(v -> new AlertDialog.Builder(app).setTitle(Ui.s(e, "etiqueta")).setItems(ops, (d, k) -> {
                        valor[0] = k == 0 ? null : k == 1;
                        s.setText(ops[k] + "  ▾");
                    }).show());
                    seccionExtras.addView(Ui.etiquetado(app, nombre, s));
                    extras.put(clave, () -> valor[0]);
                    break;
                }
                case "lista": {
                    JSONArray o = e.optJSONArray("opciones");
                    String[] ops = new String[(o == null ? 0 : o.length()) + 1];
                    ops[0] = "—";
                    for (int k = 1; k < ops.length; k++) ops[k] = o.optString(k - 1);
                    Object[] valor = {ini == null ? null : String.valueOf(ini)};
                    TextView s = selector(valor[0] == null ? "—" : (String) valor[0], null);
                    s.setOnClickListener(v -> new AlertDialog.Builder(app).setTitle(Ui.s(e, "etiqueta")).setItems(ops, (d, k) -> {
                        valor[0] = k == 0 ? null : ops[k];
                        s.setText(ops[k] + "  ▾");
                    }).show());
                    seccionExtras.addView(Ui.etiquetado(app, nombre, s));
                    extras.put(clave, () -> valor[0]);
                    break;
                }
                case "fecha": {
                    Object[] valor = {ini == null ? null : String.valueOf(ini)};
                    TextView s = selector(valor[0] == null ? "Elegir fecha" : fechaCorta((String) valor[0]), null);
                    s.setOnClickListener(v -> {
                        Calendar h = Calendar.getInstance();
                        new DatePickerDialog(app, (dp, a, m, d) -> {
                            valor[0] = String.format(Locale.US, "%04d-%02d-%02d", a, m + 1, d);
                            s.setText(String.format(Locale.US, "%02d/%02d/%04d", d, m + 1, a) + "  ▾");
                        }, h.get(Calendar.YEAR), h.get(Calendar.MONTH), h.get(Calendar.DAY_OF_MONTH)).show();
                    });
                    seccionExtras.addView(Ui.etiquetado(app, nombre, s));
                    extras.put(clave, () -> valor[0]);
                    break;
                }
                default: {
                    boolean numero = "numero".equals(Ui.s(e, "tipo"));
                    EditText ed = Ui.campo(app, "", numero ? InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL
                            : InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
                    if (ini != null) ed.setText(String.valueOf(ini));
                    seccionExtras.addView(Ui.etiquetado(app, nombre, ed));
                    extras.put(clave, () -> texto(ed).isEmpty() ? null : texto(ed));
                }
            }
        }
    }

    private static String fechaCorta(String iso) {
        String[] p = iso.split("-");
        return p.length == 3 ? p[2].substring(0, Math.min(2, p[2].length())) + "/" + p[1] + "/" + p[0] : iso;
    }

    // ------------------------------------------------------------------ más teléfonos

    private static class Otro {
        LinearLayout vista;
        AutoCompleteTextView marca, modelo;
        EditText imei, falla, costo, valor;
        String bloqueo = "ninguno";
    }

    private void agregarOtro() {
        if (otros.size() >= 20) return;
        Otro o = new Otro();
        o.vista = Ui.vertical(app);
        o.vista.setPadding(Ui.dp(app, 10), Ui.dp(app, 4), Ui.dp(app, 10), Ui.dp(app, 10));
        o.vista.setBackground(Ui.fondo(app, Ui.FONDO, 10, 0xFFD1D5DB));
        LinearLayout cab = Ui.horizontal(app);
        cab.setGravity(Gravity.CENTER_VERTICAL);
        TextView nombre = Ui.texto(app, "", 16, Ui.TEXTO, true);
        cab.addView(nombre, new LinearLayout.LayoutParams(0, Ui.WC, 1));
        TextView quitar = Ui.texto(app, "Quitar", 14, Ui.ROJO, true);
        quitar.setPadding(Ui.dp(app, 10), Ui.dp(app, 10), Ui.dp(app, 4), Ui.dp(app, 10));
        quitar.setOnClickListener(v -> {
            otros.remove(o);
            seccionOtros.removeView(o.vista);
            numerarOtros();
        });
        cab.addView(quitar);
        o.vista.addView(cab);
        o.marca = Ui.campoSugerido(app, "Marca", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        o.modelo = Ui.campoSugerido(app, "Modelo", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        Modelos.sugerir(o.marca, o.modelo);
        o.vista.addView(Ui.filaBotones(app, Ui.etiquetado(app, "Marca *", o.marca), Ui.etiquetado(app, "Modelo *", o.modelo)));
        o.imei = Ui.campo(app, "Opcional", InputType.TYPE_CLASS_TEXT);
        o.vista.addView(Ui.etiquetado(app, "IMEI / serie", Ui.conEscaner(app, o.imei, "Escanear el IMEI", () -> Escaner.paraImei(app, o.imei, false))));
        o.falla = Ui.campo(app, "¿Qué le pasa?", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        o.vista.addView(Ui.etiquetado(app, "Falla *", o.falla));
        o.costo = Ui.campo(app, "0.00", InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        o.vista.addView(Ui.etiquetado(app, "Costo estimado", o.costo));
        o.valor = Ui.campo(app, "", InputType.TYPE_CLASS_TEXT);
        o.valor.setVisibility(View.GONE);
        TextView sel = selector(BLOQUEOS_TEXTO[0], null);
        sel.setOnClickListener(v -> new AlertDialog.Builder(app).setTitle("Desbloqueo").setItems(BLOQUEOS_TEXTO, (d, i) -> {
            o.bloqueo = BLOQUEOS[i];
            sel.setText(BLOQUEOS_TEXTO[i] + "  ▾");
            ajustarValorBloqueo(o.valor, o.bloqueo);
        }).show());
        o.vista.addView(Ui.etiquetado(app, "Desbloqueo", sel));
        LinearLayout.LayoutParams lpV = Ui.lp(Ui.MW, Ui.WC);
        lpV.topMargin = Ui.dp(app, 6);
        o.vista.addView(o.valor, lpV);
        LinearLayout.LayoutParams lp = Ui.lp(Ui.MW, Ui.WC);
        lp.bottomMargin = Ui.dp(app, 10);
        seccionOtros.addView(o.vista, lp);
        otros.add(o);
        numerarOtros();
        o.marca.requestFocus();
    }

    private void numerarOtros() {
        for (int i = 0; i < otros.size(); i++) ((TextView) ((LinearLayout) otros.get(i).vista.getChildAt(0)).getChildAt(0)).setText("Teléfono " + (i + 2));
    }

    // ------------------------------------------------------------------ técnico, fecha y bloqueo

    private void cargarTecnicos() {
        Api.get(app, "ordenes-tecnicos", r -> tecnicos = (JSONArray) r, (m, c) -> {
        });
    }

    private void elegirTecnico() {
        String[] n = new String[tecnicos.length() + 1];
        n[0] = "Sin asignar";
        for (int i = 0; i < tecnicos.length(); i++) n[i + 1] = Ui.s(tecnicos.optJSONObject(i), "name");
        new AlertDialog.Builder(app).setTitle("Técnico").setItems(n, (d, i) -> {
            tecnicoId = i == 0 ? 0 : tecnicos.optJSONObject(i - 1).optLong("id");
            bTecnico.setText(n[i] + "  ▾");
        }).show();
    }

    private void elegirFecha() {
        new DatePickerDialog(app, (v, a, m, d) -> {
            listo.set(a, m, d);
            sinFecha = false;
            new TimePickerDialog(app, (t, h, min) -> {
                listo.set(Calendar.HOUR_OF_DAY, h);
                listo.set(Calendar.MINUTE, min);
                pintarFecha();
            }, listo.get(Calendar.HOUR_OF_DAY), listo.get(Calendar.MINUTE), false).show();
        }, listo.get(Calendar.YEAR), listo.get(Calendar.MONTH), listo.get(Calendar.DAY_OF_MONTH)).show();
    }

    private void pintarFecha() {
        bFecha.setText(new SimpleDateFormat("EEE d 'de' MMMM, h:mm a", new Locale("es", "MX")).format(listo.getTime()) + "  ▾");
    }

    private void elegirBloqueo() {
        new AlertDialog.Builder(app).setTitle("PIN / patrón de la pantalla").setItems(BLOQUEOS_TEXTO, (d, i) -> {
            bloqueo = BLOQUEOS[i];
            bBloqueo.setText(BLOQUEOS_TEXTO[i] + "  ▾");
            ajustarValorBloqueo(bValor, bloqueo);
            filaPin.setVisibility("patron".equals(bloqueo) ? View.VISIBLE : View.GONE);
        }).show();
    }

    private static void ajustarValorBloqueo(EditText e, String tipo) {
        e.setVisibility("ninguno".equals(tipo) ? View.GONE : View.VISIBLE);
        e.setHint("patron".equals(tipo) ? "Patrón: números del 1 al 9 en orden, ej. 14789" : "pin".equals(tipo) ? "PIN" : "Contraseña");
        e.setInputType("pin".equals(tipo) || "patron".equals(tipo) ? InputType.TYPE_CLASS_NUMBER : InputType.TYPE_CLASS_TEXT);
    }

    /** El patrón se guarda como el del dibujo de la web: "1-5-9". */
    private static Object valorBloqueo(String tipo, EditText e) {
        if ("ninguno".equals(tipo)) return JSONObject.NULL;
        String v = texto(e);
        if ("patron".equals(tipo)) v = String.join("-", v.replaceAll("[^1-9]", "").split(""));
        return v.isEmpty() ? JSONObject.NULL : v;
    }

    // ------------------------------------------------------------------ fotos

    private void subirFotos(List<byte[]> lista) {
        subir(lista, 0);
    }

    private void subir(List<byte[]> lista, int i) {
        if (i >= lista.size()) return;
        byte[] jpeg = lista.get(i);
        Map<String, String> campos = new HashMap<>();
        campos.put("lote", lote);
        campos.put("categoria", "antes");
        Api.foto(app, "fotos", jpeg, campos, r -> {
            fotos++;
            JSONObject f = (JSONObject) r;
            miniatura(jpeg, f.optLong("id"));
            subir(lista, i + 1);
        });
    }

    private void miniatura(byte[] jpeg, long fotoId) {
        Bitmap b = Imagenes.reducida(jpeg, 200);
        ImageView img = new ImageView(app);
        img.setScaleType(ImageView.ScaleType.CENTER_CROP);
        img.setImageBitmap(b);
        int lado = Ui.dp(app, 90);
        LinearLayout.LayoutParams lp = Ui.lp(lado, lado);
        lp.rightMargin = Ui.dp(app, 8);
        lp.bottomMargin = Ui.dp(app, 10);
        img.setOnLongClickListener(v -> {
            app.confirmar("Quitar foto", "¿Quitar esta foto?", "Quitar", () -> Api.delete(app, "fotos/" + fotoId, r -> {
                filaFotos.removeView(img);
                fotos--;
            }));
            return true;
        });
        filaFotos.addView(img, lp);
    }

    // ------------------------------------------------------------------ guardar

    private void guardar() {
        app.ocultarTeclado();
        List<String> faltan = new ArrayList<>();
        JSONObject p = new JSONObject();
        try {
            if (edicion()) {
                if (orden == null) return;
                if (pideMotivo() && texto(motivo).isEmpty()) faltan.add("por qué " + ("rechazado".equals(estadoOrden) ? "se rechazó" : "no quedó"));
            } else {
            if (cliente != null) {
                p.put("cliente_id", cliente.optLong("id"));
            } else {
                if (texto(cNombre).isEmpty()) faltan.add("el nombre del cliente");
                if (texto(cTel).replaceAll("\\D", "").length() < 10) faltan.add("el teléfono del cliente (10 dígitos)");
                if (pide("cliente_apellido") && texto(cApellido).isEmpty()) faltan.add("el apellido del cliente");
                if (pide("cliente_telefono2") && texto(cTel2).isEmpty()) faltan.add("el otro teléfono del cliente");
                if (pide("cliente_email") && texto(cCorreo).isEmpty()) faltan.add("el correo del cliente");
                p.put("cliente_nuevo", new JSONObject().put("nombre", texto(cNombre)).put("apellido", nulo(cApellido))
                        .put("telefono", texto(cTel)).put("telefono2", nulo(cTel2)).put("email", nulo(cCorreo)));
            }
            if (cliente != null && equipoId != 0) {
                p.put("equipo_id", equipoId);
            } else {
                if (texto(eMarca).isEmpty()) faltan.add("la marca del equipo");
                if (texto(eModelo).isEmpty()) faltan.add("el modelo del equipo");
                if (pide("equipo_imei") && texto(eImei).isEmpty()) faltan.add("el IMEI / serie");
                if (pide("equipo_color") && texto(eColor).isEmpty()) faltan.add("el color del equipo");
                if (pide("equipo_accesorios") && texto(eAccesorios).isEmpty()) faltan.add("los accesorios");
                p.put("equipo_nuevo", new JSONObject().put("tipo", tipo).put("marca", texto(eMarca)).put("modelo", texto(eModelo))
                        .put("imei", nulo(eImei)).put("color", nulo(eColor)).put("accesorios", nulo(eAccesorios)));
            }
            }
            if (texto(falla).isEmpty()) faltan.add("la falla");
            if (pide("observaciones") && texto(observaciones).isEmpty()) faltan.add("la observación");
            if (pide("tecnico") && tecnicoId == 0) faltan.add("el técnico");
            if (pide("costo_estimado") && texto(costo).isEmpty()) faltan.add("el costo estimado");
            for (int i = 0; i < otros.size(); i++) {
                Otro o = otros.get(i);
                if (texto(o.marca).isEmpty() || texto(o.modelo).isEmpty()) faltan.add("la marca y el modelo del teléfono " + (i + 2));
                if (texto(o.falla).isEmpty()) faltan.add("la falla del teléfono " + (i + 2));
            }
            JSONObject x = new JSONObject();
            JSONArray defs = form == null ? null : form.optJSONArray("extras");
            for (Map.Entry<String, Supplier<Object>> e : extras.entrySet()) {
                Object v = e.getValue().get();
                x.put(e.getKey(), v == null ? JSONObject.NULL : v);
                if (v == null && defs != null) {
                    for (int i = 0; i < defs.length(); i++) {
                        JSONObject d = defs.optJSONObject(i);
                        if (e.getKey().equals(Ui.s(d, "clave")) && d.optBoolean("obligatorio")) faltan.add(Ui.s(d, "etiqueta"));
                    }
                }
            }
            if (!faltan.isEmpty()) {
                mostrarError("Falta " + String.join(", ", faltan) + ".");
                return;
            }

            p.put("tipo_servicio", servicio);
            p.put("falla_reportada", texto(falla));
            p.put("observaciones", nulo(observaciones));
            p.put("costo_estimado", numero(costo, "costo estimado"));
            if (tecnicoId > 0) p.put("tecnico_id", tecnicoId);
            SimpleDateFormat iso = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss'Z'", Locale.US);
            iso.setTimeZone(TimeZone.getTimeZone("UTC"));
            if (pide("estimado_listo") && sinFecha) throw new IllegalArgumentException("Falta la fecha estimada.");
            if (ve("estimado_listo")) p.put("estimado_listo_at", sinFecha ? JSONObject.NULL : iso.format(listo.getTime()));
            p.put("bloqueo_tipo", bloqueo);
            p.put("bloqueo_valor", valorBloqueo(bloqueo, bValor));
            p.put("bloqueo_pin", "patron".equals(bloqueo) ? nulo(bPin) : JSONObject.NULL);
            JSONArray bc = new JSONArray();
            for (Map.Entry<String, CheckBox> e : cuentas.entrySet()) if (e.getValue().isChecked()) bc.put(e.getKey());
            p.put("bloqueos", bc);

            // solo lo de las listas que se ven ahora (si cambiaron de tipo de equipo, lo del otro tipo no va)
            JSONObject rev = new JSONObject();
            if (ve("revision")) for (String[] r : lista("revisiones", REVISION_FABRICA)) if (revision.containsKey(r[0])) rev.put(r[0], revision.get(r[0]));
            p.put("revision", rev);
            JSONObject fis = new JSONObject();
            for (String[] c : lista("fisicos", FISICO_FABRICA)) if (fisico.containsKey(c[0])) fis.put(c[0], fisico.get(c[0]));
            p.put("estado_fisico", fis);

            p.put("notas_cliente", nulo(notasCliente));
            p.put("notas", nulo(notas));
            p.put("visible_cliente", verEnLinea.isChecked());
            JSONArray vis = new JSONArray();
            for (Map.Entry<String, CheckBox> e : visibles.entrySet()) if (e.getValue().isChecked()) vis.put(e.getKey());
            p.put("visibilidad", vis);
            p.put("extras", x);
            if (cRefaccion != null) {
                if (cRefaccion.isEnabled()) p.put("costo_refaccion", numero(cRefaccion, "costo de la refacción"));
                p.put("costo_mano_obra", numero(cManoObra, "costo de mano de obra"));
                p.put("costo_mano_externa", numero(cManoExterna, "costo de mano externa"));
                p.put("mano_externa_detalle", nulo(cExternaDetalle));
            }
            if (!otros.isEmpty()) {
                JSONArray oa = new JSONArray();
                for (Otro o : otros) {
                    Object valor = valorBloqueo(o.bloqueo, o.valor);
                    oa.put(new JSONObject().put("tipo", "celular").put("marca", texto(o.marca)).put("modelo", texto(o.modelo))
                            .put("imei", nulo(o.imei)).put("falla_reportada", texto(o.falla))
                            .put("costo_estimado", numero(o.costo, "costo del teléfono " + (otros.indexOf(o) + 2)))
                            .put("bloqueos", new JSONArray())
                            .put("bloqueo_tipo", valor == JSONObject.NULL ? "ninguno" : o.bloqueo).put("bloqueo_valor", valor));
                }
                p.put("otros", oa);
            }
            if (edicion()) {
                p.put("estado", estadoOrden);
                p.put("motivo_rechazo", pideMotivo() ? nulo(motivo) : JSONObject.NULL);
                p.put("diagnostico", nulo(diagnostico));
                p.put("solucion", nulo(solucion));
                p.put("costo_final", numero(costoFinal, "costo final"));
            }
            p.put("lote", lote);
        } catch (IllegalArgumentException e) {
            mostrarError(e.getMessage());
            return;
        } catch (Exception e) {
            mostrarError(e.getMessage());
            return;
        }

        error.setVisibility(View.GONE);
        guardar.setEnabled(false);
        guardar.setText("Guardando…");
        Api.Falla falla = (m, codigo) -> {
            guardar.setEnabled(true);
            guardar.setText(edicion() ? "Guardar cambios" : "Guardar orden");
            mostrarError(m);
        };
        if (edicion()) {
            Api.put(app, "ordenes/" + ordenId, p, r -> {
                JSONObject aviso = ((JSONObject) r).optJSONObject("aviso");
                app.cerrar();
                if (aviso != null && !aviso.optBoolean("sin_numero") && !Ui.s(aviso, "url").isEmpty()) {
                    new AlertDialog.Builder(app).setTitle("Cambios guardados").setMessage(Ui.s(aviso, "texto"))
                            .setPositiveButton("💬 Avisar por WhatsApp", (d, i) -> Sistema.abrirFuera(app, Ui.s(aviso, "url")))
                            .setNegativeButton("Ahora no", null).show();
                } else {
                    app.aviso("Cambios guardados.");
                }
            }, falla);
            return;
        }
        Api.post(app, "ordenes", p, r -> {
            JSONObject o = (JSONObject) r;
            app.aviso("Orden folio " + Ui.s(o, "folio") + " guardada. Imprime el recibo o mándale el ticket por WhatsApp.");
            app.reemplazar(new PReparacion(o.optLong("id")));
        }, falla);
    }

    private void mostrarError(String m) {
        error.setText(m);
        error.setVisibility(View.VISIBLE);
        error.getParent().requestChildFocus(error, error);
    }

    // ------------------------------------------------------------------ utilidades

    private TextView selector(String texto, View.OnClickListener clic) {
        TextView t = Ui.texto(app, texto + "  ▾", 16, Ui.TEXTO, false);
        t.setGravity(Gravity.CENTER_VERTICAL);
        t.setMinHeight(Ui.dp(app, 48));
        t.setPadding(Ui.dp(app, 12), 0, Ui.dp(app, 12), 0);
        t.setBackground(Ui.tocable(app, Ui.BLANCO, 10, 0xFFD1D5DB));
        if (clic != null) t.setOnClickListener(clic);
        return t;
    }

    private CheckBox casilla(String texto, boolean marcada) {
        CheckBox cb = new CheckBox(app);
        cb.setText(texto);
        cb.setTextSize(15);
        cb.setTextColor(Ui.TEXTO);
        cb.setChecked(marcada);
        return cb;
    }

    private static String texto(EditText e) {
        return e == null ? "" : e.getText().toString().trim();
    }

    private static Object nulo(EditText e) {
        String s = texto(e);
        return s.isEmpty() ? JSONObject.NULL : s;
    }

    /** Número del campo o null si está vacío; si no es número avisa cuál. */
    private static Object numero(EditText e, String nombre) {
        String c = texto(e).replace(",", "").replace("$", "");
        if (c.isEmpty()) return JSONObject.NULL;
        try {
            return Double.parseDouble(c);
        } catch (NumberFormatException ex) {
            throw new IllegalArgumentException("El " + nombre + " no es un número.");
        }
    }

    /** Los campos se reusan al cambiar de cliente/equipo: hay que sacarlos de su etiqueta anterior. */
    private static void quitarPadre(View... vistas) {
        for (View v : vistas) {
            if (v != null && v.getParent() instanceof LinearLayout) ((LinearLayout) v.getParent()).removeView(v);
        }
    }
}
