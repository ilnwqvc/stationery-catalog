param([Parameter(Mandatory=$true)][ValidatePattern('^[a-f0-9]{40}$')][string]$Commit)
$ErrorActionPreference = 'Stop'
& (Join-Path $PSScriptRoot 'auto-deploy.ps1') -Once -Strict -Commit $Commit
$response = Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:8093/auth.php' -TimeoutSec 15
if ($response.StatusCode -ne 200) { throw 'Deployment health check failed' }
Write-Host "Home server is healthy after deployment of $Commit"
