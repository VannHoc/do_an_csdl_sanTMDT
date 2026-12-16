# Kế hoạch thực hiện đồ án CSDL DT05

Đồ án xây dựng sàn thương mại điện tử nhiều người bán, phục vụ người mua, người bán và quản trị sàn. Nhóm triển khai theo lộ trình GĐ0–GĐ8, lấy [đặc tả yêu cầu](requirements.md) làm căn cứ nghiệp vụ và [hướng dẫn đóng góp](../CONTRIBUTING.md) làm quy ước phối hợp.

## 1. Tổ chức thực hiện

Mỗi giai đoạn có sản phẩm bàn giao và tiêu chí nghiệm thu riêng. Khi hoàn thành, thành viên phụ trách báo cáo kết quả để trưởng nhóm kiểm tra, xác nhận “OK” trước khi chuyển giai đoạn. Những thay đổi đối với lược đồ đã duyệt cần có lý do và được nhóm thống nhất trước khi triển khai.

Nhóm tự xây dựng ERD, thực hiện chuẩn hóa và viết phần giải thích các quyết định thiết kế. Mỗi view, procedure, function, trigger và truy vấn cần có chú thích về câu hỏi nghiệp vụ, lý do lựa chọn cách xử lý và BR liên quan. Kết quả kiểm thử và đo hiệu năng phải lấy từ lần chạy thực tế; nội dung chưa thực hiện ghi rõ “chưa chạy”. Dữ liệu minh họa được sinh tự động. Nguồn mã và tài liệu tham khảo bên ngoài được ghi trong README.

## 2. Công nghệ và cấu trúc bàn giao

Sử dụng PHP, Laravel, Eloquent, MySQL 8.4 LTS và Docker Compose; phiên bản chính xác được ghi trong [README](../README.md). Giao diện dùng Blade ở mức đáp ứng nghiệp vụ, API được mô tả bằng OpenAPI/Swagger. Việc bổ sung thư viện lớn cần được nhóm duyệt trước.

Cấu trúc dự kiến khi hoàn thành:

```text
README.md
CONTRIBUTING.md
docker-compose.yml
.env.example
docs/
    plan.md
    requirements.md
    erd/
    data-dictionary.md
    verification/
    bao-cao/
database/
    migrations/
    seeders/
    programmability/
    security/
    queries.sql
    performance/
    backup/
app/
tests/
```

Các thư mục và tài liệu được bổ sung theo giai đoạn phụ trách; cấu trúc trên là kế hoạch bàn giao.

## 3. Lộ trình thực hiện

### GĐ0 — Khung dự án

- Chuẩn bị dự án Laravel, Docker Compose gồm ứng dụng và MySQL, cấu hình mẫu trong `.env.example` và hướng dẫn khởi chạy trong README.
- Kiểm tra khả năng dựng môi trường trên máy sạch bằng tối đa 5 lệnh, ghi lại lệnh và kết quả thực tế.
- Bàn giao khi môi trường khởi chạy được và trưởng nhóm xác nhận nghiệm thu.

### GĐ1 — Đặc tả yêu cầu

- Hoàn thiện `docs/requirements.md` với ba tác nhân (người mua, người bán, quản trị sàn), 16 use case và BR01–BR12.
- Mỗi use case trình bày tác nhân, luồng chính và luồng lỗi; thống nhất các quyết định phạm vi và điều kiện nghiệm thu.
- Trưởng nhóm chốt use case và BR trước khi nhóm chuyển sang thiết kế dữ liệu.

### GĐ2 — Thiết kế ERD và chuẩn hóa

- Nhóm tự thiết kế và lưu bản ERD trong `docs/erd/`, kèm phần giải thích thiết kế và chuẩn hóa do thành viên phụ trách viết. Nếu chưa có bản thiết kế, nhóm hoàn thiện tài liệu này trước khi tiếp tục.
- Rà soát tối thiểu 10 thực thể, có quan hệ 1–1, 1–n, n–n; có thực thể yếu hoặc phân cấp; bao phủ các BR và đạt 3NF.
- Xem xét cách đáp ứng EAV, JSON và danh mục nhiều cấp trong thiết kế, đối chiếu giới hạn nghiệp vụ đã chốt.
- Chỉ triển khai migration sau khi nhóm sửa và trưởng nhóm duyệt ERD.

### GĐ3 — Migration và dữ liệu

- Xây dựng migration đúng ERD đã duyệt, tối thiểu 12 bảng; khai báo PK, FK với hành vi ON DELETE/UPDATE, UNIQUE, CHECK, NOT NULL và DEFAULT phù hợp.
- Viết seeder tiếng Việt có thể chạy lại: các bảng giao dịch chính đạt ít nhất 10.000 dòng, ít nhất một bảng đạt 100.000 dòng.
- Hoàn thiện `docs/data-dictionary.md`: mọi cột có kiểu dữ liệu, ràng buộc, ý nghĩa và ví dụ.
- Nghiệm thu bằng `php artisan migrate:fresh --seed` chạy không lỗi; báo cáo kết quả và chờ duyệt trước GĐ4.

### GĐ4 — Lập trình CSDL

- Xây dựng 3 view, trong đó có 1 view che cột hoặc hàng nhạy cảm.
- Xây dựng 3 procedure: đặt hàng và tách đơn, hủy đơn hoàn kho, đối soát doanh thu; có tham số, xử lý lỗi và giao dịch.
- Xây dựng 2 function và 3 trigger; ít nhất 1 trigger duy trì quy tắc CHECK không xử lý được, ít nhất 1 trigger ghi audit.
- Viết 22 truy vấn trong `database/queries.sql`, bao gồm JOIN từ 3 bảng, OUTER JOIN, GROUP BY kết hợp HAVING, truy vấn con tương quan, CTE có ít nhất 1 CTE đệ quy, window function, NOT EXISTS hoặc phép chia.
- Chia phần việc thành PR nhỏ để thành viên đọc, sửa và tự viết lại phần mình phụ trách; nghiệm thu trước GĐ5.

### GĐ5 — Phân quyền và sao lưu

- Thiết lập tối thiểu 3 vai trò CSDL, sử dụng GRANT/REVOKE theo quyền tối thiểu. Ứng dụng dùng tài khoản riêng, tách tài khoản migration và không kết nối bằng root.
- Băm mật khẩu bằng bcrypt/Argon2 và sử dụng truy vấn tham số hóa.
- Chuẩn bị script backup/restore, thực hành kịch bản xóa nhầm rồi phục hồi bằng `mysqldump` và binlog.
- Bàn giao cấu hình quyền, script và kết quả phục hồi thực tế để duyệt trước GĐ6.

### GĐ6 — Phát triển ứng dụng

- Triển khai qua Eloquent tối thiểu 6 nghiệp vụ: đăng sản phẩm; tìm kiếm full-text; giỏ hàng; đặt hàng gọi procedure; xử lý và hủy đơn; đánh giá và báo cáo doanh thu.
- Hoàn thiện giao diện Blade và tài liệu API OpenAPI/Swagger.
- Đối chiếu các luồng với đặc tả và nghiệm thu trước GĐ7.

### GĐ7 — Hiệu năng, đồng thời và kiểm thử

- Xây dựng tối thiểu 5 chỉ mục có giải thích, gồm chỉ mục composite và covering.
- Chạy EXPLAIN ANALYZE trước và sau tối ưu cho ít nhất 3 truy vấn chậm; lưu kết quả đo thực tế trong `database/performance/`.
- Dùng k6 tái hiện bán vượt kho với 100 người mua món cuối; sửa bằng `SELECT ... FOR UPDATE`, khóa theo thứ tự id, rồi chạy lại để xác nhận đúng 1 người mua thành công.
- Demo giỏ nhiều người bán tách thành đơn con trong một giao dịch; cố tình gây lỗi giữa chừng và xác nhận rollback toàn bộ.
- Thực hiện tối thiểu 15 test trên MySQL thật bằng Testcontainers, có các ca vi phạm ràng buộc.
- Bàn giao kết quả kiểm thử và đo đạc để trưởng nhóm duyệt trước GĐ8.

### GĐ8 — Bàn giao

- Kiểm tra `docker compose up` dựng được CSDL, migration, seed và ứng dụng trên máy sạch.
- Chuẩn bị dàn ý báo cáo 8 chương và tài liệu ôn vấn đáp có câu hỏi cho từng đối tượng SQL. Nhóm tự viết phần giải thích quyết định thiết kế.
- Trưởng nhóm kiểm tra bản nộp và tự gắn tag `final` sau khi nghiệm thu.

## 4. Lưu ý triển khai Laravel và MySQL

- Procedure tự quản lý giao dịch không được bọc thêm trong `DB::transaction()` ở phía Laravel.
- Tạo view, procedure và trigger trong migration bằng `DB::unprepared()`; không sử dụng `DELIMITER` trong nội dung gửi qua Laravel.
- Khi bật binlog và gặp lỗi quyền tạo trigger/function, cấu hình `log_bin_trust_function_creators=1` trong Docker.
- MySQL không hỗ trợ partial index; lựa chọn chỉ mục cần dựa trên truy vấn thực tế.
- Với tìm kiếm full-text tiếng Việt, điều chỉnh `innodb_ft_min_token_size` hoặc thử ngram, sau đó tạo lại chỉ mục và kiểm tra kết quả.
- FK cascade không kích hoạt trigger; cần xét đặc điểm này khi xử lý dữ liệu và audit.
- Test đồng thời không sử dụng `RefreshDatabase`.

## 5. Báo cáo nghiệm thu giai đoạn

Mỗi lần nghiệm thu trình bày các nội dung sau:

1. Giai đoạn và phạm vi đã hoàn thành.
2. Danh sách file, tài liệu và chức năng bàn giao.
3. Lệnh kiểm tra cùng kết quả thực tế.
4. Phần chưa hoàn thành hoặc lỗi còn tồn tại.
5. Những điểm cần trưởng nhóm quyết định hoặc thành viên chỉnh sửa.
6. Ba câu hỏi vấn đáp liên quan đến phần việc.

## 6. Mốc hiện tại

GĐ0 và bản gốc GĐ1 được duyệt ngày **2026-12-13** (16 use case, BR01–BR11 và Q01–Q12). Ngày **2026-12-15**, nhóm duyệt [bổ sung GĐ1](requirements.md) (BR12, Q13, cây danh mục tối đa 4 cấp), duyệt [thiết kế GĐ2](erd/design.md) sau rà soát và nghiệm thu **GĐ3 (chốt mốc M2)**: migration đủ 15 bảng, seeder tiếng Việt chạy lại được (`15.000` `orders`, `35.000` `sub_orders`, `105.000` `order_items`, `104.750` `sub_order_status_logs`) và [từ điển dữ liệu](data-dictionary.md).

Ngày **2026-12-15**, hoàn thành **GĐ4 — Lập trình CSDL**:
- 3 view trong `database/programmability/views.sql` (`v_public_users_safe` che cột/hàng nhạy cảm, `v_sellable_products`, `v_shop_revenue_summary`).
- 2 function trong `database/programmability/functions.sql` (`fn_calc_coupon_discount`, `fn_order_aggregate_status`).
- 3 trigger trong `database/programmability/triggers.sql` (`trg_cart_items_bi_br11`, `trg_reviews_bi_br09`, `trg_sub_orders_au_audit`).
- 3 stored procedure có giao dịch và xử lý lỗi trong `database/programmability/procedures.sql` (`sp_place_order_from_cart`, `sp_cancel_sub_order`, `sp_reconcile_shop_revenue`).
- Migration `database/migrations/2026_12_15_000006_create_programmability_objects.php` (cài đặt bằng `DB::unprepared()`, không dùng `DELIMITER`) và 22 truy vấn có chú thích nghiệp vụ/kỹ thuật/BR trong `database/queries.sql`.

Dự án từng **dừng sau GĐ4** để trưởng nhóm rà soát và nghiệm thu trước khi chuyển sang GĐ5 (phân quyền và sao lưu). Ngày 2026-12-16, theo yêu cầu của Lưu Tuấn Tú, bản làm việc bắt đầu GĐ6 trực tiếp; GĐ5 vẫn chưa có bàn giao và nhóm chưa nghiệm thu các thay đổi mới.

Phần GĐ6 đang triển khai trong bản làm việc gồm đăng nhập/đăng ký, tìm kiếm full-text, CRUD sản phẩm/biến thể và thuộc tính, giỏ hàng, đặt hàng gọi procedure, thanh toán giả lập, xử lý/hủy đơn con, đánh giá, doanh thu, danh mục, coupon, duyệt shop và khóa tài khoản. Giao diện Blade có các luồng buyer/seller cùng mẫu thao tác nhanh cho CRUD và quản trị; OpenAPI ở `docs/api/dt05.openapi.yaml`; hướng dẫn dựng/seed/test thủ công ở [docs/gd6-testing.md](gd6-testing.md). Ngày 2026-12-17 đã rà cú pháp JavaScript, script PowerShell và cấu hình Compose (mặc định lẫn cổng tách biệt). Docker Desktop UI hiện báo stack từ `D:\CSDL\do_an_csdl_sanTMDT` đang chạy, nhưng tiến trình kiểm thử không truy cập được Docker named pipe nên chưa có kết quả chạy nhánh này. GĐ6 chưa được ghi nhận nghiệm thu cho tới khi chạy/kiểm tra checkout và nhóm review.
