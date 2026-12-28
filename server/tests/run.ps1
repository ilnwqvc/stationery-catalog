param([ValidateSet('all','unit','integration')][string]$Suite = 'all', [string]$PhpPath = '')
$ErrorActionPreference = 'Stop'
$serverRoot = Split-Path $PSScriptRoot -Parent
if (!$PhpPath) {
    $workspaceRoot = Split-Path (Split-Path $serverRoot -Parent) -Parent
    $PhpPath = Join-Path $workspaceRoot '.tools\portable-web-build\runtime\php.exe'
    if (!(Test-Path -LiteralPath $PhpPath)) { $PhpPath = (Get-Command php -ErrorAction Stop).Source }
}
$phpArgs = @('-n', '-d', ('extension_dir=' + (Join-Path (Split-Path $PhpPath -Parent) 'ext')), '-d', 'extension=pdo_sqlite')
if ($Suite -in @('all','unit')) {
    $files = @(Get-ChildItem -LiteralPath $serverRoot -File -Filter '*.php')
    $files += @(Get-ChildItem -LiteralPath (Join-Path $serverRoot 'public') -File -Recurse -Filter '*.php')
    $files += @(Get-ChildItem -LiteralPath $PSScriptRoot -File -Filter '*.php')
    foreach ($file in $files) {
        & $PhpPath @phpArgs -l $file.FullName
        if ($LASTEXITCODE -ne 0) { throw 'PHP syntax check failed' }
    }
    & $PhpPath @phpArgs (Join-Path $PSScriptRoot 'unit.php')
    if ($LASTEXITCODE -ne 0) { throw 'Unit tests failed' }
}
if ($Suite -in @('all','integration')) {
    $temporaryRoot = [IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\')
    $testDir = Join-Path $temporaryRoot ('stationery-tests-' + [guid]::NewGuid().ToString('N'))
    New-Item -ItemType Directory -Path $testDir | Out-Null
    $oldData = $env:APP_DATA_DIR
    $oldHttps = $env:APP_HTTPS
    $env:APP_DATA_DIR = Join-Path $testDir 'data'
    $env:APP_HTTPS = '0'
    $listener = New-Object System.Net.Sockets.TcpListener([Net.IPAddress]::Loopback, 0)
    $listener.Start()
    $port = $listener.LocalEndpoint.Port
    $listener.Stop()
    $serverProcess = $null
    try {
        $argsForServer = @('-n', '-d', ('"extension_dir=' + (Join-Path (Split-Path $PhpPath -Parent) 'ext') + '"'), '-d', 'extension=pdo_sqlite', '-d', ('"session.save_path=' + $testDir + '"'), '-S', "127.0.0.1:$port", '-t', ('"' + $serverRoot + '\public"'))
        $serverProcess = Start-Process -FilePath $PhpPath -ArgumentList $argsForServer -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $testDir 'stdout.log') -RedirectStandardError (Join-Path $testDir 'stderr.log')
        $ready = $false
        for ($i=0; $i -lt 25; ++$i) {
            if ($serverProcess.HasExited) { throw 'Test server exited before startup' }
            try {
                $response = Invoke-WebRequest -UseBasicParsing -Uri "http://127.0.0.1:$port/auth.php" -TimeoutSec 1
                if ($response.StatusCode -eq 200) { $ready=$true; break }
            } catch { Start-Sleep -Milliseconds 200 }
        }
        if (!$ready) { throw 'Test server did not start' }
        & $PhpPath @phpArgs (Join-Path $PSScriptRoot 'integration.php') "http://127.0.0.1:$port"
        if ($LASTEXITCODE -ne 0) { throw 'Integration tests failed' }
    } catch {
        if (Test-Path -LiteralPath (Join-Path $testDir 'stderr.log')) { Get-Content -LiteralPath (Join-Path $testDir 'stderr.log') -Tail 30 }
        throw
    } finally {
        if ($serverProcess -and !$serverProcess.HasExited) { Stop-Process -Id $serverProcess.Id }
        $env:APP_DATA_DIR = $oldData
        $env:APP_HTTPS = $oldHttps
        # delete only the temporary test directory created above
        if ([IO.Path]::GetDirectoryName($testDir) -eq $temporaryRoot -and [IO.Path]::GetFileName($testDir).StartsWith('stationery-tests-')) {
            Remove-Item -LiteralPath $testDir -Recurse -Force
        }
    }
}
Write-Host "SUCCESS: $Suite tests"
