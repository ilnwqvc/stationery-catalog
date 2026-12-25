param([int]$IntervalSeconds = 30, [switch]$Once, [int]$ParentProcessId = 0, [string]$Commit = '', [switch]$Strict)
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = New-Object System.Text.UTF8Encoding($false)
$repoRoot = Split-Path $PSScriptRoot -Parent
$runtime = Join-Path $PSScriptRoot '.runtime'
New-Item -ItemType Directory -Force -Path $runtime | Out-Null
$logPath = Join-Path $runtime 'deploy.log'
$env:GIT_TERMINAL_PROMPT = '0'
$env:GCM_INTERACTIVE = 'Never'
$ssh = & git -C $repoRoot config --get core.sshCommand
if ($ssh) { $env:GIT_SSH_COMMAND = "$ssh -o BatchMode=yes -o ConnectTimeout=10 -o ServerAliveInterval=10 -o ServerAliveCountMax=2" }
$php = Join-Path (Split-Path $repoRoot -Parent) '.tools\portable-web-build\runtime\php.exe'
if (!(Test-Path -LiteralPath $php)) { $php = (Get-Command php -ErrorAction Stop).Source }

function Log([string]$message) {
    if ($message -ne $script:lastMessage) {
        $line = ('{0:yyyy-MM-dd HH:mm:ss} {1}' -f (Get-Date), $message)
        Add-Content -LiteralPath $logPath -Value $line -Encoding UTF8
        Write-Host $line
        $script:lastMessage = $message
    }
}
function GitRun([string[]]$Arguments) {
    $ErrorActionPreference = 'Continue'
    $output = & git -C $repoRoot @Arguments 2>&1
    if ($LASTEXITCODE -ne 0) { throw ($output -join "`n") }
    return ($output -join "`n").Trim()
}
function Deploy {
    $branch = GitRun @('branch', '--show-current')
    if ($branch -ne 'master') { if ($Strict) { throw 'Deployment requires master' }; Log 'Waiting: current branch is not master'; return }
    if (GitRun @('status', '--porcelain')) { if ($Strict) { throw 'Local changes block deployment' }; Log 'Waiting: local changes must be committed or saved elsewhere'; return }
    $null = GitRun @('fetch', '--quiet', 'origin', 'master')
    $current = GitRun @('rev-parse', 'HEAD')
    $remote = GitRun @('rev-parse', 'origin/master')
    if ($Commit) {
        if ($Commit -notmatch '^[a-f0-9]{40}$') { throw 'Invalid deployment commit' }
        $null = GitRun @('merge-base', '--is-ancestor', $Commit, 'origin/master')
        $remote = $Commit
        & git -C $repoRoot merge-base --is-ancestor $remote $current
        if ($LASTEXITCODE -eq 0 -and $remote -ne $current) { Log "Superseded: $remote"; return }
    }
    if ($current -eq $remote) { Log "Up to date: $current"; return }
    $null = GitRun @('merge-base', '--is-ancestor', 'HEAD', 'origin/master')
    $changed = GitRun @('diff', '--name-only', 'HEAD', 'origin/master')
    if ($changed -match '(?m)^server/(data|test-data|\.runtime)/') {
        throw 'Deploy rejected: commit contains runtime or database files'
    }
    $candidate = Join-Path $runtime ('deploy-' + [guid]::NewGuid().ToString('N'))
    $archive = "$candidate.zip"
    try {
        $null = GitRun @('archive', '--format=zip', '-o', $archive, $remote, 'server')
        Expand-Archive -LiteralPath $archive -DestinationPath $candidate
        foreach ($file in Get-ChildItem -LiteralPath $candidate -Recurse -File -Filter '*.php') {
            $lint = & $php -n -l $file.FullName 2>&1
            if ($LASTEXITCODE -ne 0) { throw ('PHP syntax check failed: ' + $file.Name + ': ' + ($lint -join ' ')) }
        }
        # recheck immediately before the fast-forward update
        if (GitRun @('status', '--porcelain')) { throw 'Local changes appeared during validation' }
        if ((GitRun @('rev-parse', 'HEAD')) -ne $current) { throw 'Local commit changed during validation' }
        $null = GitRun @('merge', '--ff-only', $remote)
        Log "DEPLOYED: $remote"
    } finally {
        # only remove the candidate directory created by this invocation
        if ([IO.Path]::GetDirectoryName($candidate) -eq $runtime -and [IO.Path]::GetFileName($candidate).StartsWith('deploy-')) {
            if (Test-Path -LiteralPath $candidate) { Remove-Item -LiteralPath $candidate -Recurse -Force }
            if (Test-Path -LiteralPath $archive) { Remove-Item -LiteralPath $archive -Force }
        }
    }
}

# one updater per checkout, including when started manually
try { $lock = [IO.File]::Open((Join-Path $runtime 'deploy.lock'), 'OpenOrCreate', 'ReadWrite', 'None') }
catch { if ($Strict) { throw 'Another deployment is already running' }; Write-Host 'An updater is already running'; exit 0 }
try {
    do {
        if ($ParentProcessId -and !(Get-Process -Id $ParentProcessId -ErrorAction SilentlyContinue)) { break }
        try { Deploy } catch { Log ('ERROR: ' + $_.Exception.Message); if ($Strict) { throw } }
        if ($Once) { break }
        Start-Sleep -Seconds ([Math]::Max(5, $IntervalSeconds))
    } while ($true)
} finally { $lock.Dispose() }
