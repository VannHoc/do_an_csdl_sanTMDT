-- ============================================================================
-- DT05 - GĐ4: 3 TRIGGER CƠ SỞ DỮ LIỆU
-- Quy ước: mỗi trigger ghi rõ câu hỏi nghiệp vụ, lý do thiết kế và BR liên quan.
-- Lưu ý: Docker MySQL đã bật log_bin_trust_function_creators=1.
-- ============================================================================

DELIMITER $$

-- ----------------------------------------------------------------------------
-- TRIGGER 1: trg_cart_items_bi_br11 (Quy tắc CHECK không làm được)
-- Câu hỏi nghiệp vụ: Làm sao chặn người dùng tự thêm hàng của chính gian hàng mình
--   hoặc thêm hàng của gian hàng chưa được phép bán / đã ngừng bán ngay ở tầng CSDL?
-- Vì sao viết vậy:
--   - Ràng buộc CHECK chỉ kiểm tra được cột trong cùng bảng cart_items, không thể
--     JOIN sang product_variants, products, shops và users.
--   - BEFORE INSERT đọc chủ shop và trạng thái bán của biến thể; nếu vi phạm BR11
--     hoặc BR02 thì phát SIGNAL SQLSTATE '45000' hủy thao tác chèn.
-- Liên quan BR/Q: BR11, BR02, Q01, Q02, Q11 (UC03).
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_cart_items_bi_br11$$
CREATE TRIGGER trg_cart_items_bi_br11
BEFORE INSERT ON cart_items
FOR EACH ROW
BEGIN
    DECLARE v_owner_id BIGINT UNSIGNED;
    DECLARE v_shop_status VARCHAR(20);
    DECLARE v_is_suspended TINYINT(1);
    DECLARE v_owner_locked_at DATETIME;
    DECLARE v_product_discontinued_at DATETIME;
    DECLARE v_variant_discontinued_at DATETIME;
    DECLARE v_found INT DEFAULT 0;

    SELECT
        COUNT(*),
        MAX(s.owner_id),
        MAX(s.status),
        MAX(s.is_suspended),
        MAX(u.locked_at),
        MAX(p.discontinued_at),
        MAX(pv.discontinued_at)
    INTO
        v_found,
        v_owner_id,
        v_shop_status,
        v_is_suspended,
        v_owner_locked_at,
        v_product_discontinued_at,
        v_variant_discontinued_at
    FROM product_variants pv
    INNER JOIN products p ON p.id = pv.product_id AND p.shop_id = pv.shop_id
    INNER JOIN shops s ON s.id = pv.shop_id
    INNER JOIN users u ON u.id = s.owner_id
    WHERE pv.id = NEW.variant_id;

    IF v_found = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Bien the khong ton tai.';
    END IF;

    IF v_owner_id = NEW.user_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Vi pham BR11: Nguoi ban khong duoc them hang cua chinh minh vao gio.';
    END IF;

    IF v_shop_status <> 'da_duyet'
       OR v_is_suspended = 1
       OR v_owner_locked_at IS NOT NULL
       OR v_product_discontinued_at IS NOT NULL
       OR v_variant_discontinued_at IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Vi pham BR02: San pham hoac gian hang hien khong duoc phep ban.';
    END IF;
END$$

-- ----------------------------------------------------------------------------
-- TRIGGER 2: trg_reviews_bi_br09 (Quy tắc CHECK không làm được)
-- Câu hỏi nghiệp vụ: Làm sao bảo đảm chỉ những dòng hàng thuộc đơn con đã nhận
--   (sub_orders.status = 'da_nhan') mới được ghi đánh giá vào bảng reviews?
-- Vì sao viết vậy:
--   - PRIMARY KEY (order_item_id) chỉ ngăn đánh giá lần 2, còn trạng thái đơn con
--     nằm ở bảng cha sub_orders nên CHECK trên bảng reviews không đọc được.
--   - Trigger BEFORE INSERT đối chiếu qua order_items -> sub_orders; nếu trạng
--     thái không phải 'da_nhan' thì phát SIGNAL SQLSTATE '45000'.
-- Liên quan BR/Q: BR09, Q08, Q10 (UC07).
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_reviews_bi_br09$$
CREATE TRIGGER trg_reviews_bi_br09
BEFORE INSERT ON reviews
FOR EACH ROW
BEGIN
    DECLARE v_sub_order_status VARCHAR(20);
    DECLARE v_found INT DEFAULT 0;

    SELECT COUNT(*), MAX(so.status)
    INTO v_found, v_sub_order_status
    FROM order_items oi
    INNER JOIN sub_orders so ON so.id = oi.sub_order_id AND so.shop_id = oi.shop_id
    WHERE oi.id = NEW.order_item_id;

    IF v_found = 0 OR v_sub_order_status <> 'da_nhan' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Vi pham BR09: Chi duoc danh gia dong hang thuoc don con da nhan.';
    END IF;
END$$

-- ----------------------------------------------------------------------------
-- TRIGGER 3: trg_sub_orders_au_audit (Trigger ghi audit tự động)
-- Câu hỏi nghiệp vụ: Làm sao tự động lưu vết mọi lần chuyển trạng thái của đơn con
--   (trạng thái cũ -> mới, ai thực hiện, lúc nào) mà không phụ thuộc code ứng dụng?
-- Vì sao viết vậy:
--   - AFTER UPDATE ON sub_orders chỉ ghi nhật ký khi cột status thực sự thay đổi
--     (NOT (OLD.status <=> NEW.status)).
--   - Đọc biến phiên @app_user_id do procedure/ứng dụng đặt (NULL nếu hệ thống
--     tự xử lý) để ghi vào sub_order_status_logs đúng theo thiết kế dt05.dbml.
--   - Không dùng AFTER INSERT để tránh ghi trùng với dữ liệu lịch sử nhiều bước
--     được khởi tạo sẵn trong seeder.
-- Liên quan BR/Q: BR06, BR08, Q08 (UC05, UC06, UC11).
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_sub_orders_au_audit$$
CREATE TRIGGER trg_sub_orders_au_audit
AFTER UPDATE ON sub_orders
FOR EACH ROW
BEGIN
    IF NOT (OLD.status <=> NEW.status) THEN
        INSERT INTO sub_order_status_logs (
            sub_order_id,
            old_status,
            new_status,
            changed_by,
            changed_at
        ) VALUES (
            NEW.id,
            OLD.status,
            NEW.status,
            @app_user_id,
            NOW()
        );
    END IF;
END$$

DELIMITER ;
