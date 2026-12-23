package tech.repapos.app;

import android.view.View;

/**
 * Una pantalla de la app nativa (Inicio, Reparaciones, Ficha…). App las apila: Atrás regresa a la anterior.
 * Se arman en código; al girar el teléfono no se vuelven a crear (la actividad maneja el cambio).
 */
abstract class Pantalla {

    App app;
    View vista;
    private boolean oculta;

    abstract String titulo();

    abstract View crear();

    /** Botón de la derecha en la barra de arriba (null = sin botón). */
    String accion() {
        return null;
    }

    void alAccion() {
    }

    /** Cuando vuelve a quedar arriba (se cerró la pantalla de encima): para recargar lo que cambió. */
    void alVolver() {
    }

    /** true si la pantalla atendió el botón Atrás ella misma. */
    boolean alAtras() {
        return false;
    }

    /** Pantalla de entrada: sin barra de arriba. */
    boolean conBarra() {
        return true;
    }

    /** Pantallas que solo sirven con internet (editar, usuarios, ajustes): sin él se avisa en vez de abrirlas. */
    boolean soloConInternet() {
        return false;
    }

    final void ocultar() {
        oculta = true;
    }

    final boolean volvio() {
        boolean o = oculta;
        oculta = false;
        return o;
    }
}
