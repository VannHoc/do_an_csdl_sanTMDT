$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$envFile = Join-Path $projectRoot '.env'
$mysqlRootEnvFile = Join-Path $projectRoot '.mysql-root.env'
$securityEnvFile = Join-Path $projectRoot '.security.env'
$sqlFile = Join-Path $PSScriptRoot '01_roles_and_privileges.sql'

if (-not (Test-Path -LiteralPath $envFile) -or -not (Test-Path -LiteralPath $mysqlRootEnvFile)) {
    throw 'Missing .env or .mysql-root.env. Run scripts/setup.ps1 first.'
}

function Read-DotEnvMap {
    param([Parameter(Mandatory = $true)][string]$Path)
    $map = @{}
    foreach ($line in Get-Content -LiteralPath $Path -Encoding UTF8) {
        $trimmed = $line.Trim()
        if ($trimmed -eq '' -or $trimmed.StartsWith('#')) { continue }
        $idx = $trimmed.IndexOf('=')
        if ($idx -lt 1) { continue }
        $key = $trimmed.Substring(0, $idx).Trim()
        $val = $trimmed.Substring($idx + 1).Trim()
        if (($val.StartsWith('"') -and $val.EndsWith('"')) -or ($val.StartsWith("'") -and $val.EndsWith("'"))) {
            $val = $val.Substring(1, $val.Length - 2)
        }
        $map[$key] = $val
    }
    return $map
}

function New-Secret {
    $bytes = New-Object byte[] 24
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $rng.GetBytes($bytes)
    }
    finally {
        $rng.Dispose()
    }
    return [System.BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
}

$appEnv = Read-DotEnvMap -Path $envFile
$rootEnv = Read-DotEnvMap -Path $mysqlRootEnvFile

$dbName = if ($appEnv.ContainsKey('DB_DATABASE') -and $appEnv['DB_DATABASE']) { $appEnv['DB_DATABASE'] } else { 'dt05' }
$appUser = if ($appEnv.ContainsKey('DB_USERNAME') -and $appEnv['DB_USERNAME']) { $appEnv['DB_USERNAME'] } else { 'dt05_app' }
$appPassword = $appEnv['DB_PASSWORD']
$rootPassword = $rootEnv['MYSQL_ROOT_PASSWORD']

if (-not $appPassword -or -not $rootPassword) {
    throw 'DB_PASSWORD or MYSQL_ROOT_PASSWORD is empty.'
}

if (-not (Test-Path -LiteralPath $securityEnvFile)) {
    $migratorPassword = New-Secret
    $analystPassword = New-Secret
    $backupPassword = New-Secret

    $secContent = @(
        "DB_MIGRATOR_USERNAME=dt05_migrator"
        "DB_MIGRATOR_PASSWORD=$migratorPassword"
        "DB_ANALYST_USERNAME=dt05_analyst"
        "DB_ANALYST_PASSWORD=$analystPassword"
        "DB_BACKUP_USERNAME=dt05_backup"
        "DB_BACKUP_PASSWORD=$backupPassword"
    ) -join "`n"

    $utf8NoBom = [System.Text.UTF8Encoding]::new($false)
    [System.IO.File]::WriteAllText($securityEnvFile, "$secContent`n", $utf8NoBom)
    Write-Host 'Created .security.env with fresh random credentials for migrator, analyst, and backup accounts.'
}

$secEnv = Read-DotEnvMap -Path $securityEnvFile
$migratorPassword = $secEnv['DB_MIGRATOR_PASSWORD']
$analystPassword = $secEnv['DB_ANALYST_PASSWORD']
$backupPassword = $secEnv['DB_BACKUP_PASSWORD']

$sqlTemplate = Get-Content -LiteralPath $sqlFile -Raw -Encoding UTF8
$renderedSql = $sqlTemplate.
    Replace('__APP_PASSWORD__', $appPassword).
    Replace('__MIGRATOR_PASSWORD__', $migratorPassword).
    Replace('__ANALYST_PASSWORD__', $analystPassword).
    Replace('__BACKUP_PASSWORD__', $backupPassword)

Push-Location $projectRoot
try {
    $renderedSql | docker compose exec -T -e "MYSQL_PWD=$rootPassword" db mysql --protocol=TCP --host=127.0.0.1 --user=root --default-character-set=utf8mb4 $dbName
    if ($LASTEXITCODE -ne 0) {
        throw "Failed to apply security SQL (exit code $LASTEXITCODE)."
    }
    Write-Host "Successfully applied RBAC roles and least-privilege GRANT/REVOKE on database '$dbName'."
}
finally {
    Pop-Location
}
