using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.IO;
using System.Net;
using System.Net.NetworkInformation;
using System.Net.Sockets;
using System.Text;
using System.Threading;
using System.Windows.Forms;

namespace Cohort
{
    /// <summary>
    /// Cohort 唯一入口：没有窗口。
    /// 双击就悄悄把 PHP / Caddy / LM Studio 拉起来，然后直接打开浏览器里的白色控制台。
    /// 失败只写日志，不弹一堆框。停止服务用 Cohort.exe --stop。
    /// </summary>
    static class Program
    {
        const int HttpPort = 8080;
        const int HttpsPort = 8443;
        const int PhpBasePort = 9100;

        static string root, runtime, phpExe, caddyExe, webRoot, logFile;
        static List<int> pids = new List<int>();

        [STAThread]
        static int Main(string[] args)
        {
            ResolveRoot();
            Directory.CreateDirectory(Path.Combine(runtime, "logs"));

            if (args.Length > 0 && args[0] == "--stop") { StopAll(); return 0; }

            Log("—— 启动 " + DateTime.Now.ToString("yyyy-MM-dd HH:mm:ss") + " ——");
            Log("程序目录：" + root);
            try { File.Delete(StopFlag()); } catch { }

            if (Healthy())
            {
                Log("服务已在运行，直接打开控制台");
                OpenConsole();
                return 0;
            }

            KillStale();
            string ip = DetectIp();
            Log("本机局域网地址：" + ip);

            EnsureFirewall();
            EnsureCert();
            if (!StartPhp()) { Fail("PHP 没能启动，看 runtime/logs/php.log"); return 1; }
            EnsureLmStudio();
            WriteCaddyfile();
            StartCaddy();

            if (WaitHealthy())
            {
                Log("服务就绪：http://" + ip + ":" + HttpPort + "/  （学生填这个地址）");
                SavePids();
                OpenConsole();
                WatchStopFlag();
                return 0;
            }

            Fail("服务没有起来，看 runtime/logs/ 下的日志");
            return 1;
        }

        // ---------------- 路径 ----------------
        static void ResolveRoot()
        {
            string exeDir = Path.GetDirectoryName(Application.ExecutablePath);
            string[] tries = new string[] { exeDir, Path.GetDirectoryName(exeDir), Path.GetDirectoryName(Path.GetDirectoryName(exeDir)) };
            root = exeDir;
            foreach (string t in tries)
            {
                if (t == null) continue;
                if (File.Exists(Path.Combine(t, "runtime", "php", "php.exe")))
                {
                    root = t;
                    break;
                }
            }
            runtime = Path.Combine(root, "runtime");
            phpExe = Path.Combine(runtime, "php", "php.exe");
            caddyExe = Path.Combine(runtime, "caddy", "caddy.exe");
            webRoot = Path.Combine(root, "web", "public");
            logFile = Path.Combine(runtime, "logs", "launcher.log");
        }

        // 这台机器/某些精简系统上 PATH 里可能没有 cmd、netsh，必须用绝对路径
        static string SysExe(string name)
        {
            try
            {
                string win = Environment.GetFolderPath(Environment.SpecialFolder.Windows);
                string p = Path.Combine(win, "System32", name);
                if (File.Exists(p)) return p;
            }
            catch { }
            return name;
        }

        static string CmdExe()
        {
            string c = Environment.GetEnvironmentVariable("COMSPEC");
            if (!string.IsNullOrEmpty(c) && File.Exists(c)) return c;
            return SysExe("cmd.exe");
        }

        static int WorkerCount()
        {            int n = Environment.ProcessorCount * 3;
            if (n < 8) n = 8;
            if (n > 24) n = 24;
            return n;
        }

        // ---------------- 日志 ----------------
        static void Log(string s)
        {
            try
            {
                File.AppendAllText(logFile, DateTime.Now.ToString("HH:mm:ss") + " " + s + "\r\n", Encoding.UTF8);
            }
            catch { }
        }

        static void Fail(string msg)
        {
            Log("失败：" + msg);
            try { MessageBox.Show(msg, "Cohort 没能启动", MessageBoxButtons.OK, MessageBoxIcon.Warning); }
            catch { }
        }

        // ---------------- 健康检查 ----------------
        static bool Healthy()
        {
            try
            {
                WebClient wc = new WebClient();
                wc.Encoding = Encoding.UTF8;
                wc.Proxy = null;
                string s = wc.DownloadString("http://127.0.0.1:" + HttpPort + "/api/ping");
                return s.IndexOf("\"ok\": true", StringComparison.Ordinal) >= 0
                    || s.IndexOf("\"ok\":true", StringComparison.Ordinal) >= 0;
            }
            catch { return false; }
        }

        static bool WaitHealthy()
        {
            for (int i = 0; i < 40; i++)
            {
                if (Healthy()) return true;
                Thread.Sleep(700);
            }
            return false;
        }

        static void OpenConsole()
        {
            try { Process.Start("http://127.0.0.1:" + HttpPort + "/console"); }
            catch (Exception ex) { Log("打开浏览器失败：" + ex.Message); }
        }

        // ---------------- 网络 ----------------
        static string DetectIp()
        {
            string best = "";
            try
            {
                foreach (NetworkInterface ni in NetworkInterface.GetAllNetworkInterfaces())
                {
                    if (ni.OperationalStatus != OperationalStatus.Up) continue;
                    if (ni.NetworkInterfaceType == NetworkInterfaceType.Loopback) continue;
                    foreach (UnicastIPAddressInformation ua in ni.GetIPProperties().UnicastAddresses)
                    {
                        if (ua.Address.AddressFamily != AddressFamily.InterNetwork) continue;
                        string ip = ua.Address.ToString();
                        if (ip.StartsWith("169.254.")) continue;
                        if (ip.StartsWith("192.168.") || ip.StartsWith("10.") || ip.StartsWith("172.")) return ip;
                        if (best == "") best = ip;
                    }
                }
            }
            catch { }
            if (best == "")
            {
                try
                {
                    UdpClient u = new UdpClient();
                    u.Connect("8.8.8.8", 65530);
                    best = ((IPEndPoint)u.Client.LocalEndPoint).Address.ToString();
                    u.Close();
                }
                catch { best = "127.0.0.1"; }
            }
            return best;
        }

        static void EnsureFirewall()
        {
            try
            {
                Run(SysExe("netsh.exe"), "advfirewall firewall add rule name=\"Cohort HTTPS\" dir=in action=allow protocol=TCP localport=" + HttpsPort, 8000);
                Run(SysExe("netsh.exe"), "advfirewall firewall add rule name=\"Cohort HTTP\" dir=in action=allow protocol=TCP localport=" + HttpPort, 8000);
            }
            catch { }
        }

        static void EnsureCert()
        {
            string certFile = Path.Combine(runtime, "certs", "server.pem");
            string keyFile = Path.Combine(runtime, "certs", "server.key");
            if (File.Exists(certFile) && File.Exists(keyFile)) return;
            try { Directory.CreateDirectory(Path.Combine(runtime, "certs")); } catch { return; }

            string tool = Path.Combine(runtime, "tools", "make-cert.php");
            if (!File.Exists(tool) || !File.Exists(phpExe)) { Log("证书工具缺失，走 HTTP"); return; }
            ProcessStartInfo psi = new ProcessStartInfo();
            psi.FileName = phpExe;
            psi.Arguments = "\"" + tool + "\" \"" + certFile + "\" \"" + keyFile + "\"";
            psi.UseShellExecute = false;
            psi.CreateNoWindow = true;
            psi.EnvironmentVariables["OPENSSL_CONF"] = Path.Combine(runtime, "php", "extras", "ssl", "openssl.cnf");
            try
            {
                Process p = Process.Start(psi);
                p.WaitForExit(15000);
                Log(File.Exists(certFile) ? "已生成自签证书" : "证书生成失败，走 HTTP");
            }
            catch (Exception ex) { Log("证书异常：" + ex.Message); }
        }

        // ---------------- 子进程 ----------------
        static bool StartPhp()
        {
            if (!File.Exists(phpExe)) { Log("找不到 php.exe：" + phpExe); return false; }
            if (!File.Exists(Path.Combine(webRoot, "router.php"))) { Log("找不到 router.php：" + webRoot); return false; }

            string router = Path.Combine(webRoot, "router.php");
            int n = WorkerCount();
            for (int i = 0; i < n; i++)
            {
                int port = PhpBasePort + i;
                string args = "-S 127.0.0.1:" + port + " -t \"" + webRoot + "\" \"" + router + "\"";
                int pid = SpawnLogged(phpExe, args, webRoot, Path.Combine(runtime, "logs", "php-" + port + ".log"));
                if (pid > 0) pids.Add(pid);
            }
            WriteCaddyConfigBackup();
            Thread.Sleep(1500);
            Log("PHP 工作进程 " + n + " 个（" + PhpBasePort + "~" + (PhpBasePort + n - 1) + "）");
            return true;
        }

        static void WriteCaddyConfigBackup() { /* 兼容旧版本的占位，实际在 WriteCaddyfile */ }

        static void EnsureLmStudio()
        {
            try
            {
                string lms = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.UserProfile), ".lmstudio", "bin", "lms.exe");
                if (!File.Exists(lms)) { Log("没有 LM Studio，AI 用不了（可在控制台「AI 引擎」页看说明）"); return; }
                string st = Run(lms, "server status", 8000);
                if (st.IndexOf("running on port", StringComparison.OrdinalIgnoreCase) >= 0) { Log("AI 服务已在运行"); return; }
                int pid = SpawnLogged(lms, "server start --port 1234", root, Path.Combine(runtime, "logs", "lmstudio.log"));
                if (pid > 0) pids.Add(pid);
                Log("AI 服务已拉起（1234）");
            }
            catch (Exception ex) { Log("AI 服务启动失败：" + ex.Message); }
        }

        static void WriteCaddyfile()
        {
            StringBuilder sb = new StringBuilder();
            sb.AppendLine("{");
            sb.AppendLine("\tadmin off");
            sb.AppendLine("\tauto_https disable_redirects");
            sb.AppendLine("\tlog {");
            sb.AppendLine("\t\toutput file \"" + Path.Combine(runtime, "logs", "caddy.log").Replace("\\", "/") + "\" {");
            sb.AppendLine("\t\t\troll_size 5mb");
            sb.AppendLine("\t\t\troll_keep 3");
            sb.AppendLine("\t\t}");
            sb.AppendLine("\t\tlevel INFO");
            sb.AppendLine("\t}");
            sb.AppendLine("}");

            string[] ups = new string[WorkerCount()];
            for (int i = 0; i < ups.Length; i++) ups[i] = "127.0.0.1:" + (PhpBasePort + i);
            string proxy = string.Join(" ", ups);
            string assets = Path.Combine(root, "web", "public").Replace("\\", "/");

            sb.AppendLine();
            bool https = File.Exists(Path.Combine(runtime, "certs", "server.pem"))
                      && File.Exists(Path.Combine(runtime, "certs", "server.key"));
            if (https)
            {
                sb.AppendLine("https://:" + HttpsPort + " {");
                sb.AppendLine("\ttls \"" + Path.Combine(runtime, "certs", "server.pem").Replace("\\", "/") + "\" \""
                            + Path.Combine(runtime, "certs", "server.key").Replace("\\", "/") + "\"");
                sb.AppendLine("\tencode gzip zstd");
                sb.AppendLine("\thandle /assets/* {");
                sb.AppendLine("\t\troot * \"" + assets + "\"");
                sb.AppendLine("\t\tfile_server");
                sb.AppendLine("\t}");
                sb.AppendLine("\thandle {");
                sb.AppendLine("\t\treverse_proxy " + proxy + " {");
                sb.AppendLine("\t\t\tlb_policy round_robin");
                sb.AppendLine("\t\t}");
                sb.AppendLine("\t}");
                sb.AppendLine("}");
                sb.AppendLine();
            }
            sb.AppendLine("http://:" + HttpPort + " {");
            sb.AppendLine("\thandle /assets/* {");
            sb.AppendLine("\t\troot * \"" + assets + "\"");
            sb.AppendLine("\t\tfile_server");
            sb.AppendLine("\t}");
            sb.AppendLine("\thandle {");
            sb.AppendLine("\t\treverse_proxy " + proxy + " {");
            sb.AppendLine("\t\t\tlb_policy round_robin");
            sb.AppendLine("\t\t}");
            sb.AppendLine("\t}");
            sb.AppendLine("}");

            File.WriteAllText(Path.Combine(runtime, "Caddyfile"), sb.ToString(), new UTF8Encoding(false));
            Log("Caddyfile 已写入");
        }

        static void StartCaddy()
        {
            if (!File.Exists(caddyExe)) { Log("找不到 caddy.exe：" + caddyExe); return; }
            string args = "run --config \"" + Path.Combine(runtime, "Caddyfile") + "\" --adapter caddyfile";
            int pid = SpawnLogged(caddyExe, args, runtime, Path.Combine(runtime, "logs", "caddy-console.log"));
            if (pid > 0) pids.Add(pid);
            Log("Caddy 已启动（" + HttpsPort + " / " + HttpPort + "）");
        }

        static int SpawnHidden(string exe, string args, string workDir)
        {
            return SpawnLogged(exe, args, workDir, null);
        }

        /// <summary>直接起进程并把 stdout/stderr 落到日志（不走 cmd，PID 才是真正的子进程，停止时杀得干净）</summary>
        static int SpawnLogged(string exe, string args, string workDir, string logPath)
        {
            try
            {
                ProcessStartInfo psi = new ProcessStartInfo();
                psi.FileName = exe;
                psi.Arguments = args;
                psi.WorkingDirectory = workDir;
                psi.UseShellExecute = false;
                psi.CreateNoWindow = true;
                psi.WindowStyle = ProcessWindowStyle.Hidden;
                if (logPath != null)
                {
                    psi.RedirectStandardOutput = true;
                    psi.RedirectStandardError = true;
                }
                Process p = Process.Start(psi);
                if (p == null) return 0;
                kids.Add(p);
                if (logPath != null) Pump(p, logPath);
                return p.Id;
            }
            catch (Exception ex) { Log("启动失败 " + exe + "：" + ex.Message); return 0; }
        }

        static void Pump(Process p, string logPath)
        {
            try
            {
                string dir = Path.GetDirectoryName(logPath);
                if (!Directory.Exists(dir)) Directory.CreateDirectory(dir);
                StreamWriter w = new StreamWriter(logPath, true, Encoding.UTF8);
                w.AutoFlush = true;
                object gate = new object();
                Thread so = new Thread(delegate()
                {
                    try { while (true) { string l = p.StandardOutput.ReadLine(); if (l == null) break; lock (gate) { try { w.WriteLine(DateTime.Now.ToString("HH:mm:ss") + " " + l); } catch { } } } }
                    catch { }
                });
                so.IsBackground = true; so.Start();
                Thread se = new Thread(delegate()
                {
                    try { while (true) { string l = p.StandardError.ReadLine(); if (l == null) break; lock (gate) { try { w.WriteLine(DateTime.Now.ToString("HH:mm:ss") + " " + l); } catch { } } } }
                    catch { }
                });
                se.IsBackground = true; se.Start();
            }
            catch { }
        }

        static string Run(string exe, string args, int timeoutMs)
        {
            try
            {
                ProcessStartInfo psi = new ProcessStartInfo();
                psi.FileName = exe;
                psi.Arguments = args;
                psi.UseShellExecute = false;
                psi.CreateNoWindow = true;
                psi.RedirectStandardOutput = true;
                psi.RedirectStandardError = true;
                Process p = Process.Start(psi);
                if (p == null) return "";
                string o = p.StandardOutput.ReadToEnd() + p.StandardError.ReadToEnd();
                if (!p.WaitForExit(timeoutMs)) { try { p.Kill(); } catch { } }
                return o;
            }
            catch { return ""; }
        }

        // ---------------- 停止 ----------------
        static string StopFlag() { return Path.Combine(runtime, "stop.flag"); }

        /// <summary>没有窗口了，控制台点「停止本机服务」就是落一个标记文件，这里看着它收摊。</summary>
        static void WatchStopFlag()
        {
            while (true)
            {
                if (File.Exists(StopFlag()))
                {
                    Thread.Sleep(500);
                    Log("收到停止指令，正在关闭服务");
                    StopAll();
                    try { File.Delete(StopFlag()); } catch { }
                    return;
                }
                Thread.Sleep(1200);
            }
        }

        static string PidFile() { return Path.Combine(runtime, "pids.txt"); }

        static void SavePids()
        {
            try
            {
                StringBuilder sb = new StringBuilder();
                foreach (int p in pids) sb.AppendLine(p.ToString());
                File.WriteAllText(PidFile(), sb.ToString());
            }
            catch { }
        }

        static List<Process> kids = new List<Process>();

        static void StopAll()
        {
            // 先按句柄直接杀，最干脆；再兜底按 PID 名单
            foreach (Process p in kids.ToArray())
            {
                try { if (!p.HasExited) p.Kill(); } catch { }
            }
            kids.Clear();
            Thread.Sleep(400);

            List<int> list = new List<int>(pids);
            try
            {
                if (File.Exists(PidFile()))
                    foreach (string line in File.ReadAllLines(PidFile()))
                    {
                        int v;
                        if (int.TryParse(line.Trim(), out v)) list.Add(v);
                    }
            }
            catch { }

            foreach (int pid in list)
            {
                try
                {
                    ProcessStartInfo psi = new ProcessStartInfo(SysExe("taskkill.exe"), "/PID " + pid + " /T /F");
                    psi.UseShellExecute = false;
                    psi.CreateNoWindow = true;
                    Process.Start(psi);
                }
                catch { }
            }
            try { File.Delete(PidFile()); } catch { }
            Log("服务已停止");        }

        /// <summary>上一次没关干净的孤儿进程：按端口找，杀之</summary>
        static void KillStale()
        {
            for (int i = 0; i < WorkerCount(); i++) KillByPort(PhpBasePort + i);
            KillByPort(HttpPort);
            KillByPort(HttpsPort);
        }

        static void KillByPort(int port)
        {
            try
            {
                string o = Run(SysExe("netstat.exe"), "-ano -p tcp", 6000);
                foreach (string raw in o.Split('\n'))
                {
                    string line = raw.Trim();
                    if (line.IndexOf(":" + port + " ", StringComparison.Ordinal) < 0) continue;
                    if (line.IndexOf("LISTENING", StringComparison.OrdinalIgnoreCase) < 0) continue;
                    string[] cols = line.Split(new char[] { ' ' }, StringSplitOptions.RemoveEmptyEntries);
                    int pid;
                    if (cols.Length < 5) continue;
                    if (!int.TryParse(cols[cols.Length - 1], out pid)) continue;
                    if (pid == Process.GetCurrentProcess().Id) continue;
                    Process.Start(new ProcessStartInfo(SysExe("taskkill.exe"), "/PID " + pid + " /T /F") { UseShellExecute = false, CreateNoWindow = true });
                }
            }
            catch { }
        }
    }
}
