package tech.repapos.app;

import android.view.View;
import android.widget.LinearLayout;
import android.widget.ScrollView;

/**
 * Ajustes: las secciones nativas (mensajes, locatarios, usuarios, sucursales, suscripción) y las que siguen en la web
 * porque se diseñan mejor en pantalla grande (notas y formularios, colores, roles, módulos, WhatsApp API).
 */
class PAjustes extends Pantalla {

    @Override
    String titulo() {
        return "Ajustes";
    }

    @Override
    View crear() {
        ScrollView sv = new ScrollView(app);
        LinearLayout c = Ui.vertical(app);
        int p = Ui.dp(app, 12);
        c.setPadding(p, p, p, p * 3);

        LinearLayout l = Dialogos.lista(app);
        boolean conf = Sesion.puede(app, "configuracion.ver");
        if (conf) {
            l.addView(Dialogos.fila(app, "💬 Mensajes y datos del taller", "Nombre del taller, lada, avisos por WhatsApp y textos de los tickets",
                    flecha(), v -> app.abrir(new PConfiguracion())));
            l.addView(Dialogos.fila(app, "☎ WhatsApp de locatarios", "El número de cada locatario para mandarle avisos y cuentas",
                    flecha(), v -> app.abrir(new PWhatsLocatarios())));
        }
        if (Sesion.puede(app, "usuarios.ver")) {
            l.addView(Dialogos.fila(app, "👥 Usuarios", "Empleados que entran al sistema, su rol y su sucursal", flecha(), v -> app.abrir(new PUsuarios())));
        }
        if (Sesion.puede(app, "sucursales.ver")) {
            l.addView(Dialogos.fila(app, "🏪 Sucursales", "Alta, nombre, dirección y teléfono", flecha(), v -> app.abrir(new PSucursales())));
        }
        l.addView(Dialogos.fila(app, "💳 Suscripción", "Estado de tu plan y cómo pagar", flecha(), v -> app.abrir(new PSuscripcion())));
        l.addView(Dialogos.fila(app, "👤 Mi perfil", "Tu nombre, correo y contraseña", flecha(), v -> app.abrir(new PPerfil())));
        c.addView(l);

        // lo que se sigue haciendo en la vista web
        c.addView(Ui.titulo(app, "En la vista web"));
        LinearLayout w = Dialogos.lista(app);
        if (conf) {
            w.addView(Dialogos.fila(app, "📝 Notas y formularios", "Diseño de los PDF y campos de los formularios", flecha(), v -> app.abrirWeb("/ajustes/personalizar")));
            w.addView(Dialogos.fila(app, "🎨 Colores", null, flecha(), v -> app.abrirWeb("/ajustes/colores")));
            w.addView(Dialogos.fila(app, "⚙ Configuración completa", "Logo, WhatsApp API, conector USB y demás opciones", flecha(), v -> app.abrirWeb("/ajustes/general")));
            w.addView(Dialogos.fila(app, "📨 Mensajes de WhatsApp", "Los mensajes que mandó el sistema", flecha(), v -> app.abrirWeb("/ajustes/whatsapp")));
            w.addView(Dialogos.fila(app, "🧩 Módulos", "Prender o apagar secciones del sistema", flecha(), v -> app.abrirWeb("/ajustes/modulos")));
        }
        if (Sesion.puede(app, "roles.crear")) {
            w.addView(Dialogos.fila(app, "🛡 Roles y permisos", null, flecha(), v -> app.abrirWeb("/ajustes/roles")));
        }
        if (w.getChildCount() > 0) c.addView(w);
        sv.addView(c);
        return sv;
    }

    private View flecha() {
        return Ui.texto(app, "›", 22, Ui.SUAVE, true);
    }
}
