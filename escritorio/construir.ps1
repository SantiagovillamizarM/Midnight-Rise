# Arma public/descargas/MidnightRise.exe con el compilador que ya trae Windows. Uso: powershell -File escritorio/construir.ps1
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$version = '1.0.4443.33' # WebView2 de Microsoft (nuget.org)
$aqui = $PSScriptRoot
$piezas = "$aqui\piezas"
if (-not (Test-Path "$piezas\lib")) {
    [Net.ServicePointManager]::SecurityProtocol = 'Tls12'
    New-Item -ItemType Directory -Force $piezas | Out-Null
    Invoke-WebRequest "https://api.nuget.org/v3-flatcontainer/microsoft.web.webview2/$version/microsoft.web.webview2.$version.nupkg" -OutFile "$piezas\p.zip" -UseBasicParsing
    Expand-Archive "$piezas\p.zip" $piezas -Force
}
$net = "$piezas\lib\net462"
$salida = "$aqui\..\public\descargas"
New-Item -ItemType Directory -Force $salida | Out-Null
& "$env:WINDIR\Microsoft.NET\Framework64\v4.0.30319\csc.exe" /nologo /codepage:65001 /target:winexe /platform:x64 /optimize+ `
    "/out:$salida\MidnightRise.exe" "/win32icon:$aqui\icono.ico" "/win32manifest:$aqui\app.manifest" `
    "/r:$net\Microsoft.Web.WebView2.Core.dll" "/r:$net\Microsoft.Web.WebView2.WinForms.dll" `
    "/res:$net\Microsoft.Web.WebView2.Core.dll,Microsoft.Web.WebView2.Core.dll" "/res:$net\Microsoft.Web.WebView2.WinForms.dll,Microsoft.Web.WebView2.WinForms.dll" `
    "/res:$piezas\runtimes\win-x64\native\WebView2Loader.dll,WebView2Loader.dll" "/res:$aqui\icono.ico,icono.ico" "$aqui\MidnightRise.cs"
if ($LASTEXITCODE) { exit $LASTEXITCODE }
# La misma, pero para probar con la app de este computador (http://localhost:8000)
# (si está abierta, Windows no deja reemplazarla pero sí cambiarle el nombre)
Remove-Item "$aqui\vieja-*.exe" -ErrorAction SilentlyContinue
if (Test-Path "$aqui\MidnightRise-dev.exe") { Rename-Item "$aqui\MidnightRise-dev.exe" "vieja-$(Get-Random).exe" }
Copy-Item "$salida\MidnightRise.exe" "$aqui\MidnightRise-dev.exe" -Force
Get-Item "$salida\MidnightRise.exe" | Select-Object Name, Length
