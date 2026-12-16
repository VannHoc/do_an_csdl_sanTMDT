param(
    [string]$BackupDir = '',
    [switch]$NoFlushLogs
)

$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$envFile = Join-Path $projectRoot '.env'
$securityEnvFile = Join-Path $projectRoot '.security.env'

if (-not $BackupDir) {
    $BackupDir = Join-Path $PSScriptRoot 'dumps'
}

if (-not (Test-Path -LiteralPath $envFile) -or -not (Test-Path -LiteralPath $securityEnvFile)) {
    throw 'Missing .env or .security.env. Run scripts/setup.ps1 and database/security/apply_security.ps1 first.'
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

$appEnv = Read-DotEnvMap -Path $envFile
$secEnv = Read-DotEnvMap -Path $securityEnvFile

$dbName = if ($appEnv.ContainsKey('DB_DATABASE') -and $appEnv['DB_DATABASE']) { $appEnv['DB_DATABASE'] } else { 'dt05' }
$bakUser = $secEnv['DB_BACKUP_USERNAME']
$bakPass = $secEnv['DB_BACKUP_PASSWORD']

if (-not $bakUser -or -not $bakPass) {
    throw 'DB_BACKUP_USERNAME or DB_BACKUP_PASSWORD missing in .security.env.'
}

if (-not (Test-Path -LiteralPath $BackupDir)) {
    New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null
}

$stamp = (Get-Date).ToString('yyyyMMdd_HHmmss')
$dumpFileName = "${dbName}_full_${stamp}.sql"
$dumpHostPath = Join-Path $BackupDir $dumpFileName
$metaHostPath = Join-Path $BackupDir "${dbName}_full_${stamp}.meta.json"
$containerTmp = "/tmp/$dumpFileName"

Push-Location $projectRoot
try {
    $dumpArgs = @(
        'compose', 'exec', '-T', '-e', "MYSQL_PWD=$bakPass", 'db',
        'mysqldump',
        '--protocol=TCP',
        '--host=127.0.0.1',
        "--user=$bakUser",
        '--single-transaction',
        '--routines',
        '--triggers',
        '--events',
        '--source-data=2',
        '--set-gtid-purged=OFF',
        '--default-character-set=utf8mb4',
        '--add-drop-database',
        '--databases', $dbName,
        "--result-file=$containerTmp"
    )
    if (-not $NoFlushLogs) {
        $dumpArgs += '--flush-logs'
    }

    & docker @dumpArgs
    if ($LASTEXITCODE -ne 0) {
        throw "mysqldump failed with exit code $LASTEXITCODE."
    }

    & docker compose cp "db:$containerTmp" "$dumpHostPath"
    if ($LASTEXITCODE -ne 0) {
        throw "docker compose cp failed with exit code $LASTEXITCODE."
    }

    & docker compose exec -T db rm -f $containerTmp | Out-Null

    # Đọc phần đầu file dump để trích xuất tọa độ binlog từ --source-data=2
    $binlogFile = $null
    $binlogPos = $null
    $headerLines = Get-Content -LiteralPath $dumpHostPath -TotalCount 60 -Encoding UTF8
    foreach ($line in $headerLines) {
        if ($line -match "(?:SOURCE_LOG_FILE|MASTER_LOG_FILE)='([^']+)',\s*(?:SOURCE_LOG_POS|MASTER_LOG_POS)=(\d+)") {
            $binlogFile = $Matches[1]
            $binlogPos = [long]$Matches[2]
            break
        }
    }

    $fileInfo = Get-Item -LiteralPath $dumpHostPath
    $sha256 = (Get-FileHash -LiteralPath $dumpHostPath -Algorithm SHA256).Hash

    $meta = [ordered]@{
        database       = $dbName
        backup_user    = $bakUser
        created_at     = (Get-Date).ToString('yyyy-MM-dd HH:mm:ss zzz')
        dump_file      = $dumpHostPath
        size_bytes     = $fileInfo.Length
        sha256         = $sha256
        binlog_file    = $binlogFile
        binlog_pos     = $binlogPos
        flush_logs     = (-not $NoFlushLogs)
    }

    $utf8NoBom = [System.Text.UTF8Encoding]::new($false)
    [System.IO.File]::WriteAllText($metaHostPath, ($meta | ConvertTo-Json -Depth 4), $utf8NoBom)

    Write-Host "Backup completed: $dumpHostPath ($($fileInfo.Length) bytes)"
    Write-Host "Binlog coordinate: file=$binlogFile, pos=$binlogPos"
    Write-Host "SHA-256: $sha256"

    return [PSCustomObject]$meta
}
finally {
    Pop-Location
}
