// Midnight Rise para Windows: abre la app en su propia ventana y, al darle a la X, se queda junto al reloj
// (música, Spotify y alarmas siguen). Usa WebView2, el motor de Edge que ya trae Windows.
// Se compila con construir.ps1. Si el .exe se llama "...dev...", abre la app de este computador.
using System;
using System.Diagnostics;
using System.Collections.Generic;
using System.Drawing;
using System.Globalization;
using System.IO;
using System.Linq;
using System.Reflection;
using System.Runtime.InteropServices;
using System.Threading;
using System.Windows.Forms;
using Microsoft.Web.WebView2.Core;
using Microsoft.Web.WebView2.WinForms;
using Microsoft.Win32;

[assembly: AssemblyTitle("Midnight Rise")]
[assembly: AssemblyProduct("Midnight Rise")]
[assembly: AssemblyVersion("1.1.0.0")]

static class Programa
{
    public const string SITIO = "https://midnightrise.cybertec.net.co";
    public static string Nombre = "Midnight Rise";
    public static string Datos;

    [DllImport("user32.dll")] static extern bool AllowSetForegroundWindow(int id);

    [STAThread]
    static void Main(string[] args)
    {
        // Las piezas de WebView2 van dentro del .exe, para que sea un solo archivo
        AppDomain.CurrentDomain.AssemblyResolve += (s, e) =>
        {
            byte[] b = Recurso(new AssemblyName(e.Name).Name + ".dll");
            return b == null ? null : Assembly.Load(b);
        };
        bool dev = Path.GetFileName(Application.ExecutablePath).ToLowerInvariant().Contains("dev");
        if (dev) Nombre += " (dev)";
        string url = args.Where(a => a.StartsWith("--url=")).Select(a => a.Substring(6)).FirstOrDefault() ?? (dev ? "http://localhost:8000" : SITIO);
        Datos = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), Nombre);
        Directory.CreateDirectory(Datos);

        // Una sola a la vez: abrirla de nuevo muestra la que está junto al reloj
        bool primera;
        using (var aviso = new EventWaitHandle(false, EventResetMode.AutoReset, "MidnightRise-" + new Uri(url).Authority.Replace(':', '-'), out primera))
        {
            if (!primera) { AllowSetForegroundWindow(-1); aviso.Set(); return; }
            Application.EnableVisualStyles();
            Arrancar(new Uri(url), args.Contains("--segundo-plano"), aviso);
        }
    }

    // Aparte, para que las piezas de WebView2 se busquen cuando AssemblyResolve ya está puesto
    static void Arrancar(Uri sitio, bool oculta, EventWaitHandle aviso)
    {
        try
        {
            string dir = Path.Combine(Datos, "motor");
            Directory.CreateDirectory(dir);
            string dll = Path.Combine(dir, "WebView2Loader.dll");
            byte[] b = Recurso("WebView2Loader.dll");
            if (!File.Exists(dll) || new FileInfo(dll).Length != b.Length) File.WriteAllBytes(dll, b);
            CoreWebView2Environment.SetLoaderDllFolderPath(dir);
            CoreWebView2Environment.GetAvailableBrowserVersionString();
        }
        catch (WebView2RuntimeNotFoundException)
        {
            if (MessageBox.Show("Falta un componente de Microsoft (WebView2). ¿Abrir la página para descargarlo?", Nombre, MessageBoxButtons.YesNo) == DialogResult.Yes)
                Process.Start("https://go.microsoft.com/fwlink/p/?LinkId=2124703");
            return;
        }
        var v = new Ventana(sitio);
        ThreadPool.RegisterWaitForSingleObject(aviso, (o, t) => v.BeginInvoke((Action)v.Mostrar), null, -1, false);
        v.Empezar(oculta);
        Application.Run();
    }

    public static byte[] Recurso(string nombre)
    {
        using (Stream s = Assembly.GetExecutingAssembly().GetManifestResourceStream(nombre))
        {
            if (s == null) return null;
            var m = new MemoryStream();
            s.CopyTo(m);
            return m.ToArray();
        }
    }
}

// El mezclador de volumen de Windows (Core Audio)
static class Mezclador
{
    [ComImport, Guid("BCDE0395-E52F-467C-8E3D-C4579291692E")] class Enumerador { }
    [InterfaceType(ComInterfaceType.InterfaceIsIUnknown), ComImport, Guid("A95664D2-9614-4F35-A746-DE8DB63617E6")]
    interface IMMDeviceEnumerator { int EnumAudioEndpoints(int flujo, int estados, out IMMDeviceCollection lista); }
    [InterfaceType(ComInterfaceType.InterfaceIsIUnknown), ComImport, Guid("0BD7A1BE-7A1A-44DB-8397-CC5392387B5E")]
    interface IMMDeviceCollection { int GetCount(out int n); int Item(int i, out IMMDevice d); }
    [InterfaceType(ComInterfaceType.InterfaceIsIUnknown), ComImport, Guid("D666063F-1587-4E43-81F1-B948E807363F")]
    interface IMMDevice { int Activate(ref Guid id, int ctx, IntPtr nada, [MarshalAs(UnmanagedType.IUnknown)] out object o); }
    [InterfaceType(ComInterfaceType.InterfaceIsIUnknown), ComImport, Guid("77AA99A0-1BD6-484F-8BC7-2C654C9A9B6F")]
    interface IAudioSessionManager2 { int A(); int B(); int GetSessionEnumerator(out IAudioSessionEnumerator e); }
    [InterfaceType(ComInterfaceType.InterfaceIsIUnknown), ComImport, Guid("E2F5BB11-0570-40CA-ACDD-3AA01277DEE8")]
    interface IAudioSessionEnumerator { int GetCount(out int n); int GetSession(int i, [MarshalAs(UnmanagedType.IUnknown)] out object s); }
    [InterfaceType(ComInterfaceType.InterfaceIsIUnknown), ComImport, Guid("BFB7FF88-7239-4FC9-8FA2-07C950BE9C6D")]
    interface IAudioSessionControl2 { int A(); int B(); int C(); int D(); int E(); int F(); int G(); int H(); int I(); int J(); int K(); int GetProcessId(out uint pid); }
    [InterfaceType(ComInterfaceType.InterfaceIsIUnknown), ComImport, Guid("87CE5498-68D6-44E5-9215-6DA47EF883D8")]
    interface ISimpleAudioVolume { int SetMasterVolume(float v, ref Guid contexto); int GetMasterVolume(out float v); }

    public static void Poner(HashSet<uint> procesos, float v)
    {
        IMMDeviceCollection salidas;
        ((IMMDeviceEnumerator)new Enumerador()).EnumAudioEndpoints(0, 1, out salidas); // parlantes y audífonos activos
        int n;
        salidas.GetCount(out n);
        for (int i = 0; i < n; i++)
        {
            IMMDevice d;
            object o;
            Guid id = typeof(IAudioSessionManager2).GUID, nadie = Guid.Empty;
            salidas.Item(i, out d);
            if (d.Activate(ref id, 23, IntPtr.Zero, out o) != 0) continue;
            IAudioSessionEnumerator lista;
            if (((IAudioSessionManager2)o).GetSessionEnumerator(out lista) != 0) continue;
            int m;
            lista.GetCount(out m);
            for (int j = 0; j < m; j++)
            {
                object s;
                uint pid;
                float ahora;
                if (lista.GetSession(j, out s) != 0) continue;
                ((IAudioSessionControl2)s).GetProcessId(out pid);
                if (!procesos.Contains(pid)) continue;
                var vol = (ISimpleAudioVolume)s;
                vol.GetMasterVolume(out ahora);
                if (Math.Abs(ahora - v) > 0.004) vol.SetMasterVolume(v, ref nadie);
            }
        }
    }
}

class Ventana : Form
{
    const string ARRANQUE = @"Software\Microsoft\Windows\CurrentVersion\Run";

    readonly Uri sitio;
    readonly WebView2 web = new WebView2();
    readonly NotifyIcon bandeja = new NotifyIcon();
    readonly System.Windows.Forms.Timer reintento = new System.Windows.Forms.Timer { Interval = 10000 };
    readonly string archivo = Path.Combine(Programa.Datos, "ventana.txt");
    readonly System.Windows.Forms.Timer relojVolumen = new System.Windows.Forms.Timer { Interval = 1500 };
    float nivel = 1;
    bool salir;

    [DllImport("dwmapi.dll")] static extern int DwmSetWindowAttribute(IntPtr h, int attr, ref int valor, int tam);
    [DllImport("user32.dll")] static extern bool SetForegroundWindow(IntPtr h);

    public Ventana(Uri sitio)
    {
        this.sitio = sitio;
        Text = Programa.Nombre;
        Icon = new Icon(new MemoryStream(Programa.Recurso("icono.ico")));
        BackColor = Color.Black;
        MinimumSize = new Size(400, 560);
        Colocar();

        web.Dock = DockStyle.Fill;
        web.DefaultBackgroundColor = Color.Black;
        Controls.Add(web);

        var menu = new ContextMenuStrip();
        menu.Items.Add("Abrir " + Programa.Nombre, null, (s, e) => Mostrar()).Font = new Font(menu.Font, FontStyle.Bold);
        var inicio = new ToolStripMenuItem("Abrir al iniciar Windows", null, (s, e) => AlIniciar(!AlIniciar()));
        menu.Items.Add(inicio);
        menu.Items.Add(new ToolStripSeparator());
        menu.Items.Add("Cerrar del todo", null, (s, e) => Salir());
        menu.Opening += (s, e) => inicio.Checked = AlIniciar();

        bandeja.Icon = new Icon(Icon, SystemInformation.SmallIconSize);
        bandeja.Text = Programa.Nombre;
        bandeja.ContextMenuStrip = menu;
        bandeja.MouseClick += (s, e) => { if (e.Button == MouseButtons.Left) Mostrar(); };
        bandeja.BalloonTipClicked += (s, e) => Mostrar();
        bandeja.Visible = true;
        relojVolumen.Tick += (s, e) => PonerVolumen(); // cada sonido nuevo abre otra línea en el mezclador de Windows
        reintento.Tick += (s, e) => Ir();
        if (AlIniciar()) AlIniciar(true); // por si movieron el .exe de carpeta
    }

    public async void Empezar(bool oculta)
    {
        IntPtr h = Handle, w = web.Handle; // existen aunque la ventana no se vea
        if (!oculta) Mostrar();
        try { if (AlIniciar()) AlIniciar(true); } catch { } // al actualizar cambia de archivo: que Windows abra este
        try
        {
            // Escondida debe seguir sonando y vigilando las alarmas a tiempo, así que no se le frena el reloj
            var op = new CoreWebView2EnvironmentOptions("--autoplay-policy=no-user-gesture-required --disable-background-timer-throttling --disable-renderer-backgrounding --disable-features=IntensiveWakeUpThrottling", "es");
            await web.EnsureCoreWebView2Async(await CoreWebView2Environment.CreateAsync(null, Path.Combine(Programa.Datos, "perfil"), op));
            var c = web.CoreWebView2;
            c.Settings.AreDevToolsEnabled = false;
            c.Settings.IsStatusBarEnabled = false;
            await c.AddScriptToExecuteOnDocumentCreatedAsync(GUION.Replace("SITIO", sitio.GetLeftPart(UriPartial.Authority)).Replace("VERSION", Assembly.GetExecutingAssembly().GetName().Version.ToString(2)));
            c.WebMessageReceived += Mensaje;
            // Solo se saca al navegador lo que sale de la app. Al entrar con Google, él pasa por varias direcciones
            // suyas antes de volver: si se le corta una, responde con un error 400
            c.NavigationStarting += (s, e) => { if (!Dentro(e.Uri) && Mia(c.Source)) { e.Cancel = true; Afuera(e.Uri); } };
            // Entrar a Spotify o a Google se hace aquí, para que la sesión quede en la app; lo demás, en el navegador
            c.NewWindowRequested += (s, e) => { if (!De(e.Uri, "spotify.com") && !De(e.Uri, "accounts.google.com")) { e.Handled = true; Afuera(e.Uri); } };
            c.NavigationCompleted += (s, e) =>
            {
                if (e.IsSuccess || e.HttpStatusCode != 0 || e.WebErrorStatus == CoreWebView2WebErrorStatus.OperationCanceled) return;
                c.NavigateToString(SIN_CONEXION);
                reintento.Start();
            };
            c.ProcessFailed += (s, e) => { if (e.ProcessFailedKind == CoreWebView2ProcessFailedKind.RenderProcessExited) BeginInvoke((Action)c.Reload); };
            Ir();
        }
        catch (Exception e)
        {
            MessageBox.Show("No se pudo abrir: " + e.Message, Programa.Nombre);
            Salir();
        }
    }

    void Ir() { reintento.Stop(); web.CoreWebView2.Navigate(new Uri(sitio, "/app").AbsoluteUri); }

    // ---------- Qué se abre aquí y qué en el navegador ----------
    bool Mia(string url) { Uri u; return Uri.TryCreate(url, UriKind.Absolute, out u) && u.GetLeftPart(UriPartial.Authority) == sitio.GetLeftPart(UriPartial.Authority); }
    static bool De(string url, string dominio)
    {
        Uri u;
        return Uri.TryCreate(url, UriKind.Absolute, out u) && u.Scheme == "https" && (u.Host == dominio || u.Host.EndsWith("." + dominio));
    }
    bool Dentro(string url) { return Mia(url) || De(url, "accounts.google.com") || url.StartsWith("about:") || url.StartsWith("data:text/html"); }
    static void Afuera(string url)
    {
        Uri u;
        if (!Uri.TryCreate(url, UriKind.Absolute, out u) || (u.Scheme != "https" && u.Scheme != "http" && u.Scheme != "mailto")) return;
        try { Process.Start(u.AbsoluteUri); } catch { }
    }

    // Lo que manda la página: un aviso ("aviso", título, texto) o volver a intentar sin conexión
    void Mensaje(object s, CoreWebView2WebMessageReceivedEventArgs e)
    {
        string[] m;
        try { m = e.TryGetWebMessageAsString().Split('\u0001'); } catch { return; }
        float v;
        if (m[0] == "reintentar") Ir();
        else if (m[0] == "volumen" && m.Length == 2 && Mia(e.Source) && float.TryParse(m[1], NumberStyles.Float, CultureInfo.InvariantCulture, out v)) { nivel = Math.Max(0, Math.Min(1, v)); PonerVolumen(); }
        else if (m[0] == "aviso" && m.Length == 3 && Mia(e.Source)) Avisar(m[1], m[2]);
    }
    // ---------- Volumen ----------
    // El reproductor de Spotify no deja cambiar su volumen desde la página: se baja el sonido de la app
    // en el mezclador de Windows (el de sus procesos de WebView2, no el del computador)
    void PonerVolumen()
    {
        try
        {
            var mios = new HashSet<uint>(web.CoreWebView2.Environment.GetProcessInfos().Select(p => (uint)p.ProcessId));
            Mezclador.Poner(mios, nivel);
        }
        catch { }
        relojVolumen.Enabled = true;
    }

    void Avisar(string titulo, string texto)
    {
        Func<string, int, string> corto = (t, n) => t.Length > n ? t.Substring(0, n - 1) + "…" : t;
        bandeja.ShowBalloonTip(10000, corto(titulo.Length > 0 ? titulo : Programa.Nombre, 63), corto(texto.Length > 0 ? texto : " ", 255), ToolTipIcon.None);
    }

    // ---------- Ventana y segundo plano ----------
    public void Mostrar()
    {
        web.Visible = true;
        Show();
        if (WindowState == FormWindowState.Minimized) WindowState = FormWindowState.Normal;
        Activate();
        SetForegroundWindow(Handle);
    }

    protected override void OnHandleCreated(EventArgs e)
    {
        base.OnHandleCreated(e);
        int si = 1, negro = 0;
        DwmSetWindowAttribute(Handle, 20, ref si, 4);    // barra de título oscura
        DwmSetWindowAttribute(Handle, 35, ref negro, 4); // y negra en Windows 11
    }

    protected override void OnFormClosing(FormClosingEventArgs e)
    {
        Guardar();
        if (!salir && e.CloseReason == CloseReason.UserClosing)
        {
            e.Cancel = true;
            web.Visible = false; // la página sabe que no se ve: para las animaciones, no el sonido
            Hide();
            string ya = Path.Combine(Programa.Datos, "avisado.txt");
            if (!File.Exists(ya))
            {
                File.WriteAllText(ya, "");
                Avisar("Sigo aquí, junto al reloj", "La música y las alarmas siguen. Para cerrarme del todo, clic derecho en la luna.");
            }
            return;
        }
        base.OnFormClosing(e);
        if (relojVolumen.Enabled) { nivel = 1; PonerVolumen(); relojVolumen.Stop(); } // Windows recuerda el volumen: que no quede bajo
        bandeja.Visible = false;
        Application.Exit();
    }

    void Salir() { salir = true; Close(); }

    void Colocar()
    {
        Rectangle a = Screen.PrimaryScreen.WorkingArea;
        Size = new Size(Math.Min(a.Width, a.Width * 3 / 4), a.Height * 17 / 20);
        StartPosition = FormStartPosition.CenterScreen;
        try
        {
            int[] n = File.ReadAllText(archivo).Split(',').Select(int.Parse).ToArray();
            var r = new Rectangle(n[0], n[1], n[2], n[3]);
            // Solo si se sigue viendo (pudieron quitar un monitor)
            if (Screen.AllScreens.Any(p => { var v = Rectangle.Intersect(p.WorkingArea, r); return v.Width > 200 && v.Height > 100; }))
            {
                StartPosition = FormStartPosition.Manual;
                Bounds = r;
            }
            if (n[4] == 1) WindowState = FormWindowState.Maximized;
        }
        catch { }
    }

    void Guardar()
    {
        Rectangle r = WindowState == FormWindowState.Normal ? Bounds : RestoreBounds;
        try { File.WriteAllText(archivo, string.Join(",", r.X, r.Y, r.Width, r.Height, WindowState == FormWindowState.Maximized ? 1 : 0)); } catch { }
    }

    static bool AlIniciar()
    {
        using (var k = Registry.CurrentUser.OpenSubKey(ARRANQUE)) return k != null && k.GetValue(Programa.Nombre) != null;
    }
    static void AlIniciar(bool si)
    {
        using (var k = Registry.CurrentUser.CreateSubKey(ARRANQUE))
        {
            if (si) k.SetValue(Programa.Nombre, "\"" + Application.ExecutablePath + "\" --segundo-plano");
            else k.DeleteValue(Programa.Nombre, false);
        }
    }

    // Corre antes que cada página: le dice que está en el programa y manda sus avisos a Windows
    // (WebView2 no tiene avisos push; aquí no hacen falta porque la app sigue abierta).
    const string GUION = @"if (location.origin === 'SITIO' && window === top) {
  window.MREscritorio = true;
  window.MRVersion = 'VERSION'; // para avisar cuando haya otra (public/js/version.js)
  window.MRVolumen = (v) => chrome.webview.postMessage('volumen\u0001' + v);
  delete window.PushManager;
  const avisar = (t, o) => chrome.webview.postMessage(['aviso', t || '', (o && o.body) || ''].map((x) => String(x).replace(/\u0001/g, '')).join('\u0001'));
  if (window.Notification) {
    Object.defineProperty(Notification, 'permission', { get: () => 'granted' });
    Notification.requestPermission = () => Promise.resolve('granted');
  }
  if (window.ServiceWorkerRegistration) ServiceWorkerRegistration.prototype.showNotification = (t, o) => { avisar(t, o); return Promise.resolve(); };
}";

    const string SIN_CONEXION = @"<!doctype html><html lang=es><meta charset=utf-8><style>
body{margin:0;height:100vh;display:grid;place-content:center;justify-items:center;gap:14px;background:#000;color:#f4f5fa;font:16px/1.5 'Segoe UI',sans-serif;text-align:center;animation:a .5s ease-out}
svg{width:84px;filter:drop-shadow(0 0 14px rgba(154,166,255,.6))}h1{margin:0;font-size:24px}p{margin:0;color:#9ea1b3}
button{margin-top:8px;padding:12px 24px;border:0;border-radius:99px;background:#fff;color:#000;font:600 15px 'Segoe UI';cursor:pointer;transition:transform .15s}button:active{transform:scale(.96)}
@keyframes a{from{opacity:0;transform:translateY(10px)}}@media(prefers-reduced-motion:reduce){body{animation:none}}</style>
<svg viewBox='40 40 320 320'><path fill='#fff' d='M201.1 70A130 130 0 1 0 309 270.9 114 114 0 1 1 201.1 70Z'/></svg>
<h1>No pude conectarme</h1><p>Revisa tu internet. Sigo intentando cada 10 segundos.</p>
<button onclick=""chrome.webview.postMessage('reintentar')"">Intentar ahora</button></html>";
}
