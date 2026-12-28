param([int]$Port = 8093, [string]$Subdomain = $env:TUNA_SUBDOMAIN)
$ErrorActionPreference = 'Stop'
$githubRunner = Join-Path $PSScriptRoot '.runtime\github-runner'
$useGitHub = Test-Path -LiteralPath (Join-Path $githubRunner '.runner')
$runnerDir = Join-Path $PSScriptRoot '.runtime\gitverse-runner'
$runnerRegistered = Test-Path -LiteralPath (Join-Path $runnerDir '.runner')
if (!$runnerRegistered -and !$useGitHub) { throw 'Register a GitHub or GitVerse runner first' }
$deployProcess = $null
$workspaceRoot = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$phpBinary = Join-Path $workspaceRoot '.tools\portable-web-build\runtime\php.exe'
$tunaBinary = Join-Path $PSScriptRoot '.runtime\tuna\tuna.exe'
if (!(Test-Path -LiteralPath $tunaBinary)) { $tunaBinary = (Get-Command tuna -ErrorAction Stop).Source }
$phpArgs = @('-d', 'expose_php=0', '-d', 'display_errors=0', '-d', 'post_max_size=1M')
if (Test-Path -LiteralPath $phpBinary) {
    $ext = Join-Path (Split-Path $phpBinary -Parent) 'ext'
    $phpArgs = @('-n', '-d', ('"extension_dir=' + $ext + '"'), '-d', 'extension=pdo_sqlite') + $phpArgs
} else {
    $phpBinary = (Get-Command php -ErrorAction Stop).Source
}
$phpArgs += @('-S', "127.0.0.1:$Port", '-t', ('"' + $PSScriptRoot + '\public"'))
if (Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue) {
    throw "Port $Port is busy. Stop the previous server or specify another -Port."
}
$env:APP_HTTPS = '1'
$serverProcess = Start-Process -FilePath $phpBinary -ArgumentList $phpArgs -WindowStyle Hidden -PassThru
try {
    Start-Sleep -Seconds 1
    if ($serverProcess.HasExited) { throw 'PHP could not start' }
    if ($useGitHub) {
        $runnerBinary = Join-Path $githubRunner 'bin\Runner.Listener.exe'
        $existingRunner = Get-Process -Name Runner.Listener -ErrorAction SilentlyContinue | Where-Object { $_.Path -eq $runnerBinary }
        if (!$existingRunner) {
            $runnerScript = Join-Path $PSScriptRoot 'start-github-runner.ps1'
            $deployProcess = Start-Process -FilePath 'powershell.exe' -ArgumentList ('-NoProfile -ExecutionPolicy Bypass -File "' + $runnerScript + '"') -WindowStyle Hidden -PassThru
        }
        Write-Host 'Auto-deploy: GitHub Actions runner is running'
    } else {
    $runnerBinary = Join-Path $runnerDir 'act_runner.exe'
    $existingRunner = Get-Process -Name act_runner -ErrorAction SilentlyContinue | Where-Object { $_.Path -eq $runnerBinary }
    if (!$existingRunner) {
        $deployProcess = Start-Process -FilePath $runnerBinary -ArgumentList '--config config.yaml daemon' -WorkingDirectory $runnerDir -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $runnerDir 'runner-out.log') -RedirectStandardError (Join-Path $runnerDir 'runner-error.log')
    }
    Write-Host 'Auto-deploy: GitVerse CI/CD runner is running. Workflow: Deploy home PHP server'
    }
    Write-Host 'Keep this window open. Press Ctrl+C to stop the server and tunnel.'
    $tunaArgs = @('http', "http://127.0.0.1:$Port", '--inspect=false', '--https-redirect')
    if ($Subdomain) { $tunaArgs += "--subdomain=$Subdomain" }
    & $tunaBinary @tunaArgs
} finally {
    if ($deployProcess -and !$deployProcess.HasExited) { Stop-Process -Id $deployProcess.Id }
    if (!$serverProcess.HasExited) { Stop-Process -Id $serverProcess.Id }
}
