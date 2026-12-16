param(
    [Parameter(Mandatory = $true)]
    [string]$DumpFile,

    [string[]]$BinlogFiles = @(),
    [long]$StartPosition = 0,
    [long]$StopPosition = 0,
    [string]$StopDatetime = ''
)

$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$envFile = Join-Path $projectRoot '.env'
$mysqlRootEnvFile = Join-Path $projectRoot '.mysql-root.env'

if (-not (Test-Path -LiteralPath $DumpFile)) {
    throw "Dump file not found: $DumpFile"
}
if (-not (Test-Path -LiteralPath $envFile) -or -not (Test-Path -LiteralPath $mysqlRootEnvFile)) {
    throw 'Missing .env or .mysql-root.env.'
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
$rootEnv = Read-DotEnvMap -Path $mysqlRootEnvFile

$dbName = if ($appEnv.ContainsKey('DB_DATABASE') -and $appEnv['DB_DATABASE']) { $appEnv['DB_DATABASE'] } else { 'dt05' }
$rootPass = $rootEnv['MYSQL_ROOT_PASSWORD']
if (-not $rootPass) {
    throw 'MYSQL_ROOT_PASSWORD is empty.'
}

$containerTmp = '/tmp/dt05_restore_input.sql'

Push-Location $projectRoot
try {
    Write-Host "[1/2] Restoring full backup from '$DumpFile'..."
    & docker compose cp "$DumpFile" "db:$containerTmp"
    if ($LASTEXITCODE -ne 0) {
        throw "Failed to copy dump file into db container."
    }

    # Nạp file full dump bằng tài khoản DBA khẩn cấp (root)
    $restoreCmd = "mysql --protocol=TCP --host=127.0.0.1 --user=root --default-character-set=utf8mb4 < $containerTmp && rm -f $containerTmp"
    & docker compose exec -T -e "MYSQL_PWD=$rootPass" db sh -c $restoreCmd
    if ($LASTEXITCODE -ne 0) {
        throw "Full restore failed with exit code $LASTEXITCODE."
    }
    Write-Host "Full backup restored cleanly."

    if ($BinlogFiles -and $BinlogFiles.Count -gt 0) {
        Write-Host "[2/2] Replaying binary logs ($($BinlogFiles -join ', ')) for Point-in-Time Recovery..."

        # Image mysql:8.4.13 minimal khong kem san mysqlbinlog; tu dong bo sung tu RPM chinh thuc neu thieu.
        $ensureBinlogCmd = 'if ! command -v mysqlbinlog >/dev/null 2>&1; then microdnf install -y cpio >/dev/null 2>&1 && curl -fsSL -o /tmp/mc.rpm https://repo.mysql.com/yum/mysql-8.4-community/el/9/x86_64/mysql-community-client-8.4.13-1.el9.x86_64.rpm && rpm2cpio /tmp/mc.rpm | (cd /tmp && cpio -idmu ./usr/bin/mysqlbinlog 2>/dev/null) && mv /tmp/usr/bin/mysqlbinlog /usr/local/bin/mysqlbinlog && chmod +x /usr/local/bin/mysqlbinlog && rm -rf /tmp/mc.rpm /tmp/usr; fi'
        & docker compose exec -T db sh -c $ensureBinlogCmd
        if ($LASTEXITCODE -ne 0) {
            throw "Failed to ensure mysqlbinlog in db container."
        }

        $binlogArgs = @("mysqlbinlog", "--database=$dbName")
        if ($StartPosition -gt 0) {
            $binlogArgs += "--start-position=$StartPosition"
        }
        if ($StopPosition -gt 0) {
            $binlogArgs += "--stop-position=$StopPosition"
        }
        if ($StopDatetime) {
            $binlogArgs += "--stop-datetime=$StopDatetime"
        }
        foreach ($bf in $BinlogFiles) {
            $binlogArgs += "/var/lib/mysql/$bf"
        }

        $escapedArgs = ($binlogArgs | ForEach-Object { "'$_'" }) -join ' '
        $replaySqlFile = '/tmp/dt05_pitr_replay.sql'
        $extractCmd = "$escapedArgs > $replaySqlFile"
        & docker compose exec -T db sh -c $extractCmd
        if ($LASTEXITCODE -ne 0) {
            throw "mysqlbinlog extraction failed with exit code $LASTEXITCODE."
        }

        $applyCmd = "mysql --protocol=TCP --host=127.0.0.1 --user=root --default-character-set=utf8mb4 < $replaySqlFile && rm -f $replaySqlFile"
        & docker compose exec -T -e "MYSQL_PWD=$rootPass" db sh -c $applyCmd
        if ($LASTEXITCODE -ne 0) {
            throw "Binlog replay failed with exit code $LASTEXITCODE."
        }
        Write-Host "Binlog replay completed successfully."
    }
    else {
        Write-Host "[2/2] No binlog files specified; skipped binlog replay."
    }
}
finally {
    Pop-Location
}
