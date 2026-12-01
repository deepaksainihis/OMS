# =============================================================================
# OMS Android - create the RELEASE signing key (run ONCE, by the owner)
#
#   powershell -ExecutionPolicy Bypass -File mobile\android\create-release-key.ps1
#
# * keytool asks for the passwords interactively - nothing is stored in git.
# * The keystore is created OUTSIDE the repository: %USERPROFILE%\.oms\oms-release.jks
# * mobile\android\key.properties (git-ignored) is written so Gradle can sign.
#
# !!! BACK UP the .jks file and its password (password manager + offline copy).
# !!! If the key is lost, installed apps can never be updated - every phone
# !!! would have to uninstall and reinstall the app.
# =============================================================================
$ErrorActionPreference = 'Stop'

$javaHome = [Environment]::GetEnvironmentVariable('JAVA_HOME', 'Machine')
$keytool = if ($javaHome) { Join-Path $javaHome 'bin\keytool.exe' } else { 'keytool' }
$dir = Join-Path $env:USERPROFILE '.oms'
$store = Join-Path $dir 'oms-release.jks'
$alias = 'oms'

if (Test-Path $store) { throw "Keystore already exists: $store (refusing to overwrite)" }
New-Item -ItemType Directory -Force $dir | Out-Null

Write-Host "Creating $store - choose a strong password and remember it." -ForegroundColor Green
& $keytool -genkeypair -v -keystore $store -alias $alias -keyalg RSA -keysize 4096 -validity 10000 `
    -dname "CN=OMS, OU=Mobile, O=SD Creative Tech, C=IN"
if ($LASTEXITCODE -ne 0) { throw 'keytool failed' }

$pw = Read-Host 'Re-enter the keystore password (written to key.properties, which is git-ignored)' -AsSecureString
$plain = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($pw))

$props = Join-Path $PSScriptRoot 'key.properties'
@"
storeFile=$($store -replace '\\', '/')
storePassword=$plain
keyAlias=$alias
keyPassword=$plain
"@ | Set-Content -Encoding ascii $props

Write-Host "Done. key.properties written to $props" -ForegroundColor Green
Write-Host 'Release builds are now signed with the release key. BACK UP THE .jks FILE NOW.' -ForegroundColor Yellow
