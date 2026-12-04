<#
.SYNOPSIS
  Membuat folder htdocs siap upload ke InfinityFree dari kode yang sudah di-commit.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File deploy\infinityfree\buat-paket.ps1 -BuatAppKey -SertakanCek
#>
[CmdletBinding()]
param(
    [string]$Ref = 'HEAD',
    [switch]$BuatAppKey,
    [switch]$SertakanCek
)

$ErrorActionPreference = 'Stop'
$here = $PSScriptRoot
$repo = (Resolve-Path (Join-Path $here '..\..')).Path
$build = Join-Path $here 'build'
$source = Join-Path $build '_sumber'
$htdocs = Join-Path $build 'htdocs'
$laravel = Join-Path $htdocs 'laravel'
$templat = Join-Path $here 'templat'

function Step([string]$text) { Write-Host "`n== $text" -ForegroundColor Cyan }
function Fail([string]$text) { Write-Host "GAGAL: $text" -ForegroundColor Red; exit 1 }
function Run([string]$exe, [string[]]$arguments) {
    & $exe @arguments
    if ($LASTEXITCODE -ne 0) { Fail "$exe $($arguments -join ' ') berhenti dengan kode $LASTEXITCODE." }
}

foreach ($tool in 'git', 'php', 'composer', 'tar') {
    if (-not (Get-Command $tool -ErrorAction SilentlyContinue)) { Fail "Perintah '$tool' tidak ditemukan di PATH." }
}

Step "Memeriksa kode sumber ($Ref)"
$commit = (& git -C $repo rev-parse --short "$Ref^{commit}") 2>$null
if ($LASTEXITCODE -ne 0 -or -not $commit) { Fail "Ref '$Ref' tidak ditemukan." }
$dirty = & git -C $repo status --porcelain -- portal
if ($dirty) {
    Write-Host 'PERHATIAN: ada perubahan portal/ yang belum di-commit. Perubahan itu TIDAK ikut ke paket.' -ForegroundColor Yellow
}
Write-Host "Commit: $commit"

Step 'Menyiapkan folder build'
# Hanya hapus hasil paket sebelumnya; ekspor database di build\sql tetap disimpan.
foreach ($old in $htdocs, $source) { if (Test-Path $old) { Remove-Item $old -Recurse -Force } }
New-Item -ItemType Directory -Path $source, $laravel | Out-Null

# git archive hanya mengambil berkas yang di-commit, sehingga .env, log, dan vendor lokal tidak terbawa.
$tarFile = Join-Path $build 'sumber.tar'
Run 'git' @('-C', $repo, 'archive', '--format=tar', "--output=$tarFile", $Ref, 'portal')
Run 'tar' @('-xf', $tarFile, '-C', $source)
Remove-Item $tarFile
$portal = Join-Path $source 'portal'

Step 'Memasang dependensi produksi (tanpa paket dev)'
Push-Location $portal
try {
    Run 'composer' @('install', '--no-dev', '--optimize-autoloader', '--no-interaction', '--no-progress')
    Run 'php' @('artisan', 'package:discover', '--ansi')
} finally {
    Pop-Location
}

Step 'Menyusun htdocs'
$skip = @('public', 'tests', 'tools', 'phpunit.xml', 'README.md', 'server.php', '.env.example', '.env.testing.example', '.gitignore')
Get-ChildItem $portal -Force | Where-Object { $skip -notcontains $_.Name } | ForEach-Object {
    Copy-Item $_.FullName -Destination $laravel -Recurse -Force
}
Get-ChildItem (Join-Path $portal 'public') -Force | Where-Object { @('index.php', '.htaccess') -notcontains $_.Name } | ForEach-Object {
    Copy-Item $_.FullName -Destination $htdocs -Recurse -Force
}
Copy-Item (Join-Path $templat 'index.php') (Join-Path $htdocs 'index.php')
Copy-Item (Join-Path $templat 'htaccess-root') (Join-Path $htdocs '.htaccess')
Copy-Item (Join-Path $templat 'htaccess-laravel') (Join-Path $laravel '.htaccess')
if ($SertakanCek) { Copy-Item (Join-Path $templat 'cek-server.php') (Join-Path $htdocs 'cek-server.php') }
Remove-Item $source -Recurse -Force

Step 'Memeriksa batasan InfinityFree'
$files = Get-ChildItem $htdocs -Recurse -Force -File
$dirs = Get-ChildItem $htdocs -Recurse -Force -Directory
$inodes = $files.Count + $dirs.Count
$tooBigCode = $files | Where-Object { @('.php', '.js', '.html', '.htm') -contains $_.Extension.ToLower() -and $_.Length -gt 1MB }
$tooBig = $files | Where-Object { $_.Length -gt 10MB }
$envFiles = $files | Where-Object { $_.Name -eq '.env' }
$problems = 0
if ($tooBigCode) { $problems++; Write-Host 'Berkas PHP/JS/HTML melebihi 1 MB (akan dihapus otomatis oleh InfinityFree):' -ForegroundColor Red; $tooBigCode | ForEach-Object { "  $($_.FullName)" } }
if ($tooBig) { $problems++; Write-Host 'Berkas melebihi 10 MB:' -ForegroundColor Red; $tooBig | ForEach-Object { "  $($_.FullName)" } }
if ($envFiles) { $problems++; Write-Host 'Berkas .env ikut terbawa. Hapus sebelum upload.' -ForegroundColor Red }
if ($inodes -gt 30000) { $problems++; Write-Host "Jumlah berkas+folder $inodes melebihi batas 30.000." -ForegroundColor Red }
elseif ($inodes -gt 25000) { Write-Host "PERHATIAN: jumlah berkas+folder $inodes mendekati batas 30.000." -ForegroundColor Yellow }
$sizeMb = [math]::Round((($files | Measure-Object Length -Sum).Sum / 1MB), 1)
Write-Host "Berkas: $($files.Count), folder: $($dirs.Count), total inode: $inodes, ukuran: $sizeMb MB"
if ($problems -gt 0) { Fail 'Paket tidak memenuhi batasan InfinityFree.' }

Step 'Selesai'
Write-Host "Paket siap di: $htdocs" -ForegroundColor Green
Write-Host 'Upload SELURUH ISI folder itu (bukan foldernya) ke folder htdocs di InfinityFree.'
Write-Host 'Folder laravel/.env TIDAK ada di paket. Buat dari deploy\infinityfree\env-infinityfree.example.'
if ($SertakanCek) { Write-Host 'cek-server.php ikut di paket. Hapus dari server setelah pemeriksaan OK.' -ForegroundColor Yellow }
if ($BuatAppKey) {
    $bytes = New-Object byte[] 32
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    Write-Host "`nAPP_KEY untuk server (isi sekali saat deploy pertama, simpan di tempat aman, jangan diganti saat update):"
    Write-Host ('base64:' + [Convert]::ToBase64String($bytes)) -ForegroundColor Yellow
}
