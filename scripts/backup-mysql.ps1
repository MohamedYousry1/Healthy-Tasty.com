$root = Split-Path -Parent $PSScriptRoot
$outDir = Join-Path $root "backups"
New-Item -ItemType Directory -Force -Path $outDir | Out-Null
$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$outFile = Join-Path $outDir "healthy_testy-$stamp.sql"
$compose = Join-Path $root "docker-compose.yml"
cmd /c "docker compose -f `"$compose`" exec -T mysql mysqldump -uroot -proot --single-transaction --databases healthy_testy > `"$outFile`""
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
Write-Output $outFile
