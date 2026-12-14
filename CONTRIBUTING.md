# Hướng dẫn đóng góp

Nhóm thực hiện đồ án CSDL DT05 theo [kế hoạch GĐ0–GĐ8](docs/plan.md) và [đặc tả yêu cầu đã duyệt](docs/requirements.md). Kết thúc mỗi giai đoạn, thành viên phụ trách báo cáo kết quả và chờ trưởng nhóm xác nhận “OK” trước khi chuyển tiếp.

## 1. Phân công thành viên

| STT | Thành viên | Vai trò | Phần việc phụ trách |
|---|---|---|---|
| 1 | Học | Trưởng nhóm / Phân tích nghiệp vụ | Điều phối tiến độ, tổng hợp use case và BR, chốt phạm vi, nghiệm thu từng giai đoạn. |
| 2 | ____________________ | Thiết kế CSDL | Xây dựng ERD, chuẩn hóa, từ điển dữ liệu; giải thích và rà soát các quyết định thiết kế cùng nhóm. |
| 3 | ____________________ | Lập trình CSDL / DBA | Triển khai migration, dữ liệu mẫu, đối tượng SQL, truy vấn; phân quyền, sao lưu và tối ưu CSDL. |
| 4 | ____________________ | Phát triển ứng dụng Backend / ORM | Xây dựng nghiệp vụ Laravel/Eloquent, tích hợp procedure, kiểm tra quyền và tài liệu API OpenAPI/Swagger. |
| 5 | ____________________ | Phát triển ứng dụng Giao diện / Test | Xây dựng giao diện Blade, kiểm thử chức năng và đồng thời, tổng hợp kết quả và chuẩn bị demo. |

Mỗi thành viên chịu trách nhiệm đọc, sửa, giải thích và bảo vệ phần mình phụ trách. Nhóm tự xây dựng ERD, chuẩn hóa và phần giải thích quyết định thiết kế. Thay đổi lược đồ đã duyệt cần được nhóm thống nhất trước khi triển khai.

## 2. Quy ước làm việc với Git

- Mỗi thành viên làm trên nhánh riêng theo công việc, chẳng hạn `feature/gio-hang`, `docs/dac-ta` hoặc `fix/kiem-tra-ton-kho`.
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
powershell -NoProfile -ExecutionPolicy Bypass -File .scriptssetup.ps1
docker compose up --build
```

Ứng dụng chạy tại <http://localhost:8000>. Compose lưu dữ liệu MySQL trong volume `mysql_data`; lệnh `docker compose down -v` sẽ xóa dữ liệu cục bộ trong volume đó. Xem thêm hướng dẫn và kết quả xác nhận môi trường trong [README](README.md).
