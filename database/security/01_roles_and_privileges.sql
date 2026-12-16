-- ============================================================================
-- DT05 - GĐ5: THIẾT LẬP VAI TRÒ (RBAC) VÀ PHÂN QUYỀN TỐI THIỂU (GRANT / REVOKE)
-- Hệ quản trị: MySQL 8.4.13 LTS (CSDL: dt05)
-- Phụ trách: Đinh Văn Dương (Vận hành & Bảo mật DBA)
--
-- Mục tiêu bảo mật:
--   1. Thiết lập 4 vai trò CSDL tách biệt theo nguyên tắc quyền tối thiểu (Least Privilege):
--      - role_dt05_app     : Tài khoản chạy ứng dụng Laravel hàng ngày (chỉ DML tối thiểu + EXECUTE)
--      - role_dt05_migrator: Tài khoản triển khai migration/DDL/seeder (tách khỏi app, không dùng root)
--      - role_dt05_analyst : Tài khoản tra cứu/báo cáo chỉ đọc (che cột nhạy cảm bảng users)
--      - role_dt05_backup  : Tài khoản sao lưu mysqldump + đọc tọa độ binlog (chỉ đọc + backup)
--   2. Thu hồi (REVOKE) quyền ALL PRIVILEGES mặc định trên dt05.* của tài khoản app
--      (do Docker image mysql:8.4 tự động cấp khi khởi tạo từ biến MYSQL_USER).
--   3. Tách biệt tài khoản ứng dụng (dt05_app) và tài khoản migration (dt05_migrator);
--      tuyệt đối không dùng tài khoản root để chạy ứng dụng hay migration.
--
-- Lưu ý thực thi:
--   Script được áp dụng tự động bởi database/security/apply_security.ps1 (thay thế
--   placeholder mật khẩu từ file cục bộ .security.env được Git bỏ qua).
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `dt05`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_0900_ai_ci;

-- ----------------------------------------------------------------------------
-- 1. KHỞI TẠO CÁC VAI TRÒ CSDL (4 ROLES >= TỐI THIỂU 3 ROLES)
-- ----------------------------------------------------------------------------
CREATE ROLE IF NOT EXISTS
    'role_dt05_app',
    'role_dt05_migrator',
    'role_dt05_analyst',
    'role_dt05_backup';

-- Thu hồi trước mọi quyền cũ trên các role (đảm bảo script chạy lại idempotent)
REVOKE ALL PRIVILEGES, GRANT OPTION FROM
    'role_dt05_app',
    'role_dt05_migrator',
    'role_dt05_analyst',
    'role_dt05_backup';

-- ----------------------------------------------------------------------------
-- 2. PHÂN QUYỀN CHO TỪNG VAI TRÒ THEO QUYỀN TỐI THIỂU
-- ----------------------------------------------------------------------------

-- [2.1] role_dt05_app: Quyền DML chi tiết theo từng bảng nghiệp vụ (không có DDL)
-- Bảng tài khoản/gian hàng: cấm DELETE cứng để bảo toàn ràng buộc & lịch sử khóa
GRANT SELECT, INSERT, UPDATE ON `dt05`.`users` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE ON `dt05`.`shops` TO 'role_dt05_app';

-- Bảng danh mục & sản phẩm/biến thể/thuộc tính EAV + giỏ hàng
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`categories` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`products` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`product_attributes` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`product_variants` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`variant_attribute_values` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`cart_items` TO 'role_dt05_app';

-- Khuyến mãi & đơn hàng: bảo vệ tính bất biến dữ liệu giao dịch và nhật ký kiểm toán
GRANT SELECT, INSERT, UPDATE ON `dt05`.`coupons` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE ON `dt05`.`orders` TO 'role_dt05_app';
GRANT SELECT, INSERT ON `dt05`.`payments` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE ON `dt05`.`sub_orders` TO 'role_dt05_app';
GRANT SELECT, INSERT ON `dt05`.`order_items` TO 'role_dt05_app';
-- Q10: Đánh giá bất biến sau khi gửi (cấm UPDATE/DELETE)
GRANT SELECT, INSERT ON `dt05`.`reviews` TO 'role_dt05_app';
-- Audit log chỉ được ghi thêm (append-only), cấm sửa hoặc xóa vết
GRANT SELECT, INSERT ON `dt05`.`sub_order_status_logs` TO 'role_dt05_app';

-- Bảng hạ tầng Laravel (session, cache, queue, reset token) và bảng theo dõi migration (chỉ đọc)
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`password_reset_tokens` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`sessions` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`cache` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`cache_locks` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`jobs` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`job_batches` TO 'role_dt05_app';
GRANT SELECT, INSERT, UPDATE, DELETE ON `dt05`.`failed_jobs` TO 'role_dt05_app';
GRANT SELECT ON `dt05`.`migrations` TO 'role_dt05_app';

-- 3 View & 5 Routine (3 Stored Procedure + 2 Function) GĐ4
GRANT SELECT ON `dt05`.`v_public_users_safe` TO 'role_dt05_app';
GRANT SELECT ON `dt05`.`v_sellable_products` TO 'role_dt05_app';
GRANT SELECT ON `dt05`.`v_shop_revenue_summary` TO 'role_dt05_app';

GRANT EXECUTE ON PROCEDURE `dt05`.`sp_place_order_from_cart` TO 'role_dt05_app';
GRANT EXECUTE ON PROCEDURE `dt05`.`sp_cancel_sub_order` TO 'role_dt05_app';
GRANT EXECUTE ON PROCEDURE `dt05`.`sp_reconcile_shop_revenue` TO 'role_dt05_app';
GRANT EXECUTE ON FUNCTION `dt05`.`fn_calc_coupon_discount` TO 'role_dt05_app';
GRANT EXECUTE ON FUNCTION `dt05`.`fn_order_aggregate_status` TO 'role_dt05_app';

-- [2.2] role_dt05_migrator: Quyền DDL/DML trong phạm vi schema dt05 (không có quyền global/GRANT OPTION)
GRANT
    SELECT, INSERT, UPDATE, DELETE,
    CREATE, ALTER, DROP, INDEX, REFERENCES,
    CREATE VIEW, SHOW VIEW,
    CREATE ROUTINE, ALTER ROUTINE, EXECUTE,
    TRIGGER
ON `dt05`.* TO 'role_dt05_migrator';

-- [2.3] role_dt05_analyst: Chỉ đọc báo cáo & đối soát; KHÔNG cấp SELECT trực tiếp trên bảng users
-- (bắt buộc đọc qua v_public_users_safe để che password_hash, email gốc và lý do khóa).
GRANT SELECT, SHOW VIEW ON `dt05`.`v_public_users_safe` TO 'role_dt05_analyst';
GRANT SELECT, SHOW VIEW ON `dt05`.`v_sellable_products` TO 'role_dt05_analyst';
GRANT SELECT, SHOW VIEW ON `dt05`.`v_shop_revenue_summary` TO 'role_dt05_analyst';

GRANT SELECT ON `dt05`.`shops` TO 'role_dt05_analyst';
GRANT SELECT ON `dt05`.`categories` TO 'role_dt05_analyst';
GRANT SELECT ON `dt05`.`products` TO 'role_dt05_analyst';
GRANT SELECT ON `dt05`.`product_attributes` TO 'role_dt05_analyst';
GRANT SELECT ON `dt05`.`product_variants` TO 'role_dt05_analyst';
GRANT SELECT ON `dt05`.`variant_attribute_values` TO 'role_dt05_analyst';
GRANT SELECT ON `dt05`.`coupons` TO 'role_dt05_analyst';
GRANT SELECT ON `dt05`.`orders` TO 'role_dt05_analyst';
GRANT SELECT ON `dt05`.`payments` TO 'role_dt05_analyst';
GRANT SELECT ON `dt05`.`sub_orders` TO 'role_dt05_analyst';
GRANT SELECT ON `dt05`.`order_items` TO 'role_dt05_analyst';
GRANT SELECT ON `dt05`.`reviews` TO 'role_dt05_analyst';
GRANT SELECT ON `dt05`.`sub_order_status_logs` TO 'role_dt05_analyst';

GRANT EXECUTE ON PROCEDURE `dt05`.`sp_reconcile_shop_revenue` TO 'role_dt05_analyst';
GRANT EXECUTE ON FUNCTION `dt05`.`fn_calc_coupon_discount` TO 'role_dt05_analyst';
GRANT EXECUTE ON FUNCTION `dt05`.`fn_order_aggregate_status` TO 'role_dt05_analyst';

-- [2.4] role_dt05_backup: Quyền tối thiểu để chạy mysqldump + đọc trạng thái binlog
GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES, EVENT ON `dt05`.* TO 'role_dt05_backup';
GRANT PROCESS, RELOAD, REPLICATION CLIENT ON *.* TO 'role_dt05_backup';
GRANT BACKUP_ADMIN, SHOW_ROUTINE ON *.* TO 'role_dt05_backup';

-- ----------------------------------------------------------------------------
-- 3. TẠO/CẬP NHẬT TÀI KHOẢN TÁCH BIỆT VÀ THU HỒI QUYỀN DƯ THỪA (REVOKE)
-- ----------------------------------------------------------------------------

-- Tài khoản ứng dụng (được Docker tạo sẵn hoặc tạo mới nếu chưa có)
CREATE USER IF NOT EXISTS 'dt05_app'@'%' IDENTIFIED BY '__APP_PASSWORD__';
ALTER USER 'dt05_app'@'%' IDENTIFIED BY '__APP_PASSWORD__';

-- QUAN TRỌNG: Thu hồi toàn bộ quyền mặc định (ALL PRIVILEGES ON dt05.*) mà image MySQL cấp sẵn
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'dt05_app'@'%';

-- Tài khoản migration tách biệt hoàn toàn với tài khoản ứng dụng
CREATE USER IF NOT EXISTS 'dt05_migrator'@'%' IDENTIFIED BY '__MIGRATOR_PASSWORD__';
ALTER USER 'dt05_migrator'@'%' IDENTIFIED BY '__MIGRATOR_PASSWORD__';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'dt05_migrator'@'%';

-- Tài khoản phân tích/đối soát chỉ đọc
CREATE USER IF NOT EXISTS 'dt05_analyst'@'%' IDENTIFIED BY '__ANALYST_PASSWORD__';
ALTER USER 'dt05_analyst'@'%' IDENTIFIED BY '__ANALYST_PASSWORD__';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'dt05_analyst'@'%';

-- Tài khoản sao lưu chuyên biệt
CREATE USER IF NOT EXISTS 'dt05_backup'@'%' IDENTIFIED BY '__BACKUP_PASSWORD__';
ALTER USER 'dt05_backup'@'%' IDENTIFIED BY '__BACKUP_PASSWORD__';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'dt05_backup'@'%';

-- Gán vai trò tương ứng và kích hoạt vai trò mặc định khi đăng nhập
GRANT 'role_dt05_app' TO 'dt05_app'@'%';
SET DEFAULT ROLE 'role_dt05_app' TO 'dt05_app'@'%';

GRANT 'role_dt05_migrator' TO 'dt05_migrator'@'%';
SET DEFAULT ROLE 'role_dt05_migrator' TO 'dt05_migrator'@'%';

GRANT 'role_dt05_analyst' TO 'dt05_analyst'@'%';
SET DEFAULT ROLE 'role_dt05_analyst' TO 'dt05_analyst'@'%';

GRANT 'role_dt05_backup' TO 'dt05_backup'@'%';
SET DEFAULT ROLE 'role_dt05_backup' TO 'dt05_backup'@'%';

FLUSH PRIVILEGES;
