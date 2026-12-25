$ErrorActionPreference = 'Stop'
$repoRoot = Split-Path $PSScriptRoot -Parent
$runnerDir = Join-Path $PSScriptRoot '.runtime\gitverse-runner'
$tokenFile = Join-Path $PSScriptRoot '.runtime\runner-token.txt'
$binary = Join-Path $runnerDir 'act_runner.exe'
if (!(Test-Path -LiteralPath $binary)) { throw 'Download the official GitVerse Windows runner first' }
if (!(Test-Path -LiteralPath $tokenFile)) { throw 'Save the repository runner registration token in server/.runtime/runner-token.txt' }
$token = (Get-Content -Raw -LiteralPath $tokenFile).Trim()
if ($token -match '--token\s+(\S+)') { $token = $Matches[1] }
if ($token -notmatch '^[a-zA-Z0-9_-]+$') { throw 'Invalid token file format' }
Push-Location $runnerDir
try {
    & $binary --config config.yaml register --no-interactive --instance https://gitverse.ru --token $token --name stationery-home-pc --labels stationery-home:host
    if ($LASTEXITCODE -ne 0) { throw 'Runner registration failed' }
} finally {
    $token = $null
    Pop-Location
}
Write-Host 'Runner registered. Registration token file can now be removed.'
