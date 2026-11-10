param(
    [Parameter(Mandatory = $true)]
    [ValidateRange(1, 3)]
    [int]$Phase
)

$ErrorActionPreference = "Stop"
$repo = Split-Path -Parent $PSScriptRoot
$script = Join-Path $PSScriptRoot "phase_review.py"
& python $script --phase $Phase --repo $repo
exit $LASTEXITCODE
