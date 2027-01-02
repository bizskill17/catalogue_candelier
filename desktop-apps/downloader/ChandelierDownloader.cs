// Chandelier Image Downloader - Windows Forms, .NET Framework 4.x (built into Windows 10/11).
// Build on Windows:
//   C:\Windows\Microsoft.NET\Framework64\v4.0.30319\csc.exe /target:winexe /win32icon:icon.ico ChandelierDownloader.cs
using System;
using System.Collections.Generic;
using System.Drawing;
using System.Drawing.Imaging;
using System.IO;
using System.Net;
using System.Reflection;
using System.Runtime.InteropServices;
using System.Security.Cryptography;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;
using System.Windows.Forms;

[assembly: AssemblyTitle("Chandelier Image Downloader")]
[assembly: AssemblyProduct("Chandelier Image Downloader")]
[assembly: AssemblyVersion("1.0.6.0")]
[assembly: System.Runtime.Versioning.TargetFramework(".NETFramework,Version=v4.5", FrameworkDisplayName = ".NET Framework 4.5")]

static class Config
{
    public const string DefaultWords = "Staircase Chandelier\nDouble Height Lobby Chandelier\nSingle Height Lobby Chandelier\nDouble Height Dining Chandelier\n"
        + "Single Height Dining Chandelier\nEntrance Foyer Chandelier\nBanquet Hall Chandelier\nLuxury Banquet Hall Chandelier";   // one search per line, used in turn
    public const string DefaultFolder = @"D:\Chandelier Pictures";
#if TEST
    public const int IntervalSeconds = 15, RunSeconds = 40, GapSeconds = 20;
#else
    public const int IntervalSeconds = 60;
    public const int RunSeconds = 30 * 60;                 // stops by itself after this
    public const int GapSeconds = 15 * 60;                 // then Start stays off for this long
#endif
    public const int MinLong = 1920, MinShort = 1080;      // Full HD or better, wide or tall; smaller images are skipped
    public static bool BigEnough(int w, int h) { return Math.Max(w, h) >= MinLong && Math.Min(w, h) >= MinShort; }
    public const int MaxBytes = 30 * 1024 * 1024;
    public const int PagesPerSearch = 5;                   // result pages looked at per search, per source
    public const int MaxPage = 25;                         // then start again from the first page
    public const int MaxDownloadsPerSearch = 60;
    public const int ImagesPerSearch = 10;                 // new pictures saved each minute, all of one type
}

class StoppedException : Exception { }
class FolderException : Exception { public FolderException(string m) : base(m) { } }

/// Remembers settings, saved-image fingerprints and links already used. Append-only text file.
class Store
{
    readonly string file;
    public string Words = Config.DefaultWords, Folder = Config.DefaultFolder;
    public readonly HashSet<string> Hashes = new HashSet<string>();
    public readonly HashSet<string> Urls = new HashSet<string>();
    public int Turn;                                 // which line of Words is next
    public double Used;                              // seconds already run in the current half hour
    public DateTime LastRun = DateTime.MinValue;     // when it last ran (UTC)
    readonly Dictionary<string, int> pages = new Dictionary<string, int>();

    public Store()
    {
        string dir = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.ApplicationData), "ChandelierDownloader");
        Directory.CreateDirectory(dir);
        file = Path.Combine(dir, "history.txt");
        if (!File.Exists(file)) return;
        foreach (string line in File.ReadAllLines(file))
        {
            string[] p = line.Split('\t');
            if (p.Length < 2) continue;
            int n; long ticks;
            if (p[0] == "H") Hashes.Add(p[1]);
            else if (p[0] == "U") Urls.Add(p[1]);
            else if (p[0] == "L") Words = string.Join("\n", p, 1, p.Length - 1);      // "W" was the single search of 1.0.4
            else if (p[0] == "N" && int.TryParse(p[1], out n) && n >= 0) Turn = n;
            else if (p[0] == "F") Folder = p[1];
            else if (p[0] == "R" && p.Length > 2 && int.TryParse(p[1], out n) && long.TryParse(p[2], out ticks)
                && ticks > 0 && ticks < DateTime.MaxValue.Ticks) { Used = n; LastRun = new DateTime(ticks, DateTimeKind.Utc); }
            else if (p[0] == "P" && p.Length > 2 && int.TryParse(p[2], out n)) pages[p[1]] = n;
        }
    }

    void Add(string line)
    {
        try { File.AppendAllText(file, line + Environment.NewLine); }
        catch (IOException) { }
        catch (UnauthorizedAccessException) { }
    }
    static string Clean(string s) { return s.Replace('\t', ' ').Replace('\r', ' ').Replace('\n', ' '); }

    public void SaveSettings(string words, string folder)
    {
        if (words != Words) { Words = words; Add("L\t" + words.Replace("\n", "\t")); SetTurn(0); }
        if (folder != Folder) { Folder = folder; Add("F\t" + Clean(folder)); }
    }
    public void SetTurn(int n) { if (Turn != n) { Turn = n; Add("N\t" + n); } }
    public void SaveRun(double used)
    {
        Used = used; LastRun = DateTime.UtcNow;
        Add("R\t" + (int)Math.Ceiling(used) + "\t" + LastRun.Ticks);
    }
    /// When the 15-minute gap after the last run is over (UTC).
    public DateTime GapEnd { get { return LastRun == DateTime.MinValue || LastRun > DateTime.UtcNow ? DateTime.MinValue : LastRun.AddSeconds(Config.GapSeconds); } }
    public void AddHash(string h) { if (Hashes.Add(h)) Add("H\t" + h); }
    public void AddUrl(string u) { if (Urls.Add(u)) Add("U\t" + Clean(u)); }
    public int GetPage(string key) { int n; return pages.TryGetValue(Clean(key), out n) ? n : 0; }
    public void SetPage(string key, int n)
    {
        key = Clean(key);
        if (GetPage(key) == n) return;
        pages[key] = n; Add("P\t" + key + "\t" + n);
    }
}

class SaveResult { public string Path, Source, Size, Words; public DateTime Time; }

/// One search: finds and saves up to ten new images of one type. Runs on a background thread.
class Engine
{
    const string Agent = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) ChandelierDownloader/1.0";
    readonly Store store;
    readonly Action<string> status;
    readonly Func<bool> stopped;
    readonly Action<SaveResult, int> saved;
    int downloads, count;
    bool anyResults;

    public Engine(Store store, Action<string> status, Action<SaveResult, int> saved, Func<bool> stopped)
    { this.store = store; this.status = status; this.saved = saved; this.stopped = stopped; }

    void Check() { if (stopped()) throw new StoppedException(); }

    /// Returns how many images were saved; if none, the message explains why.
    public int Run(string words, string folder, out string message)
    {
        PrepareFolder(folder);
        List<string> down = new List<string>();
        foreach (string source in new[] { "Google", "Bing" })
        {
            Check();
            bool available;
            TrySource(source, words, folder, out available);
            if (count >= Config.ImagesPerSearch) break;
            if (!available) down.Add(source);
        }
        message = null;
        if (count > 0) return count;
        if (down.Count == 2)
            message = "Neither Google Images nor Bing Images is available. Check the internet connection.";
        else if (!anyResults)
            message = "No pictures found for these search words.";
        else
            message = "No new Full HD picture found this time.";
        return 0;
    }

    static void PrepareFolder(string folder)
    {
        try
        {
            Directory.CreateDirectory(folder);
            string probe = Path.Combine(folder, ".write-test-" + Guid.NewGuid().ToString("N"));
            File.WriteAllText(probe, "");
            File.Delete(probe);
        }
        catch (Exception e)
        {
            if (e is IOException || e is UnauthorizedAccessException || e is ArgumentException || e is NotSupportedException)
                throw new FolderException("Cannot save to this folder. Check that the drive exists, or choose another folder.");
            throw;
        }
    }

    void TrySource(string source, string words, string folder, out bool available)
    {
        available = false;
        downloads = 0;
        string key = source + "|HD|" + words.ToLowerInvariant();
        int page = store.GetPage(key);
        HashSet<string> seen = new HashSet<string>();
        for (int i = 0; i < Config.PagesPerSearch; i++)
        {
            Check();
            status(words + ": searching " + source + "...");
            List<string> links;
            try { links = source == "Google" ? Google(words, page) : Bing(words, page); }
            catch (WebException) { Check(); return; }
            catch (IOException) { Check(); return; }

            if (links.Count == 0)
            {
                if (page == 0) return;      // blocked, or nothing for these words
                page = 0;                         // end of results: go back to the start
                store.SetPage(key, 0);
                continue;
            }
            available = true;
            anyResults = true;
            foreach (string url in links)
            {
                if (store.Urls.Contains(url) || !seen.Add(url)) continue;
                Check();
                if (downloads++ >= Config.MaxDownloadsPerSearch) return;
                status(words + ": downloading " + (count + 1) + " of " + Config.ImagesPerSearch + " (" + source + ")...");
                SaveResult r = TryImage(url, words, folder);
                if (r != null) { r.Source = source; r.Words = words; saved(r, ++count); if (count >= Config.ImagesPerSearch) return; }
            }
            page = page + 1 >= Config.MaxPage ? 0 : page + 1;
            store.SetPage(key, page);
        }
        return;
    }

    static List<string> Bing(string words, int page)
    {
        string html = Encoding.UTF8.GetString(Get("https://www.bing.com/images/async?q=" + Uri.EscapeDataString(words)
            + "&first=" + (page * 35 + 1) + "&count=35&mmasync=1&qft=" + Uri.EscapeDataString("+filterui:imagesize-custom_" + Config.MinLong + "_" + Config.MinShort), "text/html"));
        List<string> links = new List<string>();
        foreach (Match m in Regex.Matches(html, "murl&quot;:&quot;(.+?)&quot;"))
            AddLink(links, WebUtility.HtmlDecode(m.Groups[1].Value));
        return links;
    }

    static List<string> Google(string words, int page)
    {
        string html = Encoding.UTF8.GetString(Get("https://www.google.com/search?udm=2&hl=en&q=" + Uri.EscapeDataString(words)
            + "&start=" + (page * 20), "text/html"));
        List<string> links = new List<string>();
        foreach (Match m in Regex.Matches(html, "\\[\"(https?://[^\"]+)\",(\\d+),(\\d+)\\]"))
        {
            int h, w;
            if (!int.TryParse(m.Groups[2].Value, out h) || !int.TryParse(m.Groups[3].Value, out w)) continue;
            if (m.Groups[1].Value.Contains("gstatic.com") || !Config.BigEnough(w, h)) continue;
            AddLink(links, m.Groups[1].Value);
        }
        return links;
    }

    static void AddLink(List<string> links, string url)
    {
        url = Regex.Replace(url, @"\\u([0-9a-fA-F]{4})", m => ((char)Convert.ToInt32(m.Groups[1].Value, 16)).ToString()).Replace("\\/", "/");
        Uri u;
        if (Uri.TryCreate(url, UriKind.Absolute, out u) && (u.Scheme == "http" || u.Scheme == "https") && !links.Contains(url))
            links.Add(url);
    }

    /// The search words as the first part of the file name, with only what the Uploader accepts.
    static string NamePart(string words)
    {
        string n = Regex.Replace(Regex.Replace(words, "[^A-Za-z0-9 -]+", " "), " +", " ").Trim();
        if (n.Length > 60) n = n.Substring(0, 60).Trim();
        return n == "" ? "Chandelier" : n;
    }

    SaveResult TryImage(string url, string words, string folder)
    {
        byte[] data;
        try { data = Get(url, "image/jpeg,image/png,image/*;q=0.8"); }
        catch (WebException e)
        {
            Check();
            // Remember links the site refuses; a dropped connection may work next time.
            if (e.Response != null) { e.Response.Close(); store.AddUrl(url); }
            return null;
        }
        catch (IOException) { Check(); return null; }
        catch (Exception e)
        {
            if (e is UriFormatException || e is NotSupportedException || e is InvalidOperationException || e is ArgumentException)
            { store.AddUrl(url); return null; }
            throw;
        }

        string size = "";
        string ext = data == null ? null : Inspect(data, out size);
        if (ext == null) { store.AddUrl(url); return null; }

        string hash;
        using (SHA256 sha = SHA256.Create()) hash = BitConverter.ToString(sha.ComputeHash(data)).Replace("-", "");
        if (store.Hashes.Contains(hash)) { store.AddUrl(url); return null; }

        Check();
        DateTime now = DateTime.Now;
        string stem = Path.Combine(folder, NamePart(words) + "_" + now.ToString("yyyy-MM-dd_HH-mm-ss", System.Globalization.CultureInfo.InvariantCulture));
        string path = stem + ext;
        for (int n = 2; File.Exists(path); n++) path = stem + "_" + n + ext;
        string part = path + ".part";
        try { File.WriteAllBytes(part, data); File.Move(part, path); }
        catch (Exception e)
        {
            if (!(e is IOException || e is UnauthorizedAccessException)) throw;
            try { File.Delete(part); } catch (Exception) { }
            throw new FolderException("Cannot write to the save folder. Check the drive and its free space.");
        }
        store.AddHash(hash);
        store.AddUrl(url);
        return new SaveResult { Path = path, Time = now, Size = size };
    }

    /// File extension if the data is a complete, readable, large enough image; otherwise null.
    static string Inspect(byte[] data, out string size)
    {
        size = "";
        try
        {
            using (MemoryStream ms = new MemoryStream(data))
            using (Image img = Image.FromStream(ms, false, true))
            {
                if (!Config.BigEnough(img.Width, img.Height)) return null;
                size = img.Width + " x " + img.Height;
                using (Bitmap test = new Bitmap(32, 32))
                using (Graphics g = Graphics.FromImage(test)) g.DrawImage(img, 0, 0, 32, 32);   // forces a full decode
                Guid f = img.RawFormat.Guid;
                if (f == ImageFormat.Jpeg.Guid) return ".jpg";
                if (f == ImageFormat.Png.Guid) return ".png";
                if (f == ImageFormat.Gif.Guid) return ".gif";
                if (f == ImageFormat.Bmp.Guid) return ".bmp";
                return null;
            }
        }
        catch (Exception) { return null; }      // GDI+ reports broken images with several exception types
    }

    /// Downloads a URL. Null if it is too large.
    static byte[] Get(string url, string accept)
    {
        HttpWebRequest q = (HttpWebRequest)WebRequest.Create(url);
        q.UserAgent = Agent;
        q.Accept = accept;
        q.Headers["Accept-Language"] = "en";
        q.Timeout = 20000;
        q.ReadWriteTimeout = 20000;
        q.AutomaticDecompression = DecompressionMethods.GZip | DecompressionMethods.Deflate;
        DateTime limit = DateTime.UtcNow.AddSeconds(45);
        using (HttpWebResponse r = (HttpWebResponse)q.GetResponse())
        using (Stream s = r.GetResponseStream())
        using (MemoryStream ms = new MemoryStream())
        {
            byte[] buf = new byte[65536];
            int n;
            while ((n = s.Read(buf, 0, buf.Length)) > 0)
            {
                ms.Write(buf, 0, n);
                if (ms.Length > Config.MaxBytes) { q.Abort(); return null; }
                if (DateTime.UtcNow > limit) { q.Abort(); throw new IOException("Too slow"); }
            }
            if (r.ContentLength > 0 && string.IsNullOrEmpty(r.ContentEncoding) && ms.Length < r.ContentLength)
                throw new IOException("Incomplete download");
            return ms.ToArray();
        }
    }
}

class MainForm : Form
{
    readonly Store store;
    readonly TextBox words = new TextBox(), folder = new TextBox();
    readonly Button browse = new Button(), start = new Button(), stop = new Button();
    readonly Label status = new Label(), last = new Label(), next = new Label(), total = new Label();
    readonly PictureBox thumb = new PictureBox();
    readonly System.Windows.Forms.Timer timer = new System.Windows.Forms.Timer();
    bool running, busy;
    int session;                 // changes on Start and Stop, so an old search knows it was stopped
    DateTime nextRun, runStart;  // runStart: when the current half hour began
    bool waiting;                // in the gap after a full half hour

    public MainForm(Store store)
    {
        this.store = store;
        SuspendLayout();
        AutoScaleDimensions = new SizeF(96, 96);
        AutoScaleMode = AutoScaleMode.Dpi;
        Font = new Font("Segoe UI", 9f);
        Text = "Chandelier Image Downloader";
        ClientSize = new Size(520, 458);
        FormBorderStyle = FormBorderStyle.FixedSingle;
        MaximizeBox = false;
        StartPosition = FormStartPosition.CenterScreen;
        try { Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath); } catch (Exception) { }

        Caption("Search Words", 19);
        Place(words, 120, 16, 384, 152); words.Multiline = true; words.AcceptsReturn = true; words.WordWrap = false; words.ScrollBars = ScrollBars.Vertical;
        words.Text = store.Words.Replace("\n", "\r\n"); words.MaxLength = 4000;
        Label hint = new Label { Text = "One per line, 10 pictures each", ForeColor = SystemColors.GrayText }; Place(hint, 16, 40, 98, 40);
        Caption("Save Folder", 191);
        Place(folder, 120, 188, 296, 23); folder.Text = store.Folder;
        Place(browse, 424, 187, 80, 25); browse.Text = "Browse...";
        Place(start, 120, 224, 110, 32); start.Text = "Start";
        Place(stop, 238, 224, 110, 32); stop.Text = "Stop"; stop.Enabled = false;

        Label line = new Label { BorderStyle = BorderStyle.Fixed3D };
        Place(line, 16, 270, 488, 2);

        Caption("Status", 284);
        Place(status, 120, 284, 384, 36); status.Text = "Stopped"; status.Font = new Font(Font, FontStyle.Bold);
        Caption("Next search", 324);
        Place(next, 120, 324, 240, 20); next.Text = "-";
        Caption("Total images", 350);
        Place(total, 120, 350, 240, 20); total.Text = store.Hashes.Count.ToString();
        Caption("Last saved", 376);
        Place(last, 120, 376, 250, 66); last.Text = "-";
        Place(thumb, 384, 324, 120, 118);
        thumb.SizeMode = PictureBoxSizeMode.Zoom; thumb.BorderStyle = BorderStyle.FixedSingle;
        ResumeLayout(false);
        PerformLayout();

        browse.Click += delegate { Browse(); };
        start.Click += delegate { StartRun(); };
        stop.Click += delegate { store.SaveRun(UsedNow()); StopRun("Stopped"); };
        timer.Interval = 500;
        timer.Tick += delegate { Tick(); };
        FormClosing += delegate { if (running) store.SaveRun(UsedNow()); running = false; session++; };
        waiting = store.Used >= Config.RunSeconds && DateTime.UtcNow < store.GapEnd;
        if (waiting) ShowGap();
        EnableInputs();
        Shown += delegate { words.Select(0, 0); start.Select(); };      // so that a key press cannot wipe the list
        timer.Start();
    }

    void Caption(string text, int y) { Label l = new Label { Text = text }; Place(l, 16, y, 100, 20); }
    void Place(Control c, int x, int y, int w, int h) { c.SetBounds(x, y, w, h); Controls.Add(c); }

    void Browse()
    {
        using (FolderBrowserDialog d = new FolderBrowserDialog())
        {
            d.Description = "Choose where to save the pictures";
            if (Directory.Exists(folder.Text)) d.SelectedPath = folder.Text;
            if (d.ShowDialog(this) == DialogResult.OK) folder.Text = d.SelectedPath;
        }
    }

    void SetStatus(string text, bool error)
    {
        status.Text = text;
        status.ForeColor = error ? Color.Firebrick : SystemColors.ControlText;
    }

    static string Clock(DateTime utc) { return utc.ToLocalTime().ToString("hh:mm tt"); }
    double UsedNow() { return (DateTime.UtcNow - runStart).TotalSeconds; }
    void ShowGap() { SetStatus("Stopped after half an hour. You can start again at " + Clock(store.GapEnd.AddSeconds(59)) + ".", false); }

    void Tick()
    {
        if (running && UsedNow() >= Config.RunSeconds)
        {
            store.SaveRun(Config.RunSeconds);
            waiting = true;
            StopRun("");
            ShowGap();
        }
        else if (waiting && DateTime.UtcNow >= store.GapEnd)
        {
            waiting = false;
            SetStatus("Ready. Click Start.", false);
            EnableInputs();
        }
        else if (running && !busy && DateTime.UtcNow >= nextRun) Search();
    }

    static string[] Lines(string text)
    {
        List<string> l = new List<string>();
        foreach (string x in text.Split('\n')) { string t = Regex.Replace(x, @"\s+", " ").Trim(); if (t != "" && !l.Contains(t)) l.Add(t); }
        return l.ToArray();
    }

    void StartRun()
    {
        string w = string.Join("\n", Lines(words.Text)), f = folder.Text.Trim();
        if (w == "") { SetStatus("Enter the search words.", true); words.Focus(); return; }
        bool full;
        try { full = Path.IsPathRooted(f); } catch (ArgumentException) { full = false; }
        if (!full) { SetStatus("Choose a save folder.", true); folder.Focus(); return; }
        words.Text = w.Replace("\n", "\r\n"); folder.Text = f;
        store.SaveSettings(w, f);
        // Stopped by hand less than 15 minutes ago: the same half hour goes on. Otherwise a new one begins.
        double used = DateTime.UtcNow < store.GapEnd ? store.Used : 0;
        runStart = DateTime.UtcNow.AddSeconds(-used);
        running = true;
        session++;
        EnableInputs();
        nextRun = DateTime.UtcNow;
        if (busy) SetStatus("Finishing the previous search...", false); else Search();
    }

    void StopRun(string text)
    {
        running = false;
        session++;
        next.Text = "-";
        SetStatus(text, false);
        EnableInputs();
    }

    void EnableInputs()
    {
        words.Enabled = folder.Enabled = browse.Enabled = !running;
        start.Enabled = !running && !waiting;
        stop.Enabled = running;
    }

    void Search()
    {
        busy = true;
        int mine = session;
        nextRun = DateTime.UtcNow.AddSeconds(Config.IntervalSeconds);
        store.SaveRun(UsedNow());     // so closing or a power cut does not reset the half hour
        next.Text = nextRun.ToLocalTime().ToString("hh:mm:ss tt") + "  (stops at " + Clock(runStart.AddSeconds(Config.RunSeconds)) + ")";
        string[] all = Lines(words.Text);
        string w = all[store.Turn % all.Length], f = folder.Text;      // a different search each minute
        store.SetTurn((store.Turn + 1) % all.Length);
        Thread t = new Thread(delegate ()
        {
            int n = 0;
            string msg = null;
            try
            {
                Engine e = new Engine(store,
                    s => OnUi(delegate { if (mine == session) SetStatus(s, false); }),
                    (r, k) => OnUi(delegate { Saved(r); }),
                    () => Volatile.Read(ref session) != mine);
                n = e.Run(w, f, out msg);
            }
            catch (StoppedException) { }
            catch (FolderException e) { msg = e.Message; }
            catch (Exception e) { msg = "Unable to download: " + e.Message; }
            OnUi(delegate { Done(mine, w, n, msg); });
        });
        t.IsBackground = true;
        t.Start();
    }

    void Saved(SaveResult r)
    {
        total.Text = store.Hashes.Count.ToString();
        last.Text = Path.GetFileName(r.Path) + Environment.NewLine + r.Time.ToString("dd MMM yyyy, hh:mm:ss tt") + Environment.NewLine + r.Size + " pixels";
        ShowThumb(r.Path);
    }

    void Done(int mine, string w, int n, string msg)
    {
        busy = false;
        if (mine != session) return;
        if (msg != null) SetStatus(w + ": " + msg, true);
        else if (n > 0) SetStatus("Saved " + n + (n == 1 ? " picture: " : " pictures: ") + w, false);
    }

    void ShowThumb(string path)
    {
        try
        {
            Bitmap small;
            using (Image img = Image.FromFile(path))
            {
                double k = Math.Min(240.0 / img.Width, 240.0 / img.Height);
                small = new Bitmap(img, Math.Max(1, (int)(img.Width * k)), Math.Max(1, (int)(img.Height * k)));
            }
            Image old = thumb.Image;
            thumb.Image = small;
            if (old != null) old.Dispose();
        }
        catch (Exception) { }    // the preview is optional; the file itself is already saved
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
        // Never fail silently: show the reason and keep it in a text file.
        AppDomain.CurrentDomain.UnhandledException += delegate (object o, UnhandledExceptionEventArgs e) { Report(e.ExceptionObject); };
        try { Run(); }
        catch (Exception e) { Report(e); }
    }

    static void Report(object error)
    {
        string file = Path.Combine(Path.GetTempPath(), "ChandelierDownloader-error.txt");
        try { File.WriteAllText(file, DateTime.Now + Environment.NewLine + Environment.OSVersion + Environment.NewLine + error); }
        catch (Exception) { }
        MessageBox.Show("The app could not run:\n\n" + error, "Chandelier Image Downloader", MessageBoxButtons.OK, MessageBoxIcon.Error);
    }

    static void Run()
    {
        bool first;
        using (Mutex m = new Mutex(true, "ChandelierImageDownloader", out first))
        {
            if (Environment.OSVersion.Platform == PlatformID.Win32NT) SetProcessDPIAware();
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            if (!first) { MessageBox.Show("Chandelier Image Downloader is already open. Look for it on the taskbar."); return; }
            ServicePointManager.SecurityProtocol = SecurityProtocolType.Tls12;
            Application.Run(new MainForm(new Store()));
        }
    }
}
