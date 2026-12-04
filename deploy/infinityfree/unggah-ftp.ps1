<#
.SYNOPSIS
    Unggah berkas portal yang berubah ke InfinityFree lewat FTP.
.DESCRIPTION
    Berkas di portal\public\... dikirim ke htdocs/..., berkas lain ke htdocs/laravel/....
    Kata sandi diketik saat diminta, tidak disimpan, dan tidak muncul di layar.
.EXAMPLE
    powershell -ExecutionPolicy Bypass -File deploy\infinityfree\unggah-ftp.ps1 -Berkas routes\web.php, public\admin\admin.css
#>
param(
    [Parameter(Mandatory = $true)][string[]]$Berkas,
    [string]$User = 'if0_43607904',
    [string]$HostFtp = 'ftpupload.net'
)

$ErrorActionPreference = 'Stop'
$portal = Join-Path (Split-Path (Split-Path $PSScriptRoot -Parent) -Parent) 'portal'

$daftar = foreach ($rel in $Berkas) {
    $rel = $rel.Replace('/', '\').TrimStart('\')
    $lokal = Join-Path $portal $rel
    if (-not (Test-Path $lokal -PathType Leaf)) { throw "Berkas tidak ditemukan: portal\$rel" }
    $tujuan = if ($rel -like 'public\*') { 'htdocs/' + $rel.Substring(7) } else { 'htdocs/laravel/' + $rel }
    [pscustomobject]@{ Lokal = $lokal; Tujuan = $tujuan.Replace('\', '/') }
}

$aman = Read-Host "Kata sandi akun hosting $User" -AsSecureString
$sandi = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($aman))

$gagal = 0
foreach ($item in $daftar) {
    Write-Host "Mengunggah $($item.Tujuan) ..." -NoNewline
    # Kredensial dikirim lewat stdin agar tidak terlihat di daftar proses.
    "user = `"${User}:$sandi`"" | curl.exe --silent --show-error --ftp-create-dirs --config - `
        -T $item.Lokal "ftp://$HostFtp/$($item.Tujuan)"
    if ($LASTEXITCODE -eq 0) { Write-Host ' OK' -ForegroundColor Green }
    else { Write-Host ' GAGAL' -ForegroundColor Red; $gagal++ }
}
$sandi = $null

if ($gagal -gt 0) {
    Write-Host "$gagal berkas gagal. Jika pesan 530, periksa kata sandi atau status FTP di status.infinityfree.com." -ForegroundColor Red
    exit 1
}
Write-Host 'Semua berkas terunggah.' -ForegroundColor Green
