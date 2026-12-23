package tech.repapos.app;

import android.content.Context;
import android.content.SharedPreferences;
import android.security.keystore.KeyGenParameterSpec;
import android.security.keystore.KeyProperties;
import android.util.Base64;

import java.io.ByteArrayInputStream;
import java.io.ByteArrayOutputStream;
import java.nio.charset.StandardCharsets;
import java.security.KeyStore;
import java.security.SecureRandom;
import java.util.zip.GZIPInputStream;
import java.util.zip.GZIPOutputStream;

import javax.crypto.Cipher;
import javax.crypto.KeyGenerator;
import javax.crypto.SecretKey;
import javax.crypto.spec.GCMParameterSpec;
import javax.crypto.spec.SecretKeySpec;

/**
 * Cifra lo que se guarda en la tablet (AES-GCM). La llave de los datos es al azar y queda envuelta con otra que vive
 * en el almacén seguro de Android: copiar los archivos a otro aparato no sirve para leerlos.
 */
final class Cifrado {

    private static final String ALIAS = "repapos-copia";
    private static final SecureRandom AZAR = new SecureRandom();
    private static SecretKey llave;
    /** Uno por hilo: pedirlo de nuevo en cada renglón es lo que más tarda. Siempre se inicia con un número al azar nuevo. */
    private static final ThreadLocal<Cipher> AES = ThreadLocal.withInitial(() -> {
        try {
            return Cipher.getInstance("AES/GCM/NoPadding");
        } catch (Exception e) {
            throw new IllegalStateException(e);
        }
    });

    private Cifrado() {
    }

    private static synchronized SecretKey llave(Context c) throws Exception {
        if (llave != null) return llave;
        SharedPreferences p = c.getSharedPreferences("llave", Context.MODE_PRIVATE);
        KeyStore ks = KeyStore.getInstance("AndroidKeyStore");
        ks.load(null);
        String guardada = p.getString("datos", null);
        if (guardada != null) {
            SecretKey maestra = (SecretKey) ks.getKey(ALIAS, null);
            if (maestra == null) throw new IllegalStateException("Falta la llave de este aparato.");
            byte[] b = Base64.decode(guardada, Base64.NO_WRAP);
            Cipher x = Cipher.getInstance("AES/GCM/NoPadding");
            x.init(Cipher.DECRYPT_MODE, maestra, new GCMParameterSpec(128, b, 0, 12));
            return llave = new SecretKeySpec(x.doFinal(b, 12, b.length - 12), "AES");
        }
        KeyGenerator g = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore");
        g.init(new KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT | KeyProperties.PURPOSE_DECRYPT)
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .setKeySize(256).build());
        SecretKey maestra = g.generateKey();
        byte[] nueva = new byte[32];
        AZAR.nextBytes(nueva);
        Cipher x = Cipher.getInstance("AES/GCM/NoPadding");
        x.init(Cipher.ENCRYPT_MODE, maestra);
        byte[] cifrada = x.doFinal(nueva);
        ByteArrayOutputStream b = new ByteArrayOutputStream();
        b.write(x.getIV());
        b.write(cifrada);
        if (!p.edit().putString("datos", Base64.encodeToString(b.toByteArray(), Base64.NO_WRAP)).commit()) {
            throw new IllegalStateException("No se pudo guardar la llave.");
        }
        return llave = new SecretKeySpec(nueva, "AES");
    }

    /** true si se puede leer lo guardado antes (la llave sigue en el aparato). */
    static boolean sirve(Context c) {
        try {
            llave(c);
            return true;
        } catch (Exception e) {
            return false;
        }
    }

    /** Empezar de cero: solo cuando la llave ya no existe y lo anterior no se puede leer. */
    static synchronized void olvidar(Context c) {
        llave = null;
        c.getSharedPreferences("llave", Context.MODE_PRIVATE).edit().clear().commit();
    }

    static byte[] cifrar(Context c, byte[] claro) {
        try {
            boolean comprimir = claro.length > 400;
            byte[] datos = claro;
            if (comprimir) {
                ByteArrayOutputStream s = new ByteArrayOutputStream();
                try (GZIPOutputStream z = new GZIPOutputStream(s)) {
                    z.write(claro);
                }
                datos = s.toByteArray();
            }
            byte[] iv = new byte[12];
            AZAR.nextBytes(iv);
            Cipher x = AES.get();
            x.init(Cipher.ENCRYPT_MODE, llave(c), new GCMParameterSpec(128, iv));
            byte[] cifrado = x.doFinal(datos);
            byte[] r = new byte[13 + cifrado.length];
            r[0] = (byte) (comprimir ? 1 : 0);
            System.arraycopy(iv, 0, r, 1, 12);
            System.arraycopy(cifrado, 0, r, 13, cifrado.length);
            return r;
        } catch (Exception e) {
            throw new IllegalStateException("No se pudo proteger la información en este aparato.", e);
        }
    }

    static byte[] descifrar(Context c, byte[] b) {
        try {
            Cipher x = AES.get();
            x.init(Cipher.DECRYPT_MODE, llave(c), new GCMParameterSpec(128, b, 1, 12));
            byte[] datos = x.doFinal(b, 13, b.length - 13);
            if (b[0] == 0) return datos;
            ByteArrayOutputStream s = new ByteArrayOutputStream();
            try (GZIPInputStream z = new GZIPInputStream(new ByteArrayInputStream(datos))) {
                byte[] buf = new byte[8192];
                int n;
                while ((n = z.read(buf)) > 0) s.write(buf, 0, n);
            }
            return s.toByteArray();
        } catch (Exception e) {
            throw new IllegalStateException("No se pudo leer la información guardada.", e);
        }
    }

    static byte[] texto(Context c, String s) {
        return s == null ? null : cifrar(c, s.getBytes(StandardCharsets.UTF_8));
    }

    static String texto(Context c, byte[] b) {
        return b == null ? null : new String(descifrar(c, b), StandardCharsets.UTF_8);
    }
}
