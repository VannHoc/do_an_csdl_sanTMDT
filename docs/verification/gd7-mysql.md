# GĐ7 – Kiểm thử ràng buộc và nghiệp vụ trên MySQL

Lê Nguyễn Đức Khánh phụ trách toàn bộ bộ kiểm thử này trên nhánh `dkhanh`.

## Chạy lại trên Windows PowerShell

Cần Docker Desktop chạy Linux containers, Python 3.12 và môi trường dự án đã [thiết lập](../../README.md) với service `app` và thư mục `vendor`. Chạy từ thư mục gốc.

```powershell
python -m venv "$env:TEMP\dt05-tc"
& "$env:TEMP\dt05-tc\Scripts\python.exe" -m pip install testcontainers==4.15.0
& "$env:TEMP\dt05-tc\Scripts\python.exe" scripts/testcontainers_mysql.py
```

[Script](../../scripts/testcontainers_mysql.py) dùng Testcontainers tạo MySQL 8.4.13 mới mỗi lần chạy, múi giờ +07:00 và độ dài từ tối thiểu của FULLTEXT bằng 2. Container PHP dùng lại image của app, chỉ đọc mã nguồn và kết nối qua loopback của MySQL thử nghiệm. Script chạy migration, seed và PHPUnit, sau đó hủy môi trường thử. Không cần xóa volume hoặc nạp lại dữ liệu của web.

## Đầu vào và kết quả mong đợi

| Nhóm | Ca | Đầu vào và tiêu chí đạt |
|---|---:|---|
| UC02 | 8 | Tìm tiếng Việt, kiểm tra từ dừng trong tên và khi tìm riêng, kiểm tra tên và nhánh danh mục, chọn danh mục cha, lọc đồng thời giá và thuộc tính trên cùng biến thể, kiểm tra hàng hết và shop bị ẩn, từ chối bộ lọc sai, chấp nhận nhiều giá trị cùng thuộc tính. |
| UC12 | 7 | Đăng nhập và đăng xuất, chặn khách và người mua, hủy phiên tài khoản khóa, giới hạn theo shop, đối soát toàn sàn qua nhiều trang, kiểm tra ngày sai và kỳ rỗng, tính đúng ngày hoàn thành và giá chốt. |
| UNIQUE, FK, CHECK | 5 | Email trùng trả 1062, mã người dùng không tồn tại trả 1452, giá âm, tồn âm và khóa tài khoản thiếu lý do trả 3819. Kiểm tra đúng tên ràng buộc. |
| Giỏ hàng và đánh giá | 3 | Chặn số lượng 1.000, người bán thêm hàng của mình (BR11) và đánh giá khi đơn đang giao (BR09). |
| Đặt hàng | 2 | Đặt 2 khi kho còn 1 hoặc dùng mã hết hạn đều bị từ chối. Không tạo đơn, không trừ kho hoặc lượt mã. |
| Tách và hủy đơn | 1 | Mua từ hai shop sinh hai đơn con, giá và lượng đúng, giỏ rỗng. Hủy từng đơn có nhật ký đúng tác nhân, hủy lặp bị từ chối và không hoàn kho hai lần. |
| Rollback | 1 | Trigger thử gây lỗi khi xóa giỏ sau bước trừ kho. Không còn đơn của người mua, hai dòng giỏ và tồn kho của cả hai shop giữ nguyên. |

Mã kiểm thử gồm [15 ca UC02 và UC12](../../tests/Feature/CatalogRevenueTest.php) và [12 ca MySQL](../../tests/MySQL/BusinessRulesTest.php). Không tính hai ca mẫu Laravel. PHPUnit trả mã lỗi nếu có ca bỏ qua. Các ca gọi procedure có COMMIT riêng nên chỉ chạy trên CSDL dùng một lần.

Phạm vi này không bao gồm đo hiệu năng bằng EXPLAIN ANALYZE hoặc kiểm thử đồng thời bằng k6.

## Kiểm tra hồi quy UC02

Trước khi sửa, tìm “Sổ tay bìa da Mộc An ST0017” trả về danh sách rỗng vì InnoDB không lập chỉ mục cho từ dừng “An”. Ca hàng hết kho lấy dòng đầu tiên không có ORDER BY nên có thể chọn sản phẩm khác. Sau khi sắp xếp theo mã biến thể, ca này kiểm tra đúng số tồn trên biến thể tìm được. Ca mới kiểm tra riêng ST0017, từ “An” đứng một mình, từ khóa không khớp “An AT0011” và chuỗi toàn dấu câu.

Hai lượt chạy sau khi sửa tìm kiếm trên hai MySQL 8.4.13 mới đều đạt 27/27 ca, mỗi lượt 183 phép kiểm tra. Giữa hai lượt, truy vấn đối chiếu bộ lọc màu trong kiểm thử được bổ sung điều kiện nối theo mã sản phẩm.

## Kết quả ban đầu ngày 16/12/2026 trước khi thêm ca hồi quy

MySQL 8.4.13, múi giờ +07:00, Testcontainers Python 4.15.0. Đạt 26/26 ca, không bỏ qua ca nào. Thời gian PHPUnit dưới đây chưa gồm khởi động, migration và seed.

```text
PHPUnit 12.5.47 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.3.37
Configuration: /var/www/html/phpunit.xml

Time: 00:04.233, Memory: 46.50 MB

Business Rules (Tests\MySQL\BusinessRules)
 ✔ Constraints with duplicate email
 ✔ Constraints with unknown user
 ✔ Constraints with negative price
 ✔ Constraints with negative stock
 ✔ Constraints with lock without reason
 ✔ Cart quantity limit
 ✔ Seller cannot buy own variant
 ✔ Unreceived item cannot be reviewed
 ✔ Insufficient stock preserves cart
 ✔ Expired coupon is rejected
 ✔ Split by shop and restore stock only once
 ✔ Failure after stock update rolls back whole order

Catalog Revenue (Tests\Feature\CatalogRevenue)
 ✔ Vietnamese fulltext and distinct products
 ✔ Seeded products belong to the right catalogue branch
 ✔ Parent category includes descendants
 ✔ Filters apply to same variant and prices are inclusive
 ✔ Out of stock visible and unavailable shops excluded
 ✔ Bad filters rejected
 ✔ Two values of one attribute are alternatives
 ✔ Report login and logout
 ✔ Guest and buyer cannot read reports
 ✔ Locked account loses session
 ✔ Shop is scoped and reconciles to view
 ✔ Admin all shops and pagination past 200
 ✔ Date validation and empty period
 ✔ One day uses completion date and locked in price

OK (26 tests, 171 assertions)
```
