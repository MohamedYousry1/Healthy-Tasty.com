param(
    [Parameter(ValueFromRemainingArguments = $true)]
    [string[]]$CommandArgs
)

$ErrorActionPreference = "Stop"
if ($null -eq $CommandArgs) { $CommandArgs = @() }
docker compose exec app php artisan @CommandArgs
exit $LASTEXITCODE
