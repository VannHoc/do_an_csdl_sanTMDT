# Hướng dẫn chạy và thử GĐ6

## Khởi động Docker

Từ thư mục repo trên Windows PowerShell:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\run-local.ps1
```

Script kiểm tra Docker, tự chạy `setup.ps1` khi thiếu file môi trường, dựng app/MySQL và hỏi trước khi seed. Seed sẽ xóa các bảng nghiệp vụ hiện tại trong volume cục bộ. `setup.ps1` chỉ chạy một lần và tự sinh thông tin đăng nhập cục bộ trong `.env` và `.mysql-root.env`; không đưa hai file đó lên Git. Mở <http://localhost:8000> sau khi app và MySQL healthy. Tài liệu OpenAPI ở <http://localhost:8000/openapi.yaml>.

Nếu một dự án khác đang dùng cổng 8000 hoặc 3306, có thể chạy GĐ6 song song trên cổng khác và volume riêng:

```powershell
$env:COMPOSE_PROJECT_NAME = 'dt05-gd6-test'
$env:APP_FORWARD_PORT = '8001'
$env:DB_FORWARD_PORT = '3307'
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\run-local.ps1
```

Khi đó mở <http://localhost:8001>. Tên Compose project riêng giữ dữ liệu MySQL của stack hiện có tách biệt.

## Tài khoản dữ liệu mẫu

Seeder dùng cùng mật khẩu demo `MatKhau@123`:

| Vai trò | Email | Ghi chú |
|---|---|---|
| Admin | `admin@dt05.vn` | Duyệt shop, quản lý danh mục/mã giảm giá/tài khoản |
| Seller | `nguoidung0013@dt05.vn` | Gian hàng đã duyệt, không tạm khóa |
| Buyer | `nguoidung1500@dt05.vn` | Tài khoản người mua thường |

Có thể tự đăng ký thêm tài khoản buyer ở trang chủ. Admin không thể đăng ký qua web.

## Luồng thử nhanh

1. Đăng nhập buyer, tìm sản phẩm, thêm biến thể vào giỏ, nhập thông tin nhận hàng rồi đặt đơn. Chọn thanh toán thành công hoặc thất bại.
2. Chọn thanh toán thất bại để xác nhận đơn bị hủy, tồn kho và lượt mã được hoàn. Gọi lại endpoint thanh toán phải trả cùng kết quả cũ.
3. Với thanh toán thành công, đăng nhập seller rồi bấm **Bàn giao vận chuyển** trong mục **Đơn của gian hàng**.
4. Đăng nhập buyer, gọi `PATCH /orders/sub-orders/{id}/received` với body `{}` rồi `POST /order-items/{id}/reviews` với `{"rating":5,"comment":"Đã nhận hàng"}`.
5. Dùng buyer để hủy đơn con đã thanh toán nhưng chưa bàn giao: `DELETE /orders/sub-orders/{id}`. Hủy trước thanh toán bị chặn theo quyết định nghiệp vụ hiện tại.
6. Đăng nhập seller để xem đơn, điều chỉnh kho và xem doanh thu. CRUD sản phẩm/biến thể và thao tác quản trị có mẫu sẵn trong mục **Thao tác quản trị và CRUD nâng cao** ở cuối trang. Chọn mẫu, thay `{id}` bằng ID từ phản hồi danh sách, đổi SKU mẫu thành SKU chưa dùng, rồi gửi. Admin dùng các mẫu để duyệt/từ chối shop, quản lý danh mục, coupon và khóa/mở tài khoản.

Bảng gọi API dùng cookie phiên đăng nhập hiện tại và tự gửi CSRF token. Với `POST /orders`, phải gửi `expected_prices` theo giá vừa hiển thị trong giỏ; procedure khóa biến thể và từ chối đặt nếu giá đổi.

## Tiện ích Docker

```powershell
docker compose ps
docker compose logs --tail=100 app db
docker compose exec -T app php artisan migrate:status
```

`docker compose down` giữ dữ liệu trong volume. `docker compose down -v` xóa volume CSDL cục bộ.
