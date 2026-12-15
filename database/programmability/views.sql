-- ============================================================================
-- DT05 - GĐ4: 3 VIEW CƠ SỞ DỮ LIỆU
-- Quy ước: mỗi view ghi rõ câu hỏi nghiệp vụ, lý do thiết kế và BR liên quan.
-- ============================================================================

-- ----------------------------------------------------------------------------
-- VIEW 1: v_public_users_safe (Che cột & hàng nhạy cảm)
-- Câu hỏi nghiệp vụ: Làm sao hiển thị thông tin nhận diện cơ bản của các tài khoản
--   đang hoạt động cho các chức năng tra cứu/đối chiếu mà không lộ mật khẩu băm,
--   email gốc đầy đủ hay lý do khóa tài khoản?
-- Vì sao viết vậy:
--   - Che cột nhạy cảm: loại bỏ password_hash, lock_reason, locked_at; ẩn một phần
--     email bằng CONCAT/SUBSTRING_INDEX.
--   - Che hàng nhạy cảm: lọc WHERE locked_at IS NULL để tài khoản đã bị khóa không
--     xuất hiện trong danh sách người dùng công khai.
-- Liên quan BR/Q: BR01, Q01, Q11 (UC01, UC16).
-- ----------------------------------------------------------------------------
DROP VIEW IF EXISTS v_public_users_safe;
CREATE VIEW v_public_users_safe AS
SELECT
    u.id,
    u.name,
    CONCAT(
        LEFT(u.email, 2),
        '***@',
        SUBSTRING_INDEX(u.email, '@', -1)
    ) AS masked_email,
    u.role,
    u.created_at
FROM users u
WHERE u.locked_at IS NULL;

-- ----------------------------------------------------------------------------
-- VIEW 2: v_sellable_products
-- Câu hỏi nghiệp vụ: Hiện tại những sản phẩm và biến thể nào đủ điều kiện hiển thị
--   và cho phép đặt mua mới trên sàn?
-- Vì sao viết vậy:
--   - Gom toàn bộ điều kiện "gian hàng được phép bán" (đã duyệt, không bị admin
--     tạm khóa, chủ tài khoản không bị khóa) cùng điều kiện chưa ngừng bán ở cả
--     bảng products và product_variants vào 1 view chuẩn cho UC02/UC03.
--   - Hàng hết kho (stock = 0) vẫn giữ trong view để người mua xem được nhưng kèm
--     cột cờ is_in_stock = 0 giúp khóa nút mua đúng theo UC02/Q03.
-- Liên quan BR/Q: BR02, BR04, Q02, Q03, Q11 (UC02, UC03, UC04).
-- ----------------------------------------------------------------------------
DROP VIEW IF EXISTS v_sellable_products;
CREATE VIEW v_sellable_products AS
SELECT
    p.id AS product_id,
    p.name AS product_name,
    p.description AS product_description,
    p.specs AS product_specs,
    p.category_id,
    c.name AS category_name,
    s.id AS shop_id,
    s.name AS shop_name,
    s.owner_id AS shop_owner_id,
    pv.id AS variant_id,
    pv.sku,
    pv.name AS variant_name,
    pv.price,
    pv.stock,
    (pv.stock > 0) AS is_in_stock,
    p.created_at AS product_created_at
FROM products p
INNER JOIN shops s ON s.id = p.shop_id
INNER JOIN users owner_u ON owner_u.id = s.owner_id
INNER JOIN categories c ON c.id = p.category_id
INNER JOIN product_variants pv ON pv.product_id = p.id AND pv.shop_id = p.shop_id
WHERE s.status = 'da_duyet'
  AND s.is_suspended = 0
  AND owner_u.locked_at IS NULL
  AND p.discontinued_at IS NULL
  AND pv.discontinued_at IS NULL;

-- ----------------------------------------------------------------------------
-- VIEW 3: v_shop_revenue_summary
-- Câu hỏi nghiệp vụ: Tổng doanh thu ghi nhận, số đơn con hoàn thành và tổng sản lượng
--   đã giao thành công của từng gian hàng trên sàn là bao nhiêu?
-- Vì sao viết vậy:
--   - Chỉ tính các đơn con ở trạng thái 'da_nhan' và nhân theo giá chốt lúc đặt
--     (oi.quantity * oi.unit_price), không trừ mã giảm giá toàn sàn theo Q09.
--   - Dùng LEFT JOIN từ bảng shops để những gian hàng chưa có đơn hoàn thành vẫn
--     hiển thị doanh thu 0 thay vì bị ẩn khỏi bảng tổng hợp.
-- Liên quan BR/Q: BR06, BR07, Q09 (UC12).
-- ----------------------------------------------------------------------------
DROP VIEW IF EXISTS v_shop_revenue_summary;
CREATE VIEW v_shop_revenue_summary AS
SELECT
    s.id AS shop_id,
    s.name AS shop_name,
    s.status AS shop_status,
    s.is_suspended,
    COUNT(DISTINCT so.id) AS completed_sub_orders,
    COALESCE(SUM(oi.quantity), 0) AS total_units_sold,
    COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS total_revenue_vnd,
    MAX(so.completed_at) AS last_completed_at
FROM shops s
LEFT JOIN sub_orders so
    ON so.shop_id = s.id
    AND so.status = 'da_nhan'
LEFT JOIN order_items oi
    ON oi.sub_order_id = so.id
    AND oi.shop_id = so.shop_id
GROUP BY
    s.id,
    s.name,
    s.status,
    s.is_suspended;
