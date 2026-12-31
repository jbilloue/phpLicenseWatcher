<#
.SYNOPSIS
  Checks a WampServer installation before running phpLicenseWatcher.
  Read only: nothing is changed.
.EXAMPLE
  powershell -ExecutionPolicy Bypass -File .\check-prerequisites.ps1 -PhpDir C:\wamp64\bin\php\php8.4.29
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$PhpDir,
    [string]$AppDir = 'C:\wamp64\www\phplw'
)

$script:failed = 0
function Test-Step([string]$Name, [bool]$Ok, [string]$Hint) {
    if ($Ok) {
        Write-Host "[ OK ] $Name" -ForegroundColor Green
    } else {
        Write-Host "[FAIL] $Name - $Hint" -ForegroundColor Red
        $script:failed++
    }
}

$php = Join-Path $PhpDir 'php.exe'
if (-not (Test-Path $php)) {
    Write-Host "php.exe not found in $PhpDir" -ForegroundColor Red
    exit 1
}

# First release of each branch fixing CVE-2026-109618 and CVE-2026-109619.
$minimum = @{ '8.2' = '8.2.35'; '8.3' = '8.3.36'; '8.4' = '8.4.27'; '8.5' = '8.5.12' }

# WampServer uses php.ini for the command line and phpForApache.ini for Apache.
foreach ($iniName in 'php.ini', 'phpForApache.ini') {
    $ini = Join-Path $PhpDir $iniName
    Write-Host "--- $iniName"
    if (-not (Test-Path $ini)) {
        Test-Step $iniName $false "file not found"
        continue
    }
    $code = 'echo json_encode([PHP_VERSION, get_loaded_extensions(), ini_get(''date.timezone''), ini_get(''display_errors''), ini_get(''expose_php'')]);'
    $info = & $php -c $ini -r $code | Select-Object -Last 1 | ConvertFrom-Json
    $version = [version]($info[0] -replace '[^0-9.].*$', '')
    $branch = "$($version.Major).$($version.Minor)"
    Test-Step "PHP $($info[0]) has the security fixes" ($minimum.ContainsKey($branch) -and $version -ge [version]$minimum[$branch]) "install PHP $($minimum['8.4']) or newer"
    foreach ($ext in 'mysqli', 'openssl', 'mbstring', 'filter', 'session', 'ctype') {
        Test-Step "extension $ext" ($info[1] -contains $ext) "enable it in $iniName"
    }
    Test-Step "date.timezone set" (-not [string]::IsNullOrEmpty($info[2])) "set date.timezone, e.g. Europe/Paris"
    if ($iniName -eq 'phpForApache.ini') {
        Test-Step "display_errors off" ($info[3] -in @('', '0', 'Off', 'off')) "set display_errors = Off"
        Test-Step "expose_php off" ($info[4] -in @('', '0', 'Off', 'off')) "set expose_php = Off"
    }
}

Write-Host "--- application"
$config = Join-Path $AppDir 'config.php'
Test-Step "config.php" (Test-Path $config) "copy sample-config.php to config.php"
Test-Step "PHPMailer installed" (Test-Path (Join-Path $AppDir 'code\vendor\autoload.php')) "copy the code\vendor folder of the project again"
if (Test-Path $config) {
    $lines = Get-Content $config | Where-Object { $_ -match '^\s*\$(lmutil|monitorlm)_binary\s*=\s*["'']([^"'']+)["'']' }
    $found = $false
    foreach ($line in $lines) {
        if ($line -match '["'']([^"'']+)["'']' -and (Test-Path $Matches[1])) { $found = $true }
    }
    Test-Step "lmutil.exe or monitorlm.exe present" $found "check the *_binary paths in config.php"
}

if ($script:failed -gt 0) {
    Write-Host "$($script:failed) check(s) failed." -ForegroundColor Red
    exit 1
}
Write-Host "All checks passed." -ForegroundColor Green
