param(
    [string]$ThreadId = $env:CODEX_THREAD_ID,
    [string]$SessionPath,
    [string]$OutputPath,
    [string]$FinalResponse
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path $PSScriptRoot -Parent

if (-not $SessionPath) {
    if (-not $ThreadId) {
        throw 'Provide -ThreadId or -SessionPath when running outside the current Codex session.'
    }

    $sessionRoot = Join-Path $env:USERPROFILE '.codex/sessions'
    $sessionFiles = @(Get-ChildItem -LiteralPath $sessionRoot -Recurse -File -Filter "*$ThreadId.jsonl")
    if ($sessionFiles.Count -ne 1) {
        throw "Expected one local session file for thread $ThreadId; found $($sessionFiles.Count)."
    }
    $SessionPath = $sessionFiles[0].FullName
}

if (-not $OutputPath) {
    $OutputPath = Join-Path $projectRoot 'docs/ai-conversation.md'
} elseif (-not [System.IO.Path]::IsPathRooted($OutputPath)) {
    $OutputPath = Join-Path $projectRoot $OutputPath
}
$lines = [System.Collections.Generic.List[string]]::new()
$lines.Add('# AI conversation history')
$lines.Add('')
$lines.Add('Export of user prompts and visible assistant responses from the local session. Message text is preserved; tool events, hidden reasoning and system/developer instructions are excluded. Regenerate after each work session and before submission.')
$lines.Add('')
$messageCount = 0

foreach ($line in Get-Content -LiteralPath $SessionPath -Encoding UTF8) {
    if ([string]::IsNullOrWhiteSpace($line)) { continue }
    try { $entry = $line | ConvertFrom-Json } catch { continue } # A live log may end with a partial line.
    $message = $entry.payload
    if ($entry.type -ne 'response_item' -or $message.type -ne 'message') { continue }
    if ($message.role -notin @('user', 'assistant')) { continue }
    $phase = if ($message.phase) { $message.phase } else { $message.channel }
    if ($message.role -eq 'assistant' -and $phase -in @('analysis', 'summary')) { continue }

    $parts = @($message.content | Where-Object { $_.type -in @('input_text', 'output_text') })
    if ($parts.Count -eq 0) { continue }

    $messageCount++
    $label = if ($message.role -eq 'user') { 'User' } else { 'Assistant' }
    $lines.Add("## $messageCount. $label ($($entry.timestamp))")
    $lines.Add('')
    foreach ($part in $parts) { $lines.Add($part.text) }
    $lines.Add('')
}

# Include the response being prepared before it has been written to the live log.
# The next export replaces this snapshot with the actual logged response.
if ($FinalResponse) {
    $messageCount++
    $lines.Add("## $messageCount. Assistant (final response)")
    $lines.Add('')
    $lines.Add($FinalResponse)
    $lines.Add('')
}

New-Item -ItemType Directory -Force -Path (Split-Path $OutputPath -Parent) | Out-Null
[System.IO.File]::WriteAllText($OutputPath, ($lines -join "`n"), [System.Text.UTF8Encoding]::new($false))
Write-Output "Exported $messageCount messages to $OutputPath"
