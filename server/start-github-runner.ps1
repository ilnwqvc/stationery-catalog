$ErrorActionPreference = 'Stop'
$runnerDir = Join-Path $PSScriptRoot '.runtime\github-runner'
if (!(Test-Path -LiteralPath (Join-Path $runnerDir '.runner'))) { throw 'GitHub runner is not registered' }
$env:STATIONERY_ROOT = Split-Path $PSScriptRoot -Parent
Push-Location $runnerDir
try {
    & (Join-Path $runnerDir 'run.cmd')
} finally { Pop-Location }
