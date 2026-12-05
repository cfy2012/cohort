# Cohort 离线 AI 组件抓取
# 把官方 LM Studio 安装器 + 模型放进 pack\lms、pack\models，
# 之后跑 pack\build.ps1 就会把它们打进 Setup（Setup 里检测到就直接本地装，不再联网）。
#
# 用法（在 D:\Cohort 下）：
#   powershell -ExecutionPolicy Bypass -File tools\fetch-offline.ps1
#   powershell -ExecutionPolicy Bypass -File tools\fetch-offline.ps1 -Tiers lite,std
#
# 断点续传：中断了重跑同一条命令即可，已经完整的文件会跳过。

param(
    [string[]]$Tiers = @('lite'),
    [int]$Parts = 6
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$lmsDir = Join-Path $root 'pack\lms'
$mdlDir = Join-Path $root 'pack\models'
New-Item -ItemType Directory -Force -Path $lmsDir, $mdlDir | Out-Null

# 与 pack\Setup.cs 内置档位保持一致
$models = @{
    'lite' = @{ name = 'Qwen2.5-1.5B-Instruct-Q4_K_M.gguf'; url = 'https://hf-mirror.com/Qwen/Qwen2.5-1.5B-Instruct-GGUF/resolve/main/qwen2.5-1.5b-instruct-q4_k_m.gguf' }
    'std'  = @{ name = 'Qwen2.5-3B-Instruct-Q4_K_M.gguf';   url = 'https://hf-mirror.com/Qwen/Qwen2.5-3B-Instruct-GGUF/resolve/main/qwen2.5-3b-instruct-q4_k_m.gguf' }
    'pro'  = @{ name = 'Qwen2.5-7B-Instruct-Q4_K_M.gguf';   url = 'https://hf-mirror.com/Qwen/Qwen2.5-7B-Instruct-GGUF/resolve/main/qwen2.5-7b-instruct-q4_k_m.gguf' }
    'max'  = @{ name = 'Qwen2.5-14B-Instruct-Q4_K_M.gguf';  url = 'https://hf-mirror.com/Qwen/Qwen2.5-14B-Instruct-GGUF/resolve/main/qwen2.5-14b-instruct-q4_k_m.gguf' }
}

function Get-RemoteSize([string]$url) {
    $h = & curl.exe -sIL --max-time 30 $url 2>$null
    $len = ($h | Select-String -Pattern '^content-length:\s*(\d+)' -AllMatches |
            ForEach-Object { $_.Matches[-1].Groups[1].Value } | Select-Object -Last 1)
    if ($len) { return [long]$len }
    return 0
}

function Fetch-Multi([string]$url, [string]$dest, [int]$parts) {
    $total = Get-RemoteSize $url
    if ($total -le 0) { throw "取不到文件大小：$url" }
    if ((Test-Path $dest) -and (Get-Item $dest).Length -eq $total) { Write-Host ("已完整，跳过：" + (Split-Path $dest -Leaf)); return }
    if (Test-Path $dest) { Remove-Item $dest -Force -ErrorAction SilentlyContinue }

    $per = [math]::Ceiling($total / $parts)
    Write-Host ("下载 " + (Split-Path $dest -Leaf) + " · " + [math]::Round($total/1MB) + " MB · " + $parts + " 段（可断点续）")

    # 每段一个文件，断点在这里；上一轮下到哪就从哪继续
    $ranges = @()
    for ($i = 0; $i -lt $parts; $i++) {
        $from = [long]$i * $per
        $to = [math]::Min($from + $per - 1, $total - 1)
        if ($from -gt $to) { continue }
        $p = "$dest.part$i"
        if (-not (Test-Path $p)) { [IO.File]::WriteAllBytes($p, @()) }
        $ranges += ,@($p, $from, $to)
    }

    $round = 0
    while ($round -lt 40) {
        $round++
        $pending = $ranges | Where-Object { (Get-Item $_[0]).Length -lt ($_[2] - $_[1] + 1) }
        if (-not $pending) { break }

        $jobs = @()
        foreach ($r in $pending) {
            $p, $from, $to = $r
            $jobs += Start-ThreadJob -ScriptBlock {
                param($u, $p, $from, $to)
                $need = $to - $from + 1
                for ($k = 0; $k -lt 8; $k++) {
                    $have = (Get-Item $p).Length
                    if ($have -ge $need) { break }
                    $start = $from + $have
                    $tmp = "$p.t"
                    # 卡住 20 秒没速度就断，下一轮接着下
                    & curl.exe -sL --max-time 600 --speed-limit 3000 --speed-time 20 -r "$start-$to" -o $tmp $u 2>$null
                    if (Test-Path $tmp) {
                        $fs = [IO.File]::Open($p, 'Append')
                        try { $in = [IO.File]::OpenRead($tmp); $in.CopyTo($fs); $in.Dispose() } finally { $fs.Dispose() }
                        Remove-Item $tmp -Force -ErrorAction SilentlyContinue
                    }
                }
            } -ArgumentList $url, $p, $from, $to
        }
        $jobs | Wait-Job | Out-Null
        $jobs | Remove-Job -Force

        $got = ($ranges | ForEach-Object { (Get-Item $_[0]).Length } | Measure-Object -Sum).Sum
        Write-Host ("  进度 " + [math]::Round($got/1MB) + " / " + [math]::Round($total/1MB) + " MB")
    }

    $fs = [IO.File]::Create($dest)
    try {
        foreach ($r in $ranges) {
            $in = [IO.File]::OpenRead($r[0])
            try { $in.CopyTo($fs) } finally { $in.Dispose() }
        }
    } finally { $fs.Dispose() }

    $got = (Get-Item $dest).Length
    if ($got -ne $total) { throw ("大小不对：" + $got + " / " + $total + "，重跑一次会接着下") }
    foreach ($r in $ranges) { Remove-Item $r[0] -Force -ErrorAction SilentlyContinue }
    Write-Host ("完成：" + (Split-Path $dest -Leaf))
}

Write-Host '== LM Studio 官方安装器 =='
$lmsExe = Join-Path $lmsDir 'LM-Studio-Setup.exe'
Fetch-Multi 'https://lmstudio.ai/download/latest/win32/x64' $lmsExe $Parts

foreach ($t in $Tiers) {
    if (-not $models.ContainsKey($t)) { Write-Host "跳过未知档位：$t"; continue }
    Write-Host ("== 模型档位 " + $t + " ==")
    Fetch-Multi $models[$t].url (Join-Path $mdlDir $models[$t].name) $Parts
}

Write-Host ''
Write-Host '离线组件已就位，现在跑 pack\build.ps1 就会打出带安装器+模型的 Setup。'
Get-ChildItem $lmsDir, $mdlDir -File | Select-Object Name, @{n='MB'; e={[math]::Round($_.Length/1MB)}}
