# Đặc tả yêu cầu DT05 — sàn thương mại điện tử nhiều người bán

- Giai đoạn: **GĐ1 — đã duyệt**.
- Ngày soạn và cập nhật duyệt: **2026-12-13** (bản gốc); **2026-12-15** (cập nhật và duyệt bổ sung BR12, Q13 và cây danh mục nhiều cấp ở Q03/UC14).
- Người duyệt của nhóm đã chốt 16 use case, BR01–BR12 và Q01–Q13.
- Căn cứ: [kế hoạch thực hiện](plan.md) và quyết định Q01–Q13 do người duyệt cung cấp; không sử dụng nguồn bên ngoài.
- BR01–BR12 giữ nguyên nội dung; Q01–Q13 cụ thể hóa phạm vi và cách xử lý đã được duyệt. Luồng use case và điều kiện nghiệm thu bên dưới đã cập nhật theo các quyết định này.
- Đây là đặc tả hành vi, chưa phải chức năng đã triển khai hoặc kết quả kiểm thử. Xem [kế hoạch thực hiện](plan.md) để theo dõi tiến độ.

## 1. Mục tiêu và phạm vi

Hệ thống hỗ trợ một người mua đặt hàng từ nhiều gian hàng trong một lần đặt, tách phần hàng của từng người bán thành đơn con để xử lý độc lập. Quản trị sàn duyệt gian hàng, quản lý danh mục, mã giảm giá, tài khoản và xem báo cáo.

Phạm vi gồm 16 nhóm use case ở mục 4. Thanh toán giả lập toàn lần đặt bằng hai nút thành công/thất bại. Không có giỏ khách, xác minh email, thanh toán thật, thuế, job quá hạn thanh toán, giao thất bại hoặc đổi trả. Phí ship giả lập bằng 0.

GĐ1 chỉ cập nhật tài liệu; chưa tạo mã nghiệp vụ, seeder, SQL hoặc thay đổi lược đồ. ERD và chuẩn hóa do nhóm tự thực hiện và rà soát.

## 2. Tác nhân, thuật ngữ và giới hạn chung

| Tác nhân | Phạm vi đã duyệt |
|---|---|
| Người mua | Tìm kiếm; dùng giỏ khi đăng nhập; đặt hàng, thanh toán giả lập; hủy đơn con của mình; xác nhận đã nhận và đánh giá dòng hàng đủ điều kiện. Khách chưa đăng nhập dùng phần tìm kiếm và đăng ký/đăng nhập. |
| Người bán | Một tài khoản có thể vừa mua vừa bán, sở hữu tối đa 1 gian hàng; quản lý sản phẩm, biến thể, kho, đơn con và xem doanh thu của mình. Khi mua vẫn chịu BR11. |
| Quản trị sàn | Tạo sẵn bằng seeder, không đăng ký qua web; duyệt/tạm khóa gian hàng, quản lý danh mục/khuyến mãi toàn sàn, khóa/mở khóa tài khoản hợp lệ và xem doanh thu toàn sàn/từng gian hàng. |

Mọi thao tác dữ liệu riêng kiểm tra quyền và quyền sở hữu. Người bán không sửa phần đơn của người khác; người mua không thanh toán, hủy, xác nhận nhận hàng hoặc đánh giá đơn của người khác.

| Thuật ngữ | Nghĩa trong tài liệu |
|---|---|
| Sản phẩm / biến thể | Mặt hàng giới thiệu chung / lựa chọn cụ thể có SKU, giá và tồn kho để mua. |
| Thuộc tính phân loại | Đặc điểm dùng để phân biệt các biến thể của cùng sản phẩm (màu, kích cỡ, dung lượng...); người mua có thể lọc theo thuộc tính này (Q13). |
| Thông số bổ sung | Cặp tên–giá trị tự do mô tả thêm sản phẩm (chất liệu, xuất xứ...); chỉ hiển thị, không dùng để lọc (Q13). |
| Lần đặt / đơn tổng | Một lần xác nhận mua, có thể chứa hàng nhiều người bán; là phạm vi thanh toán giả lập và tối đa 1 mã giảm giá. |
| Đơn con | Phần hàng của một người bán trong lần đặt; phạm vi xử lý giao, hủy và ghi nhận doanh thu. |
| Dòng hàng | Một lựa chọn biến thể và số lượng trong đơn; phạm vi giới hạn một đánh giá theo BR09. |
| Giá tại thời điểm đặt | Giá chốt khi đặt thành công, không đổi khi người bán sửa giá niêm yết về sau. |
| Giao vận chuyển | Người bán bàn giao hàng, chuyển đơn con sang `dang_giao`; từ đây không được hủy. |
| Đã nhận | Người mua xác nhận nhận hàng, chuyển sang `da_nhan`; mở đánh giá và ghi nhận doanh thu. |
| Gian hàng được phép bán | Đã duyệt, không bị quản trị tạm khóa và không bị tạm ẩn vì tài khoản chủ bị khóa. |
| Ngừng bán / xóa mềm | Không nhận đơn mới; giữ thông tin phục vụ lịch sử đơn cũ. |

Các thuật ngữ không phải danh sách bảng hoặc thiết kế quan hệ.

Quy định nhập liệu theo Q01, Q04, Q10, Q12, Q13:

- Trường bắt buộc không rỗng; chuỗi tên tối đa 255 ký tự.
- Email cắt khoảng trắng đầu/cuối và chuyển chữ thường trước lưu/so sánh; không xác minh email. Mật khẩu tối thiểu 8 ký tự, băm bằng bcrypt/Argon2 theo GĐ5.
- Giá là số nguyên dương theo VND; số lượng đặt là số nguyên 1–999. Tồn kho là số nguyên không âm, được bằng 0 theo BR04; không áp giới hạn số lượng đặt cho tồn kho.
- SĐT gồm 10–11 chữ số. Nhận hàng bắt buộc có tên người nhận, SĐT và địa chỉ.
- Đánh giá 1–5 sao nguyên; bình luận tùy chọn, tối đa 500 ký tự.
- Thuộc tính biến thể theo Q13: tối đa 3 thuộc tính phân loại mỗi sản phẩm, tên tối đa 50 ký tự, giá trị tối đa 100 ký tự; tối đa 20 thông số bổ sung mỗi sản phẩm, tên tối đa 50 ký tự, giá trị tối đa 255 ký tự.
- Dữ liệu demo sinh tự động bằng seeder/Faker, không dùng dữ liệu cá nhân thật.

## 3. Quy tắc nghiệp vụ đã duyệt

| Mã | Nội dung giữ nguyên | Use case áp dụng trực tiếp |
|---|---|---|
| BR01 | Email tài khoản là duy nhất. | UC01 |
| BR02 | Chỉ gian hàng đã duyệt mới được bán. | UC02, UC03, UC04, UC08, UC09, UC13 |
| BR03 | Sản phẩm có ít nhất một biến thể; SKU không trùng trong cùng gian hàng. | UC09 |
| BR04 | Giá > 0, tồn kho >= 0. | UC03, UC04, UC09, UC10 |
| BR05 | Số lượng đặt không vượt tồn kho lúc đặt. | UC04, UC10 |
| BR06 | Đơn nhiều người bán được tách mỗi người bán một đơn con. | UC04, UC11, UC12 |
| BR07 | Đơn giữ giá tại thời điểm đặt. | UC04, UC05, UC09, UC12 |
| BR08 | Chỉ hủy đơn con chưa bàn giao vận chuyển; hủy thì hoàn tồn kho. Theo quyết định bổ sung ngày 2026-12-16, người mua chỉ chủ động hủy sau khi thanh toán thành công (`cho_xu_ly`); `cho_thanh_toan` chỉ bị hệ thống hủy khi thanh toán thất bại. | UC05, UC06, UC11 |
| BR09 | Chỉ người đã nhận hàng được đánh giá, mỗi dòng hàng một lần. | UC07, UC11 |
| BR10 | Mã giảm giá phải còn hạn, đủ giá trị tối thiểu, còn lượt. | UC04, UC15 |
| BR11 | Người bán không mua hàng của chính mình. | UC03, UC04 |
| BR12 | Các biến thể của cùng một sản phẩm không được trùng tổ hợp giá trị thuộc tính phân loại. | UC09 |

Q01 cụ thể hóa BR11: chủ gian hàng phải khác người mua. Q02 bổ sung chưa duyệt không được tạo sản phẩm và điều kiện ẩn gian hàng. Q06 chốt kiểm tra BR10/trừ lượt trong transaction đặt hàng; thanh toán không trừ lượt thêm hoặc kiểm tra lại lượt đã được tiêu thụ hợp lệ như một lần dùng mã mới. Q13 bổ sung BR12 và cách xử lý thuộc tính biến thể.

## 4. Danh mục 16 use case đã duyệt

| Mã | Use case | Tác nhân chính |
|---|---|---|
| UC01 | Đăng ký / đăng nhập | Người mua, người bán, quản trị sàn; quản trị chỉ đăng nhập |
| UC02 | Tìm và lọc sản phẩm | Người mua, gồm khách |
| UC03 | Quản lý giỏ | Người mua đã đăng nhập |
| UC04 | Đặt hàng | Người mua |
| UC05 | Thanh toán giả lập | Người mua sở hữu lần đặt |
| UC06 | Hủy đơn con | Chỉ người mua sở hữu đơn |
| UC07 | Đánh giá | Người mua đã nhận hàng |
| UC08 | Đăng ký gian hàng | Người dùng muốn trở thành người bán |
| UC09 | Quản lý sản phẩm và biến thể | Người bán sở hữu gian hàng đã duyệt |
| UC10 | Cập nhật tồn kho | Người bán sở hữu biến thể |
| UC11 | Xử lý đơn con | Người bán bàn giao; người mua xác nhận đã nhận |
| UC12 | Xem doanh thu | Người bán xem của mình; quản trị xem toàn sàn/từng gian hàng |
| UC13 | Duyệt gian hàng | Quản trị sàn; gồm tạm khóa gian hàng theo Q02 |
| UC14 | Quản lý danh mục | Quản trị sàn |
| UC15 | Quản lý khuyến mãi | Chỉ quản trị sàn |
| UC16 | Khóa tài khoản | Quản trị sàn; gồm mở khóa theo Q11 |

## 5. Luồng chi tiết đã cập nhật

### UC01 — Đăng ký / đăng nhập

- **Tác nhân:** Người mua/người bán; quản trị dùng phần đăng nhập tài khoản đã tạo bằng seeder.
- **Mục tiêu:** Tạo tài khoản thường và cấp phiên đúng quyền.
- **Tiền điều kiện:** Đăng ký chưa có email trùng sau chuẩn hóa; đăng nhập cần tài khoản tồn tại, không khóa.
- **Luồng chính:**
  1. Người dùng nhập thông tin, email, mật khẩu; hệ thống cắt khoảng trắng đầu/cuối và chuyển email thành chữ thường.
  2. Kiểm tra BR01, trường bắt buộc/tên tối đa 255 ký tự, mật khẩu tối thiểu 8 ký tự; lưu mật khẩu đã băm.
  3. Báo đăng ký thành công, không xác minh email; tài khoản được dùng cả chức năng mua và đăng ký bán.
  4. Khi đăng nhập, chuẩn hóa email cùng cách, kiểm tra mật khẩu và khóa rồi tạo phiên.
- **Luồng lỗi:** Email trùng sau chuẩn hóa, dữ liệu sai hoặc mật khẩu ngắn: không tạo tài khoản. Đăng nhập sai/khóa: không cấp phiên. Phiên đang mở bị hủy ở request tiếp theo sau khi khóa. Đăng ký quyền quản trị qua web: từ chối.
- **Hậu điều kiện:** Tài khoản duy nhất theo email chuẩn hóa hoặc phiên đúng quyền; quản trị chỉ được tạo bằng seeder.
- **BR liên quan:** BR01. **Quyết định áp dụng:** Q01, Q11, Q12.

### UC02 — Tìm và lọc sản phẩm

- **Tác nhân:** Người mua, gồm khách chưa đăng nhập.
- **Mục tiêu:** Tìm theo tên và tiêu chí đã chốt.
- **Tiền điều kiện:** Chỉ sản phẩm chưa ngừng bán của gian hàng được phép bán nhận đơn mới.
- **Luồng chính:**
  1. Tìm tên bằng full-text, lọc theo danh mục (chọn danh mục cha gồm cả sản phẩm thuộc các danh mục con cháu bên dưới), khoảng giá và giá trị thuộc tính phân loại (Q13): chọn nhiều giá trị của cùng một thuộc tính là điều kiện hoặc, nhiều thuộc tính khác nhau là điều kiện và.
  2. Sắp xếp giá tăng, giá giảm hoặc mới nhất; trả danh sách phân trang.
  3. Xem biến thể cùng thuộc tính phân loại, giá, kho và thông số bổ sung; hàng hết kho vẫn hiện nhưng khóa nút mua.
- **Luồng lỗi:** Bộ lọc sai: yêu cầu sửa. Không có kết quả: danh sách rỗng. Gian hàng chưa duyệt/tạm khóa/tạm ẩn do chủ bị khóa: không hiển thị cho mua mới; gọi trực tiếp cũng không mua được. Hết kho/ngừng bán: từ chối mua.
- **Hậu điều kiện:** Không giữ kho/chốt giá; khách muốn dùng giỏ phải đăng nhập.
- **BR liên quan:** BR02. **Quyết định áp dụng:** Q02, Q03, Q11, Q13.

### UC03 — Quản lý giỏ

- **Tác nhân:** Người mua đã đăng nhập.
- **Mục tiêu:** Thêm biến thể, sửa số lượng, xóa và xem lựa chọn trước đặt.
- **Tiền điều kiện:** Phiên hợp lệ; không có giỏ khách.
- **Luồng chính:**
  1. Chọn biến thể, số lượng nguyên 1–999 để thêm/sửa.
  2. Kiểm tra hàng được bán, đủ lượng hiện có, chủ gian hàng khác người mua.
  3. Xem/sửa/xóa giỏ; tính tiền tạm bằng VND, không thuế, phí ship 0.
  4. Chuyển UC04 khi hợp lệ; giá/kho phải kiểm tra lại lúc đặt.
- **Luồng lỗi:** Chưa đăng nhập/phiên bị khóa: từ chối. Số lượng sai/ngoài 1–999/vượt kho: từ chối. Hàng không còn bán hoặc tự mua hàng: không đặt được. Giá đổi lúc bấm đặt: báo lỗi yêu cầu tải lại giỏ.
- **Hậu điều kiện:** Giỏ chưa giữ giá/trừ kho; đặt thành công làm rỗng giỏ dùng cho lần đặt trong cùng transaction.
- **BR liên quan:** BR02, BR04, BR11. **Quyết định áp dụng:** Q01–Q04, Q11, Q12.

### UC04 — Đặt hàng

- **Tác nhân:** Người mua; tài khoản vừa mua vừa bán vẫn chịu BR11.
- **Mục tiêu:** Chốt toàn giỏ trong một giao dịch, tách đơn con theo người bán.
- **Tiền điều kiện:** Phiên hợp lệ, giỏ không rỗng; tên người nhận/SĐT/địa chỉ hợp lệ; tối đa 1 mã toàn sàn.
- **Luồng chính:**
  1. Người mua kiểm tra giỏ, giá, nhận hàng và mã nếu có rồi xác nhận.
  2. Trong transaction, khóa dữ liệu cần xử lý, kiểm tra lại giỏ không rỗng chống đặt lặp; kiểm tra quyền, gian hàng được bán, biến thể, số lượng 1–999, không tự mua hàng.
  3. Khóa tồn kho bằng `SELECT ... FOR UPDATE`, theo thứ tự id như GĐ7; đọc sau khóa, kiểm tra đủ tồn và giá khớp giá người mua vừa xác nhận.
  4. Nếu có mã, khóa dòng mã, kiểm tra hạn `Asia/Ho_Chi_Minh`, tổng tiền hàng đạt mức tối thiểu, còn lượt; trừ lượt ngay trong transaction.
  5. Chốt giá, trừ kho ngay, tạo đúng một đơn con/người bán ở `cho_thanh_toan`; tiền VND nguyên, không thuế, ship 0.
  6. Làm rỗng giỏ dùng cho lần đặt; commit khi tất cả thành công, trả đơn tổng/đơn con để thanh toán.
- **Luồng lỗi:** Giỏ rỗng/request lặp sau lần thành công: không tạo thêm đơn. Giá đổi: rollback và yêu cầu tải lại giỏ. Nhận hàng sai, gian hàng không được bán, tự mua hàng, thiếu kho/mã sai: từ chối toàn lần. Lỗi giữa chừng: rollback đơn con/kho/lượt mã/giỏ. Cạnh tranh món/lượt cuối: kiểm tra sau khóa, không bán vượt kho/vượt lượt.
- **Hậu điều kiện:** Toàn lần đặt chờ thanh toán, kho/lượt đã trừ, giỏ rỗng; hoặc không có tác động một phần khi lỗi. Không có job quá hạn.
- **BR liên quan:** BR02, BR04, BR05, BR06, BR07, BR10, BR11. **Quyết định áp dụng:** Q01–Q06, Q08, Q11, Q12.

### UC05 — Thanh toán giả lập

- **Tác nhân:** Người mua sở hữu lần đặt.
- **Mục tiêu:** Ghi kết quả thanh toán toàn lần đặt, không thanh toán riêng đơn con.
- **Tiền điều kiện:** Phiên hợp lệ; đơn thuộc người mua, còn chờ thanh toán và đủ điều kiện; không thanh toán lại đơn đã hủy toàn bộ.
- **Luồng chính:**
  1. Hiển thị giá trị đơn đã chốt, mã giảm giá; hai nút `Thanh toán thành công` và `Thanh toán thất bại`.
  2. Thành công: ghi đã thanh toán, chuyển phần đơn còn hiệu lực từ `cho_thanh_toan` sang `cho_xu_ly`, không mở lại đơn con đã hủy.
  3. Thất bại: trong transaction, chuyển phần đơn còn `cho_thanh_toan` sang `da_huy`, hoàn kho ngay; toàn bộ đơn hủy trước giao thì hoàn lượt mã một lần.
  4. Trả trạng thái tổng hợp; không đếm ngược quá hạn, không trừ kho/lượt mã thêm ở bước này.
- **Luồng lỗi:** Sai chủ đơn/phiên khóa: từ chối. Kết quả lặp/đến sau hủy: đọc lại trạng thái, không thu/trừ/hoàn thêm hoặc mở lại `da_huy`. Lỗi ghi hủy/hoàn kho/hoàn lượt: rollback toàn bộ lần xử lý.
- **Hậu điều kiện:** Thành công mở xử lý cho phần đơn còn hiệu lực; thất bại hủy và hoàn kho ngay. Hủy phần đơn đã thanh toán ở UC06 phải ghi đã hoàn tiền giả lập cho phần hủy.
- **BR liên quan:** BR07, BR08; hoàn lượt mã theo Q06. **Quyết định áp dụng:** Q04–Q08.

### UC06 — Hủy đơn con

- **Tác nhân:** Chỉ người mua sở hữu đơn được chủ động hủy; người bán/quản trị không hủy thay.
- **Mục tiêu:** Hủy trọn đơn con chưa giao, hoàn đúng kho.
- **Tiền điều kiện:** Phiên hợp lệ; đơn con đã thanh toán và đang `cho_xu_ly`; không hủy đơn còn `cho_thanh_toan`, không hủy lẻ dòng.
- **Luồng chính:**
  1. Người mua chọn đơn con và xác nhận hủy toàn bộ phần hàng đó.
  2. Trong transaction/khóa dòng, kiểm tra sở hữu và đọc lại điều kiện hủy.
  3. Chuyển `da_huy`, hoàn kho; nếu đã thanh toán thì ghi đã hoàn tiền giả lập cho phần hủy.
  4. Giữ nguyên đơn con khác, cập nhật trạng thái tổng hợp. Hủy một phần không hoàn lượt mã; nếu tất cả đơn con đã hủy trước giao thì hoàn lượt một lần.
- **Luồng lỗi:** `cho_thanh_toan`/`dang_giao`/`da_nhan`: từ chối yêu cầu hủy chủ động. Đã hủy: không hoàn kho/tiền/lượt lần hai. Sai sở hữu/tác nhân: từ chối. Hủy cạnh tranh bàn giao: thao tác lấy khóa và cập nhật hợp lệ trước có hiệu lực, thao tác sau đọc lại rồi chặn nếu không hợp lệ. Lỗi giao dịch: rollback hủy/hoàn kho.
- **Hậu điều kiện:** Hủy/hoàn kho nhất quán một lần, không đổi đơn con khác. Hệ thống hủy do người mua chọn thanh toán thất bại là nhánh UC05 riêng đã duyệt.
- **BR liên quan:** BR08. **Quyết định áp dụng:** Q04–Q08, Q11.

### UC07 — Đánh giá

- **Tác nhân:** Người mua sở hữu dòng trong đơn con `da_nhan`.
- **Mục tiêu:** Gửi đúng một đánh giá mỗi dòng hàng đã nhận.
- **Tiền điều kiện:** Phiên hợp lệ, đã xác nhận nhận, dòng chưa có đánh giá.
- **Luồng chính:**
  1. Chọn dòng, nhập sao nguyên 1–5; bình luận tùy chọn tối đa 500 ký tự.
  2. Kiểm tra sở hữu, `da_nhan` và chưa đánh giá dòng này.
  3. Lưu và trả kết quả; không giới hạn thời hạn sau nhận.
- **Luồng lỗi:** Chưa nhận/đã hủy/sai chủ: từ chối. Sao sai/không nguyên, bình luận quá 500: từ chối. Đã đánh giá/gửi lặp/đồng thời/yêu cầu sửa hoặc xóa sau gửi: không tạo bản thứ hai, không sửa/xóa.
- **Hậu điều kiện:** Tối đa một đánh giá/dòng, bất biến sau gửi; mua cùng sản phẩm ở dòng khác xét độc lập.
- **BR liên quan:** BR09. **Quyết định áp dụng:** Q08, Q10, Q11.

### UC08 — Đăng ký gian hàng

- **Tác nhân:** Người dùng đã đăng nhập muốn bán hàng.
- **Mục tiêu:** Gửi hồ sơ xét duyệt, tối đa 1 gian hàng/người bán.
- **Tiền điều kiện:** Tài khoản hợp lệ, chưa có gian hàng khác; bị từ chối thì sửa/gửi lại hồ sơ đó.
- **Luồng chính:**
  1. Nhập tên, mô tả, địa chỉ, SĐT gian hàng.
  2. Kiểm tra dữ liệu và giới hạn 1 gian hàng, tiếp nhận chờ duyệt.
  3. Xem kết quả; bị từ chối được sửa hồ sơ và gửi lại.
- **Luồng lỗi:** Trường bắt buộc rỗng, tên quá 255, SĐT sai, tài khoản khóa: từ chối. Có gian hàng khác: không tạo thứ hai. Chưa duyệt yêu cầu tạo/đăng sản phẩm: từ chối.
- **Hậu điều kiện:** Hồ sơ chờ duyệt/gửi lại; chưa được tạo/đăng sản phẩm trước duyệt.
- **BR liên quan:** BR02. **Quyết định áp dụng:** Q01, Q02, Q11, Q12.

### UC09 — Quản lý sản phẩm và biến thể

- **Tác nhân:** Người bán sở hữu gian hàng đã duyệt.
- **Mục tiêu:** Tạo, sửa, ngừng bán sản phẩm/biến thể của mình.
- **Tiền điều kiện:** Phiên hợp lệ; tạo/đăng cần đã duyệt, nhận đơn mới còn phải không khóa/ẩn.
- **Luồng chính:**
  1. Nhập sản phẩm; khai báo từ 0 đến 3 thuộc tính phân loại; nhập ít nhất một biến thể có SKU, giá nguyên dương VND, tồn kho nguyên không âm và giá trị cho từng thuộc tính phân loại của sản phẩm. Có thể thêm tối đa 20 thông số bổ sung (Q13).
  2. Kiểm tra quyền, BR03/BR04/BR12 và dữ liệu bắt buộc, lưu nhất quán.
  3. Sửa thông tin/giá; đơn đã đặt giữ giá cũ. Điều chỉnh kho theo UC10.
  4. Hàng đã có đơn chỉ ngừng bán (xóa mềm), không xóa cứng; giữ thông tin phục vụ đơn cũ. Biến thể đã có đơn không được sửa giá trị thuộc tính phân loại.
- **Luồng lỗi:** Chưa duyệt tạo/đăng, sai chủ, thiếu biến thể/xóa biến thể cuối: từ chối. SKU trùng cùng gian hàng, giá không dương/không nguyên, kho âm: từ chối; SKU trùng khác gian hàng không vi phạm BR03. Xóa cứng hàng đã có đơn: từ chối. Biến thể thiếu giá trị thuộc tính phân loại, trùng tổ hợp với biến thể khác của cùng sản phẩm (BR12), quá 3 thuộc tính phân loại, quá 20 thông số bổ sung hoặc vượt độ dài cho phép: từ chối. Sửa giá trị thuộc tính phân loại của biến thể đã có đơn: từ chối. Lỗi lưu: không để sản phẩm thiếu biến thể.
- **Hậu điều kiện:** Sản phẩm có biến thể hợp lệ, mỗi biến thể có tổ hợp thuộc tính phân loại riêng; hàng ngừng bán không nhận đơn mới, giữ lịch sử đơn.
- **BR liên quan:** BR02, BR03, BR04, BR07, BR12. **Quyết định áp dụng:** Q02, Q04, Q11, Q12, Q13.

### UC10 — Cập nhật tồn kho

- **Tác nhân:** Người bán sở hữu biến thể.
- **Mục tiêu:** Điều chỉnh kho không ghi đè mất biến động đặt/hủy.
- **Tiền điều kiện:** Phiên hợp lệ, đúng chủ; kho sau điều chỉnh nguyên không âm.
- **Luồng chính:**
  1. Chọn biến thể và nhập điều chỉnh.
  2. Trong transaction khóa dòng `SELECT ... FOR UPDATE`, đọc lượng sau khóa rồi kiểm tra/áp dụng điều chỉnh.
  3. Ghi và trả tồn mới; phối hợp khóa với đặt/hủy, nhiều dòng khóa theo thứ tự id như GĐ7.
- **Luồng lỗi:** Sai quyền/số không nguyên/kho sau điều chỉnh âm: từ chối. Đặt/hủy cạnh tranh: xử lý tuần tự, không ghi đè bằng giá trị đọc cũ. Lỗi giao dịch: rollback.
- **Hậu điều kiện:** Kho không âm, được bằng 0; không tự sửa lượng đơn đã chốt hoặc áp giới hạn đặt 1–999 lên tồn kho.
- **BR liên quan:** BR04, BR05. **Quyết định áp dụng:** Q04, Q12.

### UC11 — Xử lý đơn con

- **Tác nhân:** Người bán bàn giao đơn của mình; người mua sở hữu đơn xác nhận đã nhận.
- **Mục tiêu:** Theo chuỗi trạng thái ở mục 8, độc lập theo người bán.
- **Tiền điều kiện:** Phiên hợp lệ; chỉ bàn giao khi `cho_xu_ly`, tức đã thanh toán thành công.
- **Luồng chính:**
  1. Người bán xem phần đơn của mình; thanh toán thành công chuyển sang `cho_xu_ly`.
  2. Người bán bàn giao, khóa/đọc lại rồi chuyển `cho_xu_ly` → `dang_giao`.
  3. Người mua xác nhận nhận; chuyển `dang_giao` → `da_nhan`, ghi ngày hoàn thành, mở đánh giá/doanh thu.
  4. Đơn tổng hiển thị trạng thái tổng hợp. Gian hàng tạm khóa/ẩn không tự hủy đơn cũ; đơn cũ vẫn theo luồng hợp lệ.
- **Luồng lỗi:** Sai chủ/tác nhân, chưa thanh toán, chuyển ngược/bỏ bước hoặc đã hủy: từ chối. Người bán không xác nhận nhận thay người mua. Hủy cạnh tranh bàn giao: đọc lại sau khóa, chặn thao tác không hợp lệ. Tài khoản khóa vẫn chịu hủy phiên ở request sau; việc giữ đơn cũ không tạo ngoại lệ truy cập cho tài khoản khóa.
- **Hậu điều kiện:** `dang_giao` khóa hủy, `da_nhan` mở đánh giá/doanh thu; không có giao thất bại/đổi trả.
- **BR liên quan:** BR06, BR08, BR09. **Quyết định áp dụng:** Q02, Q05, Q07–Q09, Q11.

### UC12 — Xem doanh thu

- **Tác nhân:** Người bán xem của mình; quản trị xem toàn sàn/từng gian hàng.
- **Mục tiêu:** Xem tiền hàng hoàn thành theo kỳ.
- **Tiền điều kiện:** Phiên hợp lệ, đúng phạm vi; kỳ theo ngày hoàn thành `Asia/Ho_Chi_Minh`.
- **Luồng chính:**
  1. Chọn kỳ; quản trị chọn toàn sàn hoặc gian hàng.
  2. Chỉ lấy đơn con `da_nhan` có ngày hoàn thành thuộc kỳ.
  3. Tính tổng giá lúc đặt × số lượng; không trừ mã toàn sàn vì sàn chịu.
  4. Trả tổng/chi tiết đối chiếu và phạm vi, kỳ, múi giờ.
- **Luồng lỗi:** Kỳ sai/người bán xem gian hàng khác: từ chối. Không dữ liệu: 0/danh sách rỗng. Chờ thanh toán/chờ xử lý/đang giao/đã hủy không tính doanh thu.
- **Hậu điều kiện:** Báo cáo dựa giá chốt/ngày hoàn thành, không đổi theo giá niêm yết hay chi phí mã toàn sàn.
- **BR liên quan:** BR06, BR07. **Quyết định áp dụng:** Q04, Q06, Q08, Q09.

### UC13 — Duyệt gian hàng

- **Tác nhân:** Quản trị sàn.
- **Mục tiêu:** Duyệt/từ chối hồ sơ và tạm khóa gian hàng.
- **Tiền điều kiện:** Phiên quản trị hợp lệ, hồ sơ/gian hàng tồn tại.
- **Luồng chính:**
  1. Xem tên, mô tả, địa chỉ, SĐT hồ sơ.
  2. Duyệt/từ chối; người dùng xem kết quả, bị từ chối được sửa/gửi lại.
  3. Chỉ đã duyệt mới tạo/đăng sản phẩm.
  4. Admin tạm khóa gian hàng: ẩn sản phẩm với khách mua mới, chặn đặt mới, đơn cũ tiếp tục.
- **Luồng lỗi:** Sai quyền/hồ sơ không tồn tại/trạng thái không phù hợp: từ chối. Hai xử lý cạnh tranh: đọc lại, không âm thầm ghi đè. Chưa duyệt/tạm khóa gọi bán trực tiếp: không bán mới được.
- **Hậu điều kiện:** Kết quả rõ ràng; tạm khóa không tự hủy đơn/hoàn kho/xóa lịch sử.
- **BR liên quan:** BR02. **Quyết định áp dụng:** Q02, Q11, Q12.

### UC14 — Quản lý danh mục

- **Tác nhân:** Quản trị sàn.
- **Mục tiêu:** Phân loại sản phẩm dạng cây nhiều cấp (tối đa 4 cấp).
- **Tiền điều kiện:** Phiên quản trị hợp lệ; tên bắt buộc, tối đa 255 ký tự.
- **Luồng chính:**
  1. Tạo/sửa danh mục gốc hoặc danh mục con thuộc một danh mục cha hợp lệ.
  2. Kiểm tra tối đa 4 cấp, không tự làm cha/vòng lặp; tên không trùng cùng cấp cha, kể cả các danh mục gốc trong cùng phạm vi cha.
  3. Chỉ xóa cứng khi không còn sản phẩm và không còn con.
- **Luồng lỗi:** Tên thiếu/dài/trùng cùng cha, vượt quá 4 cấp/vòng lặp/sai quyền: từ chối. Còn sản phẩm/con: chặn xóa cứng, không xóa dây chuyền.
- **Hậu điều kiện:** Danh mục hợp lệ phục vụ tìm/lọc theo nhánh cây, không mất sản phẩm/lịch sử đơn.
- **BR liên quan:** Không có BR01–BR12 trực tiếp. **Quyết định áp dụng:** Q03, Q12.

### UC15 — Quản lý khuyến mãi

- **Tác nhân:** Chỉ quản trị sàn.
- **Mục tiêu:** Mã toàn sàn giảm tiền cố định hoặc phần trăm có trần.
- **Tiền điều kiện:** Phiên quản trị hợp lệ; mã có hạn, tổng tiền hàng tối thiểu, lượt.
- **Luồng chính:**
  1. Nhập mã và kiểu giảm tiền cố định/phần trăm có trần; hạn `Asia/Ho_Chi_Minh`, mức tối thiểu, lượt.
  2. Kiểm tra/lưu; quản trị xem/sửa/ngừng dùng mã, không sửa ngược đơn đã chốt.
  3. Áp tối đa 1 mã/lần đặt; mức tối thiểu trên tổng tiền hàng cả lần.
  4. UC04 khóa dòng và trừ lượt trong transaction; toàn bộ đơn hủy trước giao hoàn lượt một lần, hủy một phần không hoàn lượt.
- **Luồng lỗi:** Người bán/tài khoản thường quản lý mã: từ chối. Hết hạn/chưa đủ mức/hết lượt: không áp dụng. Tranh lượt cuối: không cấp vượt lượt. Lặp hủy toàn bộ: không hoàn lượt lần hai.
- **Hậu điều kiện:** Mã đúng điều kiện; thanh toán không trừ lượt lại, sàn chịu giảm giá, không trừ doanh thu người bán.
- **BR liên quan:** BR10. **Quyết định áp dụng:** Q04–Q06, Q09, Q12.

### UC16 — Khóa tài khoản

- **Tác nhân:** Quản trị sàn.
- **Mục tiêu:** Khóa/mở khóa tài khoản thường theo Q11.
- **Tiền điều kiện:** Phiên quản trị hợp lệ; mục tiêu tồn tại, không phải mình hoặc admin khác.
- **Luồng chính:**
  1. Chọn tài khoản, nhập lý do bắt buộc khi khóa.
  2. Kiểm tra quyền/mục tiêu, ghi khóa; chặn login mới, hủy phiên đang mở ở request tiếp theo.
  3. Tạm ẩn gian hàng của tài khoản; đơn cũ giữ nguyên và tiếp tục, không tự hủy/hoàn kho.
  4. Admin mở khóa lại; bỏ chặn do tài khoản khóa, nhưng vẫn kiểm tra duyệt/tạm khóa riêng của gian hàng khi bán.
- **Luồng lỗi:** Thiếu lý do/sai quyền/không có mục tiêu/tự khóa/khóa admin khác: từ chối. Đã khóa/mở: trả trạng thái hiện có, không tác động trùng. Request phiên cũ sau khóa: hủy phiên và từ chối.
- **Hậu điều kiện:** Khóa/mở đúng phạm vi; không xóa hoặc tự chuyển trạng thái đơn cũ.
- **BR liên quan:** Không có BR01–BR12 trực tiếp; vẫn giữ ràng buộc đơn cũ. **Quyết định áp dụng:** Q02, Q11, Q12.

## 6. Điều kiện nghiệm thu theo đặc tả đã duyệt

Các kịch bản là yêu cầu cho giai đoạn triển khai/kiểm thử; **chưa chạy** trong GĐ1, không phải test đã pass.

| Mã | Kịch bản và kết quả cần đạt | BR / quyết định / use case |
|---|---|---|
| AT01 | Email khác hoa/thường hoặc thêm khoảng trắng đầu/cuối trùng sau chuẩn hóa; cạnh tranh chỉ tạo một tài khoản. Mật khẩu < 8 bị chặn, không xác minh email/web tạo quản trị. Tài khoản vừa mua/bán, không gian hàng thứ hai; hồ sơ từ chối được sửa/gửi lại. | BR01 / Q01, Q02 / UC01, UC08 |
| AT02 | Chưa duyệt không tạo/đăng sản phẩm; tạm khóa hoặc chủ bị khóa: ẩn/chặn mua mới cả đường dẫn trực tiếp. Đơn cũ không tự hủy; hàng có đơn chỉ xóa mềm/ngừng bán, không xóa cứng. | BR02 / Q02, Q11 / UC02, UC04, UC09, UC13, UC16 |
| AT03 | Không sản phẩm thiếu biến thể/xóa biến thể cuối. SKU trùng cùng gian hàng bị chặn; khác gian hàng không bị BR03 cấm. | BR03 / UC09 |
| AT04 | Giá 0/âm/không nguyên, kho âm bị chặn; kho 0 hợp lệ nhưng không mua được. Đặt 1 và 999 hợp lệ nếu đủ kho; 0/1000/âm/không nguyên bị chặn. | BR04, BR05 / Q04, Q12 / UC03, UC04, UC09, UC10 |
| AT05 | GĐ7: 100 người mua món cuối, đúng một lần thành công, kho không âm. Cập nhật kho cạnh tranh đặt/hủy không mất biến động nhờ transaction/khóa dòng/đọc sau khóa. | BR04, BR05 / Q04 / UC04, UC10 |
| AT06 | Giỏ hai người bán tạo hai đơn con, các dòng cùng người bán gom chung. Lỗi giữa chừng rollback đơn/kho/lượt/giỏ. Hai request cùng giỏ: sau thành công giỏ rỗng, không tạo lại. | BR06 / Q04, Q06 / UC03, UC04 |
| AT07 | Giá đổi lúc đặt: lỗi yêu cầu tải lại giỏ, không chốt giá mới âm thầm. Đổi giá sau đặt: đơn cũ/thanh toán/doanh thu giữ giá lúc đặt. | BR07 / Q04 / UC04, UC05, UC09, UC12 |
| AT08 | Chỉ người mua hủy trọn đơn con đã thanh toán và đang chờ xử lý; không hủy trước thanh toán, hủy lẻ dòng, hoặc hủy khi đang giao/đã nhận. Hoàn kho một lần, đơn khác giữ nguyên; ghi hoàn tiền giả lập. Hủy/bàn giao cạnh tranh đọc lại sau khóa. | BR08 / Q05, Q07, Q08 / UC06, UC11 |
| AT09 | Chỉ chủ dòng `da_nhan` đánh giá; sao 1–5 nguyên, bình luận tùy chọn ≤ 500, không hạn sau nhận; không sửa/xóa, gửi lặp/đồng thời không có bản thứ hai. | BR09 / Q08, Q10 / UC07 |
| AT10 | Hết hạn/dưới mức/hết lượt bị chặn; giờ `Asia/Ho_Chi_Minh`, 1 mã toàn sàn/lần, tiền cố định hoặc % có trần. Trừ lượt có khóa khi đặt, không vượt lượt cuối. Hủy một phần không hoàn; toàn bộ hủy trước giao hoàn một lần, cả hủy tuần tự/thanh toán thất bại. | BR10 / Q05, Q06 / UC04, UC05, UC06, UC15 |
| AT11 | Chủ gian hàng trùng người mua: chặn qua giỏ cũ/gọi trực tiếp. Tài khoản vừa mua/bán vẫn mua hàng chủ khác nếu đủ điều kiện. | BR11 / Q01 / UC03, UC04 |
| AT12 | Sai sở hữu không thao tác dữ liệu riêng. Thiếu lý do/tự khóa/khóa admin khác bị chặn; khóa hợp lệ chặn login, hủy phiên ở request sau, ẩn gian hàng, không đổi đơn cũ; admin được mở khóa. | Q11 / UC01, UC03–UC16 có dữ liệu riêng |
| AT13 | Hai nút thanh toán toàn lần: thành công → `cho_xu_ly`; thất bại hủy/hoàn kho ngay, không job quá hạn. Kết quả lặp không trừ/hoàn thêm/mở lại đơn hủy. Chỉ người bán `cho_xu_ly` → `dang_giao`, chỉ người mua `dang_giao` → `da_nhan`. | Q04–Q08 / UC05, UC11 |
| AT14 | Chỉ `da_nhan` tính giá lúc đặt × lượng, không trừ mã sàn; ngày hoàn thành `Asia/Ho_Chi_Minh`. Người bán xem của mình, admin toàn sàn/từng gian hàng; các trạng thái khác không tính. | BR06, BR07 / Q09 / UC12 |
| AT15 | Tìm tên full-text, lọc danh mục (gồm cả nhánh con)/giá, sắp giá tăng/giảm/mới nhất; hết kho hiện nhưng chặn mua, không giỏ khách. Danh mục dạng cây ≤ 4 cấp, tên duy nhất cùng cha; chặn vòng lặp/vượt quá 4 cấp/xóa cứng mục còn sản phẩm hoặc con. | Q03 / UC02, UC03, UC14 |
| AT16 | Trường bắt buộc rỗng/tên > 255/SĐT ngoài 10–11 chữ số hoặc chứa ký tự khác bị chặn. Nhận hàng đủ tên/SĐT/địa chỉ, VND nguyên/không thuế/ship 0. Demo chỉ seeder/Faker sinh tự động. | Q04, Q12 / các luồng nhập liệu |
| AT17 | Sản phẩm có thuộc tính phân loại: hai biến thể cùng tổ hợp giá trị bị chặn; biến thể thiếu giá trị, quá 3 thuộc tính, quá 20 thông số hoặc vượt độ dài bị chặn. Biến thể đã có đơn không sửa được giá trị phân loại, chỉ ngừng bán. Lọc nhiều giá trị cùng thuộc tính theo điều kiện hoặc, nhiều thuộc tính theo điều kiện và; thông số bổ sung hiển thị nhưng không dùng để lọc. | BR12 / Q13 / UC02, UC09 |

Kiểm thử MySQL thật, EXPLAIN ANALYZE, k6/demo rollback thuộc GĐ7 theo [kế hoạch thực hiện](plan.md); chỉ ghi kết quả sau khi chạy.

## 7. Quyết định Q01–Q13 đã chốt

| Mã | Quyết định đã chốt | Trạng thái |
|---|---|---|
| Q01 | Một tài khoản vừa mua vừa bán; tối đa 1 gian hàng/người bán. BR11: chủ gian hàng khác người mua. Admin seeder, không đăng ký web. Email cắt khoảng trắng, chuyển chữ thường; không xác minh email; mật khẩu tối thiểu 8 ký tự. | Đã duyệt |
| Q02 | Hồ sơ tên/mô tả/địa chỉ/SĐT, bị từ chối sửa/gửi lại. Chưa duyệt không tạo/đăng sản phẩm. Admin tạm khóa gian hàng: ẩn sản phẩm với khách mua mới, đơn cũ tiếp tục. Hàng đã có đơn chỉ ngừng bán/xóa mềm, không xóa cứng. | Đã duyệt |
| Q03 | Tìm tên full-text, lọc danh mục (chọn danh mục cha gồm cả các danh mục con cháu)/khoảng giá, sắp giá tăng/giảm/mới nhất. Hết kho vẫn hiện/khóa mua. Chỉ giỏ đăng nhập. Danh mục dạng cây ≤ 4 cấp, không vòng lặp, tên duy nhất cùng cha; còn sản phẩm/con không xóa cứng. | Đã duyệt |
| Q04 | Nhận hàng tên/SĐT/địa chỉ; VND nguyên, không thuế, ship 0. Giá đổi lúc đặt: báo tải lại giỏ. Chống đặt lặp bằng khóa giao dịch/kiểm tra giỏ rỗng trong transaction. Cập nhật kho `SELECT ... FOR UPDATE` không ghi đè mất biến động đặt/hủy. | Đã duyệt |
| Q05 | Giả lập toàn lần đặt, 2 nút thành công/thất bại. Trừ kho ngay lúc đặt; thất bại hủy/hoàn kho ngay, không job đếm ngược. Hủy đã thanh toán ghi đã hoàn tiền giả lập. | Đã duyệt |
| Q06 | Mã toàn sàn do admin; tiền cố định hoặc % có trần, tối đa 1 mã/lần. Mức tối thiểu trên tổng tiền hàng. Trừ lượt trong transaction đặt có khóa dòng; hủy toàn bộ trước giao hoàn lượt, hủy một phần không hoàn. Hạn `Asia/Ho_Chi_Minh`. | Đã duyệt |
| Q07 | Chỉ người mua hủy trọn đơn con đã thanh toán ở `cho_xu_ly`, không hủy trước thanh toán hoặc hủy lẻ dòng; đơn con khác giữ nguyên, đơn tổng hiển thị trạng thái tổng hợp. | Cập nhật theo quyết định người dùng ngày 2026-12-16; chờ nhóm nghiệm thu |
| Q08 | `cho_thanh_toan` → `cho_xu_ly` sau thanh toán thành công → `dang_giao` khi người bán bàn giao, khóa hủy → `da_nhan` khi người mua xác nhận, mở đánh giá. Người mua chỉ chủ động hủy từ `cho_xu_ly`; hệ thống có thể hủy từ `cho_thanh_toan` khi thanh toán thất bại. Không giao thất bại/đổi trả. | Đã duyệt; Q07 được cập nhật ngày 2026-12-16 |
| Q09 | Doanh thu ở `da_nhan`, tổng giá lúc đặt × số lượng, không trừ mã toàn sàn vì sàn chịu. Kỳ theo ngày hoàn thành `Asia/Ho_Chi_Minh`. Người bán xem của mình, admin toàn sàn/từng gian hàng. | Đã duyệt |
| Q10 | 1–5 sao nguyên, bình luận tùy chọn ≤ 500 ký tự, không hạn thời gian sau nhận; không sửa/xóa, đúng 1 đánh giá/dòng theo BR09. | Đã duyệt |
| Q11 | Khóa bắt buộc lý do, chặn login mới/hủy phiên ở request tiếp theo. Đơn cũ tiếp tục, gian hàng chủ bị khóa tạm ẩn. Admin mở khóa được; không tự khóa/khóa admin khác. | Đã duyệt |
| Q12 | Trường bắt buộc không rỗng, tên ≤ 255, giá/số lượng nguyên dương, số lượng đặt 1–999; SĐT 10–11 số. Demo sinh tự động seeder/Faker, không dữ liệu cá nhân thật. Tồn kho vẫn được 0 theo BR04. | Đã duyệt |
| Q13 | Thuộc tính biến thể gồm hai loại. (1) Thuộc tính phân loại (màu, kích cỡ, dung lượng...): người bán khai báo tối đa 3 tên thuộc tính cho mỗi sản phẩm, mỗi biến thể có đúng một giá trị cho mỗi thuộc tính đó; dùng để phân biệt biến thể và để người mua lọc; tổ hợp giá trị không trùng giữa các biến thể cùng sản phẩm (BR12). (2) Thông số bổ sung: tối đa 20 cặp tên–giá trị tự do mỗi sản phẩm, chỉ hiển thị, không lọc, không ràng buộc. Tên và giá trị được cắt khoảng trắng đầu/cuối; tên thuộc tính so sánh không phân biệt hoa thường để lọc được giữa các sản phẩm. Biến thể đã có đơn: không sửa giá trị thuộc tính phân loại, chỉ ngừng bán. Cách lưu trong CSDL do nhóm quyết định ở GĐ2. | Đã duyệt |

Các quyết định chưa chỉ định công thức phân bổ/làm tròn giảm giá toàn sàn giữa đơn con hoặc tên từng trạng thái tổng hợp của đơn tổng. Tài liệu không tự thêm công thức/nhãn: khi triển khai phải giữ VND nguyên, hủy độc lập, hoàn lượt Q06, ghi hoàn tiền giả lập Q05 và doanh thu Q09.

## 8. Chuyển trạng thái đơn con theo Q05–Q08

| Trước | Sau | Tác nhân / điều kiện | Tác động |
|---|---|---|---|
| Chưa có đơn | `cho_thanh_toan` | Người mua đặt thành công | Trừ kho/lượt mã trong transaction, làm rỗng giỏ. |
| `cho_thanh_toan` | `cho_xu_ly` | Người mua chọn thanh toán thành công toàn lần | Ghi thanh toán, không trừ kho/lượt lại. |
| `cho_thanh_toan` | `da_huy` | Hệ thống xử lý nút thanh toán thất bại | Hoàn kho ngay, hoàn lượt mã một lần khi toàn bộ đơn con bị hủy. |
| `cho_xu_ly` | `dang_giao` | Người bán bàn giao | Khóa hủy theo BR08. |
| `cho_xu_ly` | `da_huy` | Người mua hủy đơn con đã thanh toán | Hoàn kho, ghi hoàn tiền giả lập phần hủy, xét lượt theo Q06. |
| `dang_giao` | `da_nhan` | Người mua xác nhận đã nhận | Ngày hoàn thành, đánh giá, doanh thu. |

Không hủy từ `dang_giao`/`da_nhan`, mở lại `da_huy`, giao thất bại/đổi trả. Đơn tổng phản ánh các đơn con, không buộc các shop giao/hủy/hoàn thành đồng thời. Khóa tài khoản/gian hàng không tự chuyển trạng thái đơn.

## 9. Câu trả lời vấn đáp do người duyệt cung cấp

1. **Vì sao tách đơn con theo người bán?** “Tách đơn con theo người bán vì một lần mua khách có thể gom hàng của nhiều shop khác nhau. Tách ra để mỗi shop tự giao và cập nhật trạng thái riêng, khách muốn hủy đồ của shop này thì đơn của shop kia vẫn giao bình thường.”
2. **Hủy cùng lúc bàn giao xử lý thế nào?** “Khi khách bấm hủy cùng lúc shop bấm giao hàng, mình dùng transaction và khóa dòng dữ liệu trong MySQL để xử lý tuần tự. Thao tác nào vào trước thì đổi trạng thái trước, thao tác vào sau đọc lại trạng thái mới sẽ bị chặn nếu không còn hợp lệ.”
3. **Khi nào ghi nhận doanh thu?** “Ghi nhận doanh thu khi đơn con chuyển sang trạng thái đã nhận hàng thành công, vì trước mốc đó đơn vẫn có thể bị hủy.”

Đối chiếu khi vấn đáp: “vào trước” ở câu 2 là lấy được khóa và cập nhật hợp lệ trước, không chỉ thứ tự bấm nút. Ở câu 3, quyền hủy đã hết từ `dang_giao` theo BR08/Q08; doanh thu vẫn chỉ ghi ở `da_nhan` theo Q09. Không phải mọi trạng thái trước `da_nhan` đều được hủy.

## 10. Xác nhận duyệt và điểm dừng

- **Trạng thái duyệt GĐ1: Đã duyệt ngày 2026-12-13** (16 use case, BR01–BR11, Q01–Q12).
- **Cập nhật duyệt ngày 2026-12-15:** Đã chốt duyệt BR12, Q13, các chỉnh sửa UC02/UC09, AT17 và cập nhật cây danh mục tối đa 4 cấp (Q03, UC14, AT15).
- Mã, seeder, transaction, khóa dòng, test nêu ở đây là yêu cầu cho giai đoạn triển khai; chưa thực hiện trong lần sửa tài liệu này.
- Công nghệ/yêu cầu khác theo [kế hoạch thực hiện](plan.md) và [README](../README.md); không thêm thư viện/sửa lược đồ.
- Nhóm đã tự xây dựng ERD và thực hiện chuẩn hóa. [Hồ sơ thiết kế GĐ2](erd/design.md) ghi nhận trưởng nhóm duyệt ngày 2026-12-15.
