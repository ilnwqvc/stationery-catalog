param([int]$Port = 8091, [switch]$Https)
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path $PSScriptRoot -Parent
$workspaceRoot = Split-Path $projectRoot -Parent
$phpBinary = Join-Path $workspaceRoot '.tools\portable-web-build\runtime\php.exe'
$extensionDirectory = Join-Path (Split-Path $phpBinary -Parent) 'ext'
if (-not (Test-Path -LiteralPath $phpBinary)) {
    $phpBinary = (Get-Command php -ErrorAction Stop).Source
    $extensionDirectory = ''
}
if ($Https) { $env:APP_HTTPS = '1' } else { $env:APP_HTTPS = '0' }
Write-Host "Catalog: http://127.0.0.1:$Port"
Write-Host 'Press Ctrl+C to stop'
if ($extensionDirectory) {
    & $phpBinary -n -d "extension_dir=$extensionDirectory" -d extension=pdo_sqlite -d expose_php=0 -d display_errors=0 -d post_max_size=1M -S "127.0.0.1:$Port" -t "$PSScriptRoot\public"
} else {
    & $phpBinary -d expose_php=0 -d display_errors=0 -d post_max_size=1M -S "127.0.0.1:$Port" -t "$PSScriptRoot\public"
}
