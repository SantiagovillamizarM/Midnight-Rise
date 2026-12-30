# Arma public/descargas/MidnightRise.apk. Uso: powershell -File android/construir.ps1
# Baja una vez las herramientas de Google (Java aparte: hace falta un JDK 17 o más nuevo) a %LOCALAPPDATA%\MidnightRise-herramientas.
# La firma está FUERA del proyecto, en %USERPROFILE%\MidnightRise-firma. Guarda una copia: sin ella no se puede actualizar la app.
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$aqui = $PSScriptRoot
$h = if ($env:MR_HERRAMIENTAS) { $env:MR_HERRAMIENTAS } else { "$env:LOCALAPPDATA\MidnightRise-herramientas" }
if (-not $env:JAVA_HOME) { $env:JAVA_HOME = (Get-ChildItem 'C:\Program Files\Eclipse Adoptium' -Directory | Sort-Object Name | Select-Object -Last 1).FullName }
$env:ANDROID_HOME = "$h\android\sdk"
$env:GRADLE_USER_HOME = "$h\gradle\casa"
$gradle = "$h\gradle\gradle-9.9.4\bin\gradle.bat"
if (-not (Test-Path $gradle)) {
    New-Item -ItemType Directory -Force "$h\gradle" | Out-Null
    curl.exe -sL -o "$h\gradle\g.zip" https://services.gradle.org/distributions/gradle-9.9.4-bin.zip
    if ((Get-FileHash "$h\gradle\g.zip").Hash -ne 'B2E9488498A2495D12F499D55C9A16FC48B1961EF051D384E13276E333DE9F9B') { throw 'Gradle no bajó bien.' }
    Expand-Archive "$h\gradle\g.zip" "$h\gradle" -Force
}
if (-not (Test-Path "$env:ANDROID_HOME\platforms\android-36")) {
    New-Item -ItemType Directory -Force "$env:ANDROID_HOME\cmdline-tools" | Out-Null
    if (-not (Test-Path "$env:ANDROID_HOME\cmdline-tools\latest")) {
        curl.exe -sL -o "$h\android\ct.zip" https://dl.google.com/android/repository/commandlinetools-win-17093898_latest.zip
        Expand-Archive "$h\android\ct.zip" "$h\android" -Force
        Move-Item "$h\android\cmdline-tools" "$env:ANDROID_HOME\cmdline-tools\latest"
    }
    & "$env:ANDROID_HOME\cmdline-tools\latest\bin\sdkmanager.bat" --licenses # Google pide aceptarlas
    & "$env:ANDROID_HOME\cmdline-tools\latest\bin\android.exe" "--sdk=$env:ANDROID_HOME" sdk install platforms/android-36 build-tools/36.0.0
}

$firma = "$env:USERPROFILE\MidnightRise-firma"
if (-not (Test-Path "$firma\midnightrise.jks")) {
    New-Item -ItemType Directory -Force $firma | Out-Null
    $b = New-Object byte[] 24
    [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b)
    $clave = -join ($b | ForEach-Object { $_.ToString('x2') })
    [IO.File]::WriteAllText("$firma\firma.properties", "clave=$clave`n")
    $ErrorActionPreference = 'Continue' # keytool cuenta lo que hace por la salida de errores
    & "$env:JAVA_HOME\bin\keytool.exe" -genkeypair -keystore "$firma\midnightrise.jks" -alias midnightrise -keyalg RSA -keysize 4096 -validity 20000 -storepass $clave -keypass $clave -dname 'CN=Midnight Rise'
    $ErrorActionPreference = 'Stop'
    if (-not (Test-Path "$firma\midnightrise.jks")) { throw 'No se pudo crear la firma.' }
    [IO.File]::WriteAllText("$firma\LEEME.txt", "Esta es la firma de Midnight Rise para Android.`r`n`r`nGuarda una copia de esta carpeta en otro lugar (una USB, por ejemplo) y no se la pases a nadie.`r`nSin ella no se puede publicar una actualizacion: la gente tendria que desinstalar la app.`r`n")
}
$env:MR_FIRMA = "$firma\firma.properties"
& $gradle -p $aqui --console=plain -q :app:assembleRelease
if ($LASTEXITCODE) { exit $LASTEXITCODE }
$apk = "$aqui\app\build\outputs\apk\release\app-release.apk"
& "$env:JAVA_HOME\bin\java.exe" -jar "$env:ANDROID_HOME\build-tools\36.0.0\lib\apksigner.jar" verify --print-certs $apk | Select-String 'SHA-256'
if ($LASTEXITCODE) { exit $LASTEXITCODE }
Copy-Item $apk "$aqui\..\public\descargas\MidnightRise.apk" -Force
Get-Item "$aqui\..\public\descargas\MidnightRise.apk" | Select-Object Name, Length
