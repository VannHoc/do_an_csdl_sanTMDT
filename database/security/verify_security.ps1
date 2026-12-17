$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$envFile = Join-Path $projectRoot '.env'
$mysqlRootEnvFile = Join-Path $projectRoot '.mysql-root.env'
$securityEnvFile = Join-Path $projectRoot '.security.env'
$resultFile = Join-Path $PSScriptRoot 'security_verification_result.txt'

if (-not (Test-Path -LiteralPath $envFile) -or -not (Test-Path -LiteralPath $mysqlRootEnvFile) -or -not (Test-Path -LiteralPath $securityEnvFile)) {
    throw 'Missing .env, .mysql-root.env, or .security.env. Run scripts/setup.ps1 and database/security/apply_security.ps1 first.'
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
$secEnv = Read-DotEnvMap -Path $securityEnvFile

$dbName = $appEnv['DB_DATABASE']
$appUser = $appEnv['DB_USERNAME']
$appPass = $appEnv['DB_PASSWORD']
$rootPass = $rootEnv['MYSQL_ROOT_PASSWORD']
$migUser = $secEnv['DB_MIGRATOR_USERNAME']
$migPass = $secEnv['DB_MIGRATOR_PASSWORD']
$anaUser = $secEnv['DB_ANALYST_USERNAME']
$anaPass = $secEnv['DB_ANALYST_PASSWORD']
$bakUser = $secEnv['DB_BACKUP_USERNAME']
$bakPass = $secEnv['DB_BACKUP_PASSWORD']

$report = New-Object System.Collections.Generic.List[string]
$failures = 0

function Log-Line {
    param([string]$Text)
    $report.Add($Text)
    Write-Host $Text
}

function Invoke-MysqlQuery {
    param(
        [string]$User,
        [string]$Password,
        [string]$Database,
        [string]$Sql
    )
    $oldPref = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $argsList = @('compose', 'exec', '-T', '-e', "MYSQL_PWD=$Password", 'db', 'mysql', '--protocol=TCP', '--host=127.0.0.1', "--user=$User", '--default-character-set=utf8mb4')
        if ($Database) { $argsList += $Database }
        $argsList += @('-e', $Sql)
        $rawOutput = & docker @argsList 2>&1 | ForEach-Object {
            if ($_ -is [System.Management.Automation.ErrorRecord]) { $_.Exception.Message } else { "$_" }
        }
        $output = ($rawOutput -join "`n").Trim()
        $code = $LASTEXITCODE
        return [PSCustomObject]@{
            ExitCode = $code
            Output   = $output.Trim()
        }
    }
    finally {
        $ErrorActionPreference = $oldPref
    }
}

function Assert-SqlCase {
    param(
        [string]$Name,
        [string]$User,
        [string]$Password,
        [string]$Database,
        [string]$Sql,
        [bool]$ExpectSuccess
    )
    $res = Invoke-MysqlQuery -User $User -Password $Password -Database $Database -Sql $Sql
    $passed = if ($ExpectSuccess) { $res.ExitCode -eq 0 } else { $res.ExitCode -ne 0 }
    $status = if ($passed) { 'PASS' } else { 'FAIL'; $script:failures++ }
    $expectedLabel = if ($ExpectSuccess) { 'ALLOW' } else { 'DENY' }
    Log-Line "[$status] ($expectedLabel) $Name"
    if ($res.Output) {
        foreach ($line in ($res.Output -split "`r?`n")) {
            Log-Line "    $line"
        }
    }
}

Push-Location $projectRoot
try {
    $timestamp = (Get-Date).ToString('yyyy-MM-dd HH:mm:ss zzz')
    Log-Line "================================================================================"
    Log-Line "DT05 - GĐ5 KIỂM CHỨNG PHÂN QUYỀN & BẢO MẬT CSDL (MYSQL 8.4.13)"
    Log-Line "Thời gian chạy: $timestamp"
    Log-Line "================================================================================"
    Log-Line ""

    Log-Line "--- 1. KIỂM TRA VAI TRÒ & QUYỀN HIỆU LỰC (SHOW GRANTS) ---"
    foreach ($u in @($appUser, $migUser, $anaUser, $bakUser)) {
        $grants = Invoke-MysqlQuery -User 'root' -Password $rootPass -Database $dbName -Sql "SHOW GRANTS FOR '$u'@'%'; SHOW GRANTS FOR '$u'@'%' USING 'role_$u';"
        Log-Line "[INFO] Grants of ${u}:"
        if ($grants.Output) {
            foreach ($line in ($grants.Output -split "`r?`n")) {
                Log-Line "    $line"
            }
        }
    }
    Log-Line ""

    Log-Line "--- 2. KIỂM THỬ QUYỀN TỐI THIỂU TÀI KHOẢN APP ($appUser) ---"
    Assert-SqlCase -Name "app SELECT v_sellable_products" -User $appUser -Password $appPass -Database $dbName -Sql "SELECT COUNT(*) AS sellable_count FROM v_sellable_products;" -ExpectSuccess $true
    Assert-SqlCase -Name "app CALL sp_reconcile_shop_revenue" -User $appUser -Password $appPass -Database $dbName -Sql "CALL sp_reconcile_shop_revenue(1, '2026-01-01 00:00:00', '2026-12-31 23:59:59');" -ExpectSuccess $true
    Assert-SqlCase -Name "app CREATE TABLE (bi chan DDL)" -User $appUser -Password $appPass -Database $dbName -Sql "CREATE TABLE _sec_test_app (id INT PRIMARY KEY);" -ExpectSuccess $false
    Assert-SqlCase -Name "app ALTER TABLE users (bi chan DDL)" -User $appUser -Password $appPass -Database $dbName -Sql "ALTER TABLE users ADD COLUMN _tmp INT NULL;" -ExpectSuccess $false
    Assert-SqlCase -Name "app DROP TABLE categories (bi chan DDL)" -User $appUser -Password $appPass -Database $dbName -Sql "DROP TABLE categories;" -ExpectSuccess $false
    Assert-SqlCase -Name "app DELETE FROM sub_order_status_logs (bi chan xoa audit log)" -User $appUser -Password $appPass -Database $dbName -Sql "DELETE FROM sub_order_status_logs WHERE id = 1;" -ExpectSuccess $false
    Assert-SqlCase -Name "app UPDATE reviews (bi chan sua danh gia bat bien Q10)" -User $appUser -Password $appPass -Database $dbName -Sql "UPDATE reviews SET rating = 1 WHERE order_item_id = 1;" -ExpectSuccess $false
    Assert-SqlCase -Name "app DELETE FROM users (bi chan xoa cung tai khoan)" -User $appUser -Password $appPass -Database $dbName -Sql "DELETE FROM users WHERE id = 3;" -ExpectSuccess $false
    Assert-SqlCase -Name "app SELECT mysql.user (bi chan doc bang he thong)" -User $appUser -Password $appPass -Database $dbName -Sql "SELECT User, Host FROM mysql.user LIMIT 5;" -ExpectSuccess $false
    Log-Line ""

    Log-Line "--- 3. KIỂM THỬ TÀI KHOẢN MIGRATION TÁCH BIỆT ($migUser) ---"
    Assert-SqlCase -Name "migrator CREATE + ALTER + DROP bang tam _sec_mig_probe" -User $migUser -Password $migPass -Database $dbName -Sql "CREATE TABLE _sec_mig_probe (id INT PRIMARY KEY); ALTER TABLE _sec_mig_probe ADD COLUMN note VARCHAR(50); DROP TABLE _sec_mig_probe;" -ExpectSuccess $true
    Assert-SqlCase -Name "migrator CREATE USER (bi chan quyen quan tri he thong)" -User $migUser -Password $migPass -Database $dbName -Sql "CREATE USER '_illegal_user'@'%' IDENTIFIED BY 'Test@12345';" -ExpectSuccess $false
    Assert-SqlCase -Name "migrator GRANT OPTION (bi chan cap quyen cho user khac)" -User $migUser -Password $migPass -Database $dbName -Sql "GRANT SELECT ON dt05.* TO '$anaUser'@'%';" -ExpectSuccess $false
    Log-Line ""

    Log-Line "--- 4. KIỂM THỬ TÀI KHOẢN BÁO CÁO CHỈ ĐỌC ($anaUser) ---"
    Assert-SqlCase -Name "analyst SELECT v_public_users_safe (che email & password_hash)" -User $anaUser -Password $anaPass -Database $dbName -Sql "SELECT id, name, masked_email, role FROM v_public_users_safe LIMIT 3;" -ExpectSuccess $true
    Assert-SqlCase -Name "analyst SELECT v_shop_revenue_summary" -User $anaUser -Password $anaPass -Database $dbName -Sql "SELECT shop_id, shop_name, total_revenue_vnd FROM v_shop_revenue_summary ORDER BY total_revenue_vnd DESC LIMIT 3;" -ExpectSuccess $true
    Assert-SqlCase -Name "analyst SELECT users.password_hash truc tiep (bi chan)" -User $anaUser -Password $anaPass -Database $dbName -Sql "SELECT id, email, password_hash FROM users LIMIT 1;" -ExpectSuccess $false
    Assert-SqlCase -Name "analyst INSERT coupons (bi chan ghi)" -User $anaUser -Password $anaPass -Database $dbName -Sql "INSERT INTO coupons (code, type, value, usage_limit, expires_at) VALUES ('ILLEGAL', 'tien_co_dinh', 1000, 1, '2027-01-01 00:00:00');" -ExpectSuccess $false
    Assert-SqlCase -Name "analyst UPDATE products (bi chan sua)" -User $anaUser -Password $anaPass -Database $dbName -Sql "UPDATE products SET name = 'hacked' WHERE id = 1;" -ExpectSuccess $false
    Log-Line ""

    Log-Line "--- 5. KIỂM THỬ TÀI KHOẢN SAO LƯU ($bakUser) ---"
    Assert-SqlCase -Name "backup SHOW BINARY LOG STATUS" -User $bakUser -Password $bakPass -Database $dbName -Sql "SHOW BINARY LOG STATUS;" -ExpectSuccess $true
    Assert-SqlCase -Name "backup DELETE FROM orders (bi chan ghi/xoa)" -User $bakUser -Password $bakPass -Database $dbName -Sql "DELETE FROM orders WHERE id = 1;" -ExpectSuccess $false
    Log-Line ""

    Log-Line "--- 6. MINH HỌA REVOKE TRỰC TIẾP TRÊN TÀI KHOẢN/VAI TRÒ ---"
    Assert-SqlCase -Name "DBA REVOKE EXECUTE fn_calc_coupon_discount FROM role_dt05_analyst" -User 'root' -Password $rootPass -Database $dbName -Sql "REVOKE EXECUTE ON FUNCTION dt05.fn_calc_coupon_discount FROM 'role_dt05_analyst';" -ExpectSuccess $true
    Assert-SqlCase -Name "analyst goi fn_calc_coupon_discount sau REVOKE (bi chan)" -User $anaUser -Password $anaPass -Database $dbName -Sql "SELECT fn_calc_coupon_discount(1, 500000);" -ExpectSuccess $false
    Assert-SqlCase -Name "DBA GRANT lai EXECUTE fn_calc_coupon_discount TO role_dt05_analyst" -User 'root' -Password $rootPass -Database $dbName -Sql "GRANT EXECUTE ON FUNCTION dt05.fn_calc_coupon_discount TO 'role_dt05_analyst';" -ExpectSuccess $true
    Assert-SqlCase -Name "analyst goi fn_calc_coupon_discount sau GRANT lai (hop le)" -User $anaUser -Password $anaPass -Database $dbName -Sql "SELECT fn_calc_coupon_discount(1, 500000) AS discount_vnd;" -ExpectSuccess $true
    Log-Line ""

    Log-Line "--- 7. KIỂM TRA BĂM MẬT KHẨU (BCRYPT/ARGON2) & PHÂN TÁCH KẾT NỐI LARAVEL ---"
    Assert-SqlCase -Name "Kiem tra dinh dang password_hash trong users (bcrypt `$2y`$)" -User 'root' -Password $rootPass -Database $dbName -Sql "SELECT LEFT(password_hash, 7) AS hash_prefix, COUNT(*) AS total FROM users GROUP BY LEFT(password_hash, 7);" -ExpectSuccess $true

    $migrateStatus = & docker compose exec -T -e "DB_MIGRATOR_USERNAME=$migUser" -e "DB_MIGRATOR_PASSWORD=$migPass" app php artisan migrate:status --database=mysql_migrator 2>&1 | ForEach-Object {
        if ($_ -is [System.Management.Automation.ErrorRecord]) { $_.Exception.Message } else { "$_" }
    } | Out-String
    $migCode = $LASTEXITCODE
    Log-Line "[$(if ($migCode -eq 0) { 'PASS' } else { 'FAIL'; $script:failures++ })] Chay 'php artisan migrate:status --database=mysql_migrator' bang tai khoan tach biet $migUser (khong dung root)"
    foreach ($line in ($migrateStatus.Trim() -split "`r?`n")) {
        Log-Line "    $line"
    }
    Log-Line ""

    Log-Line "================================================================================"
    Log-Line "TỔNG KẾT KIỂM CHỨNG BẢO MẬT: $(if ($failures -eq 0) { 'TẤT CẢ ĐẠT (0 LỖI)' } else { "CÓ $failures CA THẤT BẠI" })"
    Log-Line "================================================================================"

    $utf8NoBom = [System.Text.UTF8Encoding]::new($false)
    [System.IO.File]::WriteAllLines($resultFile, $report, $utf8NoBom)

    if ($failures -gt 0) {
        throw "$failures security check(s) failed. See $resultFile"
    }
}
finally {
    Pop-Location
}
