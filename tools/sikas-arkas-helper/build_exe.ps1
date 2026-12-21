$ErrorActionPreference = 'Stop'

$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$RepoRoot = Resolve-Path (Join-Path $ScriptDir '..\..')
$PyInstaller = Join-Path $ScriptDir '.venv\Scripts\pyinstaller.exe'
$DistExe = Join-Path $ScriptDir 'dist\SIKAS-ARKAS-Helper.exe'
$TargetDir = Join-Path $RepoRoot 'storage\app\arkas_helper'
$TargetProfilesDir = Join-Path $TargetDir 'profiles'

if (-not (Test-Path -LiteralPath $PyInstaller)) {
    throw "PyInstaller tidak ditemukan di $PyInstaller. Pasang dependensi di .venv terlebih dahulu."
}

Push-Location $ScriptDir
try {
    $IconArg = @()
    $IconPath = Join-Path $ScriptDir 'assets\sikas.ico'
    if (Test-Path -LiteralPath $IconPath) {
        $IconArg = @('--icon', 'assets\sikas.ico')
    }

    Write-Host '=== Memulai build SIKAS-ARKAS-Helper.exe ===' -ForegroundColor Cyan
    & $PyInstaller `
        --noconfirm `
        --clean `
        --onefile `
        --windowed `
        --name SIKAS-ARKAS-Helper `
        @IconArg `
        --add-data "profiles;profiles" `
        --add-data "assets;assets" `
        --collect-all customtkinter `
        --hidden-import uiautomation `
        --hidden-import comtypes `
        --hidden-import pyperclip `
        main.py

    if ($LASTEXITCODE -ne 0) {
        throw "Build PyInstaller gagal (exit code $LASTEXITCODE)."
    }

    if (-not (Test-Path -LiteralPath $DistExe)) {
        throw "File output tidak ditemukan di $DistExe."
    }

    New-Item -ItemType Directory -Force -Path $TargetDir | Out-Null
    New-Item -ItemType Directory -Force -Path $TargetProfilesDir | Out-Null

    Copy-Item -LiteralPath $DistExe -Destination (Join-Path $TargetDir 'SIKAS-ARKAS-Helper.exe') -Force
    Copy-Item -LiteralPath (Join-Path $ScriptDir 'profiles\arkas-4.3.3.json') -Destination (Join-Path $TargetProfilesDir 'arkas-4.3.3.json') -Force

    $info = Get-Item -LiteralPath (Join-Path $TargetDir 'SIKAS-ARKAS-Helper.exe')
    $sizeMb = [math]::Round($info.Length / 1MB, 2)
    Write-Host "=== Build selesai! ===" -ForegroundColor Green
    Write-Host "Binary : $($info.FullName) ($sizeMb MB)" -ForegroundColor Green
    Write-Host "Profil : $(Join-Path $TargetProfilesDir 'arkas-4.3.3.json')" -ForegroundColor Green
} finally {
    Pop-Location
}
