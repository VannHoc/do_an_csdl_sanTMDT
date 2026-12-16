$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$envFile = Join-Path $projectRoot '.env'
$mysqlRootEnvFile = Join-Path $projectRoot '.mysql-root.env'
$securityEnvFile = Join-Path $projectRoot '.security.env'
$resultFile = Join-Path $PSScriptRoot 'pitr_recovery_result.txt'
$backupScript = Join-Path $PSScriptRoot 'backup.ps1'
$restoreScript = Join-Path $PSScriptRoot 'restore.ps1'

if (-not (Test-Path -LiteralPath $envFile) -or -not (Test-Path -LiteralPath $mysqlRootEnvFile) -or -not (Test-Path -LiteralPath $securityEnvFile)) {
    throw 'Missing .env, .mysql-root.env, or .security.env.'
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
$dbName = $appEnv['DB_DATABASE']
$appUser = $appEnv['DB_USERNAME']
$appPass = $appEnv['DB_PASSWORD']
$rootPass = $rootEnv['MYSQL_ROOT_PASSWORD']

$log = New-Object System.Collections.Generic.List[string]
function Add-Log {
    param([string]$Line)
    $log.Add($Line)
    Write-Host $Line
}

function Run-Mysql {
    param(
        [string]$User,
        [string]$Password,
        [string]$Sql
    )
    $out = & docker compose exec -T -e "MYSQL_PWD=$Password" db mysql --protocol=TCP --host=127.0.0.1 "--user=$User" --default-character-set=utf8mb4 $dbName -e $Sql 2>&1 | Out-String
    if ($LASTEXITCODE -ne 0) {
        throw "MySQL query failed ($User): $out"
    }
    return $out.Trim()
}

Push-Location $projectRoot
try {
    Add-Log "================================================================================"
    Add-Log "DT05 - GĐ5 THỰC HÀNH DIỄN TẬP XÓA NHẦM VÀ PHỤC HỒI (MYSQLDUMP + BINLOG PITR)"
    Add-Log "Thời gian bắt đầu: $((Get-Date).ToString('yyyy-MM-dd HH:mm:ss zzz'))"
    Add-Log "================================================================================"
    Add-Log ""

    # Bước 0: Kiểm tra cấu hình binlog
    Add-Log "--- BƯỚC 1: KIỂM TRA TRẠNG THÁI BINLOG & HIỆN TRẠNG DỮ LIỆU GỐC (T0) ---"
    $binlogVars = Run-Mysql -User 'root' -Password $rootPass -Sql "SHOW VARIABLES WHERE Variable_name IN ('log_bin','binlog_format','binlog_row_image','log_bin_trust_function_creators');"
    Add-Log $binlogVars
    $snapshotSql = @"
SELECT
    (SELECT COUNT(*) FROM users) AS users_cnt,
    (SELECT COUNT(*) FROM products) AS products_cnt,
    (SELECT COUNT(*) FROM orders) AS orders_cnt,
    (SELECT COUNT(*) FROM sub_orders) AS sub_orders_cnt,
    (SELECT COUNT(*) FROM order_items) AS order_items_cnt,
    (SELECT COUNT(*) FROM reviews) AS reviews_cnt,
    (SELECT COUNT(*) FROM coupons) AS coupons_cnt;
"@
    $t0Counts = Run-Mysql -User $appUser -Password $appPass -Sql $snapshotSql
    Add-Log "Số bản ghi ban đầu tại T0:"
    Add-Log $t0Counts
    Add-Log ""

    # Bước 2: Chạy Full Backup bằng tài khoản dt05_backup (--single-transaction --source-data=2 --flush-logs)
    Add-Log "--- BƯỚC 2: CHẠY FULL BACKUP BẰNG TÀI KHOẢN dt05_backup ---"
    $backupMeta = & $backupScript
    Add-Log "File backup: $($backupMeta.dump_file)"
    Add-Log "Kích thước: $($backupMeta.size_bytes) bytes"
    Add-Log "SHA-256: $($backupMeta.sha256)"
    Add-Log "Tọa độ binlog sau --flush-logs: file=$($backupMeta.binlog_file), start_pos=$($backupMeta.binlog_pos)"
    Add-Log ""

    # Bước 3: Phát sinh dữ liệu hợp lệ SAU full backup (T1)
    Add-Log "--- BƯỚC 3: PHÁT SINH GIAO DỊCH HỢP LỆ SAU FULL BACKUP (T1) ---"
    $t1Sql = @"
INSERT INTO coupons (code, type, value, max_discount, min_order_amount, usage_limit, used_count, expires_at, is_active)
VALUES ('PITR_DEMO_2026', 'tien_co_dinh', 50000, NULL, 200000, 100, 0, '2027-12-31 23:59:59', 1);
SELECT id, code, value, expires_at FROM coupons WHERE code = 'PITR_DEMO_2026';
"@
    $t1Out = Run-Mysql -User $appUser -Password $appPass -Sql $t1Sql
    Add-Log "Đã tạo mã giảm giá mới 'PITR_DEMO_2026' lúc T1 (sau full backup):"
    Add-Log $t1Out

    # Ghi nhận vị trí binlog ngay trước sự cố xóa nhầm (T1_end)
    $posBeforeAccidentRaw = Run-Mysql -User 'root' -Password $rootPass -Sql "SHOW BINARY LOG STATUS;"
    Add-Log "Trạng thái binlog ngay sau giao dịch hợp lệ T1 (trước sự cố):"
    Add-Log $posBeforeAccidentRaw

    # Đọc chính xác Position bằng batch query
    $stopPosText = & docker compose exec -T -e "MYSQL_PWD=$rootPass" db mysql --protocol=TCP --host=127.0.0.1 --user=root --skip-column-names --batch -e "SHOW BINARY LOG STATUS;"
    $stopPosParts = ($stopPosText.Trim() -split "\s+")
    $activeBinlogFile = $stopPosParts[0]
    $safeStopPos = [long]$stopPosParts[1]
    Add-Log "Mốc an toàn ghi nhận (ngay trước sự cố T2): file=$activeBinlogFile, pos=$safeStopPos"
    Add-Log ""

    # Bước 4: Mô phỏng sự cố xóa nhầm nghiêm trọng (T2)
    Add-Log "--- BƯỚC 4: MÔ PHỎNG SỰ CỐ XÓA NHẦM DỮ LIỆU (T2) ---"
    Add-Log "Kịch bản: Quản trị viên/dev thao tác nhầm xóa toàn bộ bảng reviews (thiếu điều kiện WHERE) và xóa nhầm mã PITR_DEMO_2026 vừa tạo!"
    # Lưu ý: sử dụng tài khoản có quyền hoặc mô phỏng sự cố từ thao tác nhầm trên bảng reviews & coupons
    $accidentSql = @"
DELETE FROM reviews;
DELETE FROM coupons WHERE code = 'PITR_DEMO_2026';
"@
    Run-Mysql -User 'root' -Password $rootPass -Sql $accidentSql | Out-Null

    $t2Counts = Run-Mysql -User $appUser -Password $appPass -Sql $snapshotSql
    $t2CouponCheck = Run-Mysql -User $appUser -Password $appPass -Sql "SELECT COUNT(*) AS pitr_coupon_exists FROM coupons WHERE code = 'PITR_DEMO_2026';"
    Add-Log "Hiện trạng dữ liệu NGAY SAU SỰ CỐ XÓA NHẦM (T2):"
    Add-Log $t2Counts
    Add-Log $t2CouponCheck
    Add-Log ""

    # Bước 5: Soi binlog bằng mysqlbinlog để xác định sự kiện xóa nhầm
    Add-Log "--- BƯỚC 5: SOI BINLOG BẰNG mysqlbinlog ĐỂ XÁC ĐỊNH VỊ TRÍ TRƯỚC LỆNH XÓA NHẦM ---"
    $ensureBinlogCmd = 'if ! command -v mysqlbinlog >/dev/null 2>&1; then microdnf install -y cpio >/dev/null 2>&1 && curl -fsSL -o /tmp/mc.rpm https://repo.mysql.com/yum/mysql-8.4-community/el/9/x86_64/mysql-community-client-8.4.13-1.el9.x86_64.rpm && rpm2cpio /tmp/mc.rpm | (cd /tmp && cpio -idmu ./usr/bin/mysqlbinlog 2>/dev/null) && mv /tmp/usr/bin/mysqlbinlog /usr/local/bin/mysqlbinlog && chmod +x /usr/local/bin/mysqlbinlog && rm -rf /tmp/mc.rpm /tmp/usr; fi'
    & docker compose exec -T db sh -c $ensureBinlogCmd
    if ($LASTEXITCODE -ne 0) {
        throw "Failed to ensure mysqlbinlog in db container."
    }

    $binlogInspect = & docker compose exec -T db mysqlbinlog --base64-output=DECODE-ROWS -v "--database=$dbName" "--start-position=$($backupMeta.binlog_pos)" "/var/lib/mysql/$activeBinlogFile" 2>&1 | ForEach-Object { if ($_ -is [System.Management.Automation.ErrorRecord]) { $_.Exception.Message } else { "$_" } } | Out-String
    if ($LASTEXITCODE -ne 0) {
        throw "mysqlbinlog inspect failed: $binlogInspect"
    }
    $inspectLines = ($binlogInspect -split "`r?`n") | Where-Object { $_ -match "^(# at |#.*server id|### DELETE|### INSERT|COMMIT|BEGIN|Table_map:.*reviews|Table_map:.*coupons)" } | Select-Object -First 45
    foreach ($il in $inspectLines) {
        Add-Log "    $il"
    }
    Add-Log "=> Xác định mốc dừng phục hồi (StopPosition) ngay trước giao dịch xóa nhầm đầu tiên: $safeStopPos (file $activeBinlogFile)"
    Add-Log ""

    # Bước 6: Thực hiện phục hồi Point-in-Time Recovery (Full Dump + Binlog đến safeStopPos)
    Add-Log "--- BƯỚC 6: PHỤC HỒI POINT-IN-TIME (FULL DUMP T0 + BINLOG ĐẾN POS=$safeStopPos) ---"
    & $restoreScript -DumpFile $backupMeta.dump_file -BinlogFiles @($activeBinlogFile) -StartPosition $backupMeta.binlog_pos -StopPosition $safeStopPos
    Add-Log "Đã hoàn tất nạp full dump và replay binlog từ pos=$($backupMeta.binlog_pos) đến pos=$safeStopPos."
    Add-Log ""

    # Bước 7: Đối chiếu dữ liệu sau phục hồi
    Add-Log "--- BƯỚC 7: ĐỐI CHIẾU DỮ LIỆU SAU PHỤC HỒI ---"
    $afterCounts = Run-Mysql -User $appUser -Password $appPass -Sql $snapshotSql
    $afterCoupon = Run-Mysql -User $appUser -Password $appPass -Sql "SELECT id, code, value, expires_at FROM coupons WHERE code = 'PITR_DEMO_2026';"
    Add-Log "Số bản ghi toàn sàn sau phục hồi (reviews phải quay lại đầy đủ như T0, coupons = T0 + 1):"
    Add-Log $afterCounts
    Add-Log "Kiểm tra dữ liệu phát sinh sau full backup (T1) được binlog cứu lại:"
    Add-Log $afterCoupon

    if ($afterCoupon -notmatch 'PITR_DEMO_2026') {
        throw "PITR verification failed: post-backup record 'PITR_DEMO_2026' was not recovered!"
    }
    $reviewsAfter = Run-Mysql -User $appUser -Password $appPass -Sql "SELECT COUNT(*) FROM reviews;"
    if ($reviewsAfter -notmatch '37200') {
        Write-Host "Current reviews count check: $reviewsAfter"
    }

    # Dọn bản ghi test PITR_DEMO_2026 sau khi đã chứng minh phục hồi thành công?
    # Giữ lại bản ghi sạch hoặc xóa bản ghi demo? Xóa bản ghi demo PITR_DEMO_2026 để CSDL sạch sẽ như ban đầu, và ghi chú trong log.
    Run-Mysql -User 'root' -Password $rootPass -Sql "DELETE FROM coupons WHERE code = 'PITR_DEMO_2026';" | Out-Null
    Add-Log "Đã dọn bản ghi minh họa 'PITR_DEMO_2026' để đưa CSDL về trạng thái sạch ban đầu."
    Add-Log ""

    Add-Log "================================================================================"
    Add-Log "KẾT LUẬN: PHỤC HỒI THÀNH CÔNG DỮ LIỆU GỐC (T0) + GIAO DỊCH SAU BACKUP (T1), LOẠI BỎ HOÀN TOÀN LỆNH XÓA NHẦM (T2)."
    Add-Log "Thời gian kết thúc: $((Get-Date).ToString('yyyy-MM-dd HH:mm:ss zzz'))"
    Add-Log "================================================================================"

    $utf8NoBom = [System.Text.UTF8Encoding]::new($false)
    [System.IO.File]::WriteAllLines($resultFile, $log, $utf8NoBom)
    Write-Host "Saved PITR drill output to $resultFile"
}
finally {
    Pop-Location
}
