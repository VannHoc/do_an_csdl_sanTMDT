-- ============================================================================
-- DT05 - GĐ4: 3 STORED PROCEDURE CƠ SỞ DỮ LIỆU
-- Quy ước: mỗi procedure ghi rõ câu hỏi nghiệp vụ, lý do thiết kế, xử lý lỗi,
-- giao dịch và BR liên quan.
-- Lưu ý kỹ thuật: procedure tự quản giao dịch, phía Laravel không bọc thêm
-- DB::transaction() bên ngoài khi gọi CALL.
-- ============================================================================

DELIMITER $$

-- ----------------------------------------------------------------------------
-- PROCEDURE 1: sp_place_order_from_cart
-- Câu hỏi nghiệp vụ: Làm sao chốt toàn bộ giỏ hàng của người mua thành 1 đơn tổng,
--   tách thành nhiều đơn con theo từng gian hàng, giữ giá tại thời điểm đặt,
--   áp tối đa 1 mã giảm giá, trừ tồn kho an toàn và làm rỗng giỏ trong một
--   giao dịch nguyên tử?
-- Vì sao viết vậy:
--   - Mở giao dịch với EXIT HANDLER FOR SQLEXCEPTION tự động ROLLBACK và RESIGNAL
--     để mọi lỗi (giỏ rỗng, thiếu kho, tự mua hàng, mã hết hạn...) đều hoàn tác sạch.
--   - Khóa giỏ hàng và product_variants theo thứ tự pv.id ASC (SELECT ... FOR UPDATE)
--     để chống bán vượt kho khi có nhiều người mua đồng thời và tránh deadlock.
--   - Đặt biến phiên @app_user_id = p_buyer_id phục vụ đối chiếu tác nhân.
-- Liên quan BR/Q: BR02, BR04, BR05, BR06, BR07, BR10, BR11, Q04–Q06 (UC04).
-- ----------------------------------------------------------------------------
DROP PROCEDURE IF EXISTS sp_place_order_from_cart$$
CREATE PROCEDURE sp_place_order_from_cart(
    IN p_buyer_id BIGINT UNSIGNED,
    IN p_coupon_code VARCHAR(50),
    IN p_receiver_name VARCHAR(255),
    IN p_receiver_phone VARCHAR(11),
    IN p_receiver_address VARCHAR(500),
    IN p_expected_prices JSON,
    OUT p_order_id BIGINT UNSIGNED
)
BEGIN
    DECLARE v_done INT DEFAULT 0;
    DECLARE v_user_found INT DEFAULT 0;
    DECLARE v_user_locked_at DATETIME DEFAULT NULL;
    DECLARE v_item_count INT DEFAULT 0;
    DECLARE v_subtotal BIGINT DEFAULT 0;

    DECLARE v_variant_id BIGINT UNSIGNED;
    DECLARE v_qty INT;
    DECLARE v_product_id BIGINT UNSIGNED;
    DECLARE v_shop_id BIGINT UNSIGNED;
    DECLARE v_price BIGINT;
    DECLARE v_stock INT;
    DECLARE v_var_discontinued DATETIME;
    DECLARE v_expected_price BIGINT;
    DECLARE v_expected_occurrences INT;
    DECLARE v_cart_count INT DEFAULT 0;

    DECLARE v_prod_discontinued DATETIME;
    DECLARE v_shop_status VARCHAR(20);
    DECLARE v_shop_suspended TINYINT(1);
    DECLARE v_shop_owner_id BIGINT UNSIGNED;
    DECLARE v_owner_locked_at DATETIME;

    DECLARE v_coupon_id BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_coupon_type VARCHAR(20);
    DECLARE v_coupon_value BIGINT;
    DECLARE v_coupon_max_discount BIGINT;
    DECLARE v_coupon_min_amount BIGINT;
    DECLARE v_coupon_limit INT;
    DECLARE v_coupon_used INT;
    DECLARE v_coupon_expires DATETIME;
    DECLARE v_coupon_active TINYINT(1);
    DECLARE v_discount_amount BIGINT DEFAULT 0;

    DECLARE cur_cart CURSOR FOR
        SELECT
            ci.variant_id,
            ci.quantity,
            pv.product_id,
            pv.shop_id,
            pv.price,
            pv.stock,
            pv.discontinued_at
        FROM cart_items ci
        INNER JOIN product_variants pv ON pv.id = ci.variant_id
        WHERE ci.user_id = p_buyer_id
        ORDER BY pv.id ASC
        FOR UPDATE;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET p_order_id = NULL;

    -- Kiểm tra đầu vào thông tin nhận hàng trước khi mở giao dịch (Q04, Q12).
    IF p_buyer_id IS NULL
       OR p_receiver_name IS NULL OR CHAR_LENGTH(TRIM(p_receiver_name)) = 0
       OR p_receiver_phone IS NULL OR p_receiver_phone NOT REGEXP '^[0-9]{10,11}$'
       OR p_receiver_address IS NULL OR CHAR_LENGTH(TRIM(p_receiver_address)) = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Thong tin nguoi nhan hoac so dien thoai khong hop le.';
    END IF;

    START TRANSACTION;

    SET @app_user_id = p_buyer_id;

    -- Khóa tài khoản người mua để kiểm tra tồn tại và trạng thái khóa (Q11).
    SELECT COUNT(*), MAX(locked_at)
    INTO v_user_found, v_user_locked_at
    FROM users
    WHERE id = p_buyer_id
    FOR UPDATE;

    IF v_user_found = 0 OR v_user_locked_at IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Tai khoan nguoi mua khong ton tai hoac da bi khoa.';
    END IF;

    SELECT COUNT(*) INTO v_cart_count FROM cart_items WHERE user_id = p_buyer_id;
    IF p_expected_prices IS NULL OR JSON_LENGTH(p_expected_prices) <> v_cart_count THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Gia xac nhan khong khop voi cac dong gio hang.';
    END IF;

    -- Duyệt và khóa từng dòng giỏ hàng cùng biến thể theo thứ tự pv.id ASC.
    OPEN cur_cart;

    read_loop: LOOP
        FETCH cur_cart INTO
            v_variant_id,
            v_qty,
            v_product_id,
            v_shop_id,
            v_price,
            v_stock,
            v_var_discontinued;

        IF v_done = 1 THEN
            LEAVE read_loop;
        END IF;

        SET v_item_count = v_item_count + 1;

        SELECT COUNT(*), MAX(expected_price)
        INTO v_expected_occurrences, v_expected_price
        FROM JSON_TABLE(
            p_expected_prices,
            '$[*]' COLUMNS (
                variant_id BIGINT UNSIGNED PATH '$.variant_id',
                expected_price BIGINT PATH '$.price'
            )
        ) AS submitted_prices
        WHERE variant_id = v_variant_id;

        IF v_expected_price IS NULL OR v_expected_occurrences <> 1 OR v_expected_price <> v_price THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Gia san pham da thay doi; vui long tai lai gio hang.';
        END IF;

        SELECT
            p.discontinued_at,
            s.status,
            s.is_suspended,
            s.owner_id,
            u.locked_at
        INTO
            v_prod_discontinued,
            v_shop_status,
            v_shop_suspended,
            v_shop_owner_id,
            v_owner_locked_at
        FROM products p
        INNER JOIN shops s ON s.id = p.shop_id
        INNER JOIN users u ON u.id = s.owner_id
        WHERE p.id = v_product_id;

        IF v_shop_owner_id = p_buyer_id THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Vi pham BR11: Nguoi ban khong duoc mua hang cua chinh minh.';
        END IF;

        IF v_shop_status <> 'da_duyet'
           OR v_shop_suspended = 1
           OR v_owner_locked_at IS NOT NULL
           OR v_prod_discontinued IS NOT NULL
           OR v_var_discontinued IS NOT NULL THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Vi pham BR02: San pham hoac gian hang khong con duoc phep ban.';
        END IF;

        IF v_qty < 1 OR v_qty > 999 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'So luong dat phai nam trong khoang 1 den 999.';
        END IF;

        IF v_stock < v_qty THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Vi pham BR05: Ton kho khong du so luong dat.';
        END IF;

        SET v_subtotal = v_subtotal + (v_price * v_qty);
    END LOOP;

    CLOSE cur_cart;

    IF v_item_count = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Gio hang trong, khong the dat hang.';
    END IF;

    -- Kiểm tra và khóa dòng mã giảm giá nếu có (BR10, Q06).
    IF p_coupon_code IS NOT NULL AND CHAR_LENGTH(TRIM(p_coupon_code)) > 0 THEN
        SET v_done = 0;
        SELECT
            id,
            type,
            value,
            max_discount,
            min_order_amount,
            usage_limit,
            used_count,
            expires_at,
            is_active
        INTO
            v_coupon_id,
            v_coupon_type,
            v_coupon_value,
            v_coupon_max_discount,
            v_coupon_min_amount,
            v_coupon_limit,
            v_coupon_used,
            v_coupon_expires,
            v_coupon_active
        FROM coupons
        WHERE code = TRIM(p_coupon_code)
        FOR UPDATE;

        IF v_done = 1 OR v_coupon_id IS NULL THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Vi pham BR10: Ma giam gia khong ton tai.';
        END IF;

        IF v_coupon_active <> 1 OR v_coupon_expires <= NOW() THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Vi pham BR10: Ma giam gia da het han hoac bi tat.';
        END IF;

        IF v_coupon_used >= v_coupon_limit THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Vi pham BR10: Ma giam gia da het luot su dung.';
        END IF;

        IF v_subtotal < v_coupon_min_amount THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Vi pham BR10: Tong tien hang chua dat muc toi thieu ap ma.';
        END IF;

        IF v_coupon_type = 'tien_co_dinh' THEN
            SET v_discount_amount = LEAST(v_coupon_value, v_subtotal);
        ELSE
            SET v_discount_amount = FLOOR((v_subtotal * v_coupon_value) / 100);
            IF v_coupon_max_discount IS NOT NULL AND v_discount_amount > v_coupon_max_discount THEN
                SET v_discount_amount = v_coupon_max_discount;
            END IF;
            SET v_discount_amount = LEAST(v_discount_amount, v_subtotal);
        END IF;

        UPDATE coupons
        SET used_count = used_count + 1
        WHERE id = v_coupon_id;
    END IF;

    -- Tạo đơn tổng (orders).
    INSERT INTO orders (
        buyer_id,
        coupon_id,
        discount_amount,
        receiver_name,
        receiver_phone,
        receiver_address,
        coupon_returned_at,
        created_at
    ) VALUES (
        p_buyer_id,
        v_coupon_id,
        v_discount_amount,
        TRIM(p_receiver_name),
        p_receiver_phone,
        TRIM(p_receiver_address),
        NULL,
        NOW()
    );

    SET p_order_id = LAST_INSERT_ID();

    -- Tách mỗi gian hàng trong giỏ thành đúng 1 đơn con (BR06).
    INSERT INTO sub_orders (order_id, shop_id, status)
    SELECT DISTINCT
        p_order_id,
        pv.shop_id,
        'cho_thanh_toan'
    FROM cart_items ci
    INNER JOIN product_variants pv ON pv.id = ci.variant_id
    WHERE ci.user_id = p_buyer_id
    ORDER BY pv.shop_id ASC;

    -- Ghi nhật ký khởi tạo trạng thái ban đầu của các đơn con vừa tách.
    INSERT INTO sub_order_status_logs (sub_order_id, old_status, new_status, changed_by, changed_at)
    SELECT
        so.id,
        NULL,
        'cho_thanh_toan',
        p_buyer_id,
        NOW()
    FROM sub_orders so
    WHERE so.order_id = p_order_id;

    -- Tạo dòng hàng và chụp giá niêm yết tại thời điểm đặt (BR07).
    INSERT INTO order_items (sub_order_id, variant_id, shop_id, quantity, unit_price)
    SELECT
        so.id,
        ci.variant_id,
        pv.shop_id,
        ci.quantity,
        pv.price
    FROM cart_items ci
    INNER JOIN product_variants pv ON pv.id = ci.variant_id
    INNER JOIN sub_orders so ON so.order_id = p_order_id AND so.shop_id = pv.shop_id
    WHERE ci.user_id = p_buyer_id
    ORDER BY pv.id ASC;

    -- Trừ tồn kho trên các biến thể đã khóa.
    UPDATE product_variants pv
    INNER JOIN cart_items ci ON ci.variant_id = pv.id
    SET pv.stock = pv.stock - ci.quantity
    WHERE ci.user_id = p_buyer_id;

    -- Làm rỗng giỏ hàng sau khi đặt thành công trong cùng giao dịch.
    DELETE FROM cart_items
    WHERE user_id = p_buyer_id;

    COMMIT;
END$$

-- ----------------------------------------------------------------------------
-- PROCEDURE 2: sp_cancel_sub_order
-- Câu hỏi nghiệp vụ: Làm sao hủy trọn một đơn con chưa giao vận chuyển, hoàn
--   đúng tồn kho, đánh dấu hoàn tiền giả lập nếu đã thanh toán, và hoàn lượt
--   mã giảm giá đúng 1 lần nếu toàn bộ đơn tổng đã bị hủy trước giao?
-- Vì sao viết vậy:
--   - Khóa dòng sub_orders -> kiểm tra chủ sở hữu và trạng thái cho_xu_ly;
--     chỉ đơn đã thanh toán mới được người mua chủ động hủy.
--   - Khóa product_variants theo thứ tự variant_id ASC rồi cộng hoàn tồn kho.
--   - Cập nhật sub_orders sang 'da_huy' (Trigger trg_sub_orders_au_audit tự ghi log).
--   - Khóa các sub_orders còn lại của đơn tổng để xét hoàn lượt mã 1 lần theo Q06.
-- Liên quan BR/Q: BR08, BR10, Q05–Q08 (UC06).
-- ----------------------------------------------------------------------------
DROP PROCEDURE IF EXISTS sp_cancel_sub_order$$
CREATE PROCEDURE sp_cancel_sub_order(
    IN p_sub_order_id BIGINT UNSIGNED,
    IN p_actor_user_id BIGINT UNSIGNED
)
BEGIN
    DECLARE v_done INT DEFAULT 0;
    DECLARE v_order_id BIGINT UNSIGNED;
    DECLARE v_status VARCHAR(20);
    DECLARE v_buyer_id BIGINT UNSIGNED;
    DECLARE v_coupon_id BIGINT UNSIGNED;
    DECLARE v_coupon_returned_at DATETIME;
    DECLARE v_is_paid INT DEFAULT 0;
    DECLARE v_remaining_active INT DEFAULT 0;

    DECLARE v_var_id BIGINT UNSIGNED;
    DECLARE v_restore_qty INT;

    DECLARE cur_restore CURSOR FOR
        SELECT oi.variant_id, oi.quantity
        FROM order_items oi
        INNER JOIN product_variants pv ON pv.id = oi.variant_id
        WHERE oi.sub_order_id = p_sub_order_id
        ORDER BY oi.variant_id ASC
        FOR UPDATE;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SET @app_user_id = p_actor_user_id;

    -- Khóa đơn con kèm thông tin đơn tổng để kiểm tra quyền và trạng thái.
    SELECT
        so.order_id,
        so.status,
        o.buyer_id,
        o.coupon_id,
        o.coupon_returned_at
    INTO
        v_order_id,
        v_status,
        v_buyer_id,
        v_coupon_id,
        v_coupon_returned_at
    FROM sub_orders so
    INNER JOIN orders o ON o.id = so.order_id
    WHERE so.id = p_sub_order_id
    FOR UPDATE;

    IF v_done = 1 OR v_order_id IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Don con khong ton tai.';
    END IF;

    IF v_buyer_id <> p_actor_user_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Chi nguoi mua so huu don moi duoc huy don con.';
    END IF;

    IF v_status <> 'cho_xu_ly' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Chi duoc huy don con da thanh toan va dang cho xu ly.';
    END IF;

    SELECT COUNT(*)
    INTO v_is_paid
    FROM payments
    WHERE order_id = v_order_id
      AND result = 'thanh_cong';

    -- Khóa và hoàn tồn kho theo thứ tự variant_id ASC.
    OPEN cur_restore;

    restore_loop: LOOP
        FETCH cur_restore INTO v_var_id, v_restore_qty;
        IF v_done = 1 THEN
            LEAVE restore_loop;
        END IF;

        UPDATE product_variants
        SET stock = stock + v_restore_qty
        WHERE id = v_var_id;
    END LOOP;

    CLOSE cur_restore;

    -- Cập nhật trạng thái hủy (Trigger trg_sub_orders_au_audit sẽ tự động ghi audit).
    UPDATE sub_orders
    SET
        status = 'da_huy',
        cancelled_at = NOW(),
        refunded_at = IF(v_is_paid > 0, NOW(), NULL)
    WHERE id = p_sub_order_id;

    -- Nếu có dùng mã và chưa từng hoàn lượt, kiểm tra toàn bộ đơn tổng đã hủy hết chưa (Q06).
    IF v_coupon_id IS NOT NULL AND v_coupon_returned_at IS NULL THEN
        SELECT COUNT(*)
        INTO v_remaining_active
        FROM sub_orders
        WHERE order_id = v_order_id
          AND status <> 'da_huy'
        FOR UPDATE;

        IF v_remaining_active = 0 THEN
            SET v_done = 0;
            SELECT coupon_returned_at
            INTO v_coupon_returned_at
            FROM orders
            WHERE id = v_order_id
            FOR UPDATE;

            IF v_coupon_returned_at IS NULL THEN
                UPDATE coupons
                SET used_count = GREATEST(0, used_count - 1)
                WHERE id = v_coupon_id;

                UPDATE orders
                SET coupon_returned_at = NOW()
                WHERE id = v_order_id
                  AND coupon_returned_at IS NULL;
            END IF;
        END IF;
    END IF;

    COMMIT;
END$$

-- ----------------------------------------------------------------------------
-- PROCEDURE 3: sp_reconcile_shop_revenue
-- Câu hỏi nghiệp vụ: Đối soát doanh thu theo kỳ (theo ngày hoàn thành ở múi giờ
--   Asia/Ho_Chi_Minh) cho một gian hàng cụ thể hoặc toàn sàn là bao nhiêu?
-- Vì sao viết vậy:
--   - Mở giao dịch READ ONLY để chụp nhất quán giữa tập tổng hợp theo shop và
--     bảng chi tiết từng đơn con trong cùng thời điểm đối soát.
--   - Chỉ tính đơn con status = 'da_nhan' có completed_at nằm trong [p_from_date, p_to_date],
--     tính bằng SUM(oi.quantity * oi.unit_price), không trừ mã giảm giá toàn sàn (Q09).
-- Liên quan BR/Q: BR06, BR07, Q09 (UC12).
-- ----------------------------------------------------------------------------
DROP PROCEDURE IF EXISTS sp_reconcile_shop_revenue$$
CREATE PROCEDURE sp_reconcile_shop_revenue(
    IN p_shop_id BIGINT UNSIGNED,
    IN p_from_date DATETIME,
    IN p_to_date DATETIME
)
BEGIN
    DECLARE v_shop_exists INT DEFAULT 0;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_from_date IS NULL OR p_to_date IS NULL OR p_from_date > p_to_date THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Khoang thoi gian doi soat khong hop le.';
    END IF;

    IF p_shop_id IS NOT NULL THEN
        SELECT COUNT(*)
        INTO v_shop_exists
        FROM shops
        WHERE id = p_shop_id;

        IF v_shop_exists = 0 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Gian hang can doi soat khong ton tai.';
        END IF;
    END IF;

    START TRANSACTION READ ONLY;

    -- Kết quả 1: Tổng hợp doanh thu theo gian hàng trong kỳ.
    SELECT
        s.id AS shop_id,
        s.name AS shop_name,
        COUNT(DISTINCT so.id) AS completed_sub_orders,
        COALESCE(SUM(oi.quantity), 0) AS total_units_sold,
        COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS gross_revenue_vnd,
        p_from_date AS from_date,
        p_to_date AS to_date,
        'Asia/Ho_Chi_Minh' AS timezone_name
    FROM shops s
    LEFT JOIN sub_orders so
        ON so.shop_id = s.id
        AND so.status = 'da_nhan'
        AND so.completed_at BETWEEN p_from_date AND p_to_date
    LEFT JOIN order_items oi
        ON oi.sub_order_id = so.id
        AND oi.shop_id = so.shop_id
    WHERE p_shop_id IS NULL OR s.id = p_shop_id
    GROUP BY s.id, s.name
    ORDER BY gross_revenue_vnd DESC, s.id ASC;

    -- Kết quả 2: Chi tiết các đơn con hoàn thành trong kỳ để đối chiếu.
    SELECT
        so.id AS sub_order_id,
        so.order_id,
        so.shop_id,
        s.name AS shop_name,
        so.completed_at,
        SUM(oi.quantity) AS item_quantity,
        SUM(oi.quantity * oi.unit_price) AS sub_order_revenue_vnd,
        o.discount_amount AS order_platform_discount_vnd
    FROM sub_orders so
    INNER JOIN shops s ON s.id = so.shop_id
    INNER JOIN orders o ON o.id = so.order_id
    INNER JOIN order_items oi ON oi.sub_order_id = so.id AND oi.shop_id = so.shop_id
    WHERE so.status = 'da_nhan'
      AND so.completed_at BETWEEN p_from_date AND p_to_date
      AND (p_shop_id IS NULL OR so.shop_id = p_shop_id)
    GROUP BY
        so.id,
        so.order_id,
        so.shop_id,
        s.name,
        so.completed_at,
        o.discount_amount
    ORDER BY so.completed_at DESC, so.id DESC
    LIMIT 200;

    COMMIT;
END$$

DELIMITER ;
