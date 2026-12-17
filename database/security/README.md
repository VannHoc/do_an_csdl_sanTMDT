# GĐ5 — Phân quyền & Bảo mật CSDL (`database/security/`)

Thư mục này triển khai phần **Phân quyền & Bảo mật DBA** của GĐ5 cho hệ thống CSDL **DT05** (MySQL 8.4.13 LTS + Laravel 13).

## 1. Mô hình vai trò và tách biệt tài khoản (RBAC & Least Privilege)

Theo thiết kế tại `01_roles_and_privileges.sql`, hệ thống thiết lập **4 vai trò CSDL** (vượt mức tối thiểu 3 vai trò) và **4 tài khoản tách biệt**, **không sử dụng `root`** cho ứng dụng, migration, báo cáo hay sao lưu:

| Vai trò (`ROLE`) | Tài khoản (`USER`) | Mục đích | Quyền được cấp (`GRANT`) | Quyền bị chặn / thu hồi (`REVOKE`) |
|---|---|---|---|---|
| `role_dt05_app` | `dt05_app` | Tài khoản mặc định của ứng dụng Laravel (`DB_USERNAME`) | `SELECT/INSERT/UPDATE` trên bảng nghiệp vụ; `DELETE` chỉ trên giỏ hàng, danh mục, sản phẩm/thuộc tính/biến thể và bảng hạ tầng Laravel; `SELECT` 3 view; `EXECUTE` 3 procedure + 2 function; `SELECT` bảng `migrations` | Thu hồi toàn bộ `ALL PRIVILEGES ON dt05.*` do Docker MySQL cấp sẵn lúc init. Cấm mọi lệnh DDL (`CREATE`, `ALTER`, `DROP`, `TRIGGER`), cấm `DELETE` trên `users`, `shops`, `orders`, `sub_orders`, `order_items`, `payments`, `reviews`, `sub_order_status_logs`, cấm `UPDATE` trên `reviews` (Q10) và `sub_order_status_logs` (audit log) |
| `role_dt05_migrator` | `dt05_migrator` | Tài khoản tách biệt để chạy `php artisan migrate` / seeder / DDL | `SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, CREATE VIEW, SHOW VIEW, CREATE ROUTINE, ALTER ROUTINE, EXECUTE, TRIGGER` trên `dt05.*` | Không có quyền toàn cục (`*.*`), không có `GRANT OPTION`, `CREATE USER`, `SUPER`, `SHUTDOWN`, không truy cập `mysql.*` |
| `role_dt05_analyst` | `dt05_analyst` | Tài khoản tra cứu, báo cáo, đối soát chỉ đọc | `SELECT` trên 3 view (`v_public_users_safe`, `v_sellable_products`, `v_shop_revenue_summary`) và các bảng nghiệp vụ không nhạy cảm; `EXECUTE` `sp_reconcile_shop_revenue`, `fn_calc_coupon_discount`, `fn_order_aggregate_status` | **Không có `SELECT` trực tiếp trên bảng `users`** (buộc truy cập qua `v_public_users_safe` để che `password_hash`, email gốc và thông tin khóa); cấm hoàn toàn `INSERT/UPDATE/DELETE/DDL` |
| `role_dt05_backup` | `dt05_backup` | Tài khoản chuyên biệt cho `mysqldump` + binlog | `SELECT, SHOW VIEW, TRIGGER, LOCK TABLES, EVENT` trên `dt05.*`; `PROCESS, RELOAD, REPLICATION CLIENT, BACKUP_ADMIN, SHOW_ROUTINE` trên `*.*` | Cấm hoàn toàn `INSERT, UPDATE, DELETE, CREATE, ALTER, DROP` |

## 2. Băm mật khẩu và truy vấn tham số hóa

- **Băm mật khẩu (bcrypt/Argon2):**
  - Cấu hình `.env.example` đặt `BCRYPT_ROUNDS=12`.
  - Model `App\Models\User` khai báo `protected $authPasswordName = 'password_hash'` và ép kiểu `'password_hash' => 'hashed'` (tự động băm bcrypt/Argon2 qua `Hash` facade khi gán giá trị).
  - `Database\Seeders\UserAndShopSeeder` dùng `Hash::make(...)` sinh chuỗi băm chuẩn `$2y$12$...` cho toàn bộ 3.000 tài khoản mẫu.
- **Truy vấn tham số hóa:**
  - Tầng ứng dụng sử dụng Laravel Eloquent / Query Builder (truyền tham số qua PDO prepared statement binding `?`), không ghép chuỗi SQL thô từ dữ liệu người dùng.
  - Các Stored Procedure GĐ4 (`sp_place_order_from_cart`, `sp_cancel_sub_order`, `sp_reconcile_shop_revenue`) nhận tham số định kiểu chặt (`IN p_...`) và thực thi hoàn toàn không ghép chuỗi động (`PREPARE` từ chuỗi đầu vào).

## 3. Hướng dẫn áp dụng và kiểm chứng

Yêu cầu đã chạy `scripts/setup.ps1` và hai container `db`, `app` đang chạy (`healthy`).

1. **Áp dụng phân quyền tối thiểu** (tự động tạo `.security.env` được Git bỏ qua, thu hồi quyền dư của `dt05_app`, thiết lập 4 roles + 4 users):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\database\security\apply_security.ps1
```

2. **Chạy kiểm thử tự động toàn bộ ca ALLOW/DENY + REVOKE + bcrypt + `dt05_migrator`** (kết quả thật lưu vào `security_verification_result.txt`):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\database\security\verify_security.ps1
```

> Lưu ý bảo mật: Không commit `.env`, `.mysql-root.env`, `.security.env` hoặc in nội dung chứa mật khẩu lên Git hay báo cáo.
