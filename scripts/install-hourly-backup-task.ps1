$ErrorActionPreference = 'Stop'
$taskName = 'HopeHaven-Hourly-DB-Backup'
$scriptPath = Join-Path $PSScriptRoot 'run-hourly-backup.ps1'
$cmd = "powershell.exe -NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File `"$scriptPath`""

schtasks /Create /SC HOURLY /MO 1 /TN $taskName /TR $cmd /F
if ($LASTEXITCODE -ne 0) {
    exit $LASTEXITCODE
}

Write-Host "Scheduled Windows task '$taskName' to run every 1 hour."
schtasks /Query /TN $taskName /FO LIST
