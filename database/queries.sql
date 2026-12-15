-- ============================================================================
-- DT05 - GĐ4: 22 TRUY VẤN NGHIỆP VỤ SQL (database/queries.sql)
-- Quy ước: mỗi truy vấn ghi rõ câu hỏi nghiệp vụ, lý do viết (kỹ thuật SQL)
-- và các quy tắc nghiệp vụ (BR/Q/UC) liên quan.
-- ============================================================================

-- ----------------------------------------------------------------------------
-- Q01 (JOIN >= 3 bảng + FULLTEXT): Tìm kiếm sản phẩm tiếng Việt theo tên
-- Câu hỏi nghiệp vụ: Tìm các sản phẩm đang được phép bán khớp từ khóa "Áo thun",
--   kèm tên gian hàng, tên danh mục và khoảng giá min–max của biến thể còn bán.
-- Vì sao viết vậy: Dùng MATCH(p.name) AGAINST(...) khai thác chỉ mục FULLTEXT
--   (innodb_ft_min_token_size=2) kết hợp JOIN 5 bảng (products, shops, users,
--   categories, product_variants) và lọc đúng điều kiện gian hàng hợp lệ.
-- Liên quan BR/Q: BR02, BR04, Q02, Q03, Q11 (UC02).
-- ----------------------------------------------------------------------------
SELECT
    p.id AS product_id,
    p.name AS product_name,
    s.name AS shop_name,
    c.name AS category_name,
    MIN(pv.price) AS min_price_vnd,
    MAX(pv.price) AS max_price_vnd,
    SUM(pv.stock) AS total_stock,
    MATCH(p.name) AGAINST('Áo thun' IN NATURAL LANGUAGE MODE) AS relevance_score
FROM products p
INNER JOIN shops s ON s.id = p.shop_id
INNER JOIN users u ON u.id = s.owner_id
INNER JOIN categories c ON c.id = p.category_id
INNER JOIN product_variants pv ON pv.product_id = p.id AND pv.shop_id = p.shop_id
WHERE MATCH(p.name) AGAINST('Áo thun' IN NATURAL LANGUAGE MODE)
  AND s.status = 'da_duyet'
  AND s.is_suspended = 0
  AND u.locked_at IS NULL
  AND p.discontinued_at IS NULL
  AND pv.discontinued_at IS NULL
GROUP BY p.id, p.name, s.name, c.name
ORDER BY relevance_score DESC, min_price_vnd ASC
LIMIT 20;

-- ----------------------------------------------------------------------------
-- Q02 (JOIN >= 3 bảng + EAV lọc OR cùng thuộc tính, AND khác thuộc tính)
-- Câu hỏi nghiệp vụ: Lọc các biến thể đang bán có Màu sắc là ('Đen' HOẶC 'Trắng')
--   VÀ Kích cỡ là ('M' HOẶC 'L').
-- Vì sao viết vậy: Theo Q13/UC02, chọn nhiều giá trị cùng thuộc tính là phép OR,
--   nhiều thuộc tính khác nhau là phép AND; dùng JOIN 5 bảng EAV và
--   HAVING COUNT(DISTINCT LOWER(pa.name)) = 2 để ép biến thể thỏa cả 2 thuộc tính.
-- Liên quan BR/Q: BR02, BR12, Q13 (UC02).
-- ----------------------------------------------------------------------------
SELECT
    pv.id AS variant_id,
    p.name AS product_name,
    pv.name AS variant_name,
    pv.sku,
    pv.price,
    pv.stock
FROM product_variants pv
INNER JOIN products p ON p.id = pv.product_id AND p.shop_id = pv.shop_id
INNER JOIN shops s ON s.id = pv.shop_id
INNER JOIN users u ON u.id = s.owner_id
INNER JOIN variant_attribute_values vav ON vav.variant_id = pv.id AND vav.product_id = pv.product_id
INNER JOIN product_attributes pa ON pa.id = vav.attribute_id AND pa.product_id = vav.product_id
WHERE s.status = 'da_duyet'
  AND s.is_suspended = 0
  AND u.locked_at IS NULL
  AND p.discontinued_at IS NULL
  AND pv.discontinued_at IS NULL
  AND (
      (LOWER(pa.name) = 'màu sắc' AND vav.value IN ('Đen', 'Trắng'))
      OR (LOWER(pa.name) = 'kích cỡ' AND vav.value IN ('M', 'L'))
  )
GROUP BY pv.id, p.name, pv.name, pv.sku, pv.price, pv.stock
HAVING COUNT(DISTINCT LOWER(pa.name)) = 2
ORDER BY pv.price ASC, pv.id ASC
LIMIT 20;

-- ----------------------------------------------------------------------------
-- Q03 (JOIN >= 3 bảng + JSON_TABLE): Đọc thông số bổ sung JSON của sản phẩm
-- Câu hỏi nghiệp vụ: Trích xuất từng cặp tên–giá trị trong JSON products.specs
--   (chất liệu, xuất xứ, thương hiệu...) của các sản phẩm đang bán để hiển thị.
-- Vì sao viết vậy: Dùng JSON_KEYS kết hợp JSON_TABLE (MySQL 8.4) và JSON_UNQUOTE
--   để tách mảng khóa JSON thành từng dòng quan hệ khi hiển thị chi tiết sản phẩm.
-- Liên quan BR/Q: BR02, Q13 (UC02).
-- ----------------------------------------------------------------------------
SELECT
    p.id AS product_id,
    p.name AS product_name,
    s.name AS shop_name,
    jt.spec_key,
    JSON_UNQUOTE(JSON_EXTRACT(p.specs, CONCAT('$."', jt.spec_key, '"'))) AS spec_value
FROM products p
INNER JOIN shops s ON s.id = p.shop_id
INNER JOIN users u ON u.id = s.owner_id
CROSS JOIN JSON_TABLE(
    JSON_KEYS(p.specs),
    '$[*]' COLUMNS (spec_key VARCHAR(100) PATH '$')
) AS jt
WHERE p.specs IS NOT NULL
  AND s.status = 'da_duyet'
  AND s.is_suspended = 0
  AND u.locked_at IS NULL
  AND p.discontinued_at IS NULL
  AND p.id BETWEEN 11 AND 15
ORDER BY p.id ASC, jt.spec_key ASC;

-- ----------------------------------------------------------------------------
-- Q04 (JOIN >= 3 bảng): Chi tiết giỏ hàng kèm kiểm tra khả dụng trước lúc đặt
-- Câu hỏi nghiệp vụ: Xem các mặt hàng trong giỏ của một người mua cụ thể,
--   tổng tạm tính từng dòng và cờ cảnh báo nếu vượt kho hoặc ngừng bán.
-- Vì sao viết vậy: JOIN 5 bảng (cart_items, product_variants, products, shops,
--   users) để xác định đồng thời giá hiện tại, tồn kho và trạng thái hợp lệ.
-- Liên quan BR/Q: BR02, BR04, BR05, BR11, Q03, Q04 (UC03, UC04).
-- ----------------------------------------------------------------------------
SELECT
    ci.user_id,
    s.id AS shop_id,
    s.name AS shop_name,
    pv.id AS variant_id,
    p.name AS product_name,
    pv.name AS variant_name,
    ci.quantity,
    pv.price AS current_price_vnd,
    (ci.quantity * pv.price) AS line_subtotal_vnd,
    pv.stock AS available_stock,
    CASE
        WHEN s.owner_id = ci.user_id THEN 'TU_MUA_HANG_MINH'
        WHEN s.status <> 'da_duyet' OR s.is_suspended = 1 OR owner_u.locked_at IS NOT NULL THEN 'SHOP_KHONG_HOP_LE'
        WHEN p.discontinued_at IS NOT NULL OR pv.discontinued_at IS NOT NULL THEN 'NGUNG_BAN'
        WHEN ci.quantity > pv.stock THEN 'VUOT_TON_KHO'
        ELSE 'HOP_LE'
    END AS cart_item_check
FROM cart_items ci
INNER JOIN product_variants pv ON pv.id = ci.variant_id
INNER JOIN products p ON p.id = pv.product_id AND p.shop_id = pv.shop_id
INNER JOIN shops s ON s.id = pv.shop_id
INNER JOIN users owner_u ON owner_u.id = s.owner_id
WHERE ci.user_id = (SELECT MIN(user_id) FROM cart_items)
ORDER BY s.id ASC, pv.id ASC;

-- ----------------------------------------------------------------------------
-- Q05 (OUTER JOIN): Thống kê toàn bộ gian hàng gồm cả gian hàng chưa có đơn
-- Câu hỏi nghiệp vụ: Liệt kê tất cả gian hàng trên sàn (kể cả gian hàng mới,
--   chờ duyệt, bị từ chối hoặc chưa bán được đơn nào) kèm số sản phẩm và doanh thu.
-- Vì sao viết vậy: Dùng LEFT JOIN từ shops sang products và sub_orders/order_items
--   để không làm mất các gian hàng có doanh thu = 0.
-- Liên quan BR/Q: BR02, BR06, BR07, Q09 (UC12, UC13).
-- ----------------------------------------------------------------------------
SELECT
    s.id AS shop_id,
    s.name AS shop_name,
    s.status,
    s.is_suspended,
    COUNT(DISTINCT p.id) AS total_products,
    COUNT(DISTINCT so.id) AS completed_sub_orders,
    COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS total_revenue_vnd
FROM shops s
LEFT JOIN products p ON p.shop_id = s.id AND p.discontinued_at IS NULL
LEFT JOIN sub_orders so ON so.shop_id = s.id AND so.status = 'da_nhan'
LEFT JOIN order_items oi ON oi.sub_order_id = so.id AND oi.shop_id = so.shop_id
GROUP BY s.id, s.name, s.status, s.is_suspended
ORDER BY total_revenue_vnd DESC, s.id ASC
LIMIT 25;

-- ----------------------------------------------------------------------------
-- Q06 (OUTER JOIN): Tìm các mã giảm giá chưa từng được sử dụng trong đơn nào
-- Câu hỏi nghiệp vụ: Những mã giảm giá nào trên sàn chưa phát sinh bất kỳ
--   đơn hàng nào sử dụng?
-- Vì sao viết vậy: Dùng LEFT JOIN giữa coupons và orders kết hợp WHERE o.id IS NULL
--   để tìm mã chưa có lượt dùng thực tế (phục vụ rà soát hiệu quả khuyến mãi).
-- Liên quan BR/Q: BR10, Q06 (UC15).
-- ----------------------------------------------------------------------------
SELECT
    c.id AS coupon_id,
    c.code,
    c.type,
    c.value,
    c.min_order_amount,
    c.usage_limit,
    c.used_count,
    c.expires_at,
    c.is_active
FROM coupons c
LEFT JOIN orders o ON o.coupon_id = c.id
WHERE o.id IS NULL
ORDER BY c.id ASC;

-- ----------------------------------------------------------------------------
-- Q07 (OUTER JOIN): Biến thể còn bán nhưng chưa có dòng hàng hoàn thành nào
-- Câu hỏi nghiệp vụ: Liệt kê các biến thể thuộc gian hàng đang bán có tồn kho > 0
--   nhưng chưa từng xuất hiện trong bất kỳ đơn con nào đã nhận (tồn kho chậm).
-- Vì sao viết vậy: Dùng LEFT JOIN từ product_variants sang order_items/sub_orders
--   với điều kiện so.status = 'da_nhan' nằm trong mệnh đề ON, sau đó lọc oi.id IS NULL.
-- Liên quan BR/Q: BR02, BR04 (UC02, UC10).
-- ----------------------------------------------------------------------------
SELECT
    pv.id AS variant_id,
    pv.sku,
    p.name AS product_name,
    pv.name AS variant_name,
    pv.price,
    pv.stock
FROM product_variants pv
INNER JOIN products p ON p.id = pv.product_id AND p.shop_id = pv.shop_id
INNER JOIN shops s ON s.id = pv.shop_id
LEFT JOIN order_items oi ON oi.variant_id = pv.id AND oi.shop_id = pv.shop_id
LEFT JOIN sub_orders so ON so.id = oi.sub_order_id AND so.status = 'da_nhan'
WHERE s.status = 'da_duyet'
  AND s.is_suspended = 0
  AND p.discontinued_at IS NULL
  AND pv.discontinued_at IS NULL
  AND pv.stock > 0
GROUP BY pv.id, pv.sku, p.name, pv.name, pv.price, pv.stock
HAVING COUNT(so.id) = 0
ORDER BY pv.stock DESC, pv.id ASC
LIMIT 20;

-- ----------------------------------------------------------------------------
-- Q08 (GROUP BY + HAVING): Gian hàng đạt doanh thu cao và số đơn hoàn thành lớn
-- Câu hỏi nghiệp vụ: Những gian hàng nào đạt tổng doanh thu >= 10.000.000 VND
--   và có từ 30 đơn con hoàn thành trở lên?
-- Vì sao viết vậy: Nhóm theo gian hàng sau khi lọc đơn con status = 'da_nhan',
--   dùng HAVING lọc trên giá trị tổng hợp (SUM, COUNT DISTINCT) mà WHERE không làm được.
-- Liên quan BR/Q: BR06, BR07, Q09 (UC12).
-- ----------------------------------------------------------------------------
SELECT
    s.id AS shop_id,
    s.name AS shop_name,
    COUNT(DISTINCT so.id) AS completed_sub_orders,
    SUM(oi.quantity) AS total_units_sold,
    SUM(oi.quantity * oi.unit_price) AS revenue_vnd
FROM shops s
INNER JOIN sub_orders so ON so.shop_id = s.id AND so.status = 'da_nhan'
INNER JOIN order_items oi ON oi.sub_order_id = so.id AND oi.shop_id = so.shop_id
GROUP BY s.id, s.name
HAVING COUNT(DISTINCT so.id) >= 30
   AND SUM(oi.quantity * oi.unit_price) >= 10000000
ORDER BY revenue_vnd DESC
LIMIT 20;

-- ----------------------------------------------------------------------------
-- Q09 (GROUP BY + HAVING): Sản phẩm được đánh giá cao (>= 5 đánh giá, TB >= 4.5)
-- Câu hỏi nghiệp vụ: Những sản phẩm nào có từ 5 đánh giá trở lên và điểm sao
--   trung bình đạt tối thiểu 4.5?
-- Vì sao viết vậy: Nối reviews -> order_items -> product_variants -> products,
--   nhóm theo sản phẩm và lọc qua HAVING COUNT(*) >= 5 AND AVG(rating) >= 4.5.
-- Liên quan BR/Q: BR09, Q10 (UC02, UC07).
-- ----------------------------------------------------------------------------
SELECT
    p.id AS product_id,
    p.name AS product_name,
    COUNT(r.order_item_id) AS review_count,
    ROUND(AVG(r.rating), 2) AS avg_rating,
    MIN(r.rating) AS min_rating,
    MAX(r.rating) AS max_rating
FROM reviews r
INNER JOIN order_items oi ON oi.id = r.order_item_id
INNER JOIN product_variants pv ON pv.id = oi.variant_id AND pv.shop_id = oi.shop_id
INNER JOIN products p ON p.id = pv.product_id AND p.shop_id = pv.shop_id
GROUP BY p.id, p.name
HAVING COUNT(r.order_item_id) >= 5
   AND AVG(r.rating) >= 4.5
ORDER BY avg_rating DESC, review_count DESC, p.id ASC
LIMIT 20;

-- ----------------------------------------------------------------------------
-- Q10 (GROUP BY + HAVING): Người mua có tỷ lệ/số lần hủy đơn con cao
-- Câu hỏi nghiệp vụ: Liệt kê các người mua có từ 3 đơn con bị hủy trở lên
--   cùng tổng số đơn con đã đặt để bộ phận vận hành kiểm tra.
-- Vì sao viết vậy: Nhóm theo buyer_id trên users -> orders -> sub_orders và dùng
--   HAVING SUM(so.status = 'da_huy') >= 3.
-- Liên quan BR/Q: BR08, Q07 (UC06).
-- ----------------------------------------------------------------------------
SELECT
    u.id AS buyer_id,
    u.name AS buyer_name,
    COUNT(so.id) AS total_sub_orders,
    SUM(so.status = 'da_huy') AS cancelled_sub_orders,
    ROUND(SUM(so.status = 'da_huy') * 100.0 / COUNT(so.id), 2) AS cancel_rate_pct
FROM users u
INNER JOIN orders o ON o.buyer_id = u.id
INNER JOIN sub_orders so ON so.order_id = o.id
GROUP BY u.id, u.name
HAVING SUM(so.status = 'da_huy') >= 3
ORDER BY cancelled_sub_orders DESC, cancel_rate_pct DESC, u.id ASC
LIMIT 20;

-- ----------------------------------------------------------------------------
-- Q11 (Truy vấn con tương quan): Biến thể có giá cao hơn giá TB cùng danh mục
-- Câu hỏi nghiệp vụ: Tìm các biến thể đang bán có giá niêm yết cao hơn giá
--   trung bình của các biến thể khác thuộc cùng danh mục sản phẩm.
-- Vì sao viết vậy: Subquery trong WHERE tham chiếu p.category_id của dòng ngoài
--   (truy vấn con tương quan) để tính đúng ngưỡng trung bình theo từng danh mục.
-- Liên quan BR/Q: BR02, BR04 (UC02).
-- ----------------------------------------------------------------------------
SELECT
    pv.id AS variant_id,
    p.category_id,
    c.name AS category_name,
    p.name AS product_name,
    pv.name AS variant_name,
    pv.price
FROM product_variants pv
INNER JOIN products p ON p.id = pv.product_id AND p.shop_id = pv.shop_id
INNER JOIN categories c ON c.id = p.category_id
WHERE p.discontinued_at IS NULL
  AND pv.discontinued_at IS NULL
  AND pv.price > (
      SELECT AVG(pv2.price)
      FROM product_variants pv2
      INNER JOIN products p2 ON p2.id = pv2.product_id AND p2.shop_id = pv2.shop_id
      WHERE p2.category_id = p.category_id
        AND p2.discontinued_at IS NULL
        AND pv2.discontinued_at IS NULL
  )
ORDER BY pv.price DESC, pv.id ASC
LIMIT 20;

-- ----------------------------------------------------------------------------
-- Q12 (Truy vấn con tương quan): Đơn con đã nhận nhưng chưa đánh giá đủ dòng
-- Câu hỏi nghiệp vụ: Tìm những đơn con đã nhận hàng (da_nhan) mà người mua mới
--   đánh giá một phần (còn dòng hàng chưa có bản ghi trong reviews).
-- Vì sao viết vậy: Dùng 2 truy vấn con tương quan so sánh số dòng hàng của so.id
--   với số dòng đã có đánh giá của chính so.id đó (tránh lặp khi join reviews).
-- Liên quan BR/Q: BR09, Q10 (UC07).
-- ----------------------------------------------------------------------------
SELECT
    so.id AS sub_order_id,
    so.order_id,
    o.buyer_id,
    so.completed_at,
    (
        SELECT COUNT(*)
        FROM order_items oi
        WHERE oi.sub_order_id = so.id
    ) AS total_items,
    (
        SELECT COUNT(*)
        FROM order_items oi
        INNER JOIN reviews r ON r.order_item_id = oi.id
        WHERE oi.sub_order_id = so.id
    ) AS reviewed_items
FROM sub_orders so
INNER JOIN orders o ON o.id = so.order_id
WHERE so.status = 'da_nhan'
  AND (
      SELECT COUNT(*)
      FROM order_items oi
      WHERE oi.sub_order_id = so.id
  ) > (
      SELECT COUNT(*)
      FROM order_items oi
      INNER JOIN reviews r ON r.order_item_id = oi.id
      WHERE oi.sub_order_id = so.id
  )
ORDER BY so.completed_at DESC, so.id DESC
LIMIT 20;

-- ----------------------------------------------------------------------------
-- Q13 (Truy vấn con tương quan): Người mua có tổng giá trị đơn hoàn thành cao
--   hơn mức trung bình của gian hàng gần nhất họ từng mua
-- Câu hỏi nghiệp vụ: Tìm các dòng hàng đã nhận có thành tiền cao hơn mức thành
--   tiền trung bình của chính gian hàng bán dòng hàng đó.
-- Vì sao viết vậy: Subquery tham chiếu trực tiếp oi.shop_id của dòng ngoài để
--   so sánh từng giao dịch với mặt bằng giá trị dòng hàng của riêng shop đó.
-- Liên quan BR/Q: BR06, BR07 (UC12).
-- ----------------------------------------------------------------------------
SELECT
    oi.id AS order_item_id,
    oi.shop_id,
    s.name AS shop_name,
    oi.quantity,
    oi.unit_price,
    (oi.quantity * oi.unit_price) AS line_total_vnd
FROM order_items oi
INNER JOIN sub_orders so ON so.id = oi.sub_order_id AND so.shop_id = oi.shop_id
INNER JOIN shops s ON s.id = oi.shop_id
WHERE so.status = 'da_nhan'
  AND (oi.quantity * oi.unit_price) > (
      SELECT AVG(oi2.quantity * oi2.unit_price)
      FROM order_items oi2
      INNER JOIN sub_orders so2 ON so2.id = oi2.sub_order_id AND so2.shop_id = oi2.shop_id
      WHERE oi2.shop_id = oi.shop_id
        AND so2.status = 'da_nhan'
  )
ORDER BY line_total_vnd DESC, oi.id ASC
LIMIT 20;

-- ----------------------------------------------------------------------------
-- Q14 (CTE đệ quy WITH RECURSIVE): Duyệt cây danh mục 4 cấp và kiểm tra độ sâu
-- Câu hỏi nghiệp vụ: Hiển thị toàn bộ cây danh mục kèm cấp độ (1..4) và đường
--   dẫn phân cấp đầy đủ để kiểm soát giới hạn tối đa 4 cấp của danh mục.
-- Vì sao viết vậy: Dùng CTE đệ quy bắt đầu từ các danh mục gốc (parent_id IS NULL),
--   mỗi bước nối tiếp con và tăng depth + 1, kèm điều kiện depth < 10 chống lặp.
-- Liên quan BR/Q: Q03 (UC14).
-- ----------------------------------------------------------------------------
WITH RECURSIVE category_tree AS (
    SELECT
        id,
        parent_id,
        name,
        1 AS depth,
        CAST(name AS CHAR(1000)) AS full_path
    FROM categories
    WHERE parent_id IS NULL

    UNION ALL

    SELECT
        c.id,
        c.parent_id,
        c.name,
        ct.depth + 1 AS depth,
        CONCAT(ct.full_path, ' > ', c.name) AS full_path
    FROM categories c
    INNER JOIN category_tree ct ON c.parent_id = ct.id
    WHERE ct.depth < 10
)
SELECT
    id,
    parent_id,
    depth,
    name,
    full_path
FROM category_tree
ORDER BY full_path ASC;

-- ----------------------------------------------------------------------------
-- Q15 (CTE đệ quy WITH RECURSIVE + lọc sản phẩm UC02)
-- Câu hỏi nghiệp vụ: Khi người mua chọn danh mục cha "Thời trang & Phụ kiện",
--   lấy toàn bộ sản phẩm đang được phép bán thuộc danh mục đó và mọi nhánh con cháu.
-- Vì sao viết vậy: CTE đệ quy mở rộng từ 1 node gốc xuống toàn bộ subtree con cháu,
--   rồi JOIN sang view v_sellable_products (tránh hardcode cấp độ danh mục).
-- Liên quan BR/Q: BR02, Q03 (UC02).
-- ----------------------------------------------------------------------------
WITH RECURSIVE target_branch AS (
    SELECT id, name
    FROM categories
    WHERE parent_id IS NULL
      AND name = 'Thời trang & Phụ kiện'

    UNION ALL

    SELECT c.id, c.name
    FROM categories c
    INNER JOIN target_branch tb ON c.parent_id = tb.id
)
SELECT
    v.product_id,
    v.product_name,
    v.category_name,
    v.shop_name,
    MIN(v.price) AS min_price_vnd,
    SUM(v.stock) AS total_stock
FROM v_sellable_products v
INNER JOIN target_branch tb ON tb.id = v.category_id
GROUP BY v.product_id, v.product_name, v.category_name, v.shop_name
ORDER BY min_price_vnd ASC, v.product_id ASC
LIMIT 20;

-- ----------------------------------------------------------------------------
-- Q16 (CTE nhiều bước không đệ quy): Thống kê đơn con và doanh thu theo tháng
-- Câu hỏi nghiệp vụ: Từng tháng trong hệ thống có bao nhiêu đơn con hoàn thành,
--   bao nhiêu đơn con hủy, tỷ lệ hủy (%) và tổng doanh thu chốt là bao nhiêu?
-- Vì sao viết vậy: Tách CTE gộp số liệu từng đơn con trước (tránh nhân bản tiền
--   hoặc số đơn khi đếm trạng thái) rồi mới tổng hợp theo tháng.
-- Liên quan BR/Q: BR06, BR07, Q09 (UC12).
-- ----------------------------------------------------------------------------
WITH sub_order_metrics AS (
    SELECT
        so.id AS sub_order_id,
        DATE_FORMAT(o.created_at, '%Y-%m') AS order_month,
        so.status,
        COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS sub_total_vnd
    FROM sub_orders so
    INNER JOIN orders o ON o.id = so.order_id
    LEFT JOIN order_items oi ON oi.sub_order_id = so.id AND oi.shop_id = so.shop_id
    GROUP BY so.id, DATE_FORMAT(o.created_at, '%Y-%m'), so.status
)
SELECT
    order_month,
    COUNT(*) AS total_sub_orders,
    SUM(status = 'da_nhan') AS completed_count,
    SUM(status = 'da_huy') AS cancelled_count,
    ROUND(SUM(status = 'da_huy') * 100.0 / COUNT(*), 2) AS cancel_rate_pct,
    SUM(CASE WHEN status = 'da_nhan' THEN sub_total_vnd ELSE 0 END) AS completed_revenue_vnd
FROM sub_order_metrics
GROUP BY order_month
ORDER BY order_month DESC;

-- ----------------------------------------------------------------------------
-- Q17 (Window function DENSE_RANK + SUM OVER): Top 3 sản phẩm theo doanh thu
--   trong từng danh mục gốc
-- Câu hỏi nghiệp vụ: Trong mỗi danh mục cấp 1, 3 sản phẩm nào mang lại doanh thu
--   hoàn thành cao nhất và chiếm bao nhiêu % doanh thu của nhánh danh mục đó?
-- Vì sao viết vậy: Kết hợp CTE đệ quy ánh xạ mỗi danh mục về danh mục gốc cấp 1,
--   sau đó dùng hàm cửa sổ DENSE_RANK() OVER (PARTITION BY root_id ...) và
--   SUM(...) OVER (PARTITION BY root_id) mà không cần self-join tính tổng nhóm.
-- Liên quan BR/Q: BR06, BR07, Q03, Q09 (UC12).
-- ----------------------------------------------------------------------------
WITH RECURSIVE cat_root AS (
    SELECT id, id AS root_id, name AS root_name
    FROM categories
    WHERE parent_id IS NULL

    UNION ALL

    SELECT c.id, cr.root_id, cr.root_name
    FROM categories c
    INNER JOIN cat_root cr ON c.parent_id = cr.id
),
product_rev AS (
    SELECT
        cr.root_id,
        cr.root_name,
        p.id AS product_id,
        p.name AS product_name,
        SUM(oi.quantity * oi.unit_price) AS revenue_vnd
    FROM order_items oi
    INNER JOIN sub_orders so ON so.id = oi.sub_order_id AND so.shop_id = oi.shop_id
    INNER JOIN product_variants pv ON pv.id = oi.variant_id AND pv.shop_id = oi.shop_id
    INNER JOIN products p ON p.id = pv.product_id AND p.shop_id = pv.shop_id
    INNER JOIN cat_root cr ON cr.id = p.category_id
    WHERE so.status = 'da_nhan'
    GROUP BY cr.root_id, cr.root_name, p.id, p.name
),
ranked AS (
    SELECT
        root_name,
        product_id,
        product_name,
        revenue_vnd,
        DENSE_RANK() OVER (PARTITION BY root_id ORDER BY revenue_vnd DESC, product_id ASC) AS rank_in_root,
        ROUND(revenue_vnd * 100.0 / SUM(revenue_vnd) OVER (PARTITION BY root_id), 2) AS pct_of_root_revenue
    FROM product_rev
)
SELECT
    root_name,
    rank_in_root,
    product_id,
    product_name,
    revenue_vnd,
    pct_of_root_revenue
FROM ranked
WHERE rank_in_root <= 3
ORDER BY root_name ASC, rank_in_root ASC;

-- ----------------------------------------------------------------------------
-- Q18 (Window function SUM OVER ORDER BY): Doanh thu lũy kế theo ngày của shop
-- Câu hỏi nghiệp vụ: Theo dõi doanh thu từng ngày hoàn thành và doanh thu cộng
--   dồn (running total) của gian hàng shop_id = 1 để lập biểu đồ tăng trưởng.
-- Vì sao viết vậy: Gom doanh thu theo DATE(so.completed_at) trước rồi áp dụng
--   SUM(daily_revenue) OVER (ORDER BY completed_date) cho phép cộng dồn chuẩn.
-- Liên quan BR/Q: BR06, BR07, Q09 (UC12).
-- ----------------------------------------------------------------------------
WITH daily_shop_rev AS (
    SELECT
        DATE(so.completed_at) AS completed_date,
        COUNT(DISTINCT so.id) AS completed_sub_orders,
        SUM(oi.quantity * oi.unit_price) AS daily_revenue_vnd
    FROM sub_orders so
    INNER JOIN order_items oi ON oi.sub_order_id = so.id AND oi.shop_id = so.shop_id
    WHERE so.shop_id = 1
      AND so.status = 'da_nhan'
    GROUP BY DATE(so.completed_at)
)
SELECT
    completed_date,
    completed_sub_orders,
    daily_revenue_vnd,
    SUM(daily_revenue_vnd) OVER (ORDER BY completed_date ASC) AS cumulative_revenue_vnd
FROM daily_shop_rev
ORDER BY completed_date DESC
LIMIT 30;

-- ----------------------------------------------------------------------------
-- Q19 (Window function ROW_NUMBER + LAG): Đo thời gian giữa các bước xử lý đơn
-- Câu hỏi nghiệp vụ: Với mỗi lần chuyển trạng thái trong nhật ký sub_order_status_logs,
--   bước xử lý đó mất bao nhiêu phút kể từ trạng thái liền trước?
-- Vì sao viết vậy: Dùng ROW_NUMBER() đánh số thứ tự bước và LAG(changed_at)
--   PARTITION BY sub_order_id để tính TIMESTAMPDIFF(MINUTE, ...) giữa 2 mốc liên tiếp.
-- Liên quan BR/Q: Q08 (UC11).
-- ----------------------------------------------------------------------------
SELECT
    l.sub_order_id,
    ROW_NUMBER() OVER (PARTITION BY l.sub_order_id ORDER BY l.changed_at ASC, l.id ASC) AS step_no,
    l.old_status,
    l.new_status,
    l.changed_at,
    LAG(l.changed_at) OVER (PARTITION BY l.sub_order_id ORDER BY l.changed_at ASC, l.id ASC) AS prev_changed_at,
    TIMESTAMPDIFF(
        MINUTE,
        LAG(l.changed_at) OVER (PARTITION BY l.sub_order_id ORDER BY l.changed_at ASC, l.id ASC),
        l.changed_at
    ) AS minutes_since_prev_step
FROM sub_order_status_logs l
WHERE l.sub_order_id <= 10
ORDER BY l.sub_order_id ASC, step_no ASC;

-- ----------------------------------------------------------------------------
-- Q20 (NOT EXISTS): Gian hàng đã duyệt nhưng không còn sản phẩm nào còn hàng
-- Câu hỏi nghiệp vụ: Những gian hàng nào đã duyệt nhưng hiện không có bất kỳ
--   biến thể nào đang mở bán và còn tồn kho > 0?
-- Vì sao viết vậy: Dùng NOT EXISTS để kiểm tra phủ định nhanh (dừng ngay khi
--   gặp biến thể thỏa mãn đầu tiên thay vì quét đếm toàn bộ biến thể).
-- Liên quan BR/Q: BR02, BR04 (UC02, UC13).
-- ----------------------------------------------------------------------------
SELECT
    s.id AS shop_id,
    s.name AS shop_name,
    s.is_suspended,
    s.created_at
FROM shops s
WHERE s.status = 'da_duyet'
  AND NOT EXISTS (
      SELECT 1
      FROM product_variants pv
      INNER JOIN products p ON p.id = pv.product_id AND p.shop_id = pv.shop_id
      WHERE pv.shop_id = s.id
        AND p.discontinued_at IS NULL
        AND pv.discontinued_at IS NULL
        AND pv.stock > 0
  )
ORDER BY s.id ASC
LIMIT 20;

-- ----------------------------------------------------------------------------
-- Q21 (NOT EXISTS — Kiểm tra toàn vẹn nghiệp vụ): Đơn con đã hủy sau thanh toán
--   hoặc đơn tổng đã nhận nhưng thiếu log / sai lệch hoàn tiền
-- Câu hỏi nghiệp vụ: Kiểm tra xem có đơn con nào ở trạng thái 'da_huy' thuộc
--   đơn đã thanh toán thành công (thanh_cong) mà bị thiếu mốc refunded_at, hoặc
--   ngược lại chưa thanh toán thành công nhưng lại có refunded_at hay không?
-- Vì sao viết vậy: Dùng NOT EXISTS / EXISTS đối chiếu chéo sub_orders với payments
--   để phát hiện sai lệch logic Q05 giữa 2 bảng mà CHECK trong 1 bảng không thấy.
-- Liên quan BR/Q: BR08, Q05 (UC05, UC06).
-- ----------------------------------------------------------------------------
SELECT
    so.id AS sub_order_id,
    so.order_id,
    so.status,
    so.cancelled_at,
    so.refunded_at
FROM sub_orders so
WHERE so.status = 'da_huy'
  AND (
      (
          so.refunded_at IS NULL
          AND EXISTS (
              SELECT 1
              FROM payments pm
              WHERE pm.order_id = so.order_id
                AND pm.result = 'thanh_cong'
          )
      )
      OR (
          so.refunded_at IS NOT NULL
          AND NOT EXISTS (
              SELECT 1
              FROM payments pm
              WHERE pm.order_id = so.order_id
                AND pm.result = 'thanh_cong'
          )
      )
  )
LIMIT 20;

-- ----------------------------------------------------------------------------
-- Q22 (Phép chia quan hệ bằng NOT EXISTS kép): Người mua đã hoàn tất đơn ở
--   TẤT CẢ các danh mục gốc cấp 1 của sàn
-- Câu hỏi nghiệp vụ: Tìm những người mua đã từng nhận hàng thành công (da_nhan)
--   ít nhất 1 sản phẩm thuộc MỌI danh mục gốc cấp 1 hiện có trên sàn.
-- Vì sao viết vậy: Đây là phép chia quan hệ chuẩn SQL: "Không tồn tại danh mục
--   gốc cấp 1 nào mà người mua này chưa từng có dòng hàng da_nhan thuộc nhánh
--   danh mục đó" (NOT EXISTS thứ nhất duyệt danh mục gốc, NOT EXISTS thứ hai
--   kiểm tra lịch sử mua của người mua trên nhánh cây danh mục tương ứng).
-- Liên quan BR/Q: BR06, Q03 (UC02, UC12, UC14).
-- ----------------------------------------------------------------------------
WITH RECURSIVE cat_to_root AS (
    SELECT id AS category_id, id AS root_id
    FROM categories
    WHERE parent_id IS NULL

    UNION ALL

    SELECT c.id AS category_id, ctr.root_id
    FROM categories c
    INNER JOIN cat_to_root ctr ON c.parent_id = ctr.category_id
),
buyer_root_categories AS (
    SELECT DISTINCT
        o.buyer_id,
        ctr.root_id
    FROM orders o
    INNER JOIN sub_orders so ON so.order_id = o.id
    INNER JOIN order_items oi ON oi.sub_order_id = so.id AND oi.shop_id = so.shop_id
    INNER JOIN product_variants pv ON pv.id = oi.variant_id AND pv.shop_id = oi.shop_id
    INNER JOIN products p ON p.id = pv.product_id AND p.shop_id = pv.shop_id
    INNER JOIN cat_to_root ctr ON ctr.category_id = p.category_id
    WHERE so.status = 'da_nhan'
)
SELECT
    u.id AS buyer_id,
    u.name AS buyer_name,
    u.email
FROM users u
WHERE u.role = 'user'
  AND NOT EXISTS (
      SELECT 1
      FROM categories root_c
      WHERE root_c.parent_id IS NULL
        AND NOT EXISTS (
            SELECT 1
            FROM buyer_root_categories brc
            WHERE brc.buyer_id = u.id
              AND brc.root_id = root_c.id
        )
  )
ORDER BY u.id ASC
LIMIT 20;
