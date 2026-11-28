using System;
using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Numerics;
using System.Runtime.InteropServices;
using System.Security.Cryptography;
using System.Text;
using System.Text.RegularExpressions;
using Microsoft.Win32.SafeHandles;

namespace RepaPOS.Conector
{
    /// <summary>
    /// Le habla por ADB directo al teléfono por USB (WinUSB), sin adb.exe ni servidor de adb.
    /// Así se lee el modelo de los Android con depuración USB (OPPO, Realme, Vivo…) aunque no haya otro programa abierto.
    /// Solo se usa cuando ningún servidor de adb tiene el teléfono (si lo tiene, Windows no deja abrirlo y se respeta).
    /// La primera vez el teléfono pregunta "¿Permitir depuración USB?" con la llave de RepaPOS (se guarda cifrada en la PC).
    /// </summary>
    static class AdbUsb
    {
        static readonly Guid InterfazAdb = new Guid("F72FE0D4-CBCB-407D-8814-9ED673D0DD6B");
        static readonly object Candado = new object();

        const uint CNXN = 0x4e584e43, AUTH = 0x48545541, OPEN = 0x4e45504f, OKAY = 0x59414b4f, CLSE = 0x45534c43, WRTE = 0x45545257;
        const uint VERSION = 0x01000000, MAXDATA = 4096;

        public class Resultado
        {
            public Dictionary<string, string> Props;
            public string Imei = "";
            public string Aviso;   // no se pudo (sin autorizar, ocupado…)
        }

        /// <summary>Rutas WinUSB de las interfaces ADB conectadas, con el VID, PID y la serie que traen.</summary>
        public static List<string> Rutas()
        {
            var r = new List<string>();
            Guid g = InterfazAdb;
            IntPtr lista = SetupDiGetClassDevs(ref g, IntPtr.Zero, IntPtr.Zero, DIGCF_PRESENT | DIGCF_DEVICEINTERFACE);
            if (lista == new IntPtr(-1)) return r;
            try
            {
                for (uint i = 0; ; i++)
                {
                    var datos = new SP_DEVICE_INTERFACE_DATA { cbSize = Marshal.SizeOf(typeof(SP_DEVICE_INTERFACE_DATA)) };
                    if (!SetupDiEnumDeviceInterfaces(lista, IntPtr.Zero, ref g, i, ref datos)) break;
                    uint tam;
                    SetupDiGetDeviceInterfaceDetail(lista, ref datos, IntPtr.Zero, 0, out tam, IntPtr.Zero);
                    if (tam == 0) continue;
                    IntPtr detalle = Marshal.AllocHGlobal((int)tam);
                    try
                    {
                        Marshal.WriteInt32(detalle, IntPtr.Size == 8 ? 8 : 6);
                        if (SetupDiGetDeviceInterfaceDetail(lista, ref datos, detalle, tam, out tam, IntPtr.Zero))
                            r.Add(Marshal.PtrToStringUni(detalle + 4));
                    }
                    finally { Marshal.FreeHGlobal(detalle); }
                }
            }
            finally { SetupDiDestroyDeviceInfoList(lista); }
            return r;
        }

        /// <summary>La ruta ADB de este teléfono: por su serie, o la única con ese VID/PID (equipos compuestos MTP + ADB).</summary>
        public static string RutaDe(string vid, string pid, string serie)
        {
            var mismas = Rutas().Where(x => x.IndexOf("vid_" + vid, StringComparison.OrdinalIgnoreCase) >= 0
                && x.IndexOf("pid_" + pid, StringComparison.OrdinalIgnoreCase) >= 0).ToList();
            if (serie != "")
            {
                var exacta = mismas.FirstOrDefault(x => x.IndexOf("#" + serie + "#", StringComparison.OrdinalIgnoreCase) >= 0);
                if (exacta != null) return exacta;
            }
            return mismas.Count == 1 ? mismas[0] : null;
        }

        public static Resultado Leer(string ruta)
        {
            lock (Candado)
            {
                try { return Hablar(ruta); }
                catch (Exception ex)
                {
                    Programa.Anotar("ADB por USB (" + Paso + "): " + ex.Message + "; se reintenta");
                }
                try { return Hablar(ruta); }   // a veces queda basura de una conexión anterior: el reintento ya empieza limpio
                catch (Exception ex)
                {
                    Programa.Anotar("ADB por USB (" + Paso + "): " + ex.Message);
                    return new Resultado { Aviso = "No respondió por depuración USB (" + ex.Message + "). Desconéctalo, vuelve a conectarlo y detecta otra vez." };
                }
            }
        }

        /// <summary>En qué paso iba (para el registro cuando falla).</summary>
        static string Paso = "";

        static Resultado Hablar(string ruta)
        {
            Paso = "abrir";
            using (var usb = Usb.Abrir(ruta))
            {
                if (usb == null)
                    return new Resultado { Aviso = "Otro programa está usando la depuración USB de este teléfono (UnlockTool, Android Studio…): ciérralo o detén su adb y vuelve a detectar." };

                Paso = "conectar";
                usb.Enviar(CNXN, VERSION, MAXDATA, Encoding.ASCII.GetBytes("host::\0"));
                Paso = "esperar respuesta";
                var rsa = Llave();
                bool firmo = false, mandoLlave = false;
                var limite = DateTime.UtcNow.AddSeconds(4);
                while (true)
                {
                    var m = usb.Recibir(Math.Max(200, (int)(limite - DateTime.UtcNow).TotalMilliseconds));
                    if (m == null)
                        return new Resultado
                        {
                            Aviso = mandoLlave
                                ? "En el teléfono toca \"Permitir\" en \"¿Permitir depuración USB?\" (marca \"Permitir siempre desde esta computadora\") y vuelve a detectar."
                                : "El teléfono no contestó por depuración USB. Desconéctalo, vuelve a conectarlo y detecta otra vez.",
                        };
                    if (m.Comando == CNXN) break;
                    if (m.Comando != AUTH || m.Arg0 != 1) continue;   // 1 = TOKEN
                    if (!firmo)
                    {
                        firmo = true;
                        Paso = "firmar";
                        usb.Enviar(AUTH, 2, 0, rsa.SignHash(m.Datos, CryptoConfig.MapNameToOID("SHA1")));   // 2 = SIGNATURE
                    }
                    else if (!mandoLlave)
                    {
                        // no conoce la llave: se le manda para que pregunte en pantalla; se espera a que la acepten
                        mandoLlave = true;
                        Paso = "mandar llave";
                        usb.Enviar(AUTH, 3, 0, LlavePublica(rsa));   // 3 = RSAPUBLICKEY
                        limite = DateTime.UtcNow.AddSeconds(12);
                    }
                }

                Paso = "leer propiedades";
                var r = new Resultado { Props = new Dictionary<string, string>(StringComparer.OrdinalIgnoreCase) };
                foreach (Match p in Regex.Matches(Shell(usb, 1, "getprop"), @"^\[([^\]]+)\]: \[([^\]]*)\]", RegexOptions.Multiline))
                    r.Props[p.Groups[1].Value] = p.Groups[2].Value.Trim();
                // IMEI: solo los Android viejos (hasta 9) lo dan sin root
                uint id = 2;
                foreach (var cmd in AdbEquipo.ComandosImei)
                {
                    string imei = AdbEquipo.ImeiDeParcel(Shell(usb, id++, cmd));
                    if (imei != "") { r.Imei = imei; break; }
                }
                return r;
            }
        }

        /// <summary>Abre "shell:comando", junta lo que manda hasta que cierra.</summary>
        static string Shell(Usb usb, uint local, string comando)
        {
            usb.Enviar(OPEN, local, 0, Encoding.UTF8.GetBytes("shell:" + comando + "\0"));
            var salida = new MemoryStream();
            var limite = DateTime.UtcNow.AddSeconds(5);
            while (DateTime.UtcNow < limite)
            {
                var m = usb.Recibir(Math.Max(200, (int)(limite - DateTime.UtcNow).TotalMilliseconds));
                if (m == null || m.Arg1 != local) { if (m == null) break; continue; }
                if (m.Comando == WRTE)
                {
                    salida.Write(m.Datos, 0, m.Datos.Length);
                    usb.Enviar(OKAY, local, m.Arg0, null);
                }
                else if (m.Comando == CLSE)
                {
                    usb.Enviar(CLSE, local, m.Arg0, null);
                    break;
                }
            }
            return Encoding.UTF8.GetString(salida.ToArray());
        }

        // ------------------------------------------------------------------ llave RSA de RepaPOS (adbkey)

        static string ArchivoLlave
        {
            get { return Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "RepaPOS-Conector", "adbkey.dat"); }
        }

        static RSACryptoServiceProvider Llave()
        {
            var rsa = new RSACryptoServiceProvider(2048);
            try
            {
                if (File.Exists(ArchivoLlave))
                {
                    byte[] xml = ProtectedData.Unprotect(File.ReadAllBytes(ArchivoLlave), null, DataProtectionScope.CurrentUser);
                    rsa.FromXmlString(Encoding.UTF8.GetString(xml));
                    return rsa;
                }
            }
            catch (Exception ex) { Programa.Anotar("Llave de ADB dañada, se crea otra: " + ex.Message); }
            Directory.CreateDirectory(Path.GetDirectoryName(ArchivoLlave));
            byte[] cifrada = ProtectedData.Protect(Encoding.UTF8.GetBytes(rsa.ToXmlString(true)), null, DataProtectionScope.CurrentUser);
            File.WriteAllBytes(ArchivoLlave, cifrada);
            return rsa;
        }

        /// <summary>Formato de llave pública de Android (android_pubkey_encode) en base64 + nombre.</summary>
        static byte[] LlavePublica(RSACryptoServiceProvider rsa)
        {
            var p = rsa.ExportParameters(false);
            int palabras = p.Modulus.Length / 4;
            var n = new BigInteger(p.Modulus.Reverse().Concat(new byte[] { 0 }).ToArray());
            var dos32 = BigInteger.One << 32;
            var n0 = n % dos32;
            var n0inv = (dos32 - BigInteger.ModPow(n0, (BigInteger.One << 31) - 1, dos32)) % dos32;   // -1/n mod 2^32
            var rr = BigInteger.ModPow(2, p.Modulus.Length * 8 * 2, n);
            uint exp = 0;
            foreach (byte b in p.Exponent) exp = (exp << 8) | b;

            var ms = new MemoryStream();
            var w = new BinaryWriter(ms);
            w.Write((uint)palabras);
            w.Write((uint)n0inv);
            w.Write(Fijo(n, p.Modulus.Length));
            w.Write(Fijo(rr, p.Modulus.Length));
            w.Write(exp);
            string texto = Convert.ToBase64String(ms.ToArray()) + " RepaPOS@" + Environment.MachineName + "\0";
            return Encoding.ASCII.GetBytes(texto);
        }

        /// <summary>Entero en little-endian de largo fijo.</summary>
        static byte[] Fijo(BigInteger v, int largo)
        {
            var b = v.ToByteArray();
            var r = new byte[largo];
            Array.Copy(b, r, Math.Min(largo, b.Length));
            return r;
        }

        // ------------------------------------------------------------------ WinUSB

        class Mensaje
        {
            public uint Comando, Arg0, Arg1;
            public byte[] Datos;
        }

        sealed class Usb : IDisposable
        {
            SafeFileHandle archivo;
            IntPtr winusb;
            byte entrada, salida;

            public static Usb Abrir(string ruta)
            {
                var h = CreateFile(ruta, 0xC0000000, 3, IntPtr.Zero, 3, 0x40000080, IntPtr.Zero);   // lectura/escritura, OVERLAPPED
                if (h.IsInvalid) return null;   // lo tiene otro (un servidor de adb)
                var u = new Usb { archivo = h };
                if (!WinUsb_Initialize(h, out u.winusb)) { h.Dispose(); return null; }
                USB_INTERFACE_DESCRIPTOR desc;
                if (!WinUsb_QueryInterfaceSettings(u.winusb, 0, out desc)) { u.Dispose(); return null; }
                for (byte i = 0; i < desc.bNumEndpoints; i++)
                {
                    WINUSB_PIPE_INFORMATION tubo;
                    if (!WinUsb_QueryPipe(u.winusb, 0, i, out tubo) || tubo.PipeType != 2) continue;   // 2 = bulk
                    if ((tubo.PipeId & 0x80) != 0) { u.entrada = tubo.PipeId; u.paquete = Math.Max(64, (int)tubo.MaximumPacketSize); }
                    else u.salida = tubo.PipeId;
                }
                if (u.entrada == 0 || u.salida == 0) { u.Dispose(); return null; }
                // empieza limpio: quita atascos y lo que haya quedado de una conexión anterior
                WinUsb_ResetPipe(u.winusb, u.entrada);
                WinUsb_ResetPipe(u.winusb, u.salida);
                uint uno = 1;
                WinUsb_SetPipePolicy(u.winusb, u.salida, 0x01, 1, ref uno);   // SHORT_PACKET_TERMINATE
                WinUsb_SetPipePolicy(u.winusb, u.entrada, 0x02, 1, ref uno);  // AUTO_CLEAR_STALL
                WinUsb_SetPipePolicy(u.winusb, u.salida, 0x02, 1, ref uno);
                u.Vaciar();
                return u;
            }

            int paquete = 512;

            /// <summary>Tira lo que el teléfono haya dejado pendiente.</summary>
            void Vaciar()
            {
                var b = new byte[Math.Max(paquete, 512) * 8];
                uint n;
                Tiempo(entrada, 60);
                for (int i = 0; i < 20 && WinUsb_ReadPipe(winusb, entrada, b, (uint)b.Length, out n, IntPtr.Zero) && n > 0; i++) { }
            }

            /// <summary>Tamaño de lectura: múltiplo del paquete USB (si no, Windows marca desbordamiento).</summary>
            int Redondear(int n)
            {
                return n % paquete == 0 ? n : (n / paquete + 1) * paquete;
            }

            void Tiempo(byte tubo, int ms)
            {
                uint v = (uint)Math.Max(1, ms);
                WinUsb_SetPipePolicy(winusb, tubo, 0x03, 4, ref v);   // PIPE_TRANSFER_TIMEOUT
            }

            public void Enviar(uint comando, uint arg0, uint arg1, byte[] datos)
            {
                datos = datos ?? new byte[0];
                uint suma = 0;
                foreach (byte b in datos) suma += b;
                var cab = new byte[24];
                BitConverter.GetBytes(comando).CopyTo(cab, 0);
                BitConverter.GetBytes(arg0).CopyTo(cab, 4);
                BitConverter.GetBytes(arg1).CopyTo(cab, 8);
                BitConverter.GetBytes((uint)datos.Length).CopyTo(cab, 12);
                BitConverter.GetBytes(suma).CopyTo(cab, 16);
                BitConverter.GetBytes(comando ^ 0xFFFFFFFF).CopyTo(cab, 20);
                Tiempo(salida, 3000);
                Escribir(cab);
                if (datos.Length > 0) Escribir(datos);
            }

            void Escribir(byte[] b)
            {
                uint n;
                if (!WinUsb_WritePipe(winusb, salida, b, (uint)b.Length, out n, IntPtr.Zero) || n != b.Length)
                    throw new IOException("no se pudo escribir al teléfono (" + Marshal.GetLastWin32Error() + ")");
            }

            /// <summary>Un mensaje del teléfono, o null si no llegó nada a tiempo.</summary>
            public Mensaje Recibir(int ms)
            {
                Tiempo(entrada, ms);
                var cab = new byte[Redondear(Math.Max(paquete, 512))];   // paquetes completos: así no se desborda si el teléfono manda de más
                uint n;
                if (!WinUsb_ReadPipe(winusb, entrada, cab, (uint)cab.Length, out n, IntPtr.Zero))
                {
                    if (Marshal.GetLastWin32Error() == 121) return null;   // ERROR_SEM_TIMEOUT
                    throw new IOException("no se pudo leer del teléfono (" + Marshal.GetLastWin32Error() + ")");
                }
                if (n < 24) return null;
                var m = new Mensaje { Comando = BitConverter.ToUInt32(cab, 0), Arg0 = BitConverter.ToUInt32(cab, 4), Arg1 = BitConverter.ToUInt32(cab, 8) };
                int largo = (int)BitConverter.ToUInt32(cab, 12);
                var datos = new MemoryStream();
                datos.Write(cab, 24, (int)n - 24);   // por si vino junto con la cabecera
                Tiempo(entrada, 3000);
                while (datos.Length < largo)
                {
                    // lo que falta, en paquetes completos (un mensaje que termina en paquete corto no se junta con el siguiente)
                    var buf = new byte[Redondear((int)(largo - datos.Length))];
                    if (!WinUsb_ReadPipe(winusb, entrada, buf, (uint)buf.Length, out n, IntPtr.Zero) || n == 0)
                        throw new IOException("se cortó la respuesta del teléfono (" + Marshal.GetLastWin32Error() + ")");
                    datos.Write(buf, 0, (int)Math.Min(n, largo - datos.Length));
                }
                m.Datos = datos.ToArray();
                return m;
            }

            public void Dispose()
            {
                if (winusb != IntPtr.Zero) { WinUsb_Free(winusb); winusb = IntPtr.Zero; }
                if (archivo != null) archivo.Dispose();
            }
        }

        // ------------------------------------------------------------------ Windows

        const uint DIGCF_PRESENT = 0x2, DIGCF_DEVICEINTERFACE = 0x10;

        [StructLayout(LayoutKind.Sequential)]
        struct SP_DEVICE_INTERFACE_DATA { public int cbSize; public Guid InterfaceClassGuid; public int Flags; public IntPtr Reserved; }

        [StructLayout(LayoutKind.Sequential, Pack = 1)]
        struct USB_INTERFACE_DESCRIPTOR
        {
            public byte bLength, bDescriptorType, bInterfaceNumber, bAlternateSetting, bNumEndpoints, bInterfaceClass, bInterfaceSubClass, bInterfaceProtocol, iInterface;
        }

        [StructLayout(LayoutKind.Sequential)]
        struct WINUSB_PIPE_INFORMATION { public int PipeType; public byte PipeId; public ushort MaximumPacketSize; public byte Interval; }

        [DllImport("setupapi.dll", CharSet = CharSet.Unicode, SetLastError = true)]
        static extern IntPtr SetupDiGetClassDevs(ref Guid g, IntPtr enumerador, IntPtr ventana, uint flags);
        [DllImport("setupapi.dll", SetLastError = true)]
        static extern bool SetupDiEnumDeviceInterfaces(IntPtr lista, IntPtr info, ref Guid g, uint i, ref SP_DEVICE_INTERFACE_DATA datos);
        [DllImport("setupapi.dll", CharSet = CharSet.Unicode, SetLastError = true)]
        static extern bool SetupDiGetDeviceInterfaceDetail(IntPtr lista, ref SP_DEVICE_INTERFACE_DATA datos, IntPtr detalle, uint tam, out uint requerido, IntPtr info);
        [DllImport("setupapi.dll")]
        static extern bool SetupDiDestroyDeviceInfoList(IntPtr lista);
        [DllImport("kernel32.dll", CharSet = CharSet.Unicode, SetLastError = true)]
        static extern SafeFileHandle CreateFile(string ruta, uint acceso, uint compartir, IntPtr seg, uint modo, uint flags, IntPtr plantilla);
        [DllImport("winusb.dll", SetLastError = true)]
        static extern bool WinUsb_Initialize(SafeFileHandle h, out IntPtr winusb);
        [DllImport("winusb.dll", SetLastError = true)]
        static extern bool WinUsb_Free(IntPtr winusb);
        [DllImport("winusb.dll", SetLastError = true)]
        static extern bool WinUsb_QueryInterfaceSettings(IntPtr winusb, byte alterna, out USB_INTERFACE_DESCRIPTOR desc);
        [DllImport("winusb.dll", SetLastError = true)]
        static extern bool WinUsb_QueryPipe(IntPtr winusb, byte alterna, byte indice, out WINUSB_PIPE_INFORMATION tubo);
        [DllImport("winusb.dll", SetLastError = true)]
        static extern bool WinUsb_SetPipePolicy(IntPtr winusb, byte tubo, uint politica, uint largo, ref uint valor);
        [DllImport("winusb.dll", SetLastError = true)]
        static extern bool WinUsb_ResetPipe(IntPtr winusb, byte tubo);
        [DllImport("winusb.dll", SetLastError = true)]
        static extern bool WinUsb_WritePipe(IntPtr winusb, byte tubo, byte[] b, uint largo, out uint escritos, IntPtr overlapped);
        [DllImport("winusb.dll", SetLastError = true)]
        static extern bool WinUsb_ReadPipe(IntPtr winusb, byte tubo, byte[] b, uint largo, out uint leidos, IntPtr overlapped);
    }
}
