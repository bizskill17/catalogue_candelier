// Chandelier Picture Uploader - Windows Forms, .NET Framework 4.x (built into Windows 10/11).
using System;
using System.Collections.Generic;
using System.Drawing;
using System.Globalization;
using System.IO;
using System.Net;
using System.Reflection;
using System.Runtime.InteropServices;
using System.Security.Cryptography;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;
using System.Windows.Forms;

[assembly: AssemblyTitle("Chandelier Picture Uploader")]
[assembly: AssemblyProduct("Chandelier Picture Uploader")]
[assembly: AssemblyVersion("1.0.1.0")]
[assembly: System.Runtime.Versioning.TargetFramework(".NETFramework,Version=v4.5", FrameworkDisplayName = ".NET Framework 4.5")]

static class Config
{
#if TEST
    public const string Site = "http://127.0.0.1:8088/picture-upload/index.php";
    public const int IntervalSeconds = 15;
#else
    public const string Site = "https://catalogue.bizskilledu.com/picture-upload/index.php";
    public const int IntervalSeconds = 10 * 60;
#endif
    public const string DefaultFolder = @"D:\Chandelier Pictures";
    public const string Time = "yyyy-MM-dd HH:mm:ss";
}

class StoppedException : Exception { }
class SendException : Exception
{
    public readonly bool Retry;       // a passing problem: worth trying again in a few seconds
    public SendException(string m, bool retry = false) : base(m) { Retry = retry; }
}

/// Folder, upload key (encrypted for this Windows user) and files the website refused.
class Store
{
    readonly string file;
    public string Folder = Config.DefaultFolder, Key = "";
    public readonly HashSet<string> Refused = new HashSet<string>(StringComparer.OrdinalIgnoreCase);

    public Store()
    {
        string dir = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.ApplicationData), "ChandelierUploader");
        Directory.CreateDirectory(dir);
        file = Path.Combine(dir, "settings.txt");
        if (!File.Exists(file)) return;
        foreach (string line in File.ReadAllLines(file))
        {
            int t = line.IndexOf('\t');
            if (t < 0) continue;
            string k = line.Substring(0, t), v = line.Substring(t + 1);
            if (k == "F") Folder = v;
            else if (k == "R") Refused.Add(v);
            else if (k == "K")
                try { Key = Encoding.UTF8.GetString(ProtectedData.Unprotect(Convert.FromBase64String(v), null, DataProtectionScope.CurrentUser)); }
                catch (Exception) { Key = ""; }      // settings copied from another PC: ask for the key again
        }
    }
    public void Save()
    {
        List<string> l = new List<string> { "F\t" + Folder };
        if (Key != "") l.Add("K\t" + Convert.ToBase64String(ProtectedData.Protect(Encoding.UTF8.GetBytes(Key), null, DataProtectionScope.CurrentUser)));
        foreach (string r in Refused) l.Add("R\t" + r);
        try { File.WriteAllLines(file, l.ToArray()); }
        catch (IOException) { }
        catch (UnauthorizedAccessException) { }
    }
}

class Picture { public string Path, Name; public DateTime Time; }
class Progress { public string Status, Last; public int Total = -1; }

/// One check: asks the website for the time of its last picture and sends every newer one, oldest first.
class Sender
{
    static readonly Regex NamePattern = new Regex(@"^[A-Za-z0-9 _()-]*?(\d{4}-\d\d-\d\d)_(\d\d-\d\d-\d\d)(_\d+)?\.(jpe?g|png|gif|bmp)$", RegexOptions.IgnoreCase | RegexOptions.ECMAScript);
    readonly Store store;
    readonly Action<Progress> report;
    readonly Func<bool> stopped;
    public Sender(Store store, Action<Progress> report, Func<bool> stopped) { this.store = store; this.report = report; this.stopped = stopped; }
    void Check() { if (stopped()) throw new StoppedException(); }
    void Wait(double seconds)
    {
        DateTime end = DateTime.UtcNow.AddSeconds(seconds);
        while (DateTime.UtcNow < end) { Check(); Thread.Sleep(100); }
    }
    /// Asks up to 4 times. Sending twice is safe: the website never saves the same name again.
    string AskAgain(string action, string name, string key, byte[] body)
    {
        int[] waits = { 5, 15, 30 };
        for (int i = 0; ; i++)
            try { return Ask(action, name, key, body); }
            catch (SendException e)
            {
                if (!e.Retry || i == waits.Length) throw;
                report(new Progress { Status = "The website did not answer properly. Trying again..." });
                Wait(waits[i]);
            }
    }

    public static List<Picture> Find(string folder)
    {
        List<Picture> found = new List<Picture>();
        foreach (string p in Directory.GetFiles(folder))
        {
            Match m = NamePattern.Match(Path.GetFileName(p));
            DateTime t;
            if (m.Success && DateTime.TryParseExact(m.Groups[1].Value + " " + m.Groups[2].Value, "yyyy-MM-dd HH-mm-ss", CultureInfo.InvariantCulture, DateTimeStyles.None, out t))
                found.Add(new Picture { Path = p, Name = Path.GetFileName(p), Time = t });
        }
        found.Sort((a, b) => a.Time != b.Time ? a.Time.CompareTo(b.Time) : string.CompareOrdinal(a.Name, b.Name));
        return found;
    }

    public string Run(string folder, string key)
    {
        List<Picture> all;
        try { all = Find(folder); }
        catch (Exception e)
        {
            if (e is IOException || e is UnauthorizedAccessException) throw new SendException("Cannot open the picture folder. Check the drive, or choose another folder.");
            throw;
        }
        report(new Progress { Status = "Checking the last picture sent..." });
        DateTime last = DateTime.MinValue;
        HashSet<string> atLast = new HashSet<string>(StringComparer.OrdinalIgnoreCase);
        int total = 0;
        string lastText = "-";
        foreach (string line in AskAgain("last", null, key, new byte[0]).Split('\n'))
        {
            if (line.StartsWith("count=")) int.TryParse(line.Substring(6), out total);
            else if (line.StartsWith("last=")) last = DateTime.ParseExact(line.Substring(5), Config.Time, CultureInfo.InvariantCulture);
            else if (line.StartsWith("name=")) { lastText = line.Substring(5); atLast.Add(lastText); }
        }
        report(new Progress { Total = total, Last = lastText });

        List<Picture> todo = all.FindAll(p => p.Time >= last && !atLast.Contains(p.Name) && !store.Refused.Contains(p.Name));
        int sent = 0, refused = 0;
        for (int i = 0; i < todo.Count; i++)
        {
            Check();
            Picture p = todo[i];
            report(new Progress { Status = "Sending " + (i + 1) + " of " + todo.Count + "..." });
            byte[] data;
            try { data = File.ReadAllBytes(p.Path); }
            catch (FileNotFoundException) { continue; }      // deleted meanwhile
            catch (IOException) { throw new SendException("Cannot read " + p.Name + ". Will try again."); }
            catch (UnauthorizedAccessException) { throw new SendException("Cannot read " + p.Name + ". Will try again."); }
            if (i > 0) Wait(0.5);
            string answer = AskAgain("upload", p.Name, key, data);
            if (answer == null) { store.Refused.Add(p.Name); store.Save(); refused++; continue; }
            if (answer.Contains("result=saved")) { sent++; total++; }
            report(new Progress { Total = total, Last = p.Name });
        }
        return (sent == 0 ? "No new pictures to send" : "Sent " + sent + (sent == 1 ? " picture" : " pictures"))
            + (refused > 0 ? ". " + refused + " skipped: not a valid picture" : "");
    }

    /// The website's answer, or null if it refuses this one file for good.
    static string Ask(string action, string name, string key, byte[] body)
    {
        string url = Config.Site + "?action=" + action;
        if (name != null)
            using (SHA256 sha = SHA256.Create())
                url += "&name=" + Uri.EscapeDataString(name) + "&sha256=" + BitConverter.ToString(sha.ComputeHash(body)).Replace("-", "").ToLowerInvariant();
        HttpWebRequest q = (HttpWebRequest)WebRequest.Create(url);
        q.Method = "POST";
        q.UserAgent = "ChandelierUploader/1.0";
        q.ContentType = "application/octet-stream";
        q.Headers["X-Upload-Key"] = key;
        q.AllowAutoRedirect = false;          // never pass the key on to another address
        q.ServicePoint.Expect100Continue = false;
        q.Timeout = q.ReadWriteTimeout = 120000;
        q.ContentLength = body.Length;
        int code = 0; string text = "";
        try
        {
            using (Stream s = q.GetRequestStream()) s.Write(body, 0, body.Length);
            using (HttpWebResponse r = (HttpWebResponse)q.GetResponse()) { code = (int)r.StatusCode; text = Read(r); }
        }
        catch (WebException e)
        {
            HttpWebResponse r = e.Response as HttpWebResponse;
            if (r == null) throw new SendException("Cannot reach the website. Check the internet connection.", true);
            using (r) { code = (int)r.StatusCode; text = Read(r); }
        }
        catch (IOException) { throw new SendException("The connection was lost. Will try again.", true); }
        text = text.Replace("\r", "").Trim();
        if (code == 200 && text.StartsWith("OK")) return text;
        if (code == 401 && text == "WRONG KEY") throw new SendException("The upload key is not correct.");
        if (code == 503 && text == "NOT SET UP") throw new SendException("The website is not set up yet. Open its setup page first.");
        if (code == 422 && name != null) return null;
        if (code == 404 || code == 200 || (code >= 300 && code < 400)) throw new SendException("The website gave a wrong answer (" + code + "). Will try again at the next check.", true);
        throw new SendException("The website could not save (error " + code + "). Will try again at the next check.", true);
    }
    static string Read(HttpWebResponse r)
    {
        using (Stream s = r.GetResponseStream())
        using (StreamReader t = new StreamReader(s, Encoding.UTF8))
        {
            char[] buf = new char[65536];
            return new string(buf, 0, t.ReadBlock(buf, 0, buf.Length));
        }
    }
}

class MainForm : Form
{
    readonly Store store;
    readonly TextBox folder = new TextBox(), key = new TextBox();
    readonly Button browse = new Button(), start = new Button(), stop = new Button();
    readonly Label status = new Label(), last = new Label(), next = new Label(), total = new Label();
    readonly System.Windows.Forms.Timer timer = new System.Windows.Forms.Timer();
    bool running, busy;
    int session;                 // changes on Start and Stop, so an old check knows it was stopped
    DateTime nextRun;

    public MainForm(Store store)
    {
        this.store = store;
        SuspendLayout();
        AutoScaleDimensions = new SizeF(96, 96);
        AutoScaleMode = AutoScaleMode.Dpi;
        Font = new Font("Segoe UI", 9f);
        Text = "Chandelier Picture Uploader";
        ClientSize = new Size(520, 272);
        FormBorderStyle = FormBorderStyle.FixedSingle;
        MaximizeBox = false;
        StartPosition = FormStartPosition.CenterScreen;
        try { Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath); } catch (Exception) { }

        Caption("Picture Folder", 19);
        Place(folder, 120, 16, 296, 23); folder.Text = store.Folder;
        Place(browse, 424, 15, 80, 25); browse.Text = "Browse...";
        Caption("Upload Key", 51);
        Place(key, 120, 48, 384, 23); key.UseSystemPasswordChar = true; key.Text = store.Key; key.MaxLength = 200;
        Place(start, 120, 84, 110, 32); start.Text = "Start";
        Place(stop, 238, 84, 110, 32); stop.Text = "Stop";
        Place(new Label { BorderStyle = BorderStyle.Fixed3D }, 16, 130, 488, 2);
        Caption("Status", 144);
        Place(status, 120, 144, 384, 36); status.Font = new Font(Font, FontStyle.Bold);
        Caption("Next check", 184); Place(next, 120, 184, 384, 20); next.Text = "-";
        Caption("On website", 210); Place(total, 120, 210, 384, 20); total.Text = "-";
        Caption("Last sent", 236); Place(last, 120, 236, 384, 20); last.Text = "-";
        ResumeLayout(false);
        PerformLayout();

        browse.Click += delegate
        {
            using (FolderBrowserDialog d = new FolderBrowserDialog())
            {
                d.Description = "Choose the folder with the pictures";
                if (Directory.Exists(folder.Text)) d.SelectedPath = folder.Text;
                if (d.ShowDialog(this) == DialogResult.OK) folder.Text = d.SelectedPath;
            }
        };
        start.Click += delegate { StartRun(); };
        stop.Click += delegate { running = false; session++; next.Text = "-"; SetStatus("Stopped", false); EnableInputs(); };
        timer.Interval = 500;
        timer.Tick += delegate { if (running && !busy && DateTime.UtcNow >= nextRun) Send(); };
        FormClosing += delegate { running = false; session++; };
        SetStatus("Stopped", false);
        EnableInputs();
        timer.Start();
        Shown += delegate { if (key.Text != "") StartRun(); else { SetStatus("Paste the upload key, then click Start.", false); key.Focus(); } };
    }

    void Caption(string text, int y) { Place(new Label { Text = text }, 16, y, 100, 20); }
    void Place(Control c, int x, int y, int w, int h) { c.SetBounds(x, y, w, h); Controls.Add(c); }
    void SetStatus(string text, bool error) { status.Text = text; status.ForeColor = error ? Color.Firebrick : SystemColors.ControlText; }
    void EnableInputs() { folder.Enabled = key.Enabled = browse.Enabled = start.Enabled = !running; stop.Enabled = running; }

    void StartRun()
    {
        string f = folder.Text.Trim(), k = key.Text.Trim();
        if (f == "") { SetStatus("Choose the picture folder.", true); return; }
        if (!Regex.IsMatch(k, "^[0-9a-f]{48}$")) { SetStatus("Paste the full upload key from the setup page.", true); key.Focus(); return; }
        folder.Text = store.Folder = f; key.Text = store.Key = k;
        store.Save();
        running = true; session++;
        EnableInputs();
        nextRun = DateTime.UtcNow;
        if (!busy) Send(); else SetStatus("Finishing the previous check...", false);
    }

    void Send()
    {
        busy = true;
        int mine = session;
        nextRun = DateTime.UtcNow.AddSeconds(Config.IntervalSeconds);
        next.Text = nextRun.ToLocalTime().ToString("hh:mm:ss tt");
        string f = store.Folder, k = store.Key;
        Thread t = new Thread(delegate ()
        {
            string msg = null; bool error = true;
            try
            {
                Sender s = new Sender(store, p => OnUi(delegate { Show(p, mine); }), () => Volatile.Read(ref session) != mine);
                msg = s.Run(f, k); error = false;
            }
            catch (StoppedException) { }
            catch (SendException e) { msg = e.Message; }
            catch (Exception e) { msg = "Unable to send: " + e.Message; }
            OnUi(delegate { busy = false; if (mine == session && msg != null) SetStatus(msg, error); });
        });
        t.IsBackground = true;
        t.Start();
    }
    void Show(Progress p, int mine)
    {
        if (p.Total >= 0) total.Text = p.Total + (p.Total == 1 ? " picture" : " pictures");
        if (p.Last != null) last.Text = p.Last;
        if (p.Status != null && mine == session) SetStatus(p.Status, false);
    }
    void OnUi(MethodInvoker action)
    {
        try { if (IsHandleCreated && !IsDisposed) BeginInvoke(action); }
        catch (InvalidOperationException) { }    // window closed meanwhile
    }
}

static class Program
{
    [DllImport("user32.dll")] static extern bool SetProcessDPIAware();

    [STAThread]
    static void Main()
    {
        AppDomain.CurrentDomain.UnhandledException += delegate (object o, UnhandledExceptionEventArgs e) { Report(e.ExceptionObject); };
        try { Run(); } catch (Exception e) { Report(e); }
    }
    static void Report(object error) { MessageBox.Show("The app could not run:\n\n" + error, "Chandelier Picture Uploader", MessageBoxButtons.OK, MessageBoxIcon.Error); }
    static void Run()
    {
        bool first;
        using (Mutex m = new Mutex(true, "ChandelierPictureUploader", out first))
        {
            if (Environment.OSVersion.Platform == PlatformID.Win32NT) SetProcessDPIAware();
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            if (!first) { MessageBox.Show("Chandelier Picture Uploader is already open. Look for it on the taskbar."); return; }
            ServicePointManager.SecurityProtocol = SecurityProtocolType.Tls12;
            Application.Run(new MainForm(new Store()));
        }
    }
}
