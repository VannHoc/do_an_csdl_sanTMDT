# Hướng dẫn đóng góp

Nhóm thực hiện đồ án CSDL DT05 theo [kế hoạch GĐ0–GĐ8](docs/plan.md) và [đặc tả yêu cầu đã duyệt](docs/requirements.md). Kết thúc mỗi giai đoạn, thành viên phụ trách báo cáo kết quả và chờ trưởng nhóm xác nhận “OK” trước khi chuyển tiếp.

## 1. Phân công thành viên

| STT | Thành viên | Vai trò | Phần việc phụ trách |
|---|---|---|---|
| 1 | Phạm Văn Học | Trưởng nhóm / Kiến trúc CSDL & Lõi | Đã hoàn thành: khung Laravel/Docker (GĐ0), tổng hợp đặc tả (GĐ1), thiết kế ERD và chuẩn hóa (GĐ2), toàn bộ migration/DDL, seeder tiếng Việt và từ điển dữ liệu `docs/data-dictionary.md` (GĐ3), toàn bộ 3 View, 2 Function, 3 Trigger, 3 Stored Procedure và 22 truy vấn `database/queries.sql` (GĐ4). Tiếp theo: dựng luồng mẫu gọi Eloquent/Procedure (GĐ6), kịch bản kiểm thử đồng thời k6 và demo rollback giỏ nhiều người bán (GĐ7); review và điều phối merge PR. |
| 2 | Lê Nguyễn Đức Khánh | Tra cứu, Kiểm thử & Tài liệu | Triển khai nghiệp vụ tìm kiếm full-text tiếng Việt và module báo cáo/đối soát doanh thu (GĐ6); phối hợp viết các ca kiểm thử ràng buộc và nghiệp vụ trên MySQL thật (GĐ7); tổng hợp báo cáo 8 chương (`docs/bao-cao/`), tài liệu ôn vấn đáp và slide bảo vệ (GĐ8). |
| 3 | Đinh Văn Dương | Vận hành & Bảo mật DBA | Triển khai toàn bộ GĐ5 trong `database/security/` và `database/backup/`: thiết lập tối thiểu 3 vai trò CSDL, script `GRANT`/`REVOKE` quyền tối thiểu (tách tài khoản app và migration, không dùng `root`); viết script backup/restore (`mysqldump` + binlog), chạy thực hành kịch bản xóa nhầm rồi phục hồi và lưu kết quả thật. |
| 4 | Lưu Tuấn Tú | Ứng dụng CRUD & Tài liệu API | Dựa trên luồng mẫu do trưởng nhóm dựng để phát triển các nghiệp vụ CRUD/Eloquent ở GĐ6 (đăng sản phẩm và biến thể, giỏ hàng, đặt/xử lý/hủy đơn, đánh giá, danh mục, mã giảm giá, duyệt gian hàng, khóa tài khoản) và hoàn thiện tài liệu API OpenAPI/Swagger. |
| 5 | Đỗ Hồng Phúc | Giao diện, Kiểm thử & Hiệu năng | Xây dựng giao diện Blade đủ dùng (GĐ6); tạo tối thiểu 5 chỉ mục (có composite và covering), chạy đo `EXPLAIN ANALYZE` trước/sau cho ≥ 3 truy vấn chậm lưu vào `database/performance/` và cùng Khánh hoàn thiện bộ ≥ 15 ca kiểm thử tự động trên MySQL thật bằng Testcontainers (GĐ7); chuẩn bị video demo hệ thống (GĐ8). |

Mỗi thành viên chịu trách nhiệm đọc hiểu toàn bộ lược đồ, tự commit phần SQL/code của mình và giải thích được khi vấn đáp. Nhóm tự xây dựng ERD, chuẩn hóa và phần giải thích quyết định thiết kế. Thay đổi lược đồ đã duyệt cần được nhóm thống nhất trước khi triển khai.

## 2. Quy ước làm việc với Git

- Mỗi thành viên làm trên nhánh riêng mang tên mình (hoặc nhánh theo đầu việc khi cần), luôn kéo `main` mới nhất trước khi làm phần tiếp theo.
- Commit bằng tài khoản cá nhân, ghi đúng người thực hiện và dùng thông điệp mô tả rõ thay đổi; không dùng chung danh tính hoặc commit, push thay thành viên khác.
- Gửi Pull Request (PR) nhỏ, nêu mục đích, các file thay đổi và cách kiểm tra. PR cần ít nhất 1 thành viên khác review và chấp thuận trước khi merge; trưởng nhóm điều phối việc tích hợp vào `main`.
- Xử lý góp ý và lỗi kiểm tra trước khi merge. Không sửa lịch sử Git đã chia sẻ với nhóm.
- Không commit file bí mật như `.env`, `.mysql-root.env`, mật khẩu, khóa truy cập hoặc dữ liệu cá nhân thật. File cấu hình mẫu chỉ chứa giá trị minh họa; dữ liệu demo được sinh tự động.
- Ghi nguồn mã và tài liệu tham khảo bên ngoài trong README.

## 3. Kiểm tra và bàn giao

Mỗi view, procedure, function, trigger và truy vấn cần chú thích câu hỏi nghiệp vụ, lý do triển khai và BR liên quan. Kết quả test, EXPLAIN ANALYZE và k6 phải là kết quả chạy thực tế; phần chưa chạy ghi rõ “chưa chạy”. Sản phẩm và tiêu chí nghiệm thu từng giai đoạn nằm trong [kế hoạch thực hiện](docs/plan.md).

## 4. Chạy môi trường phát triển

Trên Windows PowerShell, từ thư mục dự án:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\setup.ps1
docker compose up --build
```

Ứng dụng chạy tại <http://localhost:8000>. Compose lưu dữ liệu MySQL trong volume `mysql_data`; lệnh `docker compose down -v` sẽ xóa dữ liệu cục bộ trong volume đó. Xem thêm hướng dẫn và kết quả xác nhận môi trường trong [README](README.md).
