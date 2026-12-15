# Đồ án CSDL DT05 — sàn thương mại điện tử nhiều người bán

Scaffold Laravel cho đồ án. **GĐ0 và bản gốc [đặc tả GĐ1](docs/requirements.md) đã được duyệt ngày 2026-12-13**; ngày **2026-12-15**, nhóm duyệt bổ sung GĐ1 (16 use case, BR01–BR12, Q01–Q13, cây danh mục tối đa 4 cấp), duyệt **[GĐ2 — Thiết kế ERD và chuẩn hóa](docs/erd/design.md)** và hoàn thành, nghiệm thu **GĐ3 (chốt mốc M2)**: migration 15 bảng, seeder tiếng Việt (`15.000` đơn tổng, `35.000` đơn con, `105.000` dòng hàng, `104.750` nhật ký trạng thái) và [từ điển dữ liệu](docs/data-dictionary.md). Theo [kế hoạch thực hiện](docs/plan.md), dự án dừng sau GĐ3 và chưa bắt đầu GĐ4 (view, procedure, function, trigger, `queries.sql`).

## Công nghệ và phiên bản

- Laravel application skeleton `13.11.0`; `laravel/framework` `13.45.0`.
- PHP `8.3.37` (`php:8.3.37-cli-bookworm`).
- Composer `2.11.3` (`composer:2.11.3`).
- MySQL Community Server `8.4.13 LTS` (`mysql:8.4.13`).
- Docker Compose CLI `5.8.1`.

Đã chạy lại trên máy Windows ngày **2026-12-13** với Docker Desktop `4.102.0 (247973)`, Docker Engine `29.10.1`, context `desktop-linux` và Compose `5.8.1`. Kết quả, lỗi nguyên văn và phạm vi kiểm tra nằm trong [biên bản GĐ0](docs/verification/gd0-2026-12-13.md).

## Yêu cầu

Cần Docker Engine/Desktop có Docker Compose CLI `5.8.1` và Windows PowerShell `5.1` trở lên. Không cần cài PHP, Composer hoặc MySQL trực tiếp lên máy.

## Khởi chạy máy sạch

Chạy từ thư mục repo:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\setup.ps1
docker compose up --build
```

Script tạo `.env` và `.mysql-root.env` với mật khẩu ngẫu nhiên chỉ dùng cục bộ; cả hai file đều được Git bỏ qua. Chỉ chạy script một lần; nếu file đã tồn tại thì script dừng để giữ nguyên thông tin xác thực. Script đọc UTF-8 để bảo toàn tiếng Việt trên Windows PowerShell 5.1. Mật khẩu root chỉ được cấu hình qua `env_file` của service MySQL; app kết nối bằng tài khoản `dt05_app` trong database `dt05`. Compose đợi MySQL thực hiện được truy vấn bằng tài khoản app qua TCP, sau đó cài dependency từ `composer.lock`, tạo `APP_KEY`, chạy migration Laravel có sẵn và khởi động ứng dụng.

Đợi log `Server running on [http://0.0.0.0:8000]` rồi mở <http://localhost:8000>. Trạng thái `Up` ban đầu chưa có nghĩa app đã cài xong dependency và migration. CSDL được lưu trong Docker volume `mysql_data`. Dừng container bằng `Ctrl+C`; `docker compose down` giữ volume, còn `docker compose down -v` xóa cả dữ liệu cục bộ.

## Chạy nền và xác nhận GĐ0

Sau bước setup, có thể dùng ba lệnh sau thay cho lệnh khởi động ở trên. `--wait` đợi cả database và endpoint `/up` của app đạt `healthy`; `--wait-timeout` giới hạn bước đợi sau khi build và khởi động container.

```powershell
docker compose up --build -d --wait --wait-timeout 300
docker compose ps
docker compose exec -T app php artisan migrate:status
```

Kết quả mong đợi: `app` và `db` đều `healthy`, ba migration mặc định `create_users_table`, `create_cache_table`, `create_jobs_table` đều `Ran`. Tổng cộng bốn lệnh tính cả setup trên máy sạch; lần đầu cần Internet để tải image và dependency. Nếu quá thời gian chờ, xem `docker compose logs --tail=80 app db` và kiểm tra lại sau khi xử lý lỗi. Không in nội dung `.env`, `.mysql-root.env` hoặc cấu hình đã nội suy có chứa mật khẩu.

## Cấu trúc hiện tại

Tài liệu đặc tả, thiết kế ERD và từ điển dữ liệu đã hoàn thiện đến GĐ3 trong `docs/` (`requirements.md`, `plan.md`, `erd/`, `data-dictionary.md`). Thư mục `database/migrations/` đã triển khai đủ 15 bảng nghiệp vụ (cùng bảng hạ tầng Laravel) và `database/seeders/` có bộ seeder tiếng Việt chạy lại được; giao diện/nghiệp vụ `app/` và `tests/` vẫn ở khung mặc định và các thư mục CSDL chuyên biệt (`programmability/`, `security/`, `performance/`, `backup/`) sẽ được bổ sung từ GĐ4 trở đi.

## Nguồn scaffold và image

- Mã khung ứng dụng lấy từ [Laravel application skeleton v13.11.0](https://github.com/laravel/laravel/tree/v13.11.0), giấy phép MIT.
- Phiên bản framework và dependency được khóa trong `composer.lock` theo [Laravel Framework v13.45.0](https://github.com/laravel/framework/releases/tag/v13.45.0).
- Image PHP từ [Docker Official Image for PHP](https://hub.docker.com/_/php); image MySQL từ [Docker Official Image for MySQL](https://hub.docker.com/_/mysql); Composer từ [Composer releases](https://github.com/composer/composer/releases/tag/2.11.3).
- Tham khảo [Docker Compose startup order](https://docs.docker.com/compose/how-tos/startup-order/) cho `service_healthy` và [MySQL client](https://dev.mysql.com/doc/refman/8.4/en/mysql.html) cho lệnh kiểm tra kết nối. Healthcheck đã được chạy và xác nhận trực tiếp trong container của dự án.
