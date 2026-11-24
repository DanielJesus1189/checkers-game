$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $MyInvocation.MyCommand.Path
$source = Join-Path $root '.agents\skills'

New-Item -ItemType Directory -Force (Join-Path $root '.github') | Out-Null
New-Item -ItemType Directory -Force (Join-Path $root '.opencode') | Out-Null

foreach ($target in @(
    (Join-Path $root '.github\skills'),
    (Join-Path $root '.opencode\skill'),
    (Join-Path $root '.opencode\skills')
)) {
    if (Test-Path $target) {
        Remove-Item $target -Recurse -Force
    }
    New-Item -ItemType Junction -Path $target -Target $source | Out-Null
}

$copilotInstructions = Join-Path $root '.github\copilot-instructions.md'
if (-not (Test-Path $copilotInstructions)) {
    Copy-Item (Join-Path $root 'AGENTS.md') $copilotInstructions
}
