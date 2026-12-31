# Compila la APK firmada de RepaPOS SIN Gradle y SIN internet, solo con las herramientas del SDK de Android
# (aapt2, javac, d8, zipalign, apksigner). Al final la copia a la web:
#   frontend/public/descargas/RepaPOS.apk  y  frontend/dist/frontend/browser/descargas/RepaPOS.apk
#
# Uso:  powershell -ExecutionPolicy Bypass -File app-android\compilar.ps1
# Rutas (cámbialas con variables de entorno si están en otro lado):
#   JAVA_HOME     JDK 17 o 21       (por omisión C:\androidtools\jdk17 o, si no está, el más nuevo de %USERPROFILE%\.jdks)
#   ANDROID_HOME  SDK de Android    (por omisión C:\androidtools\sdk o el de Android Studio; necesita platforms\android-35 y build-tools\34.0.0;
#                                    con JDK 21 también build-tools\35 o más nuevo)
$ErrorActionPreference = 'Stop'

$aqui = $PSScriptRoot
$jdk = if ($env:JAVA_HOME) { $env:JAVA_HOME } else { 'C:\androidtools\jdk17' }
if (-not (Test-Path (Join-Path $jdk 'bin\javac.exe'))) {
    $otro = Get-ChildItem (Join-Path $env:USERPROFILE '.jdks') -Directory -ErrorAction SilentlyContinue |
        Where-Object { Test-Path (Join-Path $_.FullName 'bin\javac.exe') } | Sort-Object Name | Select-Object -Last 1
    if ($otro) { $jdk = $otro.FullName }
}
$sdk = if ($env:ANDROID_HOME) { $env:ANDROID_HOME } else { 'C:\androidtools\sdk' }
if (-not (Test-Path $sdk)) { $sdk = Join-Path $env:LOCALAPPDATA 'Android\Sdk' }
$bt = Join-Path $sdk 'build-tools\34.0.0'
# El d8 más nuevo que haya: el de la 34 falla con lo que compila un JDK 21
$d8 = Get-ChildItem (Join-Path $sdk 'build-tools') -Directory -ErrorAction SilentlyContinue | Where-Object { $_.Name -match '^\d+(\.\d+)+$' } |
    Sort-Object { [version]$_.Name } | ForEach-Object { Join-Path $_.FullName 'lib\d8.jar' } | Where-Object { Test-Path $_ } | Select-Object -Last 1
$androidJar = Join-Path $sdk 'platforms\android-35\android.jar'
$java = Join-Path $jdk 'bin\java.exe'
$javac = Join-Path $jdk 'bin\javac.exe'
foreach ($p in @($java, $javac, (Join-Path $bt 'aapt2.exe'), $androidJar)) {
    if (-not (Test-Path $p)) { throw "No se encontró $p (revisa JAVA_HOME / ANDROID_HOME, ver LEEME.md)" }
}

# Versión: se toma de app/build.gradle para que Gradle y este script digan lo mismo
$gradle = Get-Content (Join-Path $aqui 'app\build.gradle') -Raw
$versionCode = [regex]::Match($gradle, 'versionCode\s+(\d+)').Groups[1].Value
$versionName = [regex]::Match($gradle, "versionName\s+'([^']+)'").Groups[1].Value
$paquete = 'tech.repapos.app'
Write-Host "RepaPOS $versionName (código $versionCode)"

$main = Join-Path $aqui 'app\src\main'
$obra = Join-Path $aqui 'build\manual'
if (Test-Path $obra) { Remove-Item $obra -Recurse -Force }
New-Item -ItemType Directory -Force "$obra\gen", "$obra\clases", "$obra\dex" | Out-Null

function Invoke-Paso($nombre, [scriptblock]$accion) {
    Write-Host "- $nombre"
    & $accion
    if ($LASTEXITCODE -ne 0) { throw "Falló: $nombre" }
}

# 1. Manifest con el nombre del paquete (Gradle lo pone solo; aquí se hace a mano)
$manifest = (Get-Content "$main\AndroidManifest.xml" -Raw) `
    -replace '<manifest xmlns:android="http://schemas.android.com/apk/res/android">', "<manifest xmlns:android=`"http://schemas.android.com/apk/res/android`" package=`"$paquete`">" `
    -replace '\$\{applicationId\}', $paquete
[IO.File]::WriteAllText("$obra\AndroidManifest.xml", $manifest, (New-Object Text.UTF8Encoding $false))

# 2. Recursos (íconos, tema, textos)
Invoke-Paso 'Recursos' { & "$bt\aapt2.exe" compile --dir "$main\res" -o "$obra\res.zip" }
Invoke-Paso 'Empaquetar' {
    & "$bt\aapt2.exe" link -o "$obra\base.apk" -I $androidJar --manifest "$obra\AndroidManifest.xml" `
        --min-sdk-version 24 --target-sdk-version 35 --version-code $versionCode --version-name $versionName `
        --java "$obra\gen" --auto-add-overlay "$obra\res.zip"
}

# Librerías (.jar) que van dentro de la APK: ZXing, para leer códigos de barras y QR
$libs = @(Get-ChildItem (Join-Path $aqui 'app\libs') -Filter *.jar | ForEach-Object FullName)
$cp = (@($androidJar) + $libs) -join ';'

# 3. Código Java -> .class -> classes.dex
$fuentes = @(Get-ChildItem "$main\java", "$obra\gen" -Recurse -Filter *.java | ForEach-Object FullName)
Invoke-Paso 'Compilar Java' { & $javac -nowarn -encoding UTF-8 -source 17 -target 17 -classpath $cp -d "$obra\clases" @fuentes }
$clases = @(Get-ChildItem "$obra\clases" -Recurse -Filter *.class | ForEach-Object FullName)
Invoke-Paso 'Convertir a DEX' { & $java -cp $d8 com.android.tools.r8.D8 --release --min-api 24 --lib $androidJar --output "$obra\dex" @clases @libs }

# 4. Meter classes.dex en la APK, alinear y firmar
Push-Location "$obra\dex"
try { Invoke-Paso 'Agregar código' { & "$bt\aapt.exe" add "$obra\base.apk" classes.dex | Out-Null } } finally { Pop-Location }
Invoke-Paso 'Alinear' { & "$bt\zipalign.exe" -p -f 4 "$obra\base.apk" "$obra\alineada.apk" }

$salida = Join-Path $aqui 'build\RepaPOS.apk'
$props = Join-Path $aqui 'firma\firma.properties'
if (Test-Path $props) {
    $f = @{}
    Get-Content $props | Where-Object { $_ -match '^\s*([^#=]+)=(.*)$' } | ForEach-Object { $f[$matches[1].Trim()] = $matches[2].Trim() }
    $env:REPAPOS_CLAVE = $f['clave']
    $ks = Join-Path $aqui $f['archivo']
    $alias = $f['alias']
    $tipoFirma = 'release (llave de firma\repapos.jks)'
} else {
    # Sin la llave de RepaPOS se firma con la de depuración de Android (no sirve para actualizar una APK release ya instalada)
    $ks = Join-Path $env:USERPROFILE '.android\debug.keystore'
    if (-not (Test-Path $ks)) {
        New-Item -ItemType Directory -Force (Split-Path $ks) | Out-Null
        & "$jdk\bin\keytool.exe" -genkeypair -keystore $ks -alias androiddebugkey -storepass android -keypass android -keyalg RSA -validity 10000 -dname 'CN=Android Debug,O=Android,C=US' | Out-Null
    }
    $env:REPAPOS_CLAVE = 'android'
    $alias = 'androiddebugkey'
    $tipoFirma = 'DEPURACIÓN (no se encontró firma\firma.properties)'
}
try {
    Invoke-Paso "Firmar: $tipoFirma" {
        & $java -jar "$bt\lib\apksigner.jar" sign --ks $ks --ks-key-alias $alias --ks-pass env:REPAPOS_CLAVE --key-pass env:REPAPOS_CLAVE --out $salida "$obra\alineada.apk"
    }
} finally { Remove-Item Env:\REPAPOS_CLAVE -ErrorAction SilentlyContinue }
Invoke-Paso 'Verificar firma' { & $java -jar "$bt\lib\apksigner.jar" verify $salida }
Remove-Item "$salida.idsig" -ErrorAction SilentlyContinue

# 5. Copiar a la web (solo con la llave de RepaPOS: una firmada con otra no se puede instalar encima de la que ya tienen)
if (-not (Test-Path $props)) {
    Write-Warning 'Falta firma\firma.properties: la APK es solo para probar y NO se copió a la web.'
    Write-Host "Listo: $salida"
    return
}
$repo = Split-Path $aqui
foreach ($d in @('frontend\public\descargas', 'frontend\dist\frontend\browser\descargas')) {
    $destino = Join-Path $repo $d
    if (Test-Path $destino) { Copy-Item $salida (Join-Path $destino 'RepaPOS.apk') -Force; Write-Host "Copiada a $d\RepaPOS.apk" }
}
# Con esto las apps ya instaladas saben que hay una versión nueva (NuevaVersion.java). El texto sale de novedades.txt
$novedades = Join-Path $aqui 'novedades.txt'
$texto = if (Test-Path $novedades) { [IO.File]::ReadAllText($novedades).Trim() -replace "`r", '' } else { '' }
$json = [ordered]@{ codigo = [int]$versionCode; nombre = $versionName; novedades = $texto } | ConvertTo-Json
foreach ($d in @('frontend\public\descargas', 'frontend\dist\frontend\browser\descargas')) {
    $destino = Join-Path $repo $d
    if (Test-Path $destino) { [IO.File]::WriteAllText((Join-Path $destino 'version.json'), $json, (New-Object Text.UTF8Encoding $false)) }
}
Write-Host ("Listo: {0} ({1:N0} KB)" -f $salida, ((Get-Item $salida).Length / 1KB))
