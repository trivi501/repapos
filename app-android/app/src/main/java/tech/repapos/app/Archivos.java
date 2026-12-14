package tech.repapos.app;

import android.content.ContentProvider;
import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.database.MatrixCursor;
import android.net.Uri;
import android.os.ParcelFileDescriptor;
import android.provider.OpenableColumns;
import android.webkit.MimeTypeMap;

import java.io.File;
import java.io.FileNotFoundException;
import java.io.IOException;

/**
 * Comparte con otras apps (cámara, WhatsApp, visor de PDF, impresora) archivos de la caché de RepaPOS,
 * sin pedir permisos de almacenamiento. Direcciones: content://tech.repapos.app.archivos/{carpeta}/{nombre}
 * con carpeta "fotos" (lo que toma la cámara) o "archivos" (PDF y descargas de la web).
 */
public class Archivos extends ContentProvider {

    static final String FOTOS = "fotos";
    static final String ARCHIVOS = "archivos";

    static File carpeta(Context c, String nombre) {
        File d = new File(c.getCacheDir(), nombre);
        //noinspection ResultOfMethodCallIgnored
        d.mkdirs();
        return d;
    }

    static Uri uri(Context c, String carpeta, String nombre) {
        return new Uri.Builder().scheme("content").authority(c.getPackageName() + ".archivos")
                .appendPath(carpeta).appendPath(nombre).build();
    }

    private File archivo(Uri uri) throws FileNotFoundException {
        if (uri.getPathSegments().size() != 2) throw new FileNotFoundException(uri.toString());
        String carpeta = uri.getPathSegments().get(0);
        if (!FOTOS.equals(carpeta) && !ARCHIVOS.equals(carpeta)) throw new FileNotFoundException(uri.toString());
        File dir = carpeta(getContext(), carpeta);
        File f = new File(dir, uri.getPathSegments().get(1));
        try {
            if (!f.getCanonicalFile().getParentFile().equals(dir.getCanonicalFile())) throw new FileNotFoundException(uri.toString());
        } catch (IOException e) {
            throw new FileNotFoundException(uri.toString());
        }
        return f;
    }

    @Override
    public boolean onCreate() {
        return true;
    }

    @Override
    public ParcelFileDescriptor openFile(Uri uri, String mode) throws FileNotFoundException {
        return ParcelFileDescriptor.open(archivo(uri), ParcelFileDescriptor.parseMode(mode));
    }

    @Override
    public String getType(Uri uri) {
        String ext = MimeTypeMap.getFileExtensionFromUrl(uri.getLastPathSegment());
        String tipo = ext == null ? null : MimeTypeMap.getSingleton().getMimeTypeFromExtension(ext.toLowerCase());
        return tipo != null ? tipo : "application/octet-stream";
    }

    @Override
    public Cursor query(Uri uri, String[] columnas, String sel, String[] args, String orden) {
        File f;
        try {
            f = archivo(uri);
        } catch (FileNotFoundException e) {
            return null;
        }
        if (columnas == null) columnas = new String[]{OpenableColumns.DISPLAY_NAME, OpenableColumns.SIZE};
        MatrixCursor c = new MatrixCursor(columnas, 1);
        Object[] fila = new Object[columnas.length];
        for (int i = 0; i < columnas.length; i++) {
            if (OpenableColumns.DISPLAY_NAME.equals(columnas[i])) fila[i] = f.getName();
            else if (OpenableColumns.SIZE.equals(columnas[i])) fila[i] = f.length();
        }
        c.addRow(fila);
        return c;
    }

    @Override
    public Uri insert(Uri uri, ContentValues values) {
        return null;
    }

    @Override
    public int delete(Uri uri, String sel, String[] args) {
        return 0;
    }

    @Override
    public int update(Uri uri, ContentValues values, String sel, String[] args) {
        return 0;
    }
}
