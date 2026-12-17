# GĐ5 — Sao lưu & Phục hồi Point-in-Time (`database/backup/`)

Thư mục này triển khai quy trình **Backup & Restore (`mysqldump` + Binary Log)** cho hệ thống CSDL **DT05** (MySQL 8.4.13 LTS).

## 1. Chiến lược sao lưu và phục hồi

- **Full Backup (`backup.ps1`)**:
  - Sử dụng tài khoản chuyên biệt `dt05_backup` (quyền tối thiểu, không dùng `root`).
  - Dùng `mysqldump` với các tham số quan trọng:
    - `--single-transaction`: Tạo snapshot nhất quán cho bảng InnoDB mà không khóa ghi toàn bộ ứng dụng.
    - `--routines --triggers --events`: Bảo toàn đủ 3 view, 2 function, 3 trigger và 3 stored procedure của GĐ4.
    - `--source-data=2`: Tự động ghi chú thích tọa độ binlog (`SOURCE_LOG_FILE`, `SOURCE_LOG_POS`) tại thời điểm snapshot vào đầu file dump.
    - `--flush-logs`: Xoay sang file binlog mới ngay khi lấy snapshot để cô lập toàn bộ thay đổi phát sinh sau thời điểm backup.
  - Tự động tính mã băm **SHA-256** và lưu metadata `.meta.json` đi kèm.
- **Restore & Point-in-Time Recovery (`restore.ps1`)**:
  - Nạp lại bản Full Backup `.sql` để đưa CSDL về trạng thái sạch tại $T_0$.
  - Kết hợp `mysqlbinlog --database=dt05 --start-position=... --stop-position=...` (hoặc `--stop-datetime=...`) để phát lại các giao dịch hợp lệ phát sinh sau lúc backup ($T_1$) và dừng lại **ngay trước** giao dịch xóa nhầm ($T_2$).
  - Lưu ý kỹ thuật: Image chính thức `mysql:8.4.13` dùng gói `mysql-community-server-minimal` (chỉ có `mysql`, `mysqldump`, chưa kèm sẵn `mysqlbinlog`), nên `restore.ps1` và `practice_pitr_recovery.ps1` tự động kiểm tra và bổ sung binary `mysqlbinlog 8.4.13` chính thức từ repo MySQL Community nếu container chưa có.

## 2. Hướng dẫn chạy

### Sao lưu toàn bộ (Full Backup)

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\database\backup\backup.ps1
```

### Phục hồi (Full hoặc PITR)

```powershell
# Chỉ phục hồi từ file full dump
powershell -NoProfile -ExecutionPolicy Bypass -File .\database\backup\restore.ps1 -DumpFile .\database\backup\dumps\dt05_full_YYYYMMDD_HHMMSS.sql

# Phục hồi kết hợp binlog đến vị trí an toàn
powershell -NoProfile -ExecutionPolicy Bypass -File .\database\backup\restore.ps1 `
    -DumpFile .\database\backup\dumps\dt05_full_YYYYMMDD_HHMMSS.sql `
    -BinlogFiles @('binlog.000003') `
    -StartPosition 158 `
    -StopPosition 1024
```

### Chạy kịch bản thực hành xóa nhầm & phục hồi PITR

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\database\backup\practice_pitr_recovery.ps1
```

Kết quả chạy thực tế được lưu tại `pitr_recovery_result.txt`. Các file dump `.sql` trong `database/backup/dumps/` được Git bỏ qua để tránh đưa file dung lượng lớn lên repository.
