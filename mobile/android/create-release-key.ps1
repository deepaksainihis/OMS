# =============================================================================
# OMS Android - create the RELEASE signing key (run ONCE, by the owner)
#
#   powershell -ExecutionPolicy Bypass -File mobile\android\create-release-key.ps1
#
# If the keystore already exists, the script does NOT create a new one. It only
# asks for the existing password, checks it against the keystore and rewrites
# mobile\android\key.properties (use this if a build says "keystore password
# was incorrect").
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

$javaHome = if ($env:JAVA_HOME) { $env:JAVA_HOME } else { [Environment]::GetEnvironmentVariable('JAVA_HOME', 'Machine') }
$keytool = if ($javaHome) { Join-Path $javaHome 'bin\keytool.exe' } else { 'keytool' }
$dir = Join-Path $env:USERPROFILE '.oms'
$store = Join-Path $dir 'oms-release.jks'
$alias = 'oms'
$props = Join-Path $PSScriptRoot 'key.properties'

if (-not (Test-Path $store)) {
    New-Item -ItemType Directory -Force $dir | Out-Null
    Write-Host "Creating $store - choose a strong password and remember it." -ForegroundColor Green
    & $keytool -genkeypair -v -keystore $store -alias $alias -keyalg RSA -keysize 4096 -validity 10000 `
        -dname "CN=OMS, OU=Mobile, O=SD Creative Tech, C=IN"
    if ($LASTEXITCODE -ne 0) { throw 'keytool failed' }
} else {
    Write-Host "Keystore already exists: $store (it is kept as it is)." -ForegroundColor Yellow
    Write-Host 'Enter its password to (re)write key.properties.' -ForegroundColor Yellow
}

# Ask for the password and CHECK it against the keystore before saving it (3 tries).
$plain = $null
for ($try = 1; $try -le 3 -and -not $plain; $try++) {
    $pw = Read-Host 'Keystore password (saved to key.properties, which is git-ignored)' -AsSecureString
    $candidate = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($pw))
    $env:OMS_KS_PW = $candidate
    & $keytool -list -keystore $store -alias $alias -storepass:env OMS_KS_PW | Out-Null
    $ok = ($LASTEXITCODE -eq 0)
    Remove-Item Env:OMS_KS_PW -ErrorAction SilentlyContinue
    if ($ok) { $plain = $candidate } else { Write-Host 'That password does not open the keystore. Try again.' -ForegroundColor Red }
}
if (-not $plain) { throw 'Password not confirmed - key.properties was not written.' }

# Java .properties escaping: backslash, leading spaces and non-ASCII characters.
function ConvertTo-PropertyValue([string]$s) {
    $sb = New-Object System.Text.StringBuilder
    $i = 0
    foreach ($ch in $s.ToCharArray()) {
        if ($ch -eq '\') { [void]$sb.Append('\\') }
        elseif ($i -eq 0 -and $ch -eq ' ') { [void]$sb.Append('\ ') }
        elseif ([int]$ch -gt 126 -or [int]$ch -lt 32) { [void]$sb.Append(('\u{0:x4}' -f [int]$ch)) }
        else { [void]$sb.Append($ch) }
        $i++
    }
    $sb.ToString()
}
$value = ConvertTo-PropertyValue $plain

@"
storeFile=$($store -replace '\\', '/')
storePassword=$value
keyAlias=$alias
keyPassword=$value
"@ | Set-Content -Encoding ascii $props

Write-Host "Done. Password verified and key.properties written to $props" -ForegroundColor Green
Write-Host 'Release builds are now signed with the release key. BACK UP THE .jks FILE NOW.' -ForegroundColor Yellow
