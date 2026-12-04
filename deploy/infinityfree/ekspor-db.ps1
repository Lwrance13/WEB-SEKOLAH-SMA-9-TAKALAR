<#
.SYNOPSIS
  Mengekspor database MySQL lokal menjadi berkas .sql yang dapat diimpor lewat phpMyAdmin InfinityFree.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File deploy\infinityfree\ekspor-db.ps1 -Database sman9takalar_deploy -User sman9_dev
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$Database,
    [Parameter(Mandatory = $true)][string]$User,
    [string]$DbHost = '127.0.0.1',
    [int]$Port = 3306
)

$ErrorActionPreference = 'Stop'
if ($Database -match 'test') { Write-Host 'GAGAL: jangan mengekspor database pengujian ke server.' -ForegroundColor Red; exit 1 }

$dump = Get-Command mysqldump -ErrorAction SilentlyContinue
$dumpPath = if ($dump) { $dump.Source } else { 'C:\xampp\mysql\bin\mysqldump.exe' }
if (-not (Test-Path $dumpPath)) { Write-Host 'GAGAL: mysqldump tidak ditemukan (XAMPP: C:\xampp\mysql\bin).' -ForegroundColor Red; exit 1 }

$outDir = Join-Path $PSScriptRoot 'build\sql'
New-Item -ItemType Directory -Force -Path $outDir | Out-Null
$outFile = Join-Path $outDir ("{0}-{1}.sql" -f $Database, (Get-Date -Format 'yyyyMMdd-HHmm'))

$auth = @("--user=$User")
if (-not $env:MYSQL_PWD) {
    Write-Host "Masukkan sandi MySQL untuk $User saat diminta."
    $auth += '--password'
}
# Tanpa LOCK TABLES dan tablespace: akun MySQL hosting bersama biasanya tidak punya hak itu.
& $dumpPath "--host=$DbHost" "--port=$Port" @auth `
    '--single-transaction' '--skip-add-locks' '--no-tablespaces' '--skip-comments' `
    '--add-drop-table' '--hex-blob' '--default-character-set=utf8mb4' `
    "--result-file=$outFile" $Database
if ($LASTEXITCODE -ne 0) {
    if (Test-Path $outFile) { Remove-Item $outFile }
    Write-Host 'GAGAL: ekspor database berhenti dengan error.' -ForegroundColor Red
    exit 1
}

# MariaDB menulis sandbox mode di baris pertama; MySQL 8 di InfinityFree menolaknya.
$lines = [System.IO.File]::ReadAllLines($outFile)
if ($lines.Count -gt 0 -and $lines[0] -like '/*!999999*\- enable the sandbox mode*') {
    [System.IO.File]::WriteAllLines($outFile, $lines[1..($lines.Count - 1)], (New-Object System.Text.UTF8Encoding $false))
}

$sizeKb = [math]::Round((Get-Item $outFile).Length / 1KB, 1)
Write-Host "Selesai: $outFile ($sizeKb KB)" -ForegroundColor Green
Write-Host 'Berkas ini berisi data dan hash sandi. Jangan di-commit dan jangan dibagikan.' -ForegroundColor Yellow
