-- ============================================================================
-- DT05 - GĐ4: 2 FUNCTION CƠ SỞ DỮ LIỆU
-- Quy ước: mỗi function ghi rõ câu hỏi nghiệp vụ, lý do thiết kế và BR liên quan.
-- Lưu ý: Docker MySQL đã bật log_bin_trust_function_creators=1.
-- ============================================================================

DELIMITER $$

-- ----------------------------------------------------------------------------
-- FUNCTION 1: fn_calc_coupon_discount
-- Câu hỏi nghiệp vụ: Với một mã giảm giá và tổng tiền hàng của lần đặt, số tiền
--   được giảm hợp lệ (VND nguyên) là bao nhiêu?
-- Vì sao viết vậy:
--   - Tập trung quy tắc kiểm tra BR10 (còn kích hoạt, còn hạn theo NOW() giờ
--     Asia/Ho_Chi_Minh, còn lượt used_count < usage_limit, đủ min_order_amount)
--     và công thức tính cho cả 'tien_co_dinh' lẫn 'phan_tram' có trần max_discount.
--   - Dùng LEAST(..., p_subtotal) để số tiền giảm không bao giờ vượt tổng tiền hàng.
--   - Dùng READS SQL DATA (không khai báo DETERMINISTIC vì phụ thuộc bảng coupons
--     và hàm NOW()).
-- Liên quan BR/Q: BR10, Q06, Q12 (UC04, UC15).
-- ----------------------------------------------------------------------------
DROP FUNCTION IF EXISTS fn_calc_coupon_discount$$
CREATE FUNCTION fn_calc_coupon_discount(
    p_coupon_id BIGINT UNSIGNED,
    p_subtotal BIGINT
)
RETURNS BIGINT
READS SQL DATA
BEGIN
    DECLARE v_type VARCHAR(20);
    DECLARE v_value BIGINT;
    DECLARE v_max_discount BIGINT;
    DECLARE v_min_order_amount BIGINT;
    DECLARE v_usage_limit INT;
    DECLARE v_used_count INT;
    DECLARE v_expires_at DATETIME;
    DECLARE v_is_active TINYINT(1);
    DECLARE v_discount BIGINT DEFAULT 0;
    DECLARE v_found INT DEFAULT 0;

    IF p_coupon_id IS NULL OR p_subtotal IS NULL OR p_subtotal <= 0 THEN
        RETURN 0;
    END IF;

    SELECT
        COUNT(*),
        MAX(c.type),
        MAX(c.value),
        MAX(c.max_discount),
        MAX(c.min_order_amount),
        MAX(c.usage_limit),
        MAX(c.used_count),
        MAX(c.expires_at),
        MAX(c.is_active)
    INTO
        v_found,
        v_type,
        v_value,
        v_max_discount,
        v_min_order_amount,
        v_usage_limit,
        v_used_count,
        v_expires_at,
        v_is_active
    FROM coupons c
    WHERE c.id = p_coupon_id;

    IF v_found = 0
       OR v_is_active <> 1
       OR v_expires_at <= NOW()
       OR v_used_count >= v_usage_limit
       OR p_subtotal < v_min_order_amount THEN
        RETURN 0;
    END IF;

    IF v_type = 'tien_co_dinh' THEN
        SET v_discount = v_value;
    ELSE
        SET v_discount = FLOOR((p_subtotal * v_value) / 100);
        IF v_max_discount IS NOT NULL AND v_discount > v_max_discount THEN
            SET v_discount = v_max_discount;
        END IF;
    END IF;

    IF v_discount < 0 THEN
        RETURN 0;
    END IF;

    RETURN LEAST(v_discount, p_subtotal);
END$$

-- ----------------------------------------------------------------------------
-- FUNCTION 2: fn_order_aggregate_status
-- Câu hỏi nghiệp vụ: Trạng thái tổng hợp của một đơn tổng (orders) suy ra từ tập
--   các đơn con (sub_orders) hiện tại là gì?
-- Vì sao viết vậy:
--   - Bảng orders không lưu cột status dư thừa để tránh lệch dữ liệu khi các shop
--     xử lý độc lập; function tính trực tiếp từ đếm trạng thái của các đơn con:
--     + Tất cả da_huy -> 'da_huy'
--     + Tất cả da_nhan -> 'hoan_tat'
--     + Chỉ còn da_nhan và da_huy -> 'hoan_tat_mot_phan'
--     + Còn cho_thanh_toan -> 'cho_thanh_toan'
--     + Có dang_giao -> 'dang_giao'
--     + Còn lại -> 'cho_xu_ly'
-- Liên quan BR/Q: BR06, Q07, Q08 (UC04, UC06, UC11).
-- ----------------------------------------------------------------------------
DROP FUNCTION IF EXISTS fn_order_aggregate_status$$
CREATE FUNCTION fn_order_aggregate_status(
    p_order_id BIGINT UNSIGNED
)
RETURNS VARCHAR(30)
READS SQL DATA
BEGIN
    DECLARE v_total INT DEFAULT 0;
    DECLARE v_cho_tt INT DEFAULT 0;
    DECLARE v_cho_xl INT DEFAULT 0;
    DECLARE v_dang_giao INT DEFAULT 0;
    DECLARE v_da_nhan INT DEFAULT 0;
    DECLARE v_da_huy INT DEFAULT 0;

    SELECT
        COUNT(*),
        COALESCE(SUM(status = 'cho_thanh_toan'), 0),
        COALESCE(SUM(status = 'cho_xu_ly'), 0),
        COALESCE(SUM(status = 'dang_giao'), 0),
        COALESCE(SUM(status = 'da_nhan'), 0),
        COALESCE(SUM(status = 'da_huy'), 0)
    INTO
        v_total,
        v_cho_tt,
        v_cho_xl,
        v_dang_giao,
        v_da_nhan,
        v_da_huy
    FROM sub_orders
    WHERE order_id = p_order_id;

    IF v_total = 0 THEN
        RETURN 'khong_co_don_con';
    END IF;

    IF v_da_huy = v_total THEN
        RETURN 'da_huy';
    END IF;

    IF v_da_nhan = v_total THEN
        RETURN 'hoan_tat';
    END IF;

    IF (v_da_nhan + v_da_huy) = v_total AND v_da_nhan > 0 THEN
        RETURN 'hoan_tat_mot_phan';
    END IF;

    IF v_cho_tt > 0 THEN
        RETURN 'cho_thanh_toan';
    END IF;

    IF v_dang_giao > 0 THEN
        RETURN 'dang_giao';
    END IF;

    RETURN 'cho_xu_ly';
END$$

DELIMITER ;
