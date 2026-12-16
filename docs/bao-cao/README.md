# Xây dựng cơ sở dữ liệu cho sàn thương mại điện tử nhiều người bán

**Trường Đại học Công nghệ GTVT**  
Học phần Cơ sở dữ liệu, đề tài DT05, lớp 75DCHT24  
Giảng viên hướng dẫn **Đặng Thị Kim Anh**  
Nhóm thực hiện gồm Phạm Văn Học, Lê Nguyễn Đức Khánh, Đinh Văn Dương, Lưu Tuấn Tú và Đỗ Hồng Phúc.

Hà Nội, 2026

# LỜI MỞ ĐẦU

Khi mua hàng trên sàn thương mại điện tử, người mua có thể thanh toán một lần cho nhiều gian hàng. Mỗi người bán lại chuẩn bị và bàn giao phần hàng của mình vào những thời điểm khác nhau. Một đơn có thể vừa có hàng đã nhận, vừa có hàng bị hủy. Tình huống này đặt ra câu hỏi cho nhóm khi thiết kế cơ sở dữ liệu. Hệ thống cần ghi nhận giao dịch ở cấp nào để tính đúng tồn kho, tiền thanh toán và doanh thu của từng gian hàng?

Từ câu hỏi đó, nhóm chúng em chọn đề tài “Xây dựng cơ sở dữ liệu cho sàn thương mại điện tử nhiều người bán”. Nhóm bắt đầu bằng việc xác định quyền của người mua, người bán và quản trị viên, sau đó phân tích các sự kiện làm thay đổi dữ liệu. Mỗi sự kiện được đối chiếu với các khóa, ràng buộc và giao dịch cần thiết trong MySQL.

Báo cáo sử dụng tình huống mua áo và sách từ hai gian hàng để giải thích cách tách đơn, xử lý ưu đãi và đối soát tiền hàng. Từ tình huống này, người đọc có thể lần theo các quan hệ trên sơ đồ thực thể, xem cách dữ liệu được lưu và kiểm tra kết quả bằng câu lệnh SQL.

Chúng em xin chân thành cảm ơn cô Đặng Thị Kim Anh đã hướng dẫn nhóm trong quá trình thực hiện bài tập lớn. Nhóm mong nhận được góp ý của cô về các lựa chọn thiết kế, đặc biệt là cách bảo toàn dữ liệu khi nhiều giao dịch cùng tác động đến một biến thể sản phẩm.

# CHƯƠNG 1. TỔNG QUAN ĐỀ TÀI

## 1.1. Bài toán một lần đặt, nhiều người bán

Một khách hàng đặt hai chiếc áo của gian hàng A và một cuốn sách của gian hàng B trong cùng một lần thanh toán. A đã bàn giao áo cho đơn vị vận chuyển, còn B vẫn đang chuẩn bị sách. Lúc này, khách chỉ có thể hủy đơn con của B vì sách chưa được bàn giao. Nếu khách hủy, hệ thống cộng lại một cuốn sách vào kho của B. Đơn con của A vẫn tiếp tục được giao.

DT05 giải quyết bài toán này bằng ba cấp dữ liệu. Đơn tổng lưu người mua, nơi nhận và khoản giảm giá của sàn. Mỗi đơn con thuộc một gian hàng và có vòng đời riêng. Từng dòng hàng ghi biến thể, số lượng và đơn giá đã chốt. Mô hình này cũng xác định đơn vị nhỏ nhất được đánh giá sau khi nhận hàng.

## 1.2. Mục tiêu và tiêu chí đối chiếu

| Mục tiêu | Dấu hiệu có thể kiểm tra |
|---|---|
| Đặt hàng nhất quán | Mỗi gian hàng có đúng một đơn con trong lần đặt. Lỗi giữa giao dịch phải trả giỏ, kho và lượt mã về trạng thái trước đó. |
| Tìm đúng hàng | Màu, kích cỡ và giá phải khớp trên cùng một biến thể. Hàng hết kho vẫn tra cứu được. |
| Bảo toàn lịch sử | Đổi giá niêm yết sau khi đặt không làm đổi tiền hàng đã chốt. Mỗi lần đổi trạng thái có thể truy lại. |
| Đối soát theo quyền | Người bán xem phần của mình. Quản trị viên xem từng gian hàng hoặc toàn sàn theo ngày hoàn thành. |

## 1.3. Phạm vi và giới hạn

Hệ thống dùng đồng Việt Nam nguyên, phí vận chuyển bằng 0 và thanh toán giả lập thành công hoặc thất bại cho toàn lần đặt. Phạm vi loại trừ thanh toán thật, thuế, giỏ khách, xác minh email, tự hủy do quá hạn, giao thất bại và đổi trả. Dữ liệu mẫu do chương trình sinh.

Căn cứ. [Đặc tả, mục 1–3](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/requirements.md), [Kế hoạch và mốc nghiệm thu](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/plan.md)

# CHƯƠNG 2. PHÂN TÍCH YÊU CẦU NGHIỆP VỤ

## 2.1. Tác nhân và quyền sở hữu

Khách có thể tìm hàng trước khi đăng nhập. Một tài khoản thông thường có thể vừa mua vừa bán, nhưng chỉ sở hữu tối đa một gian hàng. Hệ thống nhận diện chủ gian hàng qua shops.owner_id. Quản trị viên dùng tài khoản được cấp sẵn. Mỗi thao tác riêng tư phải kiểm tra cả phiên đăng nhập và quyền trên bản ghi đích.

## 2.2. Các ca sử dụng của người mua

| Ca sử dụng | Luồng chính và dữ liệu | Điều kiện hoặc ngoại lệ |
|---|---|---|
| UC01. Tài khoản | Đăng ký hoặc xác thực bằng email và mật khẩu. Tạo phiên cho người dùng hợp lệ. | Chuẩn hóa email, chặn trùng. Tài khoản khóa mất quyền ở yêu cầu kế tiếp. |
| UC02. Tra cứu | Tìm tên, chọn nhánh danh mục, giá, thuộc tính, sắp xếp và phân trang. | Ẩn sản phẩm ngừng bán và shop không đủ điều kiện. Hết kho vẫn được xem. |
| UC03. Giỏ hàng | Thêm, đổi số lượng hoặc xóa dòng theo cặp người dùng và biến thể. | Yêu cầu đăng nhập. Chặn hàng của chính chủ và số lượng ngoài 1–999. |
| UC04. Đặt hàng | Nhập nơi nhận, chọn tối đa một mã, kiểm tra giỏ và tạo đơn theo shop. | Thiếu kho hoặc mã hết lượt thì hủy giao dịch. Giá thay đổi cần yêu cầu tải lại giỏ. |
| UC05. Thanh toán | Ghi kết quả giả lập cho đơn tổng. Thành công chuyển các phần đủ điều kiện sang chờ xử lý. | Thất bại phải hủy và hoàn kho. Không trừ kho hoặc lượt mã lần thứ hai. |
| UC06. Hủy đơn con | Người mua hủy trọn phần của một shop. Hoàn số lượng các dòng liên quan. | Từ chối khi đã bàn giao hoặc sai chủ. Đơn con khác giữ nguyên. |
| UC07. Đánh giá | Người mua chấm 1–5 sao cho từng dòng đã nhận. Bình luận tối đa 500 ký tự. | Mỗi dòng tối đa một đánh giá. Đặc tả không cho sửa hoặc xóa. |

Ví dụ, áo đen cỡ S và áo trắng cỡ M cùng thuộc một sản phẩm. Tìm “đen, cỡ M” phải loại cả hai. Nếu chọn “đen hoặc trắng, cỡ M”, chỉ biến thể trắng cỡ M đáp ứng. Phép kiểm tra diễn ra trước khi gom kết quả theo sản phẩm.

Căn cứ. [Đặc tả UC01–UC07 và Q01–Q13](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/requirements.md)

## 2.3. Ca sử dụng của người bán và quản trị viên

| Ca sử dụng | Thao tác và kết quả | Giới hạn quyền |
|---|---|---|
| UC08. Mở gian hàng | Nộp hồ sơ gồm tên, mô tả, địa chỉ và điện thoại. Có thể sửa hồ sơ bị từ chối để gửi lại. | Một chủ có tối đa một shop. Phải được duyệt trước khi đăng hàng. |
| UC09. Quản lý hàng | Khai báo sản phẩm, biến thể, SKU, giá và thuộc tính. Ngừng bán khi cần. | Chỉ chủ shop hợp lệ. Không đổi phân loại của biến thể đã có đơn. |
| UC10. Cập nhật kho | Khóa dòng biến thể và đọc lại số tồn trước khi ghi thay đổi. | Không ghi đè biến động đặt hoặc hủy. Số tồn không âm. |
| UC11. Xử lý đơn | Người bán bàn giao phần của mình. Người mua xác nhận nhận hàng. | Không bỏ bước, chuyển ngược hoặc xác nhận thay bên kia. |
| UC12. Doanh thu | Chọn kỳ, xem tổng và từng đơn con đã nhận theo ngày hoàn thành. | Chủ shop chỉ xem shop của mình. Quản trị được chọn toàn sàn. |
| UC13. Duyệt shop | Quản trị duyệt, từ chối hoặc tạm khóa gian hàng. | Tạm khóa ngăn bán mới. Đơn cũ tiếp tục xử lý. |
| UC14. Danh mục | Quản trị tạo, đổi tên, chuyển nhánh hoặc xóa danh mục đủ điều kiện. | Không vòng lặp, tối đa bốn cấp. Không xóa nút còn con hoặc sản phẩm. |
| UC15. Khuyến mãi | Quản trị đặt mức giảm, ngưỡng tiền hàng, thời hạn và giới hạn lượt. | Mã áp dụng toàn sàn. Người bán không tự phát hành mã. |
| UC16. Khóa tài khoản | Quản trị ghi lý do khóa hoặc mở lại tài khoản. Gian hàng của chủ bị khóa tạm ẩn. | Không tự khóa hoặc khóa quản trị khác. Đơn cũ vẫn tồn tại. |

## 2.4. Phân biệt quyền truy cập và trạng thái dữ liệu

Một mã gian hàng hợp lệ chỉ xác định đối tượng cần đọc. Khi người bán đổi tham số shop sang gian hàng khác, ứng dụng phải từ chối trước khi tính tổng. Tương tự, một dòng đã nhận chỉ đủ điều kiện về trạng thái để đánh giá. Ứng dụng còn phải lần theo đơn con và đơn tổng để xác minh người đánh giá chính là người mua.

Căn cứ. [Đặc tả UC08–UC16](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/requirements.md)

## 2.5. Vòng đời đơn con

| Trạng thái trước | Sự kiện | Kết quả và tác động |
|---|---|---|
| Giỏ hợp lệ | Người mua đặt hàng | cho_thanh_toan. Trừ kho, ghi giá, dùng lượt mã nếu có và xóa giỏ. |
| cho_thanh_toan | Thanh toán thành công | cho_xu_ly. Giữ nguyên số tồn sau đặt. |
| cho_thanh_toan | Hủy hoặc thanh toán thất bại | da_huy. Hoàn kho phần bị hủy. |
| cho_xu_ly | Người mua hủy | da_huy. Hoàn kho và ghi thời điểm hoàn tiền giả lập nếu đã trả. |
| cho_xu_ly | Người bán bàn giao | dang_giao. Từ đây không được hủy. |
| dang_giao | Người mua xác nhận | da_nhan. Ghi completed_at, mở đánh giá và ghi nhận doanh thu. |

## 2.6. Từ quy tắc nghiệp vụ đến cách kiểm tra

| Quy tắc | Điều kiện phải bảo toàn |
|---|---|
| BR01, BR02 | Email duy nhất. Chỉ gian hàng đã duyệt, không bị tạm khóa và có chủ đang hoạt động mới bán được. |
| BR03, BR04 | Mỗi sản phẩm có ít nhất một biến thể. SKU duy nhất trong shop, giá dương, tồn không âm. |
| BR05, BR06 | Kiểm tra lượng mua trên số tồn đã khóa. Tách các dòng của cùng gian hàng vào một đơn con. |
| BR07, BR08 | Giữ đơn giá lúc đặt. Chỉ hủy trước bàn giao và hoàn kho đúng một lần. |
| BR09, BR10 | Đánh giá theo dòng đã nhận. Mã giảm giá phải còn hiệu lực, còn lượt và đủ giá trị tối thiểu. |
| BR11, BR12 | Người bán không mua hàng của mình. Hai biến thể cùng sản phẩm không trùng tổ hợp phân loại. |

Nếu hai khách cùng mua sản phẩm cuối cùng, cả hai có thể nhìn thấy tồn bằng một trước khi đặt. Kiểm tra ở màn hình giỏ chỉ có giá trị tham khảo. Giao dịch thứ hai phải đợi khóa, đọc số tồn mới và từ chối nếu giao dịch thứ nhất đã mua hết.

Căn cứ. [BR01–BR12 và bảng chuyển trạng thái](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/requirements.md)

# CHƯƠNG 3. THIẾT KẾ THỰC THỂ VÀ MỐI QUAN HỆ

## 3.1. Sơ đồ ERD chính thức

![Hình 3.1. ERD DT05 gồm 15 bảng nghiệp vụ. Nguồn nhóm DT05, nhánh main, bản ab5b09b.](../erd/dt05.png)

Từ orders, lần theo buyer_id để xác định người mua và theo sub_orders để tách phần của từng gian hàng. Mỗi order_items nối một đơn con với một biến thể. Đường liên kết này cho biết ai mua, mua của ai và biến thể nào được giao.

Bản gốc. [Ảnh ERD độ phân giải đầy đủ](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/erd/dt05.png), [Lược đồ DBML](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/erd/dt05.dbml)

## 3.2. Bội số và ý nghĩa của các liên kết

| Liên kết | Bội số | Ý nghĩa |
|---|---|---|
| users đến shops | 1 với 0..1 | Người mua có thể chưa mở shop. Mỗi shop phải có một chủ duy nhất. |
| orders đến payments | 1 với 0..1 | Đơn vừa tạo có thể chưa trả tiền. Mỗi đơn có tối đa một kết quả thanh toán. |
| order_items đến reviews | 1 với 0..1 | Nhận hàng cho phép đánh giá, nhưng người mua có thể bỏ qua. |
| shops đến products đến product_variants | 1 với nhiều | Shop quản lý sản phẩm. Giá và số tồn phụ thuộc vào từng biến thể bán được. |
| orders đến sub_orders đến order_items | 1 với nhiều | Một đơn con gom các dòng thuộc cùng một gian hàng trong lần đặt. |
| users với product_variants | Nhiều với nhiều | cart_items lưu số lượng riêng của từng người đối với từng biến thể. |
| product_variants với product_attributes | Nhiều với nhiều | variant_attribute_values ghi một giá trị tại mỗi cặp biến thể và thuộc tính. |
| categories đến categories | Đệ quy | Nút gốc có parent_id rỗng. Các nút khác tham chiếu một cha trực tiếp. |

## 3.3. Chọn nơi lưu thuộc tính sản phẩm

Mỗi sản phẩm được khai báo tối đa ba thuộc tính phân loại. Với áo có màu và cỡ, bảng product_attributes lưu hai định nghĩa. Một biến thể đen, cỡ M có hai dòng giá trị cùng trỏ tới mã biến thể đó. Cách lưu thực thể – thuộc tính – giá trị (EAV) cho phép bộ lọc làm việc với nhiều ngành hàng mà không phải thêm cột cho từng loại sản phẩm.

Các thông số chỉ để đọc, chẳng hạn chất liệu và hướng dẫn bảo quản, nằm trong products.specs dưới dạng JSON, tối đa 20 cặp theo đặc tả. Tách hai loại dữ liệu giúp truy vấn màu và cỡ dùng được chỉ mục quan hệ, đồng thời tránh tạo nhiều dòng cho thông tin không cần lọc.

## 3.4. Lịch sử và tính toàn vẹn

Đơn tổng giữ nơi nhận ở thời điểm đặt. Đơn con lưu trạng thái hiện tại, còn sub_order_status_logs giữ chuỗi chuyển trạng thái, tác nhân và thời điểm. Nhờ đó có thể tra cứu trạng thái hiện hành trực tiếp và đo thời gian giữa các bước từ nhật ký.

Căn cứ. [Thuyết minh thiết kế và phương án đã cân nhắc](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/erd/design.md)

# CHƯƠNG 4. LƯỢC ĐỒ QUAN HỆ VÀ CHUẨN HÓA

## 4.1. Chuyển ERD thành 15 quan hệ

Mỗi hàng dưới đây cho biết một bản ghi đại diện cho đối tượng nào và cách định danh. Các cột trong cặp ngoặc tạo thành một khóa ghép. Danh sách thuộc tính đầy đủ, kiểu dữ liệu và tính bắt buộc của từng cột nằm trong từ điển dữ liệu kèm dự án.

| Quan hệ | Khóa chính | Liên kết và thuộc tính phân biệt |
|---|---|---|
| users | id | email duy nhất, name, password_hash, role, locked_at, lock_reason. |
| shops | id | owner_id trỏ tới users và duy nhất. status lưu xét duyệt, is_suspended lưu tạm khóa. |
| categories | id | parent_id tham chiếu chính bảng. Tên duy nhất trong cùng cấp cha. |
| products | id | shop_id, category_id, name, description, specs, discontinued_at. |
| product_attributes | id | product_id và name duy nhất theo cặp. |
| product_variants | id | product_id, shop_id, sku, name, price, stock. Cặp shop_id và sku duy nhất. |
| variant_attribute_values | (variant_id, attribute_id) | product_id kiểm tra cùng sản phẩm. value là giá trị phân loại. |
| cart_items | (user_id, variant_id) | quantity là lượng người mua đang chọn. |
| coupons | id | code duy nhất, type, value, max_discount, mức tối thiểu, lượt, hạn và hiệu lực. |
| orders | id | buyer_id, coupon_id, discount_amount, thông tin nhận và coupon_returned_at. |
| payments | id | order_id duy nhất, result, amount và thời điểm ghi nhận. |
| sub_orders | id | Cặp order_id và shop_id duy nhất. status và các mốc nhận, hủy, hoàn tiền. |
| order_items | id | Cặp sub_order_id và variant_id duy nhất. shop_id, quantity và unit_price. |
| reviews | order_item_id | Khóa chính đồng thời tham chiếu dòng hàng. rating, comment, created_at. |
| sub_order_status_logs | id | sub_order_id, old_status, new_status, changed_by và changed_at. |

Tra cứu. [Từ điển chi tiết 15 bảng](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/data-dictionary.md), [Liên kết giữa các khóa](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/erd/dt05.dbml)

## 4.2. Phụ thuộc hàm và các dạng chuẩn

Xét cách ghi mọi thông tin mua hàng trong một bảng. Một lần đặt có ba dòng sẽ lặp lại địa chỉ nhận ba lần. Nếu sửa địa chỉ ở một dòng, các bản ghi cùng đơn mâu thuẫn. Nếu xóa dòng cuối, thông tin về lần đặt và khoản thanh toán cũng có thể mất. Các phụ thuộc hàm cho biết dữ liệu nào nên đi cùng nhau.

| Phụ thuộc tiêu biểu | Hệ quả của việc phân rã |
|---|---|
| order_id → buyer_id, nơi nhận | Thông tin chung của lần đặt được ghi một lần trong orders. |
| (order_id, shop_id) → status | Trạng thái thuộc phần hàng của từng shop. Hai shop cùng đơn có thể ở hai bước khác nhau. |
| (user_id, variant_id) → quantity | Chỉ biết người dùng hoặc chỉ biết biến thể đều chưa xác định được lượng trong giỏ. |
| (sub_order_id, variant_id) → unit_price, quantity | Một biến thể có thể được mua ở các mức giá khác nhau giữa nhiều lần đặt. |
| order_item_id → rating, comment | Mỗi đánh giá thuộc một dòng hàng. Người mua được xác định qua đường dẫn tới đơn tổng. |

### Dạng chuẩn thứ nhất (1NF)

Từng dòng giỏ hoặc đơn hàng chỉ tham chiếu một biến thể. Không lưu danh sách SKU phân cách bằng dấu phẩy trong orders. Trong phạm vi quan hệ, specs được xử lý như một giá trị tài liệu JSON. Thuộc tính cần so sánh độc lập đã được tách thành các giá trị riêng.

### Dạng chuẩn thứ hai (2NF)

Trong cart_items, số lượng phụ thuộc toàn bộ khóa ghép. Tên người dùng chỉ phụ thuộc user_id nên nằm ở users. Giá hiện tại chỉ phụ thuộc variant_id nên nằm ở product_variants. Cách phân rã này tránh lưu lặp giá và tên cho mỗi giỏ hàng.

### Dạng chuẩn thứ ba (3NF)

Với mỗi phụ thuộc không tầm thường X → A, X phải là siêu khóa hoặc A thuộc ít nhất một khóa ứng viên. Ví dụ, từ đơn hàng suy ra người mua rồi suy ra email. Giữ email trong users loại bỏ phụ thuộc bắc cầu này ở orders. Địa chỉ nhận lại là dữ liệu của chính lần đặt, có thể khác nhau giữa hai đơn của cùng người.

Căn cứ. [Phân tích chuẩn hóa và dữ liệu lặp](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/erd/design.md)

## 4.3. Các ngoại lệ trong lược đồ vật lý

Mô hình logic hướng đến 3NF. Khi chuyển sang MySQL, nhóm giữ một số cột có thể suy ra để dùng khóa ngoại ghép. Vì vậy cần xét từng phụ thuộc trước khi kết luận về dạng chuẩn của toàn bộ lược đồ vật lý.

| Cột được giữ lại | Lợi ích và cách kiểm soát |
|---|---|
| product_variants.shop_id | product_id đã xác định shop. Cột lặp cho phép đặt UNIQUE theo shop và SKU. Khóa ngoại ghép buộc shop trùng với chủ sở hữu sản phẩm. |
| order_items.shop_id | sub_order_id và variant_id đều xác định shop. Hai khóa ngoại ghép dùng chung shop_id để cấm ghép dòng hàng của B vào đơn con của A. |
| variant_attribute_values.product_id | Mỗi thành phần khóa ghép đều xác định sản phẩm. Giữ product_id tạo phụ thuộc bộ phận nhưng ngăn gán thuộc tính của sản phẩm khác. |

Ví dụ, đơn con 71 thuộc shop A và biến thể 92 thuộc shop B. Nếu dòng hàng ghi shop A thì cặp biến thể và shop không tồn tại. Nếu ghi shop B thì cặp đơn con và shop không tồn tại. Không có giá trị shop_id nào thỏa cả hai khóa ngoại. Hai khóa ngoại đơn lẻ chỉ kiểm tra sự tồn tại của từng mã nên không phát hiện được tình huống này.

## 4.4. Bộ đếm và giá trị lịch sử

coupons.used_count là bộ đếm lưu sẵn. Thủ tục đặt hàng khóa mã và tăng lượt trong cùng giao dịch. Khi tất cả đơn con bị hủy đúng điều kiện, thủ tục hoàn lượt một lần và ghi coupon_returned_at. Khi đối chiếu lại, chỉ đếm các đơn đã dùng mã và chưa được hoàn lượt.

Ngược lại, unit_price và discount_amount ghi sự kiện tại thời điểm mua. Nếu áo tăng từ 120.000 lên 150.000 đồng, dòng cũ mua hai chiếc vẫn có giá trị 240.000 đồng. Tính lại từ bảng biến thể sẽ làm doanh thu lịch sử tăng sai 60.000 đồng.

## 4.5. Kết luận chuẩn hóa

Các bảng trung gian tách được nhóm lặp và các thuộc tính không phụ thuộc đầy đủ vào khóa nghiệp vụ. Các cột lặp nêu trên là ngoại lệ có kiểm soát. Đặc biệt, product_id trong bảng giá trị thuộc tính khiến bảng vật lý này không đạt 2NF nghiêm ngặt, do đó cũng không đạt 3NF. Báo cáo giữ nguyên thiết kế đã duyệt và chỉ rõ đánh đổi này.

Căn cứ. [Thiết kế vật lý](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/erd/design.md), [Migration danh mục sản phẩm](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/database/migrations/2026_12_15_000002_create_catalog_tables.php)

# CHƯƠNG 5. CÀI ĐẶT CƠ SỞ DỮ LIỆU

## 5.1. Môi trường và thứ tự khởi tạo

Docker Compose chạy MySQL 8.4.13 và ứng dụng PHP 8.3 trên hai dịch vụ riêng. InnoDB cung cấp giao dịch và khóa dòng. Bộ ký tự utf8mb4 lưu dữ liệu tiếng Việt. Quy tắc so sánh utf8mb4_0900_ai_ci bỏ qua khác biệt hoa thường và dấu trong phép so sánh thông thường. Múi giờ máy chủ là +07:00. Độ dài từ tối thiểu của chỉ mục toàn văn được đặt bằng 2 để nhận các từ như “áo”.

Dịch vụ app đợi MySQL chấp nhận kết nối rồi mới chạy tập lệnh khởi động. Tập lệnh cài phụ thuộc PHP, tạo khóa ứng dụng khi cần, chạy migration và mở máy chủ Laravel ở cổng 8000. Nạp dữ liệu mẫu là bước riêng. Trên môi trường mới, các lệnh dưới đây cho phép kiểm tra trạng thái trước khi nạp.

```powershell
.\scripts\setup.ps1
docker compose up -d --build
docker compose exec -T app php artisan migrate:status
```

Chỉ chạy lệnh sau trên cơ sở dữ liệu thử có thể xóa. DatabaseSeeder dọn các bảng nghiệp vụ nếu đã có người dùng, sau đó nạp lại dữ liệu theo thứ tự phụ thuộc.

```powershell
docker compose exec -T app php artisan db:seed
```

## 5.2. Tổ chức migration

| Nhóm tạo lập | Đối tượng và lý do sắp xếp |
|---|---|
| Nền tảng | Tạo users trước vì chủ gian hàng, người mua và tác nhân nhật ký đều tham chiếu người dùng. |
| 000001–000002 | Tạo shops và categories, sau đó products, thuộc tính, biến thể và giá trị phân loại. |
| 000003–000004 | Tạo giỏ và mã trước đơn tổng. Đơn con, thanh toán và dòng hàng phụ thuộc vào cấp cha tương ứng. |
| 000005–000006 | Tạo đánh giá, nhật ký và cuối cùng cài view, hàm, trigger, thủ tục sau khi đủ các bảng nguồn. |

Các bảng phiên, bộ nhớ đệm, hàng đợi và đặt lại mật khẩu của Laravel thuộc hạ tầng. Việc MySQL hiển thị thêm các bảng này không thay đổi số 15 bảng nghiệp vụ trong ERD.

Căn cứ. [Docker Compose](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docker-compose.yml), [Khởi động ứng dụng](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docker/entrypoint.sh), [Nạp dữ liệu](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/database/seeders/DatabaseSeeder.php)

## 5.3. Ràng buộc ở tầng MySQL

Khóa chính định danh từng dòng. UNIQUE giữ các khóa nghiệp vụ như email, mã giảm giá và cặp gian hàng với SKU. CHECK kiểm tra điều kiện trong cùng bản ghi. Khi quy tắc cần đọc bản ghi khác, hệ thống dùng khóa ngoại, trigger hoặc giao dịch tương ứng.

| Trường hợp | Cách cài đặt và tác dụng |
|---|---|
| Tên danh mục gốc | parent_id của nút gốc bằng NULL. Cột sinh parent_id_key dùng IFNULL(parent_id, 0) để UNIQUE với name chặn trùng tên ngay cả ở gốc. |
| Giá, tồn và lượng | Giá và đơn giá phải lớn hơn 0. Kho được bằng 0. Số lượng trong giỏ và dòng hàng phải nằm trong khoảng 1–999. |
| Ngày nhận và hủy | completed_at có giá trị khi và chỉ khi đã nhận. cancelled_at tương ứng với đã hủy. Mốc hoàn tiền chỉ được ghi cho phần đã hủy. |
| Giới hạn một dòng | Khóa chính của reviews đồng thời là khóa ngoại tới order_items. Hai lần đánh giá cùng dòng sẽ trùng khóa. |

Trong 20 khóa ngoại nghiệp vụ, 15 dùng RESTRICT khi xóa để bảo vệ bản ghi còn tham chiếu. Bốn quan hệ dùng CASCADE cho thuộc tính theo sản phẩm, giá trị theo biến thể và hai liên kết của giỏ hàng. Một liên kết dùng SET NULL cho người thực hiện trong nhật ký. Cả 20 đều hạn chế cập nhật khóa được tham chiếu.

## 5.4. Dữ liệu mẫu và phép kiểm tra chéo

Ba seeder lần lượt tạo tài khoản và shop, danh mục và hàng hóa, sau cùng là giao dịch. Đếm trực tiếp bằng COUNT(*) trên MySQL cục bộ cho kết quả sau.

| Bảng | Mốc GĐ3 | Đếm thực tế |
|---|---|---|
| orders | 15.000 | 15.000 |
| sub_orders | 35.000 | 35.000 |
| order_items | 105.000 | 105.000 |
| sub_order_status_logs | 104.750 | 104.750 |

Trung bình có ba dòng hàng trên một đơn con. Kiểm tra các dòng có shop_id khác shop của đơn con hoặc biến thể cho kết quả 0. Hai phép kiểm tra này xác nhận quy mô và một điều kiện toàn vẹn cụ thể. Các tình huống tranh chấp kho cần kịch bản đồng thời riêng.

Căn cứ. [Từ điển dữ liệu](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/data-dictionary.md), [Mốc GĐ3](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/README.md), [Seeder giao dịch](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/database/seeders/OrderTransactionSeeder.php)

# CHƯƠNG 6. LẬP TRÌNH VÀ KHAI THÁC CƠ SỞ DỮ LIỆU

## 6.1. Tổ chức đối tượng SQL

Migration 000006 đọc các tệp trong database/programmability, tách câu lệnh theo dấu kết thúc rồi gửi SQL qua DB::unprepared(). DELIMITER là chỉ dẫn tách lệnh khi đọc tệp. Việc loại chỉ dẫn này trước khi gửi tới máy chủ cho phép giữ nguyên dấu chấm phẩy trong thân thủ tục.

| Khung nhìn | Phạm vi và cách sử dụng |
|---|---|
| v_public_users_safe | Lọc tài khoản đã khóa, chỉ hiện một phần email và bỏ mật khẩu băm, lý do khóa. Quyền đọc bảng gốc vẫn cần được quản lý riêng. |
| v_sellable_products | Nối sản phẩm, biến thể, danh mục, shop và chủ shop. Mỗi hàng đại diện một biến thể. Cờ is_in_stock tách khả năng hiển thị khỏi khả năng mua. |
| v_shop_revenue_summary | Bắt đầu từ shops và nối trái đơn đã nhận cùng dòng hàng. Shop chưa phát sinh doanh thu vẫn có dòng với tổng tiền bằng 0. |

## 6.2. Hai hàm phục vụ tính toán

fn_calc_coupon_discount nhận mã định danh phiếu và tổng tiền hàng. Hàm kiểm tra hiệu lực, ngưỡng mua và lượt. Với mã phần trăm, hàm lấy phần nguyên của tiền giảm, áp dụng trần và giới hạn kết quả trong tổng tiền hàng. Trả về 0 khi không đủ điều kiện. Việc giữ lượt thuộc giao dịch đặt hàng.

fn_order_aggregate_status đọc trạng thái các đơn con. Nếu tất cả đã nhận, kết quả là hoan_tat. Khi có cả phần đã nhận và đã hủy, không còn phần đang xử lý, hàm trả hoan_tat_mot_phan. Nếu còn đơn chờ thanh toán, trạng thái này được ưu tiên trước đang giao. Cách tính khi đọc tránh ghi thêm một trạng thái tổng dễ lệch khỏi các phần bên dưới.

### Ví dụ tính tiền

Khách mua hai áo giá 120.000 đồng và một sách giá 90.000 đồng. Tổng hàng là 330.000 đồng. Mã giảm 10% có trần 25.000 đồng cho mức giảm thực tế 25.000 đồng. Khách trả 305.000 đồng. Nếu cả hai shop giao thành công, doanh thu lần lượt là 240.000 và 90.000 đồng vì sàn chịu phần khuyến mãi.

Mã nguồn. [Khung nhìn](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/database/programmability/views.sql), [Hàm](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/database/programmability/functions.sql), [Migration SQL](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/database/migrations/2026_12_15_000006_create_programmability_objects.php)

## 6.3. Trigger và phạm vi kiểm soát

| Tên và thời điểm | Hành vi khi ghi dữ liệu |
|---|---|
| trg_cart_items_bi_br11 trước INSERT | Đọc quan hệ biến thể, sản phẩm, shop và chủ shop. Từ chối biến thể không tồn tại, hàng tự bán hoặc hàng không đủ điều kiện. |
| trg_reviews_bi_br09 trước INSERT | Đối chiếu đơn con của dòng hàng. Phát lỗi nếu chưa ở trạng thái da_nhan. Khóa chính chặn lần đánh giá thứ hai. |
| trg_sub_orders_au_audit sau UPDATE | Khi trạng thái thay đổi, ghi giá trị cũ, mới, thời gian và tác nhân từ biến phiên @app_user_id. |

Thủ tục tạo đơn ghi nhật ký đầu tiên với trạng thái cũ bằng NULL. Trigger cập nhật chỉ ghi các bước chuyển tiếp. Bộ ba trigger hiện tại chưa tự chặn mọi thao tác sửa, xóa đánh giá hoặc cập nhật giỏ trực tiếp. Quyền sở hữu, quyền sửa và các đường ghi còn lại phải được kiểm soát khi tích hợp ứng dụng.

## 6.4. Thủ tục đặt và hủy đơn

### sp_place_order_from_cart

Thủ tục nhận người mua, mã ưu đãi tùy chọn và thông tin nhận hàng. Sau khi kiểm tra đầu vào, thủ tục mở giao dịch, đọc giỏ và khóa biến thể theo thứ tự mã tăng dần bằng FOR UPDATE. Từng dòng được kiểm tra lại về chủ sở hữu, trạng thái bán, lượng và tồn. Nếu có mã, thủ tục khóa dòng mã trước khi tiêu thụ lượt.

Thủ tục tạo đơn tổng, tách các shop, ghi nhật ký đầu tiên, sao chép đơn giá sang dòng hàng rồi trừ tồn và xóa giỏ. Khi thành công, tham số đầu ra trả mã đơn. Khi có ngoại lệ SQL, bộ xử lý thực hiện ROLLBACK và RESIGNAL để bên gọi nhận lỗi. Vì đầu vào chưa có giá khách đã nhìn thấy, yêu cầu cảnh báo khi giá thay đổi ở Q04 cần được xử lý thêm khi tích hợp.

### sp_cancel_sub_order

Thủ tục khóa phần đơn cần hủy, xác minh người mua và chỉ nhận hai trạng thái chờ thanh toán hoặc chờ xử lý. Sau khi hoàn kho, thủ tục ghi mốc hủy và hoàn tiền giả lập nếu đủ điều kiện. Chỉ khi mọi phần đều hủy mới xét hoàn lượt mã. Lần hủy thứ hai bị chặn bởi trạng thái hiện tại.

Mã nguồn. [Ba trigger](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/database/programmability/triggers.sql), [Ba thủ tục](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/database/programmability/procedures.sql)

## 6.5. Hệ thống 22 truy vấn nghiệp vụ

Các mã Q trong bảng này đánh số câu lệnh ở database/queries.sql. Các quyết định nghiệp vụ Q01–Q13 trong đặc tả dùng một hệ đánh số riêng.

| Câu SQL | Kỹ thuật | Câu hỏi được giải quyết |
|---|---|---|
| Q01–Q04 | JOIN, FULLTEXT, JSON_TABLE | Tìm theo tên, khớp nhiều thuộc tính, đọc thông số JSON và kiểm tra giỏ trước đặt. |
| Q05–Q07 | Nối ngoài | Giữ shop chưa có doanh thu, nhận diện mã chưa dùng và biến thể chưa có giao dịch hoàn thành. |
| Q08–Q10 | GROUP BY, HAVING | Lọc shop theo doanh thu và số đơn, tìm sản phẩm được đánh giá cao, thống kê người mua hủy nhiều. |
| Q11–Q13 | Truy vấn con tương quan | So giá với danh mục, tìm đơn còn thiếu đánh giá và so giá trị dòng đã nhận với trung bình của shop. |
| Q14–Q16 | Biểu thức bảng chung (CTE) | Duyệt cây, tìm hàng trong cả nhánh con và tổng hợp doanh thu theo tháng. |
| Q17–Q19 | Hàm cửa sổ | Xếp hạng theo doanh thu, tính tổng lũy kế và đo khoảng cách giữa hai lần đổi trạng thái. |
| Q20–Q22 | NOT EXISTS và phép chia quan hệ | Phát hiện shop hết hàng, bất thường hoàn tiền hoặc nhật ký và khách đã mua ở mọi danh mục gốc. |

## 6.6. Từ truy vấn mẫu đến UC02

Khi khách chọn danh mục cha, truy vấn đệ quy xuất phát từ nút gốc, nối các nút con và giữ đường dẫn. Ứng dụng lấy những mã có đường dẫn đi qua nút đã chọn. Mỗi tập giá trị cùng thuộc tính dùng phép IN. Giao các tập theo variant_id bảo đảm màu và cỡ cùng thuộc một biến thể.

Bộ tìm kiếm trên dkhanh tách tên thành các từ cần khớp. InnoDB bỏ qua một số từ phổ biến khi lập chỉ mục, trong đó có “An”. Truy vấn dùng FULLTEXT cho các từ được lập chỉ mục và kiểm tra tiền tố ở đầu từ bằng REGEXP cho phần còn lại. Nhờ vậy tên “Sổ tay bìa da Mộc An ST0017” vẫn tìm được, còn tìm “An AT0011” không bỏ qua điều kiện “An”.

Sau khi lọc, ứng dụng nhóm theo sản phẩm, tính giá nhỏ nhất và lớn nhất trong các biến thể khớp rồi phân trang 12 sản phẩm. Việc nhóm trước khi phân trang tránh để một áo nhiều cỡ chiếm nhiều vị trí.

Mã nguồn. [22 truy vấn](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/database/queries.sql)

## 6.7. Đối soát doanh thu và UC12

sp_reconcile_shop_revenue nhận mã gian hàng và hai mốc thời gian. Tham số shop bằng NULL cho phép tổng hợp toàn sàn. Thủ tục kiểm tra kỳ, kiểm tra shop khi được chỉ định rồi đọc tổng và chi tiết trong một giao dịch. Chi tiết được sắp theo thời điểm hoàn thành và mã đơn con giảm dần, giới hạn 200 dòng.

Trên dkhanh, ứng dụng giới hạn phạm vi theo tài khoản trước khi truy vấn. Chủ shop không được đổi mã để đọc shop khác. Quản trị viên có thể chọn toàn sàn. Laravel Query Builder dùng cùng tiêu chí ghi nhận doanh thu, phân trang 20 đơn con một trang để đọc được cả các đơn ngoài 200 dòng đầu. Kỳ báo cáo gồm hai ngày biên theo giờ Việt Nam.

### Đối chiếu trên dữ liệu mẫu của gian hàng số 1

Để kiểm tra độc lập với giao diện, truy vấn sau tổng hợp toàn bộ thời gian của shop 1. Lệnh thứ hai đọc cùng các chỉ tiêu từ khung nhìn. Hai lệnh chỉ đọc dữ liệu.

```sql
SELECT so.shop_id, COUNT(DISTINCT so.id) AS orders_done,
       SUM(oi.quantity) AS units,
       SUM(oi.quantity * oi.unit_price) AS revenue
FROM sub_orders so
JOIN order_items oi ON oi.sub_order_id = so.id
                   AND oi.shop_id = so.shop_id
WHERE so.status = 'da_nhan' AND so.shop_id = 1
GROUP BY so.shop_id;

SELECT shop_id, completed_sub_orders, total_units_sold,
       total_revenue_vnd
FROM v_shop_revenue_summary WHERE shop_id = 1;
```

| Nguồn | Đơn con | Số lượng | Tiền hàng (đồng) |
|---|---|---|---|
| Truy vấn trực tiếp | 51 | 306 | 61.544.000 |
| Khung nhìn | 51 | 306 | 61.544.000 |

Hai cách tính trùng nhau trên bộ mẫu cục bộ tại thời điểm đối chiếu. COUNT(DISTINCT so.id) tránh đếm lặp đơn con có nhiều dòng. SUM dùng giá đã chốt nhân số lượng, không dùng giá niêm yết hiện tại. Kết quả có thể thay đổi khi sinh lại dữ liệu vì seeder chọn giá trong khoảng ngẫu nhiên.

Mã nguồn. [Thủ tục đối soát](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/database/programmability/procedures.sql)

# CHƯƠNG 7. VẬN HÀNH VÀ KIỂM THỬ

## Đề cương dự kiến

| Mục | Nội dung và minh chứng cần tổng hợp |
|---|---|
| 7.1. Phân quyền | Đối chiếu từng vai trò với các quyền được cấp và một thao tác bị từ chối. Phân biệt tài khoản chạy ứng dụng với tài khoản thực hiện migration. |
| 7.2. Sao lưu và phục hồi | Ghi mốc sao lưu, tình huống xóa nhầm, vị trí nhật ký và dữ liệu đối chiếu trước, sau phục hồi. |
| 7.3. Hiệu năng | So sánh kế hoạch EXPLAIN ANALYZE trước và sau thay đổi chỉ mục trên cùng dữ liệu và điều kiện truy vấn. |
| 7.4. Đồng thời | Trình bày kịch bản nhiều khách mua đơn vị hàng cuối, cách kiểm tra bán vượt kho và bằng chứng hoàn tác giỏ nhiều shop. |
| 7.5. Kiểm thử tự động | Tổng hợp kết quả Testcontainers theo nhóm yêu cầu, môi trường, dữ liệu đầu vào, kết quả mong đợi và kết quả chạy trên bản tích hợp. |

# CHƯƠNG 8. ĐÁNH GIÁ VÀ HƯỚNG PHÁT TRIỂN

## Đề cương dự kiến

| Mục | Nội dung và minh chứng cần tổng hợp |
|---|---|
| 8.1. Kết quả | Đối chiếu 16 ca sử dụng với các chức năng đã tích hợp, ca kiểm thử tương ứng và kết quả khởi chạy trên máy sạch. |
| 8.2. Hạn chế | Phân biệt giới hạn đã chọn của đề tài với chức năng còn thiếu. Đánh giá rủi ro khi các quy tắc nằm ở nhiều tầng. |
| 8.3. Hướng phát triển | Đề xuất thứ tự hoàn thiện dựa trên lỗi thực tế, số liệu hiệu năng và các trường hợp người dùng chưa được hỗ trợ. |

Hai chương này mới xác định cấu trúc. Kết quả nghiệm thu chung và kết luận cuối cùng sẽ được bổ sung sau khi có bằng chứng trên phiên bản tích hợp.

Tài liệu đối chiếu. [Kế hoạch GĐ5–GĐ8](https://github.com/VannHoc/do_an_csdl_sanTMDT/blob/ab5b09b341ffb30c56d0ea7ae4ba61fa52fd0dbd/docs/plan.md)

# KẾT LUẬN

## Kết luận về thiết kế cơ sở dữ liệu

Từ yêu cầu thanh toán chung và giao hàng riêng, nhóm chọn ba cấp lưu trữ gồm đơn tổng, đơn con và dòng hàng. Mỗi cấp trả lời một câu hỏi khác nhau. Đơn tổng cho biết khách đã đặt những gì trong một lần mua, đơn con xác định trách nhiệm của từng gian hàng, còn dòng hàng giữ số lượng và giá thực tế tại thời điểm đặt.

Phép đối chiếu ở chương 6 cho thấy cách tính doanh thu trực tiếp và cách đọc từ khung nhìn cùng trả về 61.544.000 đồng cho gian hàng số 1 trên bộ dữ liệu mẫu. Kết quả này minh họa vì sao cần đếm đơn con riêng biệt và tính tiền từ đơn giá đã chốt. Phép đối chiếu chưa đánh giá khả năng xử lý nhiều giao dịch đồng thời.

Để hoàn thiện hệ thống, nhóm cần tiếp tục kiểm tra quyền truy cập, khả năng phục hồi dữ liệu và cách xử lý khi hai người cùng mua sản phẩm cuối. Đây là những điều kiện cần xác minh trước khi đánh giá toàn bộ hệ thống.
