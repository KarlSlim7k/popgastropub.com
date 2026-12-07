<#
  POP Perote - Prepara la PC de oficina (Windows 10/11). Se ejecuta una sola vez.

  Crea el acceso "POP Oficina" en el Escritorio y en Inicio de Windows. Abre Microsoft Edge:
    - en una ventana de app (sin barra de direcciones) directo en /oficina;
    - con --kiosk-printing: las comandas y tickets salen a la impresora predeterminada sin diálogo;
    - con un perfil propio (--user-data-dir). Así funciona aunque haya otro Edge abierto (si no,
      Edge reutiliza el proceso abierto e ignora --kiosk-printing) y conserva la sesión iniciada.

  No usa --kiosk (pantalla completa) porque Edge lo abre en InPrivate y borra la sesión al cerrar.

  Uso (PowerShell, sin permisos de administrador):
    powershell -ExecutionPolicy Bypass -File .\instalar-oficina-pop.ps1
#>
param(
    [string]$Url = "https://popgastropub.com/oficina",
    [string]$Impresora = "POS-5890U"
)

$ErrorActionPreference = "Stop"

$edge = @(
    "${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe",
    "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe",
    "$env:LOCALAPPDATA\Microsoft\Edge\Application\msedge.exe"
) | Where-Object { Test-Path $_ } | Select-Object -First 1

if (-not $edge) {
    throw "No se encontró Microsoft Edge en esta PC."
}

$perfil = Join-Path $env:LOCALAPPDATA "POP-Oficina\Edge"
New-Item -ItemType Directory -Force -Path $perfil | Out-Null

$argumentos = @(
    "--user-data-dir=`"$perfil`"",
    "--kiosk-printing",
    "--app=$Url",
    "--no-first-run",
    "--no-default-browser-check",
    "--start-maximized"
) -join " "

$shell = New-Object -ComObject WScript.Shell
$destinos = @(
    (Join-Path ([Environment]::GetFolderPath("Desktop")) "POP Oficina.lnk"),
    (Join-Path ([Environment]::GetFolderPath("Startup")) "POP Oficina.lnk")
)
foreach ($ruta in $destinos) {
    $acceso = $shell.CreateShortcut($ruta)
    $acceso.TargetPath = $edge
    $acceso.Arguments = $argumentos
    $acceso.WorkingDirectory = Split-Path $edge
    $acceso.IconLocation = "$edge,0"
    $acceso.Description = "POP Perote - Oficina (impresión directa de comandas)"
    $acceso.Save()
    Write-Host "Acceso creado: $ruta"
}

# La impresión silenciosa usa la impresora predeterminada: que Windows no la cambie sola.
$claveWindows = "HKCU:\Software\Microsoft\Windows NT\CurrentVersion\Windows"
Set-ItemProperty -Path $claveWindows -Name "LegacyDefaultPrinterMode" -Value 1 -Type DWord

$pos = Get-CimInstance -ClassName Win32_Printer | Where-Object { $_.Name -like "*$Impresora*" } | Select-Object -First 1
if ($pos) {
    Invoke-CimMethod -InputObject $pos -MethodName SetDefaultPrinter | Out-Null
    Write-Host "Impresora predeterminada: $($pos.Name)"
} else {
    Write-Warning "No se encontró la impresora '$Impresora'. Conéctala, instala su driver y vuelve a ejecutar este script."
}

Write-Host ""
Write-Host "Listo. Abre 'POP Oficina' del Escritorio, inicia sesión una vez con 'Mantener sesión en este equipo'"
Write-Host "y deja que Edge guarde la contraseña. Desde entonces se abre solo al encender la PC."
