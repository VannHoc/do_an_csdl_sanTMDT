# Thiết kế CSDL và Chuẩn hóa — Đề tài DT05 (Sàn TMĐT nhiều người bán)

- **Giai đoạn:** GĐ2 (thuộc mốc M2 — Thiết kế CSDL).
- **Lược đồ gốc (DBML):** [`dt05.dbml`](./dt05.dbml)
- **Ảnh sơ đồ ERD:** [`dt05.png`](./dt05.png)
- **Căn cứ đặc tả:** [`docs/requirements.md`](../requirements.md) (16 use case, BR01–BR12, Q01–Q13 đã duyệt).
- **Hệ QTCSDL:** MySQL 8.4 LTS (InnoDB, `utf8mb4_0900_ai_ci`).

![Sơ đồ ERD DT05](./dt05.png)

---

## 1. Rà soát yêu cầu mô hình khái niệm và lược đồ vật lý

Lược đồ gồm **15 bảng** và **5 kiểu Enum** (`user_role`, `shop_status`, `discount_type`, `sub_order_status`, `payment_result`), đáp ứng đầy đủ ngưỡng tối thiểu của học phần:

| Tiêu chí | Ngưỡng yêu cầu | Thiết kế thực tế của DT05 |
|---|---|---|
| Số thực thể / bảng | ≥ 10 thực thể, ≥ 12 bảng vật lý | **15 bảng** (gồm 12 bảng nghiệp vụ cốt lõi, 2 bảng EAV, 1 bảng audit log). |
| Quan hệ 1–1 | Có | `users` – `shops` (mỗi người tối đa 1 gian hàng); `orders` – `payments` (thanh toán toàn lần đặt); `order_items` – `reviews` (BR09: mỗi dòng hàng tối đa 1 đánh giá). |
| Quan hệ 1–n | Có | `shops` → `products`; `products` → `product_variants`; `users` → `orders`; `orders` → `sub_orders`; `sub_orders` → `order_items`; `sub_orders` → `sub_order_status_logs`. |
| Quan hệ n–n | Có | `users` ↔ `product_variants` (qua `cart_items`); `product_variants` ↔ `product_attributes` (qua `variant_attribute_values`). |
| Thực thể yếu / phân cấp | ≥ 1 | **Phân cấp đệ quy:** `categories.parent_id` → `categories.id` (cây tối đa 4 cấp, phục vụ CTE đệ quy). **Thực thể phụ thuộc hoàn toàn:** `product_attributes`, `variant_attribute_values`, `order_items`, `reviews`. |
| Trọng tâm DT05 | EAV + JSON + Full-text | **EAV:** `product_attributes` + `variant_attribute_values` (thuộc tính phân loại cần lọc). **JSON:** `products.specs` (thông số bổ sung chỉ hiển thị). **Full-text:** chỉ mục `FULLTEXT` trên `products.name`. |

---

## 2. Đối chiếu bao phủ quy tắc nghiệp vụ (BR01–BR12) và hành vi khóa ngoại

### 2.1. Bao phủ BR01–BR12

| Mã | Quy tắc nghiệp vụ | Cơ chế cưỡng chế ở tầng CSDL & Ứng dụng |
|---|---|---|
| **BR01** | Email tài khoản là duy nhất | `UNIQUE(users.email)` (chuẩn hóa `trim` + chữ thường trước khi lưu). |
| **BR02** | Chỉ gian hàng đã duyệt mới được bán | `shops.status` (`Enum`), `shops.is_suspended`, `users.locked_at` + kiểm tra trong transaction/query. |
| **BR03** | Sản phẩm ≥ 1 biến thể; SKU duy nhất trong cùng gian hàng | `UNIQUE(product_variants.shop_id, sku)` + khóa ngoại kép `(product_id, shop_id)` → `products(id, shop_id)`; tạo/xóa biến thể cuối kiểm tra trong transaction. |
| **BR04** | Giá > 0, tồn kho ≥ 0 | `CHECK (price > 0 AND stock >= 0)` trên `product_variants`. |
| **BR05** | Số lượng đặt không vượt tồn kho lúc đặt | `CHECK (quantity BETWEEN 1 AND 999)` + khóa dòng `SELECT ... FOR UPDATE` theo thứ tự `id` trong stored procedure đặt hàng. |
| **BR06** | Đơn nhiều người bán tách mỗi người bán 1 đơn con | Tách bảng `orders` → `sub_orders` với `UNIQUE(order_id, shop_id)` + khóa ngoại kép `order_items(sub_order_id, shop_id)` và `(variant_id, shop_id)`. |
| **BR07** | Đơn giữ giá tại thời điểm đặt | Lưu cột chụp nhanh `order_items.unit_price` (`CHECK unit_price > 0`), tách biệt hoàn toàn với `product_variants.price`. |
| **BR08** | Chỉ hủy đơn con chưa giao; hủy thì hoàn tồn kho | Chuyển trạng thái qua `sub_orders.status`, `CHECK` đồng bộ `cancelled_at`/`refunded_at`, hoàn kho trong transaction đặt khóa dòng. |
| **BR09** | Chỉ người đã nhận đánh giá, mỗi dòng hàng 1 lần | `PRIMARY KEY (reviews.order_item_id)` chặn đánh giá lần 2; **Trigger `BEFORE INSERT`** kiểm tra `sub_orders.status = 'da_nhan'`; **Trigger `BEFORE UPDATE/DELETE`** chặn sửa/xóa (Q10). |
| **BR10** | Mã giảm giá còn hạn, đủ mức tối thiểu, còn lượt | `CHECK (used_count >= 0 AND used_count <= usage_limit)` và ràng buộc kiểu giảm trên `coupons`; khóa dòng và kiểm tra hạn `Asia/Ho_Chi_Minh` trong transaction đặt hàng. |
| **BR11** | Người bán không mua hàng của chính mình | **Trigger `BEFORE INSERT/UPDATE`** trên `cart_items` và `sub_orders` đối chiếu `buyer_id`/`user_id` với `shops.owner_id`. |
| **BR12** | Biến thể cùng sản phẩm không trùng tổ hợp thuộc tính phân loại | `PRIMARY KEY (variant_id, attribute_id)` + khóa ngoại kép `product_id` trên `variant_attribute_values`; kiểm tra duy nhất tổ hợp giá trị trong transaction tạo/sửa sản phẩm. |

### 2.2. Quy tắc `ON DELETE / ON UPDATE` và ràng buộc `CHECK` đồng bộ

- **`ON UPDATE RESTRICT`** cho toàn bộ 20 khóa ngoại (gồm 15 `ON DELETE RESTRICT`, 4 `ON DELETE CASCADE`, 1 `ON DELETE SET NULL`) vì 12 bảng dùng khóa chính thay thế `bigint` tự tăng và 3 bảng còn lại dùng khóa chính không tự tăng kế thừa từ các khóa `bigint` đó (`cart_items`, `variant_attribute_values`, `reviews`), không thay đổi giá trị ID.
- **`ON DELETE RESTRICT`** cho toàn bộ các bảng dữ liệu lõi và lịch sử giao dịch (`users`, `shops`, `categories`, `products`, `product_variants`, `orders`, `payments`, `sub_orders`, `order_items`, `reviews`, `sub_order_status_logs`) nhằm bảo vệ lịch sử đơn hàng và tuân thủ quy định cấm xóa cứng (Q02, Q03, Q11). Riêng `variant_attribute_values.attribute_id` để `RESTRICT` để cấm xóa tên thuộc tính khi còn biến thể đang tham chiếu.
- **`ON DELETE CASCADE`** chỉ áp dụng cho dữ liệu tạm hoặc phụ thuộc hoàn toàn vào bản ghi chưa phát sinh giao dịch: `cart_items` (theo `user_id`, `variant_id`), `variant_attribute_values` (theo `variant_id`), `product_attributes` (theo `product_id`).
- **`ON DELETE SET NULL`** áp dụng cho `sub_order_status_logs.changed_by` → `users.id` để bảo toàn nhật ký kiểm toán.
- **`CHECK` đồng bộ cột cùng dòng:**
  - `users`: `(locked_at IS NULL AND lock_reason IS NULL) OR (locked_at IS NOT NULL AND CHAR_LENGTH(TRIM(lock_reason)) > 0)`
  - `sub_orders`: `((status = 'da_nhan') = (completed_at IS NOT NULL)) AND ((status = 'da_huy') = (cancelled_at IS NOT NULL)) AND (refunded_at IS NULL OR status = 'da_huy')`. *(Lưu ý: `refunded_at` chỉ ràng buộc 1 chiều vì hủy đơn chưa thanh toán chuyển sang `da_huy` nhưng không hoàn tiền).*

---

## 3. Chứng minh chuẩn hóa (1NF → 2NF → 3NF)

### 3.1. Chứng minh chi tiết qua phụ thuộc hàm cho 4 bảng tiêu biểu

#### Bảng 1: `cart_items(user_id, variant_id, quantity)` — Khóa chính phức hợp
- **Khóa dự tuyển (CK) / Khóa chính (PK):** `{user_id, variant_id}`
- **Tập phụ thuộc hàm (FD):**
  - `FD1: {user_id, variant_id} → quantity`
- **Kiểm tra chuẩn:**
  - **1NF:** Mọi thuộc tính đều nguyên tố (`bigint`, `int`), không có nhóm lặp.
  - **2NF:** Thuộc tính không khóa duy nhất là `quantity` phụ thuộc hàm **đầy đủ** vào cả cặp `{user_id, variant_id}` (chỉ biết `user_id` hoặc chỉ biết `variant_id` không xác định được số lượng trong giỏ) → không có phụ thuộc bộ phận → đạt **2NF**.
  - **3NF:** Chỉ có 1 thuộc tính không khóa nên không tồn tại phụ thuộc bắc cầu giữa các thuộc tính không khóa → đạt **3NF** (và BCNF).

#### Bảng 2: `coupons(id, code, type, value, max_discount, min_order_amount, usage_limit, used_count, expires_at, is_active)`
- **Khóa dự tuyển (CK):** `{id}` (PK) và `{code}` (`UNIQUE`)
- **Tập phụ thuộc hàm (FD):**
  - `FD1: id → {code, type, value, max_discount, min_order_amount, usage_limit, used_count, expires_at, is_active}`
  - `FD2: code → {id, type, value, max_discount, min_order_amount, usage_limit, used_count, expires_at, is_active}`
- **Kiểm tra chuẩn:**
  - **1NF:** Tất cả giá trị đều đơn trị, nguyên tố.
  - **2NF:** Các khóa dự tuyển đều là khóa đơn (1 thuộc tính) nên không tồn tại phụ thuộc bộ phận → đạt **2NF**.
  - **3NF:** Mọi thuộc tính không khóa phụ thuộc trực tiếp vào khóa `{id}` / `{code}`, không có thuộc tính không khóa nào xác định thuộc tính không khóa khác (`type` chỉ ràng buộc miền giá trị của `value`/`max_discount`, không xác định giá trị cụ thể) → đạt **3NF** (và BCNF). *(Ghi chú: `used_count` là cột tổng hợp phi chuẩn hóa có chủ đích, xem mục 4).*

#### Bảng 3: `sub_orders(id, order_id, shop_id, status, completed_at, cancelled_at, refunded_at)`
- **Khóa dự tuyển (CK):** `{id}` (PK) và `{order_id, shop_id}` (`UNIQUE` theo BR06)
- **Tập phụ thuộc hàm (FD):**
  - `FD1: id → {order_id, shop_id, status, completed_at, cancelled_at, refunded_at}`
  - `FD2: {order_id, shop_id} → {id, status, completed_at, cancelled_at, refunded_at}`
- **Kiểm tra chuẩn:**
  - **1NF:** Mọi cột lưu giá trị đơn nguyên (`bigint`, `Enum`, `datetime`).
  - **2NF:** Đối với CK phức hợp `{order_id, shop_id}`, các thuộc tính trạng thái và mốc thời gian (`status`, `completed_at`, `cancelled_at`, `refunded_at`) phụ thuộc đầy đủ vào cả đơn tổng lẫn gian hàng (vì các shop trong cùng một `order_id` giao/hủy độc lập theo BR06) → không có phụ thuộc bộ phận → đạt **2NF**.
  - **3NF:** Không có phụ thuộc bắc cầu giữa các thuộc tính không khóa (biết `status = 'da_nhan'` không xác định được mốc thời gian cụ thể `completed_at`, chỉ ràng buộc khác `NULL`) → đạt **3NF** (và BCNF).

#### Bảng 4: `order_items(id, sub_order_id, variant_id, shop_id, quantity, unit_price)`
- **Khóa dự tuyển (CK):** `{id}` (PK) và `{sub_order_id, variant_id}` (`UNIQUE`)
- **Tập phụ thuộc hàm (FD):**
  - `FD1: id → {sub_order_id, variant_id, shop_id, quantity, unit_price}`
  - `FD2: {sub_order_id, variant_id} → {id, shop_id, quantity, unit_price}`
  - `FD3 (phi chuẩn hóa có chủ đích): sub_order_id → shop_id` và `variant_id → shop_id`
- **Kiểm tra chuẩn:**
  - **Lưu ý về `unit_price`:** `unit_price` **không** phụ thuộc hàm vào `variant_id` (tức không vi phạm 2NF/3NF) vì đây là **giá chốt tại thời điểm đặt hàng** (BR07), có thể khác với `product_variants.price` hiện tại khi người bán đổi giá niêm yết về sau.
  - **Trạng thái chuẩn hóa:** Ngoại trừ cột `shop_id` được lặp có chủ đích để ép khóa ngoại kép chống lệch gian hàng (xem mục 4), toàn bộ lược đồ cốt lõi `{id, sub_order_id, variant_id, quantity, unit_price}` đạt chuẩn **3NF**.

### 3.2. Tổng hợp tình trạng chuẩn hóa của 15 bảng

| Nhóm bảng | Danh sách bảng | Mức chuẩn hóa | Ghi chú |
|---|---|---|---|
| Đạt chuẩn 3NF thuần | `users`, `shops`, `categories`, `product_attributes`, `cart_items`, `orders`, `payments`, `sub_orders`, `reviews`, `sub_order_status_logs` | **3NF** | Mọi thuộc tính không khóa phụ thuộc trực tiếp và đầy đủ vào khóa chính; `categories` thêm cột sinh `parent_id_key` ở DDL để chặn trùng tên danh mục gốc trong MySQL. |
| Đạt 3NF + phi chuẩn hóa có chủ đích | `products`, `product_variants`, `variant_attribute_values`, `order_items`, `coupons` | **3NF*** | Có cột dư thừa hoặc bán cấu trúc có kiểm soát, giải trình chi tiết ở mục 4. |

---

## 4. Phi chuẩn hóa có chủ đích (Controlled Redundancy / Denormalization)

Theo yêu cầu môn học, mọi điểm chấp nhận dư thừa hoặc phi chuẩn hóa đều ghi rõ **lý do** và **cơ chế giữ nhất quán**:

| Bảng & Cột | Bản chất phi chuẩn hóa | Lý do chấp nhận | Cách giữ nhất quán |
|---|---|---|---|
| `products.specs` (`JSON`) | Lưu tập cặp tên–giá trị bán cấu trúc trong 1 cột (không tách bảng 1NF). | Thông số bổ sung (chất liệu, xuất xứ...) thay đổi tự do theo từng ngành hàng, chỉ để hiển thị, không lọc (Q13) và đáp ứng yêu cầu trọng tâm **JSON** của DT05. | MySQL kiểm tra cú pháp JSON hợp lệ; tầng ứng dụng chuẩn hóa trim, giới hạn ≤ 20 cặp, tên ≤ 50 ký tự, giá trị ≤ 255 ký tự. |
| `product_variants.shop_id` | Suy ra được từ `product_id → products.shop_id`. | Bắt buộc có cột `shop_id` cùng bảng để tạo `UNIQUE(shop_id, sku)` (BR03) và hỗ trợ khóa ngoại kép từ `order_items`. | Khóa ngoại kép `(product_id, shop_id) → products(id, shop_id)` + `ON UPDATE RESTRICT`; MySQL tự chặn mọi bản ghi lệch shop. |
| `order_items.shop_id` | Suy ra được từ `sub_order_id` và `variant_id`. | Ép dòng hàng trong đơn con của Shop A không thể trỏ sang biến thể của Shop B ở ngay tầng CSDL mà không tốn chi phí Trigger. | Hai khóa ngoại kép dùng chung 1 cột `shop_id`: `(sub_order_id, shop_id) → sub_orders(id, shop_id)` và `(variant_id, shop_id) → product_variants(id, shop_id)`. |
| `variant_attribute_values.product_id` | Suy ra được từ `variant_id` và `attribute_id`. | Chặn biến thể của sản phẩm A gán nhầm thuộc tính phân loại thuộc sản phẩm B ngay ở tầng khóa ngoại. | Hai khóa ngoại kép dùng chung `product_id`: `(variant_id, product_id) → product_variants(id, product_id)` và `(attribute_id, product_id) → product_attributes(id, product_id)`. |
| `coupons.used_count` | Có thể tính bằng `COUNT(*)` từ bảng `orders`. | Tránh quét đếm bảng `orders` mỗi khi kiểm tra lượt mã dưới tải đồng thời cao; khóa trực tiếp 1 dòng `coupons` rất gọn. | Cập nhật tăng/giảm duy nhất trong transaction đặt hàng và hủy toàn bộ đơn có `SELECT ... FOR UPDATE` + `CHECK (used_count >= 0 AND used_count <= usage_limit)` + đánh dấu `orders.coupon_returned_at` chống hoàn lượt lần hai. |
| `orders.discount_amount` | Tiền giảm giá đã chốt lúc đặt hàng. | Giữ nguyên giá trị giảm thực tế ngay cả khi quản trị sửa/tắt mã giảm giá về sau, tránh tính lại sai lệch đối soát thanh toán. | Tính và ghi 1 lần duy nhất trong transaction đặt hàng (UC04), bất biến sau khi tạo đơn; `CHECK (discount_amount >= 0)`. |

---

## 5. Các phương án thiết kế đã cân nhắc và loại bỏ

*(Tài liệu cơ sở cho Chương 3 — Thiết kế CSDL của báo cáo cuối kỳ)*

1. **Biến thể sản phẩm — Chọn EAV + JSON, loại phương án 100% JSON và 100% EAV:**
   - *Loại 100% JSON:* Khó đánh chỉ mục lọc kết hợp nhiều điều kiện (OR cùng thuộc tính, AND khác thuộc tính ở UC02) và khó ràng buộc mỗi biến thể có đúng 1 giá trị cho mỗi thuộc tính phân loại.
   - *Loại 100% EAV:* Gây phình bảng và thừa thao tác `JOIN` cho tối đa 20 thông số bổ sung vốn chỉ dùng để hiển thị, không lọc.
2. **Trạng thái và vai trò — Chọn `Enum`, loại bảng lookup tách rời:**
   - Tập giá trị nhỏ (2–5 phần tử) và cố định theo đặc tả (không có giao thất bại hay đổi trả), dùng `Enum` giúp gọn ERD, chống sai chính tả và tối ưu lưu trữ hơn `varchar`. Chấp nhận đánh đổi việc thêm giá trị mới cần `ALTER TABLE`.
3. **Chống lệch gian hàng ở `order_items` — Chọn Khóa ngoại kép, loại phương án chỉ dùng Trigger:**
   - Khóa ngoại kép được InnoDB thực thi trực tiếp qua chỉ mục, rõ ràng trên ERD và không thể bị bỏ qua kể cả khi nhập dữ liệu thủ công; đánh đổi thêm 1 cột `bigint` là chấp nhận được.
4. **Cây danh mục — Chọn tối đa 4 cấp, loại phương án khóa cứng 2 cấp:**
   - Cấu trúc bảng tự tham chiếu `categories(parent_id)` giữ nguyên, nhưng nới lên tối đa 4 cấp giúp bài toán lọc sản phẩm theo nhánh cha và kiểm tra vòng lặp khai thác tự nhiên **CTE đệ quy (`WITH RECURSIVE`)** thay vì gượng ép trên 2 cấp.

---

## 6. Xác nhận rà soát và duyệt GĐ2

- **Người thực hiện thiết kế & chuẩn hóa:** *Phạm Văn Học*
- **Người duyệt (Trưởng nhóm):** *Phạm Văn Học* — **Trạng thái:** Đã duyệt ngày `2026-12-15`