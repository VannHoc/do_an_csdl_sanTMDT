# Đồ án CSDL DT05 — sàn thương mại điện tử nhiều người bán

Ứng dụng Laravel cho sàn thương mại điện tử nhiều người bán theo ERD 15 bảng. GĐ0–GĐ4 đã hoàn thành; các nghiệp vụ GĐ6 đã được triển khai và đang chờ Docker smoke check cùng nhóm review. GĐ5 chưa có bàn giao. Xem [kế hoạch](docs/plan.md), [đặc tả](docs/requirements.md), [OpenAPI](docs/api/dt05.openapi.yaml) và [hướng dẫn chạy/test GĐ6](docs/gd6-testing.md).

## Công nghệ và phiên bản

- Laravel application skeleton `13.11.0`; `laravel/framework` `13.45.0`.
- PHP `8.3.37` (`php:8.3.37-cli-bookworm`).
- Composer `2.11.3` (`composer:2.11.3`).
- MySQL Community Server `8.4.13 LTS` (`mysql:8.4.13`).
- Docker Compose CLI `5.8.1`.

Đã chạy lại trên máy Windows ngày **2026-12-13** với Docker Desktop `4.102.0 (247973)`, Docker Engine `29.10.1`, context `desktop-linux` và Compose `5.8.1`. Kết quả, lỗi nguyên văn và phạm vi kiểm tra nằm trong [biên bản GĐ0](docs/verification/gd0-2026-12-13.md).

## Yêu cầu

Cần Docker Engine/Desktop có Docker Compose CLI `5.8.1` và Windows PowerShell `5.1` trở lên. Không cần cài PHP, Composer hoặc MySQL trực tiếp lên máy.

## Khởi chạy local trên Windows

Mở PowerShell tại thư mục repo và chạy:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\run-local.ps1
```

Script kiểm tra Docker Engine, tự tạo `.env` và `.mysql-root.env` nếu chưa có, build và chạy app cùng MySQL, đợi trạng thái healthy rồi hỏi trước khi nạp dữ liệu mẫu. Seed đặt lại các bảng nghiệp vụ trong volume local. Hai file môi trường được Git bỏ qua; không chia sẻ chúng. MySQL root password chỉ được cấu hình cho service database; app kết nối bằng tài khoản `dt05_app`.

Khi script báo hoàn tất, mở <http://localhost:8000>. CSDL được lưu trong Docker volume `mysql_data`; `docker compose down` giữ dữ liệu, còn `docker compose down -v` xóa volume local.

## Chạy nền và xác nhận GĐ0

Sau bước setup, có thể dùng ba lệnh sau thay cho lệnh khởi động ở trên. `--wait` đợi cả database và endpoint `/up` của app đạt `healthy`; `--wait-timeout` giới hạn bước đợi sau khi build và khởi động container.

```powershell
docker compose up --build -d --wait --wait-timeout 300
docker compose ps
docker compose exec -T app php artisan migrate:status
```

Kết quả mong đợi: `app` và `db` đều `healthy`, ba migration mặc định `create_users_table`, `create_cache_table`, `create_jobs_table` đều `Ran`. Tổng cộng bốn lệnh tính cả setup trên máy sạch; lần đầu cần Internet để tải image và dependency. Nếu quá thời gian chờ, xem `docker compose logs --tail=80 app db` và kiểm tra lại sau khi xử lý lỗi. Không in nội dung `.env`, `.mysql-root.env` hoặc cấu hình đã nội suy có chứa mật khẩu.

## Cấu trúc hiện tại

Tài liệu đặc tả, thiết kế ERD và từ điển dữ liệu đã hoàn thiện đến GĐ4 trong `docs/` (`requirements.md`, `plan.md`, `erd/`, `data-dictionary.md`, `ai-usage.md`). Thư mục `database/migrations/` đã triển khai đủ 15 bảng nghiệp vụ (cùng bảng hạ tầng Laravel) và migration đối tượng lập trình CSDL GĐ4; `database/seeders/` có bộ seeder tiếng Việt chạy lại được; `database/programmability/` (`views.sql`, `functions.sql`, `triggers.sql`, `procedures.sql`) và `database/queries.sql` đã hoàn thành GĐ4. Giao diện/nghiệp vụ `app/` và `tests/` vẫn ở khung mặc định, còn các thư mục `security/`, `performance/`, `backup/` sẽ được triển khai từ GĐ5 trở đi.

## Nguồn scaffold và image

- Mã khung ứng dụng lấy từ [Laravel application skeleton v13.11.0](https://github.com/laravel/laravel/tree/v13.11.0), giấy phép MIT.
- Phiên bản framework và dependency được khóa trong `composer.lock` theo [Laravel Framework v13.45.0](https://github.com/laravel/framework/releases/tag/v13.45.0).
- Image PHP từ [Docker Official Image for PHP](https://hub.docker.com/_/php); image MySQL từ [Docker Official Image for MySQL](https://hub.docker.com/_/mysql); Composer từ [Composer releases](https://github.com/composer/composer/releases/tag/2.11.3).
- Tham khảo [Docker Compose startup order](https://docs.docker.com/compose/how-tos/startup-order/) cho `service_healthy` và [MySQL client](https://dev.mysql.com/doc/refman/8.4/en/mysql.html) cho lệnh kiểm tra kết nối. Healthcheck đã được chạy và xác nhận trực tiếp trong container của dự án.
