# Từ điển dữ liệu — Đồ án CSDL DT05

- **Hệ quản trị CSDL:** MySQL 8.4 LTS (`InnoDB`, bộ ký tự `utf8mb4`, collation `utf8mb4_0900_ai_ci`, múi giờ `+07:00` / `Asia/Ho_Chi_Minh`).
- **Phạm vi:** 15 bảng nghiệp vụ đúng theo [`dt05.dbml`](erd/dt05.dbml), [`dt05.png`](erd/dt05.png) và [`design.md`](erd/design.md), cùng 20 khóa ngoại (`ON UPDATE RESTRICT`; xóa gồm 15 `RESTRICT`, 4 `CASCADE`, 1 `SET NULL`).
- **Lưu ý hạ tầng Laravel:** Các bảng `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` được giữ lại để phục vụ session, cache và hàng đợi mặc định của Laravel.

---

## Mục lục bảng

1. [`users`](#1-users)
2. [`shops`](#2-shops)
3. [`categories`](#3-categories)
4. [`products`](#4-products)
5. [`product_attributes`](#5-product_attributes)
6. [`product_variants`](#6-product_variants)
7. [`variant_attribute_values`](#7-variant_attribute_values)
8. [`cart_items`](#8-cart_items)
9. [`coupons`](#9-coupons)
10. [`orders`](#10-orders)
11. [`payments`](#11-payments)
12. [`sub_orders`](#12-sub_orders)
13. [`order_items`](#13-order_items)
14. [`reviews`](#14-reviews)
15. [`sub_order_status_logs`](#15-sub_order_status_logs)

---

## 1. `users`

Lưu tài khoản người dùng của sàn (người mua/người bán và quản trị viên tạo sẵn bằng seeder).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PK`, `AUTO_INCREMENT`, `NOT NULL` | Mã định danh duy nhất của tài khoản | `1` |
| `name` | `VARCHAR(255)` | `NOT NULL` | Họ và tên hiển thị của người dùng (UC01, Q12) | `Nguyễn Văn An` |
| `email` | `VARCHAR(255)` | `NOT NULL`, `UNIQUE (uq_users_email)` | Email đăng nhập, chuẩn hóa cắt khoảng trắng và viết thường (BR01, Q01) | `nguoidung0003@dt05.vn` |
| `password_hash` | `VARCHAR(255)` | `NOT NULL` | Chuỗi băm mật khẩu (bcrypt/Argon2), tối thiểu 8 ký tự trước khi băm (Q01, GĐ5) | `$2y$12$...` |
| `role` | `ENUM('user','admin')` | `NOT NULL`, `DEFAULT 'user'` | Vai trò hệ thống; quản trị chỉ tạo qua seeder (UC01, Q01) | `user` |
| `locked_at` | `DATETIME` | `NULL` | Thời điểm quản trị khóa tài khoản; `NULL` nghĩa là đang hoạt động (UC16, Q11) | `2026-11-20 14:30:00` |
| `lock_reason` | `VARCHAR(500)` | `NULL`, `CHECK` đồng bộ với `locked_at` | Lý do khóa tài khoản, bắt buộc khác rỗng khi bị khóa (UC16, Q11) | `Spam đơn hàng ảo` |
| `created_at` | `DATETIME` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Thời điểm tạo tài khoản | `2026-10-01 09:00:00` |

**Ràng buộc bảng:** `CHECK chk_users_lock_reason`: `(locked_at IS NULL AND lock_reason IS NULL) OR (locked_at IS NOT NULL AND lock_reason IS NOT NULL AND CHAR_LENGTH(TRIM(lock_reason)) > 0)`.

---

## 2. `shops`

Lưu hồ sơ gian hàng của người bán (mỗi tài khoản sở hữu tối đa 1 gian hàng).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PK`, `AUTO_INCREMENT`, `NOT NULL` | Mã định danh gian hàng | `1` |
| `owner_id` | `BIGINT UNSIGNED` | `NOT NULL`, `UNIQUE (uq_shops_owner)`, `FK -> users(id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Tài khoản chủ sở hữu gian hàng (Q01, BR11) | `3` |
| `name` | `VARCHAR(255)` | `NOT NULL` | Tên gian hàng hiển thị trên sàn (UC08) | `Cửa hàng Gia Dụng Việt #001` |
| `description` | `TEXT` | `NOT NULL` | Mô tả giới thiệu gian hàng (UC08, Q02) | `Chuyên cung cấp gia dụng chính hãng...` |
| `address` | `VARCHAR(500)` | `NOT NULL` | Địa chỉ liên hệ/kho của gian hàng (UC08, Q02) | `Số 11 đường Lê Lợi, Quận 1, TP. HCM` |
| `phone` | `VARCHAR(11)` | `NOT NULL`, `CHECK (phone REGEXP '^[0-9]{10,11}$')` | Số điện thoại liên hệ gồm 10–11 chữ số (Q12) | `0901000137` |
| `status` | `ENUM('cho_duyet','da_duyet','tu_choi')` | `NOT NULL`, `DEFAULT 'cho_duyet'` | Trạng thái xét duyệt gian hàng (BR02, UC13) | `da_duyet` |
| `is_suspended` | `TINYINT(1)` | `NOT NULL`, `DEFAULT 0` | Cờ quản trị tạm khóa gian hàng: `1` ẩn khỏi khách mua mới, giữ đơn cũ (Q02, UC13) | `0` |
| `created_at` | `DATETIME` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Thời điểm đăng ký gian hàng | `2026-10-05 10:15:00` |

---

## 3. `categories`

Lưu cây danh mục sản phẩm tối đa 4 cấp (tự tham chiếu qua `parent_id`).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PK`, `AUTO_INCREMENT`, `NOT NULL` | Mã định danh danh mục | `1` |
| `parent_id` | `BIGINT UNSIGNED` | `NULL`, `FK -> categories(id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Mã danh mục cha; `NULL` là danh mục gốc cấp 1 (UC14, Q03) | `NULL` hoặc `1` |
| `name` | `VARCHAR(255)` | `NOT NULL` | Tên danh mục tiếng Việt, duy nhất trong cùng cấp cha (UC14, Q03) | `Điện tử & Công nghệ` |
| `parent_id_key` | `BIGINT UNSIGNED` | `GENERATED ALWAYS AS (IFNULL(parent_id, 0)) STORED`, `NOT NULL`, `UNIQUE (parent_id_key, name)` | Cột sinh chuẩn hóa `NULL -> 0` để MySQL ép duy nhất tên ngay ở danh mục gốc | `0` |

**Ràng buộc bảng:** `UNIQUE (parent_id, name)`, `UNIQUE (parent_id_key, name)`. Việc tự làm cha (`parent_id = id`), vòng lặp nhiều cấp và giới hạn tối đa 4 cấp được kiểm tra bằng CTE đệ quy / Trigger ở GĐ4 (MySQL 8.4 không cho phép `CHECK` tham chiếu cột `AUTO_INCREMENT`).

---

## 4. `products`

Lưu thông tin chung của sản phẩm thuộc gian hàng đã duyệt.

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PK`, `AUTO_INCREMENT`, `NOT NULL` | Mã định danh sản phẩm | `1` |
| `shop_id` | `BIGINT UNSIGNED` | `NOT NULL`, `FK -> shops(id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Gian hàng sở hữu sản phẩm (BR02) | `1` |
| `category_id` | `BIGINT UNSIGNED` | `NOT NULL`, `FK -> categories(id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Danh mục gắn cho sản phẩm (UC02, UC09) | `4` |
| `name` | `VARCHAR(255)` | `NOT NULL`, `FULLTEXT (ft_products_name)` | Tên sản phẩm, đánh chỉ mục full-text tìm kiếm tiếng Việt (UC02, Q03) | `Áo thun cotton nam cổ tròn VietPro mẫu 0001` |
| `description` | `TEXT` | `NULL` | Mô tả chi tiết sản phẩm | `Chất liệu cotton thoáng mát...` |
| `specs` | `JSON` | `NULL` | Tối đa 20 cặp tên–giá trị thông số bổ sung chỉ hiển thị, không lọc (Q13) | `{"Chất liệu": "Cotton", "Xuất xứ": "Việt Nam"}` |
| `discontinued_at` | `DATETIME` | `NULL` | Thời điểm ngừng bán / xóa mềm; khác `NULL` không nhận đơn mới (Q02, UC09) | `NULL` |
| `created_at` | `DATETIME` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Thời điểm tạo sản phẩm | `2026-10-10 08:00:00` |

**Chỉ mục/Khóa bổ sung:** `UNIQUE uq_products_id_shop (id, shop_id)` phục vụ khóa ngoại kép từ `product_variants`.

---

## 5. `product_attributes`

Lưu tên thuộc tính phân loại biến thể của từng sản phẩm (mô hình EAV, tối đa 3 thuộc tính/sản phẩm theo Q13).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PK`, `AUTO_INCREMENT`, `NOT NULL` | Mã định danh thuộc tính | `1` |
| `product_id` | `BIGINT UNSIGNED` | `NOT NULL`, `FK -> products(id) ON DELETE CASCADE ON UPDATE RESTRICT` | Sản phẩm khai báo thuộc tính (UC09, Q13) | `1` |
| `name` | `VARCHAR(50)` | `NOT NULL`, `INDEX (idx_product_attributes_name)` | Tên thuộc tính phân loại (cắt khoảng trắng, không phân biệt hoa thường khi lọc ở UC02) | `Màu sắc` |

**Chỉ mục/Khóa bổ sung:** `UNIQUE (product_id, name)` chặn trùng tên thuộc tính trong cùng 1 sản phẩm; `UNIQUE (id, product_id)` hỗ trợ khóa ngoại kép từ `variant_attribute_values`.

---

## 6. `product_variants`

Lưu từng biến thể cụ thể có SKU, giá bán và tồn kho của sản phẩm (BR03, BR04).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PK`, `AUTO_INCREMENT`, `NOT NULL` | Mã định danh biến thể | `1` |
| `product_id` | `BIGINT UNSIGNED` | `NOT NULL`, `FK kép (product_id, shop_id) -> products(id, shop_id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Sản phẩm cha của biến thể | `1` |
| `shop_id` | `BIGINT UNSIGNED` | `NOT NULL`, `FK kép` cùng `product_id` | Gian hàng sở hữu (lặp có chủ đích để ép SKU duy nhất theo shop và khóa ngoại kép với `order_items`) | `1` |
| `sku` | `VARCHAR(100)` | `NOT NULL`, `UNIQUE (shop_id, sku)` | Mã SKU duy nhất trong phạm vi một gian hàng (BR03) | `S001-P0001-V1` |
| `name` | `VARCHAR(255)` | `NOT NULL` | Tên hiển thị ngắn gọn của biến thể | `Đen - M` |
| `price` | `BIGINT` | `NOT NULL`, `CHECK (price > 0)` | Đơn giá niêm yết hiện tại tính bằng VND nguyên dương (BR04, Q12) | `189000` |
| `stock` | `INT` | `NOT NULL`, `DEFAULT 0`, `CHECK (stock >= 0)` | Số lượng tồn kho hiện tại, nguyên không âm (BR04, UC10) | `120` |
| `discontinued_at` | `DATETIME` | `NULL` | Thời điểm ngừng bán riêng biến thể (UC09, Q02) | `NULL` |

**Chỉ mục/Khóa bổ sung:** `UNIQUE (id, shop_id)` và `UNIQUE (id, product_id)` phục vụ khóa ngoại kép từ `order_items` và `variant_attribute_values`.

---

## 7. `variant_attribute_values`

Bảng liên kết n–n (EAV) gán giá trị thuộc tính phân loại cho từng biến thể của đúng sản phẩm đó (Q13, BR12).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `variant_id` | `BIGINT UNSIGNED` | `PK (variant_id, attribute_id)`, `NOT NULL`, `FK kép (variant_id, product_id) -> product_variants(id, product_id) ON DELETE CASCADE ON UPDATE RESTRICT` | Mã biến thể được gán giá trị | `1` |
| `attribute_id` | `BIGINT UNSIGNED` | `PK (variant_id, attribute_id)`, `NOT NULL`, `FK kép (attribute_id, product_id) -> product_attributes(id, product_id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Mã thuộc tính phân loại (không cho xóa tên thuộc tính khi còn biến thể tham chiếu) | `1` |
| `product_id` | `BIGINT UNSIGNED` | `NOT NULL`, tham gia cả 2 `FK kép` | Ép biến thể và thuộc tính phải thuộc cùng một sản phẩm ngay ở tầng CSDL | `1` |
| `value` | `VARCHAR(100)` | `NOT NULL`, `INDEX (attribute_id, value)` | Giá trị phân loại đã cắt khoảng trắng đầu/cuối (UC02, Q13) | `Đen` |

---

## 8. `cart_items`

Lưu giỏ hàng tạm của người mua đã đăng nhập (không hỗ trợ giỏ khách chưa đăng nhập).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `user_id` | `BIGINT UNSIGNED` | `PK (user_id, variant_id)`, `NOT NULL`, `FK -> users(id) ON DELETE CASCADE ON UPDATE RESTRICT` | Người mua sở hữu giỏ hàng (UC03, BR11) | `350` |
| `variant_id` | `BIGINT UNSIGNED` | `PK (user_id, variant_id)`, `NOT NULL`, `FK -> product_variants(id) ON DELETE CASCADE ON UPDATE RESTRICT` | Biến thể sản phẩm được thêm vào giỏ | `120` |
| `quantity` | `INT` | `NOT NULL`, `CHECK (quantity BETWEEN 1 AND 999)` | Số lượng dự kiến mua, nguyên từ 1 đến 999 (Q12) | `2` |

---

## 9. `coupons`

Lưu mã giảm giá toàn sàn do quản trị tạo và quản lý (BR10, UC15, Q06).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PK`, `AUTO_INCREMENT`, `NOT NULL` | Mã định danh khuyến mãi | `1` |
| `code` | `VARCHAR(50)` | `NOT NULL`, `UNIQUE (uq_coupons_code)` | Mã nhập khi đặt hàng | `DT05SALE02` |
| `type` | `ENUM('tien_co_dinh','phan_tram')` | `NOT NULL` | Kiểu giảm: tiền cố định VND hoặc phần trăm có trần (Q06) | `phan_tram` |
| `value` | `BIGINT` | `NOT NULL`, `CHECK` theo `type` | Số tiền giảm (VND `> 0`) hoặc tỷ lệ `%` (`1..100`) | `10` |
| `max_discount` | `BIGINT` | `NULL`, `CHECK` bắt buộc `NOT NULL AND > 0` nếu `type='phan_tram'` | Mức giảm tối đa (VND) khi giảm theo phần trăm (Q06) | `100000` |
| `min_order_amount` | `BIGINT` | `NOT NULL`, `DEFAULT 0`, `CHECK (min_order_amount >= 0)` | Tổng tiền hàng tối thiểu cả lần đặt để áp mã (BR10) | `200000` |
| `usage_limit` | `INT` | `NOT NULL`, `CHECK (usage_limit > 0)` | Tổng số lượt sử dụng tối đa của mã (BR10) | `5000` |
| `used_count` | `INT` | `NOT NULL`, `DEFAULT 0`, `CHECK (used_count >= 0 AND used_count <= usage_limit)` | Số lượt đã tiêu thụ (trừ khi đặt, hoàn khi toàn bộ đơn hủy trước giao) | `420` |
| `expires_at` | `DATETIME` | `NOT NULL` | Thời điểm hết hạn theo múi giờ `Asia/Ho_Chi_Minh` (Q06) | `2027-02-15 23:59:59` |
| `is_active` | `TINYINT(1)` | `NOT NULL`, `DEFAULT 1` | Trạng thái bật/tắt mã của quản trị (UC15) | `1` |

---

## 10. `orders`

Lưu đơn tổng cho một lần đặt hàng của người mua (có thể tách thành nhiều `sub_orders` theo gian hàng).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PK`, `AUTO_INCREMENT`, `NOT NULL` | Mã định danh lần đặt / đơn tổng | `1` |
| `buyer_id` | `BIGINT UNSIGNED` | `NOT NULL`, `FK -> users(id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Tài khoản người mua (UC04, BR11) | `350` |
| `coupon_id` | `BIGINT UNSIGNED` | `NULL`, `FK -> coupons(id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Mã giảm giá toàn sàn áp dụng (tối đa 1 mã/lần đặt, Q06) | `2` |
| `discount_amount` | `BIGINT` | `NOT NULL`, `DEFAULT 0`, `CHECK (discount_amount >= 0)` | Số tiền giảm đã chốt lúc đặt (VND), bất biến (Q06, BR07) | `50000` |
| `receiver_name` | `VARCHAR(255)` | `NOT NULL` | Tên người nhận hàng (Q04, Q12) | `Trần Minh Tuấn` |
| `receiver_phone` | `VARCHAR(11)` | `NOT NULL`, `CHECK (receiver_phone REGEXP '^[0-9]{10,11}$')` | Số điện thoại nhận hàng 10–11 chữ số (Q04, Q12) | `0912000037` |
| `receiver_address` | `VARCHAR(500)` | `NOT NULL` | Địa chỉ giao hàng (Q04) | `120 Nguyễn Thị Minh Khai, Quận 3, TP. HCM` |
| `coupon_returned_at` | `DATETIME` | `NULL`, `CHECK (coupon_returned_at IS NULL OR coupon_id IS NOT NULL)` | Mốc đã hoàn lượt mã giảm giá (chỉ hoàn 1 lần khi toàn bộ đơn con hủy trước giao - Q06) | `NULL` |
| `created_at` | `DATETIME` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Thời điểm tạo lần đặt | `2026-11-01 15:20:00` |

---

## 11. `payments`

Lưu kết quả thanh toán giả lập cho toàn bộ lần đặt (quan hệ 1–1 với `orders`, UC05, Q05).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PK`, `AUTO_INCREMENT`, `NOT NULL` | Mã bản ghi thanh toán | `1` |
| `order_id` | `BIGINT UNSIGNED` | `NOT NULL`, `UNIQUE (uq_payments_order)`, `FK -> orders(id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Lần đặt được thanh toán (mỗi lần đặt tối đa 1 kết quả thanh toán) | `1` |
| `result` | `ENUM('thanh_cong','that_bai')` | `NOT NULL` | Kết quả thanh toán giả lập (UC05, Q05) | `thanh_cong` |
| `amount` | `BIGINT` | `NOT NULL`, `CHECK (amount >= 0)` | Số tiền thực thu đã chốt của lần đặt sau trừ giảm giá (VND) | `640000` |
| `created_at` | `DATETIME` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Thời điểm ghi nhận thanh toán | `2026-11-01 15:22:00` |

---

## 12. `sub_orders`

Lưu đơn con tách riêng cho từng gian hàng trong một lần đặt (BR06, UC06, UC11).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PK`, `AUTO_INCREMENT`, `NOT NULL` | Mã định danh đơn con | `1` |
| `order_id` | `BIGINT UNSIGNED` | `NOT NULL`, `FK -> orders(id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Mã đơn tổng chứa đơn con | `1` |
| `shop_id` | `BIGINT UNSIGNED` | `NOT NULL`, `FK -> shops(id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Gian hàng xử lý đơn con | `1` |
| `status` | `ENUM('cho_thanh_toan','cho_xu_ly','dang_giao','da_nhan','da_huy')` | `NOT NULL`, `DEFAULT 'cho_thanh_toan'` | Trạng thái độc lập của đơn con theo Q08 | `da_nhan` |
| `completed_at` | `DATETIME` | `NULL`, `CHECK` đồng bộ `status='da_nhan'` | Ngày hoàn thành theo `Asia/Ho_Chi_Minh`, là mốc tính doanh thu UC12 (Q09) | `2026-11-04 15:20:00` |
| `cancelled_at` | `DATETIME` | `NULL`, `CHECK` đồng bộ `status='da_huy'` | Thời điểm hủy đơn con (BR08, UC06) | `NULL` |
| `refunded_at` | `DATETIME` | `NULL`, `CHECK (refunded_at IS NULL OR status='da_huy')` | Thời điểm ghi nhận hoàn tiền giả lập khi hủy đơn đã thanh toán (Q05, UC06) | `NULL` |

**Ràng buộc bảng:** `UNIQUE uq_sub_orders_order_shop (order_id, shop_id)` bảo đảm mỗi gian hàng đúng 1 đơn con trong 1 lần đặt; `UNIQUE uq_sub_orders_id_shop (id, shop_id)` hỗ trợ khóa ngoại kép từ `order_items`.

---

## 13. `order_items`

Lưu từng dòng hàng (biến thể, số lượng, giá chốt lúc đặt) thuộc một đơn con (BR07).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PK`, `AUTO_INCREMENT`, `NOT NULL` | Mã dòng hàng | `1` |
| `sub_order_id` | `BIGINT UNSIGNED` | `NOT NULL`, `FK kép (sub_order_id, shop_id) -> sub_orders(id, shop_id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Đơn con chứa dòng hàng | `1` |
| `variant_id` | `BIGINT UNSIGNED` | `NOT NULL`, `FK kép (variant_id, shop_id) -> product_variants(id, shop_id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Biến thể đã đặt | `12` |
| `shop_id` | `BIGINT UNSIGNED` | `NOT NULL`, tham gia cả 2 `FK kép` | Gian hàng (lặp có chủ đích để ép đơn con và biến thể thuộc cùng 1 shop) | `1` |
| `quantity` | `INT` | `NOT NULL`, `CHECK (quantity BETWEEN 1 AND 999)` | Số lượng đặt (BR05, Q12) | `2` |
| `unit_price` | `BIGINT` | `NOT NULL`, `CHECK (unit_price > 0)` | Đơn giá VND chốt tại thời điểm đặt hàng (BR07) | `189000` |

**Ràng buộc bảng:** `UNIQUE uq_order_items_sub_order_variant (sub_order_id, variant_id)` tránh tách trùng cùng biến thể thành 2 dòng trong 1 đơn con.

---

## 14. `reviews`

Lưu đánh giá của người mua cho từng dòng hàng đã nhận (quan hệ 1–1 với `order_items`, BR09, UC07, Q10).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `order_item_id` | `BIGINT UNSIGNED` | `PK`, `NOT NULL`, `FK -> order_items(id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Dòng hàng được đánh giá (khóa chính bảo đảm tối đa 1 đánh giá/dòng, không tự tăng) | `1` |
| `rating` | `TINYINT` | `NOT NULL`, `CHECK (rating BETWEEN 1 AND 5)` | Điểm đánh giá số nguyên từ 1 đến 5 sao (Q10) | `5` |
| `comment` | `VARCHAR(500)` | `NULL` | Bình luận tùy chọn tối đa 500 ký tự (Q10) | `Sản phẩm đóng gói cẩn thận, giao nhanh.` |
| `created_at` | `DATETIME` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Thời điểm gửi đánh giá (bất biến sau gửi theo Q10) | `2026-11-05 10:00:00` |

---

## 15. `sub_order_status_logs`

Bảng nhật ký kiểm toán lịch sử chuyển trạng thái của đơn con (phục vụ Trigger tự động ghi ở GĐ4).

| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa | Ví dụ |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PK`, `AUTO_INCREMENT`, `NOT NULL` | Mã bản ghi nhật ký | `1` |
| `sub_order_id` | `BIGINT UNSIGNED` | `NOT NULL`, `INDEX (sub_order_id, changed_at)`, `FK -> sub_orders(id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Đơn con có biến động trạng thái | `1` |
| `old_status` | `ENUM('cho_thanh_toan','cho_xu_ly','dang_giao','da_nhan','da_huy')` | `NULL` | Trạng thái trước khi đổi (`NULL` khi vừa khởi tạo đơn con) | `cho_xu_ly` |
| `new_status` | `ENUM('cho_thanh_toan','cho_xu_ly','dang_giao','da_nhan','da_huy')` | `NOT NULL` | Trạng thái mới sau chuyển đổi | `dang_giao` |
| `changed_by` | `BIGINT UNSIGNED` | `NULL`, `FK -> users(id) ON DELETE SET NULL ON UPDATE RESTRICT` | ID người dùng thực hiện (`NULL` nếu hệ thống thực hiện hoặc tài khoản nguồn bị xóa) | `3` |
| `changed_at` | `DATETIME` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP`, `INDEX (sub_order_id, changed_at)` | Thời điểm chuyển trạng thái | `2026-11-02 09:20:00` |
