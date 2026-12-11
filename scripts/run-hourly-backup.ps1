$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
Set-Location $projectRoot

$phpBin = 'C:\Users\User\.config\herd\bin\php85\php.exe'
if (-not (Test-Path $phpBin)) {
    $phpBin = 'php'
}

& $phpBin artisan db:backup-all --keep=24
exit $LASTEXITCODE
