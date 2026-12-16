$ErrorActionPreference = 'Stop'

$repoRoot = Split-Path -Parent $PSScriptRoot
Push-Location $repoRoot
try {
    $dockerInfo = & docker info --format '{{.ServerVersion}}' 2>&1
    if ($LASTEXITCODE -ne 0) {
        throw "Docker Engine is unavailable or access was denied. Start Docker Desktop with a user that can access the Docker pipe, then retry. $dockerInfo"
    }

    $hasAppEnvironment = Test-Path -LiteralPath '.env'
    $hasMysqlRootEnvironment = Test-Path -LiteralPath '.mysql-root.env'

    if (!$hasAppEnvironment -and !$hasMysqlRootEnvironment) {
        & (Join-Path $PSScriptRoot 'setup.ps1')
    }
    elseif ($hasAppEnvironment -xor $hasMysqlRootEnvironment) {
        throw 'Only one local environment file exists. Restore both files or remove the incomplete local setup, then retry.'
    }

    & docker compose up --build -d --wait --wait-timeout 600
    if ($LASTEXITCODE -ne 0) { throw 'Docker Compose did not start healthy services.' }

    $seedDemoData = Read-Host 'Seed demo data? This resets existing business tables in this local database. Type Y to continue'
    if ($seedDemoData -match '^(Y|YES)$') {
        & docker compose exec -T app php artisan db:seed --force
        if ($LASTEXITCODE -ne 0) { throw 'Demo seeding failed.' }
    }

    $appForwardPort = if ($env:APP_FORWARD_PORT) { $env:APP_FORWARD_PORT } else { '8000' }
    Write-Host "DT05 is running at http://localhost:$appForwardPort"
    Write-Host "OpenAPI: http://localhost:$appForwardPort/openapi.yaml"
}
finally {
    Pop-Location
}
