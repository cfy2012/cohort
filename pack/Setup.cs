using System;
using System.Collections.Generic;
using System.ComponentModel;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.IO.Compression;
using System.Net;
using System.Text;
using System.Threading;
using System.Windows.Forms;
using Microsoft.Win32;

namespace CohortSetup
{
    /// <summary>
    /// Cohort 课堂 安装器
    /// 像正常软件一样：选目录、勾组件（课堂服务 / LM Studio / 模型）、选模型档位，
    /// 一次装完。LM Studio 静默装到所选盘，模型也落在同一盘，再用目录联接让 LM Studio 扫得到。
    /// </summary>
    public class SetupForm : Form
    {
        const string AppVersion = "1.1.0";

        TextBox txtDir, txtAi;
        CheckBox chkApp, chkLms, chkModels, chkShortcut;
        ComboBox cmbTier;
        Button btnInstall, btnBrowse, btnBrowseAi;
        ProgressBar bar;
        Label lblStep, lblHint;
        TextBox log;

        List<ModelTier> tiers = new List<ModelTier>();
        volatile bool running = false;

        public SetupForm()
        {
            Text = "Cohort 课堂 安装程序 " + AppVersion;
            StartPosition = FormStartPosition.CenterScreen;
            ClientSize = new Size(760, 600);
            MinimumSize = new Size(720, 560);
            Font = new Font("Microsoft YaHei UI", 9.5f);
            BackColor = Color.FromArgb(246, 246, 242);

            Label title = new Label();
            title.Text = "◉  Cohort 课堂";
            title.Font = new Font("Microsoft YaHei UI", 20f, FontStyle.Bold);
            title.ForeColor = Color.FromArgb(35, 33, 26);
            title.AutoSize = true;
            title.Location = new Point(28, 22);
            Controls.Add(title);

            Label sub = new Label();
            sub.Text = "一台教师机装上就能用：课堂服务 + 本地 AI + 实验数据。学生连同一个 Wi-Fi 即可。";
            sub.ForeColor = Color.FromArgb(110, 108, 96);
            sub.AutoSize = true;
            sub.Location = new Point(31, 68);
            Controls.Add(sub);

            // 安装目录
            GroupBox g1 = Box("安装位置", 28, 100, 704, 92);
            Label l1 = Cap("Cohort 安装目录（建议 D 盘或 E 盘，不占系统盘）");
            l1.Location = new Point(16, 22);
            g1.Controls.Add(l1);
            txtDir = new TextBox();
            txtDir.Text = @"D:\Cohort";
            txtDir.Location = new Point(16, 46);
            txtDir.Width = 560;
            g1.Controls.Add(txtDir);
            btnBrowse = new Button();
            btnBrowse.Text = "浏览…";
            btnBrowse.Location = new Point(586, 44);
            btnBrowse.Width = 96;
            btnBrowse.Click += delegate { PickFolder(txtDir); };
            g1.Controls.Add(btnBrowse);

            // 组件
            GroupBox g2 = Box("安装组件", 28, 200, 704, 150);
            chkApp = Chk("Cohort 课堂服务（教师机运行，必装）", 16, 24);
            chkApp.Checked = true; chkApp.Enabled = false;
            g2.Controls.Add(chkApp);
            chkLms = Chk("本地 AI 引擎 LM Studio（静默安装到下方 AI 目录，不弹窗）", 16, 52);
            chkLms.Checked = true;
            g2.Controls.Add(chkLms);
            chkModels = Chk("模型文件（按机器配置选档位，装到 AI 目录，LM Studio 直接可用）", 16, 80);
            chkModels.Checked = true;
            g2.Controls.Add(chkModels);
            chkShortcut = Chk("创建桌面快捷方式", 16, 108);
            chkShortcut.Checked = true;
            g2.Controls.Add(chkShortcut);

            // AI 目录 + 档位
            GroupBox g3 = Box("本地 AI 目录与模型档位", 28, 358, 704, 96);
            txtAi = new TextBox();
            txtAi.Text = @"D:\CohortAI";
            txtAi.Location = new Point(16, 26);
            txtAi.Width = 520;
            g3.Controls.Add(txtAi);
            btnBrowseAi = new Button();
            btnBrowseAi.Text = "浏览…";
            btnBrowseAi.Location = new Point(546, 24);
            btnBrowseAi.Width = 96;
            btnBrowseAi.Click += delegate { PickFolder(txtAi); };
            g3.Controls.Add(btnBrowseAi);

            Label l2 = new Label();
            l2.Text = "模型档位";
            l2.AutoSize = true;
            l2.Location = new Point(16, 62);
            g3.Controls.Add(l2);
            cmbTier = new ComboBox();
            cmbTier.DropDownStyle = ComboBoxStyle.DropDownList;
            cmbTier.Location = new Point(80, 58);
            cmbTier.Width = 400;
            g3.Controls.Add(cmbTier);

            // 进度
            lblStep = new Label();
            lblStep.Text = "准备就绪";
            lblStep.Location = new Point(30, 468);
            lblStep.AutoSize = true;
            lblStep.ForeColor = Color.FromArgb(60, 58, 50);
            Controls.Add(lblStep);

            bar = new ProgressBar();
            bar.Location = new Point(30, 492);
            bar.Width = 540;
            bar.Height = 16;
            Controls.Add(bar);

            lblHint = new Label();
            lblHint.Text = "建议安装到 D/E 盘";
            lblHint.Location = new Point(30, 514);
            lblHint.AutoSize = true;
            lblHint.ForeColor = Color.FromArgb(130, 128, 116);
            Controls.Add(lblHint);

            btnInstall = new Button();
            btnInstall.Text = "开始安装";
            btnInstall.Font = new Font("Microsoft YaHei UI", 10.5f, FontStyle.Bold);
            btnInstall.BackColor = Color.FromArgb(35, 33, 26);
            btnInstall.ForeColor = Color.White;
            btnInstall.FlatStyle = FlatStyle.Flat;
            btnInstall.Location = new Point(590, 480);
            btnInstall.Size = new Size(142, 48);
            btnInstall.Click += delegate { BeginInstall(); };
            Controls.Add(btnInstall);

            // 日志
            log = new TextBox();
            log.Multiline = true;
            log.ReadOnly = true;
            log.ScrollBars = ScrollBars.Vertical;
            log.BackColor = Color.FromArgb(252, 252, 248);
            log.BorderStyle = BorderStyle.FixedSingle;
            log.Font = new Font("Consolas", 8.5f);
            log.Location = new Point(30, 542);
            log.Size = new Size(702, 44);
            log.Anchor = AnchorStyles.Top | AnchorStyles.Left | AnchorStyles.Right | AnchorStyles.Bottom;
            Controls.Add(log);

            Load += delegate
            {
                LoadTiers();
                // 装了 LM Studio 就默认不重复装
                if (File.Exists(Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.UserProfile), ".lmstudio", "bin", "lms.exe")))
                {
                    chkLms.Checked = false;
                    chkModels.Checked = true;
                }
            };
        }

        GroupBox Box(string t, int x, int y, int w, int h)
        {
            GroupBox g = new GroupBox();
            g.Text = t;
            g.Location = new Point(x, y);
            g.Size = new Size(w, h);
            g.ForeColor = Color.FromArgb(110, 108, 96);
            Controls.Add(g);
            return g;
        }
        Label Cap(string t) { Label l = new Label(); l.Text = t; l.AutoSize = true; l.ForeColor = Color.FromArgb(110, 108, 96); return l; }
        CheckBox Chk(string t, int x, int y) { CheckBox c = new CheckBox(); c.Text = t; c.AutoSize = true; c.Location = new Point(x, y); c.ForeColor = Color.FromArgb(45, 43, 36); return c; }

        void PickFolder(TextBox t)
        {
            FolderBrowserDialog d = new FolderBrowserDialog();
            d.SelectedPath = t.Text;
            if (d.ShowDialog() == DialogResult.OK) t.Text = d.SelectedPath;
        }

        // ------------------------------------------------------------ 模型档位

        class ModelItem { public string name; public string url; public long size; }
        class ModelTier { public string id, name; public List<ModelItem> models = new List<ModelItem>(); }

        void LoadTiers()
        {
            string mf = Path.Combine(AppDomain.CurrentDomain.BaseDirectory, "models", "manifest.json");
            if (File.Exists(mf))
            {
                try { ParseManifest(File.ReadAllText(mf, Encoding.UTF8)); } catch { }
            }
            if (tiers.Count == 0)
            {
                // 内置兜底：按机器档位给常用的中文小模型
                AddTier("lite", "4 核 8G · 速度优先（Qwen2.5-1.5B）", "Qwen2.5-1.5B-Instruct-Q4_K_M.gguf", "https://hf-mirror.com/Qwen/Qwen2.5-1.5B-Instruct-GGUF/resolve/main/qwen2.5-1.5b-instruct-q4_k_m.gguf", 986000000);
                AddTier("std", "12 核 8G · 均衡（Qwen2.5-3B）", "Qwen2.5-3B-Instruct-Q4_K_M.gguf", "https://hf-mirror.com/Qwen/Qwen2.5-3B-Instruct-GGUF/resolve/main/qwen2.5-3b-instruct-q4_k_m.gguf", 1920000000);
                AddTier("pro", "12 核 16G · 质量优先（Qwen2.5-7B）", "Qwen2.5-7B-Instruct-Q4_K_M.gguf", "https://hf-mirror.com/Qwen/Qwen2.5-7B-Instruct-GGUF/resolve/main/qwen2.5-7b-instruct-q4_k_m.gguf", 4680000000);
                AddTier("max", "12 核 32G · 最强（Qwen2.5-14B）", "Qwen2.5-14B-Instruct-Q4_K_M.gguf", "https://hf-mirror.com/Qwen/Qwen2.5-14B-Instruct-GGUF/resolve/main/qwen2.5-14b-instruct-q4_k_m.gguf", 8980000000);
            }
            cmbTier.Items.Clear();
            foreach (ModelTier t in tiers) cmbTier.Items.Add(t.name);
            if (cmbTier.Items.Count > 0) cmbTier.SelectedIndex = 1 < cmbTier.Items.Count ? 1 : 0;
        }

        void AddTier(string id, string name, string file, string url, long size)
        {
            ModelTier t = new ModelTier();
            t.id = id; t.name = name;
            ModelItem m = new ModelItem(); m.name = file; m.url = url; m.size = size;
            t.models.Add(m);
            tiers.Add(t);
        }

        void ParseManifest(string json)
        {
            // 极简 JSON 读取：不引入额外依赖，只认 tiers[].{id,name,models[].{name,url,size}}
            tiers.Clear();
            int p = 0;
            while ((p = json.IndexOf("\"id\"", p)) >= 0)
            {
                // 粗略切成 tier 块
                int objStart = json.LastIndexOf('{', p);
                int objEnd = MatchBrace(json, objStart);
                if (objEnd < 0) break;
                string chunk = json.Substring(objStart, objEnd - objStart + 1);
                ModelTier t = new ModelTier();
                t.id = Str(chunk, "id");
                t.name = Str(chunk, "name");
                int mp = 0;
                while ((mp = chunk.IndexOf("\"url\"", mp)) >= 0)
                {
                    int ms = chunk.LastIndexOf('{', mp);
                    int me = MatchBrace(chunk, ms);
                    if (me < 0) break;
                    string mo = chunk.Substring(ms, me - ms + 1);
                    ModelItem mi = new ModelItem();
                    mi.name = Str(mo, "name"); mi.url = Str(mo, "url");
                    long.TryParse(Str(mo, "size"), out mi.size);
                    if (mi.url != "") t.models.Add(mi);
                    mp = me + 1;
                }
                if (t.name != "" && t.models.Count > 0) tiers.Add(t);
                p = objEnd + 1;
            }
        }
        static int MatchBrace(string s, int start)
        {
            if (start < 0) return -1;
            int d = 0; bool str = false, esc = false;
            for (int i = start; i < s.Length; i++)
            {
                char c = s[i];
                if (str)
                {
                    if (esc) esc = false;
                    else if (c == '\\') esc = true;
                    else if (c == '"') str = false;
                    continue;
                }
                if (c == '"') str = true;
                else if (c == '{') d++;
                else if (c == '}') { d--; if (d == 0) return i; }
            }
            return -1;
        }
        static string Str(string s, string key)
        {
            int i = s.IndexOf("\"" + key + "\"");
            if (i < 0) return "";
            int c = s.IndexOf(':', i);
            if (c < 0) return "";
            int q1 = s.IndexOf('"', c + 1);
            if (q1 < 0) return "";
            int q2 = s.IndexOf('"', q1 + 1);
            if (q2 < 0) return "";
            return s.Substring(q1 + 1, q2 - q1 - 1);
        }

        // ------------------------------------------------------------ 安装主流程

        void BeginInstall()
        {
            if (running) return;
            string dir = txtDir.Text.Trim();
            string aiDir = txtAi.Text.Trim();
            if (dir == "") { Msg("请选择安装目录"); return; }
            if (Path.GetPathRoot(dir).TrimEnd('\\').Equals("C:", StringComparison.OrdinalIgnoreCase))
            {
                if (MessageBox.Show("安装到了 C 盘，会和系统抢空间。确定继续？", "提示", MessageBoxButtons.YesNo, MessageBoxIcon.Warning) != DialogResult.Yes)
                    return;
            }
            string tierId = null;
            if (chkModels.Checked && cmbTier.SelectedIndex >= 0)
                tierId = tiers[cmbTier.SelectedIndex].id;

            running = true;
            btnInstall.Enabled = false;
            btnInstall.Text = "安装中…";
            bar.Value = 0;
            Thread t = new Thread(delegate ()
            {
                try { DoInstall(dir, aiDir, chkLms.Checked, chkModels.Checked, tierId); }
                catch (Exception ex) { Ui(delegate { Log("安装失败：" + ex.Message); Msg("安装失败：\n" + ex.Message); }); }
                finally
                {
                    running = false;
                    Ui(delegate { btnInstall.Enabled = true; btnInstall.Text = "完成"; lblStep.Text = "安装结束"; });
                }
            });
            t.IsBackground = true;
            t.Start();
        }

        void DoInstall(string dir, string aiDir, bool withLms, bool withModels, string tierId)
        {
            Step("解压程序文件…", 5);
            Directory.CreateDirectory(dir);
            ExtractPayload(dir);
            Directory.CreateDirectory(Path.Combine(dir, "data"));
            Directory.CreateDirectory(Path.Combine(dir, "runtime", "logs"));
            Log("程序已就位：" + dir);

            if (withLms && !IsLmsInstalled())
            {
                Step("静默安装 LM Studio 到 " + aiDir + " …", 25);
                InstallLms(aiDir);
            }
            else if (withLms)
            {
                Log("检测到已安装 LM Studio，跳过安装");
            }

            if (withModels && tierId != null)
            {
                Step("安装模型文件…", 45);
                InstallModels(aiDir, tierId);
            }
            if (withLms || withModels)
            {
                Step("让 LM Studio 找到模型目录…", 80);
                LinkModelsDir(aiDir);
            }

            if (chkShortcut.Checked && !silent)
            {
                Step("创建快捷方式…", 90);
                MakeShortcut(Path.Combine(dir, "Cohort.exe"));
            }

            Step("完成", 100);
            Log("安装完成。双击 Cohort 即可上课。");
            if (!silent)
            Ui(delegate
            {
                if (MessageBox.Show("安装完成，现在启动 Cohort 吗？", "Cohort", MessageBoxButtons.YesNo, MessageBoxIcon.Information) == DialogResult.Yes)
                {
                    try { Process.Start(Path.Combine(dir, "Cohort.exe")); Application.Exit(); } catch { }
                }
            });
        }

        void ExtractPayload(string dir)
        {
            System.Reflection.Assembly asm = System.Reflection.Assembly.GetExecutingAssembly();
            using (Stream s = asm.GetManifestResourceStream("payload"))
            {
                if (s == null) throw new Exception("安装包缺少程序数据（payload）");
                using (ZipArchive zip = new ZipArchive(s, ZipArchiveMode.Read))
                {
                    int total = zip.Entries.Count, done = 0;
                    foreach (ZipArchiveEntry e in zip.Entries)
                    {
                        string target = Path.Combine(dir, e.FullName.Replace('/', '\\'));
                        if (e.FullName.EndsWith("/")) { Directory.CreateDirectory(target); }
                        else
                        {
                            Directory.CreateDirectory(Path.GetDirectoryName(target));
                            e.ExtractToFile(target, true);
                        }
                        done++;
                        if (done % 40 == 0) Ui(delegate { bar.Value = 5 + (int)(done * 15.0 / Math.Max(1, total)); });
                    }
                }
            }
        }

        bool IsLmsInstalled()
        {
            string p = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.UserProfile), ".lmstudio", "bin", "lms.exe");
            return File.Exists(p);
        }

        void InstallLms(string aiDir)
        {
            string baseDir = AppDomain.CurrentDomain.BaseDirectory;
            string exe = null;
            // 先找随包带的官方安装器（任意名字放在 lms\ 下即可）
            foreach (string d in new string[] { Path.Combine(baseDir, "lms"), baseDir })
            {
                if (!Directory.Exists(d)) continue;
                foreach (string f in Directory.GetFiles(d, "*.exe"))
                {
                    string n = Path.GetFileName(f).ToLowerInvariant();
                    if (n.Contains("lm-studio") || n.Contains("lmstudio") || n.Contains("lm_studio")) { exe = f; break; }
                }
                if (exe != null) break;
            }
            if (exe == null)
            {
                foreach (string c in new string[] {
                    Path.Combine(baseDir, "lms", "LM-Studio-Setup.exe"),
                    Path.Combine(baseDir, "LM-Studio-Setup.exe") })
                {
                    if (File.Exists(c)) { exe = c; break; }
                }
            }
            if (exe == null)
            {
                // 包里没带安装器：用 LM Studio 官方脚本装引擎（lms.exe / llmster），全程静默
                Log("包里没带 LM Studio 安装器，改用官方脚本自动安装引擎（不弹窗，需要联网，几分钟）…");
                string args = "-NoProfile -ExecutionPolicy Bypass -Command \""
                    + "$env:LMS_PRINT_QUIET=1; $env:LMS_NO_MODIFY_PATH=1; "
                    + "iwr -useb https://lmstudio.ai/install.ps1 | iex\"";
                RunWait("powershell.exe", args, 20 * 60 * 1000);
                if (IsLmsInstalled()) Log("LM Studio 引擎已就位（lms.exe）");
                else Log("自动安装未成功。可下载 LM Studio 安装器放到 lms\\ 后重跑，或在控制台「AI 引擎」页手动装。");
                return;
            }
            string lmsDir = Path.Combine(aiDir, "LM Studio");
            Directory.CreateDirectory(lmsDir);
            Log("用随包自带的官方安装器静默安装（不联网）：" + Path.GetFileName(exe));
            // NSIS：/S 静默，/D= 指定目录（必须是最后一个参数、不加引号）
            RunWait(exe, "/S /D=" + lmsDir, 10 * 60 * 1000);
            Log("LM Studio 已装到：" + lmsDir);
            EnsureLmsShim(lmsDir);
        }

        /// 启动器只认 %USERPROFILE%\.lmstudio\bin\lms.exe，静默装完在这里补一个
        void EnsureLmsShim(string lmsDir)
        {
            try
            {
                string shim = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.UserProfile), ".lmstudio", "bin");
                string target = Path.Combine(shim, "lms.exe");
                if (File.Exists(target)) return;
                string found = null;
                foreach (string f in Directory.GetFiles(lmsDir, "lms.exe", SearchOption.AllDirectories))
                {
                    found = f;
                    if (f.ToLowerInvariant().Contains("\\bin\\")) break;
                }
                if (found == null) { Log("装好了但没找到 lms.exe，AI 引擎需手动在 LM Studio 里启动一次"); return; }
                Directory.CreateDirectory(shim);
                File.Copy(found, target, true);
                Log("已把 lms.exe 接到启动器能找到的位置");
            }
            catch (Exception ex) { Log("补 lms.exe 失败：" + ex.Message); }
        }

        void InstallModels(string aiDir, string tierId)
        {
            ModelTier tier = null;
            foreach (ModelTier t in tiers) if (t.id == tierId) tier = t;
            if (tier == null) return;
            string modelsDir = Path.Combine(aiDir, "models");
            Directory.CreateDirectory(modelsDir);
            string baseDir = AppDomain.CurrentDomain.BaseDirectory;

            foreach (ModelItem m in tier.models)
            {
                string dest = Path.Combine(modelsDir, m.name);
                if (File.Exists(dest)) { Log("已存在，跳过：" + m.name); continue; }

                string local = Path.Combine(baseDir, "models", m.name);
                if (File.Exists(local))
                {
                    Log("从安装包复制模型：" + m.name);
                    File.Copy(local, dest, true);
                    continue;
                }

                Log("下载模型：" + m.name + "（约 " + (m.size / 1048576) + " MB，可放后台等）");
                Download(m.url, dest);
            }
        }

        void Download(string url, string dest)
        {
            string tmp = dest + ".part";
            using (WebClient wc = new WebClient())
            {
                wc.Headers.Add("User-Agent", "CohortSetup/1.0");
                wc.DownloadProgressChanged += delegate (object s, DownloadProgressChangedEventArgs e)
                {
                    int pct = 45 + (int)(e.ProgressPercentage * 0.35);
                    Ui(delegate { bar.Value = Math.Min(95, pct); lblHint.Text = "下载中 " + e.ProgressPercentage + "%"; });
                };
                wc.DownloadFile(url, tmp);
            }
            if (File.Exists(dest)) File.Delete(dest);
            File.Move(tmp, dest);
            Log("完成：" + Path.GetFileName(dest));
        }

        void LinkModelsDir(string aiDir)
        {
            try
            {
                string lmHome = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.UserProfile), ".lmstudio");
                string lmModels = Path.Combine(lmHome, "models");
                string target = Path.Combine(aiDir, "models");
                Directory.CreateDirectory(lmHome);
                if (Directory.Exists(lmModels))
                {
                    // 已有目录：不动它，提示老师可在 LM Studio 设置里改路径
                    Log("已有模型目录：" + lmModels + "（如需统一到 D 盘，可在 LM Studio 设置里改）");
                    return;
                }
                RunWait("cmd.exe", "/c mklink /J \"" + lmModels + "\" \"" + target + "\"", 30000);
                Log("已把 LM Studio 模型目录指向：" + target);
            }
            catch (Exception ex) { Log("建立模型目录联接失败：" + ex.Message); }
        }

        void MakeShortcut(string exe)
        {
            try
            {
                string lnk = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.DesktopDirectory), "Cohort 课堂.lnk");
                // 用 PowerShell 建 .lnk，免去 COM 依赖
                string ps = "$s=(New-Object -ComObject WScript.Shell).CreateShortcut('" + lnk.Replace("'", "''") + "');"
                          + "$s.TargetPath='" + exe.Replace("'", "''") + "';$s.WorkingDirectory='" + Path.GetDirectoryName(exe).Replace("'", "''") + "';$s.Save()";
                RunWait("powershell", "-NoProfile -ExecutionPolicy Bypass -Command \"" + ps.Replace("\"", "\\\"") + "\"", 20000);
                Log("桌面快捷方式已创建");
            }
            catch { }
        }

        static void RunWait(string exe, string args, int timeoutMs)
        {
            Process p = new Process();
            p.StartInfo.FileName = exe;
            p.StartInfo.Arguments = args;
            p.StartInfo.UseShellExecute = false;
            p.StartInfo.CreateNoWindow = true;
            p.Start();
            if (!p.WaitForExit(timeoutMs)) { try { p.Kill(); } catch { } }
        }

        // ------------------------------------------------------------ 线程安全小工具

        void Ui(Action a) { try { if (IsHandleCreated) BeginInvoke(a); } catch { } }
        void Step(string s, int pct) { Ui(delegate { lblStep.Text = s; if (pct >= 0) bar.Value = Math.Min(100, Math.Max(0, pct)); }); Log(s); }
        void Log(string s) { Ui(delegate { log.AppendText("[" + DateTime.Now.ToString("HH:mm:ss") + "] " + s + Environment.NewLine); }); }
        void Msg(string s) { MessageBox.Show(s, "Cohort 安装", MessageBoxButtons.OK, MessageBoxIcon.Information); }

        static bool silent = false;

        [STAThread]
        public static void Main(string[] args)
        {
            // 无人值守：Cohort-Setup.exe /auto D:\Cohort /with-ai
            if (args.Length >= 2 && args[0].Equals("/auto", StringComparison.OrdinalIgnoreCase))
            {
                silent = true;
                SetupForm f = new SetupForm();
                f.DoInstall(args[1], args.Length >= 3 ? args[2] : args[1] + "AI",
                            Array.IndexOf(args, "/with-ai") >= 0, Array.IndexOf(args, "/with-models") >= 0, null);
                return;
            }
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            Application.Run(new SetupForm());
        }
    }
}
