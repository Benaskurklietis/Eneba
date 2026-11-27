# Dot-source from any directory: . .\scripts\dev-env.ps1
# Changes PATH only in this PowerShell session; nothing is installed system-wide.
$projectRoot = Split-Path $PSScriptRoot -Parent

foreach ($relativeToolPath in @('.tools/node', '.tools/php')) {
    $toolPath = Join-Path $projectRoot $relativeToolPath
    if (Test-Path -LiteralPath $toolPath) {
        $env:PATH = $toolPath + ';' + $env:PATH
    }
}

# GitHub Desktop bundles Git, even when the git command is missing from PATH.
if (-not (Get-Command git -ErrorAction SilentlyContinue)) {
    $desktopPath = Join-Path $env:LOCALAPPDATA 'GitHubDesktop'
    if (Test-Path -LiteralPath $desktopPath) {
        $gitPath = Get-ChildItem -LiteralPath $desktopPath -Directory -Filter 'app-*' |
            Sort-Object { [version]($_.Name -replace '^app-', '') } -Descending |
            ForEach-Object { Join-Path $_.FullName 'resources/app/git/cmd' } |
            Where-Object { Test-Path -LiteralPath (Join-Path $_ 'git.exe') } |
            Select-Object -First 1
        if ($gitPath) {
            $env:PATH = $gitPath + ';' + $env:PATH
        }
    }
}

$env:npm_config_cache = Join-Path $projectRoot '.tools/npm-cache'

foreach ($requiredTool in @('node', 'npm.cmd', 'php', 'git')) {
    if (-not (Get-Command $requiredTool -ErrorAction SilentlyContinue)) {
        Write-Warning "$requiredTool was not found. See README.md for installation instructions."
    }
}
