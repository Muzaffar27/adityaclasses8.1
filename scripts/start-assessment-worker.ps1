$ErrorActionPreference = 'Stop'
$workspace = Split-Path -Parent $PSScriptRoot
Push-Location $workspace
try {
    $environment = docker compose exec -T --user www-data app php artisan env
    if ($LASTEXITCODE -ne 0 -or ($environment -join ' ') -notmatch '\[local\]') {
        throw 'This helper requires the running local application container.'
    }
    docker compose up -d --no-build --no-deps scheduler
    if ($LASTEXITCODE -ne 0) { throw 'Could not start the local assessment scheduler.' }
    docker compose ps scheduler
    if ($LASTEXITCODE -ne 0) { throw 'Could not read the scheduler status.' }
} finally { Pop-Location }
