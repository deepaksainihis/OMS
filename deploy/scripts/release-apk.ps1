# =============================================================================
# OMS Android - build, verify and PUBLISH a new APK (no manual upload).
#
#   powershell -ExecutionPolicy Bypass -File deploy\scripts\release-apk.ps1
#   powershell -ExecutionPolicy Bypass -File deploy\scripts\release-apk.ps1 -VersionName 1.1.0 -Notes "New reports"
#
# 1. Bumps mobile\pubspec.yaml: build number +1, patch +1 (or -VersionName).
# 2. flutter build apk --release   (production URL https://oms.sdcreativetech.com, HTTPS only)
# 3. Verifies: package com.sdcreativetech.oms, version code, signed with the
#    RELEASE key (refuses debug-signed builds), no plain-HTTP exceptions.
# 4. Copies it to the server and runs `php artisan oms:publish-apk`, so every
#    Business Portal offers it under "Download app" straight away.
# 5. Keeps a copy in dist\ and commits the version bump.
# On any failure the version bump is undone and nothing is published.
# =============================================================================
param(
    [string]$VersionName = '',
    [string]$Notes = '',
    [switch]$Mandatory,
    [string]$Server = 'sdcreati1@45.199.139.16',
    [int]$Port = 22
)
$ErrorActionPreference = 'Stop'

$root    = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$mobile  = Join-Path $root 'mobile'
$pubspec = Join-Path $mobile 'pubspec.yaml'
$apk     = Join-Path $mobile 'build\app\outputs\flutter-apk\app-release.apk'
$appId   = 'com.sdcreativetech.oms'

function Step($m) { Write-Host "`n==> $m" -ForegroundColor Green }
function Invoke-Checked([string]$exe, [string[]]$arguments) {
    & $exe @arguments
    if ($LASTEXITCODE -ne 0) { throw "$exe failed (exit $LASTEXITCODE)" }
}

# --- Preconditions --------------------------------------------------------------
if (-not (Test-Path (Join-Path $mobile 'android\key.properties'))) {
    Write-Host "`nThe release signing key does not exist yet. Create it once with this ONE line:`n" -ForegroundColor Yellow
    Write-Host '  powershell -ExecutionPolicy Bypass -File mobile\android\create-release-key.ps1' -ForegroundColor Cyan
    Write-Host ''
    exit 1
}
$flutter = (Get-Command flutter -ErrorAction SilentlyContinue).Source
if (-not $flutter) { $flutter = 'C:\src\flutter\bin\flutter.bat' }
if (-not (Test-Path $flutter)) { throw 'Flutter not found (add it to PATH or install to C:\src\flutter).' }

if (-not $env:JAVA_HOME) {
    $env:JAVA_HOME = [Environment]::GetEnvironmentVariable('JAVA_HOME', 'Machine')
    if (-not $env:JAVA_HOME -and (Test-Path 'C:\Program Files\Android\Android Studio\jbr')) { $env:JAVA_HOME = 'C:\Program Files\Android\Android Studio\jbr' }
}
if (-not $env:JAVA_HOME) { throw 'Java not found: set JAVA_HOME (needed to verify the APK signature).' }

$sdk = if ($env:ANDROID_HOME) { $env:ANDROID_HOME } else { Join-Path $env:LOCALAPPDATA 'Android\Sdk' }
$bt = Get-ChildItem (Join-Path $sdk 'build-tools') -Directory | Sort-Object { [version]($_.Name -replace '[^\d.]', '') } | Select-Object -Last 1
if (-not $bt) { throw "Android build-tools not found under $sdk" }
$aapt2 = Join-Path $bt.FullName 'aapt2.exe'
$apksigner = Join-Path $bt.FullName 'apksigner.bat'

# --- Version bump -----------------------------------------------------------------
$original = Get-Content $pubspec -Raw
if ($original -notmatch '(?m)^version:\s*(\d+)\.(\d+)\.(\d+)\+(\d+)') { throw 'Could not read version: X.Y.Z+N from pubspec.yaml' }
$code = [int]$Matches[4] + 1
$name = if ($VersionName) { $VersionName } else { "$($Matches[1]).$($Matches[2]).$([int]$Matches[3] + 1)" }
if ($name -notmatch '^\d+\.\d+\.\d+$') { throw "VersionName must look like 1.2.3 (got '$name')" }
$updated = $original -replace '(?m)^version:\s*\S+', "version: $name+$code"
[IO.File]::WriteAllText($pubspec, $updated)
Step "Releasing OMS $name (version code $code)"

try {
    # --- Build ----------------------------------------------------------------------
    Step 'Building release APK (production server, HTTPS only)'
    Remove-Item Env:OMS_ALLOW_LAN_HTTP -ErrorAction SilentlyContinue
    Push-Location $mobile
    try { Invoke-Checked $flutter @('build', 'apk', '--release') } finally { Pop-Location }

    # --- Verify ---------------------------------------------------------------------
    Step 'Verifying the APK'
    $badging = & $aapt2 dump badging $apk | Select-Object -First 1
    if ($badging -notmatch "package: name='$([regex]::Escape($appId))'") { throw "Wrong package: $badging" }
    if ($badging -notmatch "versionCode='$code'") { throw "Wrong version code: $badging" }
    $certs = (& $apksigner verify --print-certs $apk) -join "`n"
    if ($LASTEXITCODE -ne 0) { throw 'APK signature verification failed' }
    if ($certs -match 'CN=Android Debug') { throw 'APK is signed with the DEBUG key - refusing to publish.' }
    $res = (& $aapt2 dump resources $apk | Select-String -Pattern 'xml/network_security_config$' -Context 0,2 | Out-String)
    if ($res -notmatch '\(file\) (res/\S+\.xml)') { throw 'network_security_config not found in the APK' }
    $nsc = (& $aapt2 dump xmltree $apk --file $Matches[1]) -join "`n"
    if ($nsc -notmatch "cleartextTrafficPermitted") { throw "Could not read the network security config" }
    if ($nsc -match 'cleartextTrafficPermitted=true' -or $nsc -match 'domain-config') { throw 'APK allows plain HTTP - refusing to publish.' }
    Write-Host "  $appId  versionCode=$code  release-signed  HTTPS-only" -ForegroundColor Gray

    $dist = Join-Path $root 'dist'
    New-Item -ItemType Directory -Force $dist | Out-Null
    $local = Join-Path $dist "oms-$name-$code.apk"
    Copy-Item $apk $local -Force

    # --- Upload + publish -----------------------------------------------------------
    Step "Uploading to $Server"
    $remote = "oms/uploads/oms-$name-$code.apk"
    Invoke-Checked 'ssh' @('-p', "$Port", $Server, 'mkdir -p ~/oms/uploads')
    Invoke-Checked 'scp' @('-P', "$Port", $local, "${Server}:$remote")

    Step 'Publishing (Business Portal -> Download app)'
    $safeNotes = ($Notes -replace "[^A-Za-z0-9 .,:;()/+_-]", '')
    $cmd = "cd ~/oms/current/backend && php artisan oms:publish-apk ~/$remote --version-name=$name --version-code=$code --delete-source"
    if ($safeNotes) { $cmd += " --notes='$safeNotes'" }
    if ($Mandatory) { $cmd += ' --mandatory' }
    Invoke-Checked 'ssh' @('-p', "$Port", $Server, $cmd)
}
catch {
    [IO.File]::WriteAllText($pubspec, $original)
    Write-Host "`nFAILED: $($_.Exception.Message)" -ForegroundColor Red
    Write-Host 'pubspec.yaml version restored; nothing was published.' -ForegroundColor Yellow
    exit 1
}

# --- Record the version bump --------------------------------------------------------------
Push-Location $root
try {
    git add mobile/pubspec.yaml | Out-Null
    git commit -q -m "App $name ($code) released" | Out-Null
} catch { Write-Host 'Note: could not commit the version bump - commit mobile/pubspec.yaml yourself.' -ForegroundColor Yellow }
finally { Pop-Location }

Step "Done: OMS $name is live. Copy kept at $local"
