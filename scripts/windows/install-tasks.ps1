<#
.SYNOPSIS
  Restricts file permissions and creates the phpLicenseWatcher scheduled tasks
  (replaces the Linux cron jobs).  Run from an elevated PowerShell.  Can be run
  again after an update: existing tasks are replaced.
.EXAMPLE
  powershell -ExecutionPolicy Bypass -File .\install-tasks.ps1 -PhpDir C:\wamp64\bin\php\php8.4.29
.NOTES
  Accounts are given as SIDs so the script works on any Windows language:
  S-1-5-18 SYSTEM, S-1-5-32-544 Administrators, S-1-5-19 LOCAL SERVICE.
#>
#Requires -RunAsAdministrator
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$PhpDir,
    # The application, inside the WampServer www folder.
    [string]$AppDir = 'C:\wamp64\www\phplw',
    # Folder holding lmtools\, cache\ and logs\, outside the web server tree.
    [string]$DataDir = 'C:\phplw',
    # Minutes between two collections: keep equal to $collection_interval.
    [ValidateRange(1, 60)][int]$Interval = 10,
    [switch]$SkipPermissions
)
$ErrorActionPreference = 'Stop'

$php = Join-Path $PhpDir 'php.exe'
$app = $AppDir
$logs = Join-Path $DataDir 'logs'
$cache = Join-Path $DataDir 'cache'
$runner = Join-Path $app 'scripts\windows\run-task.ps1'
foreach ($path in $php, $runner, (Join-Path $app 'config.php')) {
    if (-not (Test-Path $path)) { throw "Not found: $path" }
}
New-Item -ItemType Directory -Force -Path $logs, $cache | Out-Null

if (-not $SkipPermissions) {
    # Folders created under C:\ are writable by every user by default: anyone
    # could then change code run by Apache, or read config.php.
    foreach ($dir in $AppDir, $DataDir) {
        icacls $dir /inheritance:r /grant:r '*S-1-5-18:(OI)(CI)F' '*S-1-5-32-544:(OI)(CI)F' '*S-1-5-19:(OI)(CI)RX' | Out-Null
        if ($LASTEXITCODE -ne 0) { throw "icacls failed on $dir" }
    }
    foreach ($dir in $logs, $cache) {
        icacls $dir /grant '*S-1-5-19:(OI)(CI)M' | Out-Null
        if ($LASTEXITCODE -ne 0) { throw "icacls failed on $dir" }
    }
}

$principal = New-ScheduledTaskPrincipal -UserId 'S-1-5-19' -LogonType ServiceAccount

function Register-Collector([string]$Name, [string]$ScriptName, $Trigger) {
    $script = Join-Path $app "web\admin\$ScriptName.php"
    $log = Join-Path $logs "$ScriptName.log"
    $arguments = "-NoProfile -NonInteractive -ExecutionPolicy Bypass -File `"$runner`" -Php `"$php`" -Script `"$script`" -Log `"$log`""
    $action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument $arguments -WorkingDirectory $app
    $settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable -ExecutionTimeLimit (New-TimeSpan -Minutes 30)
    Register-ScheduledTask -TaskPath '\phpLicenseWatcher\' -TaskName $Name -Action $action -Trigger $Trigger -Principal $principal -Settings $settings -Force | Out-Null
    Write-Host "Task created: \phpLicenseWatcher\$Name"
}

Register-Collector 'Usage' 'license_util' (New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes $Interval))
Register-Collector 'Cache' 'license_cache' (New-ScheduledTaskTrigger -Daily -At '00:15')
Register-Collector 'Alert' 'license_alert' (New-ScheduledTaskTrigger -Weekly -DaysOfWeek Monday -At '06:00')

Write-Host "Test now with: Start-ScheduledTask -TaskPath '\phpLicenseWatcher\' -TaskName Usage"
Write-Host "Then read: $logs\license_util.log"
