# 打包 Cohort 安装器
# 用法：在 D:\Cohort 下执行  powershell -ExecutionPolicy Bypass -File pack\build.ps1
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$csc = 'C:\Windows\Microsoft.NET\Framework64\v4.0.30319\csc.exe'
$stage = Join-Path $root 'pack\stage'
$payload = Join-Path $root 'pack\payload.zip'

if (Test-Path $stage) { Remove-Item $stage -Recurse -Force }
New-Item -ItemType Directory -Force -Path $stage, "$stage\runtime" | Out-Null

Write-Host '收集程序文件…'
Copy-Item web        "$stage\web"        -Recurse
Copy-Item experiments "$stage\experiments" -Recurse
Copy-Item runtime\php   "$stage\runtime\php"   -Recurse
Copy-Item runtime\caddy "$stage\runtime\caddy" -Recurse
Copy-Item runtime\tools "$stage\runtime\tools" -Recurse
Copy-Item runtime\asr "$stage\runtime\asr" -Recurse
foreach ($f in @('README.md','LICENSE','使用说明.md')) {
  if (Test-Path $f) { Copy-Item $f "$stage\$f" }
}

# 离线包：LM Studio 官方安装器 + 预置模型（存在才打，方便按需出轻量包）
$extras = 0
if (Test-Path pack\lms) {
  $ok = Get-ChildItem pack\lms -File -Recurse | Where-Object { $_.Length -gt 20MB -and $_.Extension -eq '.exe' }
  if ($ok) { Copy-Item pack\lms "$stage\lms" -Recurse; $extras += ($ok | Measure-Object Length -Sum).Sum }
  else { Write-Host '跳过 pack\lms：没有 >20MB 的安装器（还在下载/没抓）' }
}
if (Test-Path pack\models) {
  $ok = Get-ChildItem pack\models -File -Filter *.gguf | Where-Object { $_.Length -gt 20MB }
  if ($ok) { Copy-Item pack\models "$stage\models" -Recurse; $extras += ($ok | Measure-Object Length -Sum).Sum }
  else { Write-Host '跳过 pack\models：没有 >20MB 的模型（还在下载/没抓）' }
}
if ($extras -gt 0) { Write-Host ('离线 AI 组件：' + [math]::Round($extras/1MB) + ' MB（安装包会明显变大）') }

if (Test-Path dist\Cohort.exe) {
  Copy-Item dist\Cohort.exe "$stage\Cohort.exe"
} else {
  Write-Host '编译启动器…'
  & $csc /nologo /target:winexe /out:dist\Cohort.exe /r:System.Windows.Forms.dll /r:System.Drawing.dll /r:System.Management.dll launcher\Launcher.cs
  Copy-Item dist\Cohort.exe "$stage\Cohort.exe"
}

Write-Host '压缩载荷（带上模型会很大，慢慢等）…'
if (Test-Path $payload) { Remove-Item $payload -Force }
Add-Type -AssemblyName System.IO.Compression.FileSystem
# 不用 Compress-Archive：它在 >2GB 上容易炸，ZipFile 走 zip64，流式写
[System.IO.Compression.ZipFile]::CreateFromDirectory($stage, $payload, [System.IO.Compression.CompressionLevel]::Fastest, $false)
Write-Host ('载荷大小：' + [math]::Round((Get-Item $payload).Length/1MB) + ' MB')

Write-Host '编译安装器…'
$out = 'dist\Cohort-Setup-1.1.13.exe'
& $csc /nologo /target:winexe /out:$out /r:System.Windows.Forms.dll /r:System.Drawing.dll /r:System.IO.Compression.dll /r:System.IO.Compression.FileSystem.dll "/resource:$payload,payload" pack\Setup.cs
if ($LASTEXITCODE -ne 0) { throw 'csc 编译安装器失败' }

Write-Host '编译学生端…'
$stu = 'dist\CohortStudent-1.1.13.exe'
& $csc /nologo /target:winexe /out:$stu /r:System.dll /r:System.Windows.Forms.dll /r:System.Drawing.dll /optimize student\StudentClient.cs
if ($LASTEXITCODE -ne 0) { throw 'csc 编译学生端失败' }

Write-Host ('完成：' + (Resolve-Path $out).Path)
Write-Host ('完成：' + (Resolve-Path $stu).Path)
Write-Host ''
Write-Host '发版这一步四个产物一起传（少一个都别发）：'
Write-Host '  python tools\release.py --tag v1.1.13 --name "Cohort 1.1.13" --notes pack\notes-1.1.13.md `'
Write-Host '    --asset dist\Cohort-Setup-1.1.13.exe --asset dist\CohortStudent-1.1.13.exe `'
Write-Host '    --asset dist\apk\Cohort-teacher-1.1.4.apk --asset dist\apk\Cohort-student-1.1.4.apk'
