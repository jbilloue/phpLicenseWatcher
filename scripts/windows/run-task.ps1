<#
.SYNOPSIS
  Runs one phpLicenseWatcher collection script and logs its output.
  Called by the scheduled tasks created by install-tasks.ps1.
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$Php,
    [Parameter(Mandatory = $true)][string]$Script,
    [Parameter(Mandatory = $true)][string]$Log
)

# Windows PowerShell would otherwise stop on the first line written to stderr.
$ErrorActionPreference = 'Continue'

# Keep one previous log of 5 MB at most.
if ((Test-Path $Log) -and (Get-Item $Log).Length -gt 5MB) {
    Move-Item -Path $Log -Destination "$Log.old" -Force
}

# Xdebug, enabled by WampServer, cannot write its log as LOCAL SERVICE.
$output = & $Php -d xdebug.mode=off -d display_errors=stderr $Script 2>&1 | ForEach-Object { "$_" }
$code = $LASTEXITCODE

$stamp = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
Add-Content -Path $Log -Encoding UTF8 -Value "$stamp exit=$code $(Split-Path $Script -Leaf)"
if ($output) {
    Add-Content -Path $Log -Encoding UTF8 -Value $output
}
exit $code
