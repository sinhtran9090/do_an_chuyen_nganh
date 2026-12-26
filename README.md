# PhoneStore – Website bán điện thoại (PHP + MySQL)

Website bán điện thoại viết bằng PHP thuần (PDO), chạy trên WampServer/XAMPP.

## Cài đặt nhanh
1. Chép thư mục dự án vào `www` (Wamp) hoặc `htdocs` (XAMPP).
2. Import `database/phonestore.sql` (phpMyAdmin → Import). File này tự tạo CSDL `phonestore`.
3. Kiểm tra thông tin kết nối trong `config/db.php` (mặc định `root`, mật khẩu rỗng).
4. Mở `http://localhost/<tên-thư-mục>/`.

| Vai trò | Email | Mật khẩu |
|---|---|---|
| Admin | admin@phonestore.local | `Admin@123` |
| Khách | khach@phonestore.local | `Khach@123` |

## Kết quả kiểm tra ban đầu
**Đã có sẵn:** trang chủ (lọc hãng, tìm kiếm), giới thiệu, đăng ký, đăng nhập (khóa 15 phút khi sai 5 lần, CSRF, bcrypt), phân quyền Admin/Khách, trang 403.

**Còn thiếu / lỗi (theo thứ tự ưu tiên):**
1. Thiếu file `phonestore.sql` → không chạy được. 
2. Không có trang chi tiết sản phẩm (thẻ sản phẩm không bấm được).
3. Giỏ hàng chỉ là nút `#` (bảng `giohang`, `ct_giohang` đã có nhưng chưa dùng).
4. Chưa có đặt hàng / thanh toán (COD, chuyển khoản).
5. Chưa có lịch sử đơn hàng và hủy đơn.
6. Chưa có đánh giá sản phẩm (chỉ hiển thị điểm trung bình).
7. Trang admin chỉ là trang trống: chưa có xử lý đơn, nhập kho, quản lý điện thoại, thống kê.
8. Chưa có trang tài khoản cá nhân / đổi mật khẩu.
9. Dọn dẹp: thư mục rác tên `{includes,config,...}` và `navbar.php` trùng ở thư mục gốc (bản gốc thiếu link Quản trị/Đăng ký).

## Nhật ký hoàn thành

### ✅ 1. CSDL `phonestore.sql` + dọn dẹp dự án
- Tạo `database/phonestore.sql`: 13 bảng (`vaitro, nguoidung, hang, dienthoai, bienthe, hinhanh, danhgia, giohang, ct_giohang, donhang, ct_donhang, phieunhap, ct_phieunhap`) khớp với cột mà code hiện có đang dùng, kèm dữ liệu mẫu (4 hãng, 8 điện thoại, 15 phiên bản, 2 tài khoản).
- Xóa các thư mục rác; hợp nhất `navbar.php` vào `includes/navbar.php` (có link *Quản trị* cho admin và *Đăng ký*).

### ✅ 2. Nền tảng dùng chung (`config/db.php`, `includes/navbar.php`, `style.css`)
- Thêm hàm tiện ích: `redirect`, `flash` (thông báo 1 lần), `csrf_field`, `csrf_or_die`, `status_badge`, `get_cart_id`, `cart_items`, `cancel_order` (hủy đơn + hoàn kho, dùng transaction), `advance_order` (chuyển trạng thái theo luồng hợp lệ).
- Thanh điều hướng: nút giỏ hàng trỏ tới `cart.php`, tên người dùng trỏ tới `profile.php`, thêm link *Đơn hàng*, hiển thị thông báo flash.

### ✅ 3. Trang chi tiết sản phẩm `product.php`
- Hiển thị ảnh, hãng, mô tả, điểm đánh giá trung bình, danh sách phiên bản (màu / RAM / bộ nhớ) kèm giá và tồn kho; phiên bản hết hàng bị vô hiệu hóa.
- Trang chủ: ảnh và tên sản phẩm giờ bấm được để vào trang chi tiết. Mã sản phẩm sai / đã ẩn → trả 404.

### ✅ 4. Giỏ hàng `cart.php`
- Thêm vào giỏ (giới hạn theo tồn kho), sửa số lượng (nhập 0 = xóa), xóa từng dòng, tính tổng tiền; cảnh báo dòng hết hàng/ngừng bán và chặn thanh toán.
- Chưa đăng nhập mà bấm “Thêm vào giỏ” → chuyển sang đăng nhập rồi quay lại đúng trang sản phẩm. Mọi thao tác POST đều kiểm tra CSRF.

### ✅ 5. Đánh giá sản phẩm (trong `product.php`)
- Chỉ khách có đơn **Hoàn thành** chứa sản phẩm đó mới được đánh giá (1–5 sao + nhận xét); mỗi người một đánh giá, gửi lại sẽ cập nhật.

### ✅ 6. Đặt hàng / thanh toán `checkout.php`
- Form thông tin nhận hàng (tự điền từ tài khoản), chọn **COD** hoặc **chuyển khoản**, kiểm tra dữ liệu phía server.
- Đặt hàng trong **một transaction**: khóa dòng tồn kho (`FOR UPDATE`), kiểm tra còn hàng/đang bán, tạo `donhang` + `ct_donhang` (lưu giá tại thời điểm mua), trừ kho, xóa giỏ. Hết hàng giữa chừng → rollback và báo lỗi.
- ⚠️ Cần sửa hằng `BANK_INFO` trong `config/db.php` thành số tài khoản thật (hiện là giá trị mẫu).

### ✅ 7. Đơn hàng của khách `orders.php`
- Danh sách đơn, chi tiết đơn (sản phẩm, giá lúc mua, địa chỉ, trạng thái, hướng dẫn chuyển khoản cho đơn CK).
- Khách tự **hủy đơn** khi còn “Chờ xác nhận”; tồn kho được hoàn lại tự động.

### ✅ 8. Tài khoản cá nhân `profile.php`
- Sửa họ tên / SĐT / địa chỉ (báo lỗi trùng SĐT), đổi mật khẩu (xác nhận mật khẩu cũ, cùng quy tắc mạnh như khi đăng ký).

### ✅ 9. Trang quản trị: tổng quan `admin.php` + xử lý đơn `admin_orders.php`
- Tổng quan: số đơn theo trạng thái, doanh thu tháng / tổng (chỉ tính đơn Hoàn thành), top bán chạy, cảnh báo tồn kho ≤ 5, đơn mới nhất. Có thanh điều hướng `includes/admin_nav.php`.
- Xử lý đơn: lọc theo trạng thái, xem chi tiết, chuyển trạng thái đúng luồng *Chờ xác nhận → Đã xác nhận → Đang giao → Hoàn thành*; hủy đơn ở bước 1–2 sẽ hoàn kho.

### ✅ 10. Quản lý điện thoại `admin_phones.php`, `admin_phone_edit.php`
- Danh sách tất cả mẫu (kể cả đã ẩn), ẩn/hiện nhanh, thêm hãng mới.
- Thêm/sửa điện thoại (tên, hãng, mô tả, ảnh chính theo đường dẫn `assets/img/...`), quản lý phiên bản: thêm màu/RAM/bộ nhớ, sửa giá, xóa (chặn nếu đã có đơn/phiếu nhập → nên ẩn sản phẩm).

### ✅ 11. Nhập kho `admin_stock.php`
- Lập phiếu nhập (`phieunhap` + `ct_phieunhap`) và cộng tồn kho trong một transaction; xem 20 phiếu gần nhất.

### ✅ 12. Quản lý người dùng `admin_users.php`
- Xem danh sách, khóa/mở khóa tài khoản, gỡ “tạm khóa đăng nhập” (sai mật khẩu 5 lần); không cho tự khóa chính mình.

### ✅ 13. Rà soát lại & sửa lệch so với README (đợt 2)
- `includes/navbar.php` **chưa** được cập nhật như mục 2 đã ghi: nút giỏ hàng vẫn là `#`, thiếu link *Đơn hàng*, tên người dùng chưa trỏ tới `profile.php`, chưa hiện thông báo flash. Đã sửa đủ.
- `product.php`: điểm trung bình trước đây chỉ tính trên 30 đánh giá mới nhất → nay tính trên toàn bộ bằng `AVG/COUNT`.
- `database/phonestore.sql`: thêm ảnh mẫu (`iphone15.png` → iPhone 15, `oppo.png` → OPPO Find X7 Ultra) vì trước đó 2 ảnh trong `assets/img/` không gắn với sản phẩm nào.

### ✅ 14. Đăng xuất bằng POST + CSRF
- Nút *Đăng xuất* là form POST tới `login.php` (kiểm tra CSRF); bỏ `login.php?logout=1`.

### ✅ 15. Phân trang
- Trang chủ (12 sản phẩm/trang, giữ nguyên bộ lọc hãng/tìm kiếm), đơn hàng của khách, quản lý đơn, quản lý điện thoại, quản lý người dùng (20 dòng/trang). Hàm dùng chung `pager()` trong `config/db.php`.

### ✅ 16. Tải ảnh từ trình duyệt (`admin_phone_edit.php`)
- Chọn file JPG/PNG/WEBP/GIF ≤ 2 MB; kiểm tra bằng `getimagesize` (không tin phần mở rộng), đặt tên ngẫu nhiên, lưu vào `assets/img/uploads/` (có `.htaccess` chặn chạy `.php`). Vẫn giữ ô nhập đường dẫn thủ công.

### ✅ 17. Quên mật khẩu (`forgot.php`, `reset.php`)
- Nhập email → tạo token ngẫu nhiên (chỉ lưu bản băm SHA-256 trong bảng `datlai_mk`), hiệu lực 30 phút, dùng một lần; luôn báo cùng một thông điệp để không lộ email nào đã đăng ký; giới hạn 1 yêu cầu/phút/tài khoản. Đặt lại xong sẽ gỡ khóa đăng nhập tạm thời.
- Thư gửi theo `MAIL_MODE` trong `config/db.php`: `'log'` (mặc định) ghi thư vào `storage/mail.log` để chạy thử trên Wamp/XAMPP (không cần máy chủ mail); đổi sang `'mail'` khi đã cấu hình gửi thư thật. Đặt `APP_URL` khi triển khai lên tên miền thật.

### ✅ 18. Quản lý IMEI từng máy + tra cứu bảo hành (`baohanh.php`)
- **Quy trình đã chốt:** IMEI được nhập **lúc giao hàng**. Khi đơn ở “Đã xác nhận”, admin phải nhập IMEI cho *từng máy* rồi mới chuyển được sang “Đang giao” (`ship_order()` – một transaction: kiểm tra đủ số lượng, 15 chữ số + mã kiểm tra Luhn, không trùng trong đơn và không trùng với máy khác). Vì vậy đơn đã giao không thể bị hủy/hoàn kho nhầm.
- Khách thấy IMEI trong chi tiết đơn (khi Đang giao/Hoàn thành); trang `baohanh.php` tra cứu theo IMEI, hiển thị sản phẩm, ngày giao và hạn bảo hành (`WARRANTY_MONTHS`, mặc định 12 tháng), không lộ thông tin khách.

## Nâng cấp từ bản cũ
Nếu đã import `phonestore.sql` bản cũ, **không import lại** (sẽ mất dữ liệu): chỉ import `database/migration_02_imei_quenmk.sql` để thêm bảng `imei_may`, `datlai_mk` và ảnh mẫu. Cài mới thì import `phonestore.sql` như bình thường.

## Chưa làm / cần quyết định thêm
- **Thanh toán online thật (VNPay/MoMo…)**: cần tài khoản merchant (mã đơn vị, khóa bí mật, URL callback đăng ký với nhà cung cấp) nên chưa thể làm; hiện vẫn là COD và chuyển khoản thủ công, admin tự xác nhận đơn.
- **Sửa `BANK_INFO`** trong `config/db.php` thành số tài khoản thật.
- Xóa ảnh cũ trong `assets/img/uploads/` khi thay ảnh (hiện file cũ vẫn nằm lại trên đĩa).

## Lưu ý kiểm thử
Môi trường phát triển không có PHP/MySQL nên mã **chưa được chạy thử thực tế**; mới được rà soát thủ công (cân bằng cú pháp, truy vấn, luồng). Hãy import SQL và chạy thử các luồng: đăng ký → thêm giỏ → đặt hàng → admin xác nhận → **nhập IMEI & giao** → hoàn thành → khách đánh giá → admin nhập kho; quên mật khẩu (đọc liên kết trong `storage/mail.log`); tải ảnh sản phẩm; tra cứu bảo hành bằng IMEI. Bản đợt 2 cũng mới chỉ được rà soát thủ công (đã kiểm tra cân bằng ngoặc và thuật toán IMEI/Luhn).

### ✅ 14. Giao diện theo ảnh mẫu (đợt 3)
> **Nếu đã import CSDL từ trước:** chạy `database/migration_03_giaodien.sql` **một lần** (thêm cột `bienthe.GiaGoc`, `dienthoai.ThongSo` + dữ liệu mẫu). Import mới `phonestore.sql` thì đã có sẵn.
- **Trang chi tiết `product.php`**: chọn *Bộ nhớ* và *Màu sắc* bằng nút (màu hết hàng bị mờ, ghi “Hết hàng”), giá đổi theo phiên bản, giá gốc gạch ngang + % giảm, nhãn *Sẵn hàng / Sắp cháy hàng* (tồn ≤ 5), nút +/- số lượng (tối đa 5 máy/đơn), khung *Khuyến mãi* (sửa ở hằng `PROMOS`), nút **Mua ngay** (thêm giỏ rồi sang thanh toán), **Thêm vào giỏ**, nút gọi hotline.
- **Thông số kỹ thuật**: bảng tóm tắt + hộp thoại *Xem thêm cấu hình chi tiết* (nhóm theo Màn hình / Hiệu năng / Camera…). Nhập trong Quản trị > Sửa điện thoại, mỗi dòng `Nhóm|Tên|Giá trị`.
- **Đánh giá & bình luận**: bố cục 2 cột, chấm sao bằng cách bấm ngôi sao. Vẫn chỉ khách có đơn *Hoàn thành* mới được đánh giá.
- **Sản phẩm liên quan** (cùng hãng trước) và **thẻ sản phẩm mới** ở trang chủ: dải “Giảm …₫ / Sắp cháy hàng”, chấm màu, 3 thông số nổi bật, giá + giá gốc + %, trạng thái hàng.
- **Giỏ hàng `cart.php`**: dạng bảng + khung tóm tắt; tích chọn từng máy để thanh toán hoặc xóa, nút +/- tự cập nhật; phí giao hàng sửa ở `PHI_GIAO_HANG` (`config/db.php`); ghi chú tối đa 5 máy/sản phẩm (kiểm tra cả ở `checkout.php`).
- Admin: nhập **giá gốc** từng phiên bản và **thông số** (`admin_phone_edit.php`).
- Chưa làm (cần đổi cấu trúc đơn hàng): gói bảo hành VIP/SVIP tính phí, khuyến mãi theo mã. Thông số mẫu chỉ để trình diễn.
- **Màu độc lập với bộ nhớ:** chọn màu không làm đổi bộ nhớ (và ngược lại). Chạy `database/migration_04_mau_doc_lap.sql` (sau migration_03) để bổ sung đủ tổ hợp màu × bộ nhớ cho các máy hiện có (phiên bản thêm mới có tồn kho mẫu = 10). Máy tự thêm trong Quản trị: thêm đủ phiên bản cho từng màu của từng cấu hình; thiếu tổ hợp nào thì màu đó hiện “Không có”.
- Chọn *Bộ nhớ* và *Màu sắc* hoàn toàn riêng: đổi bên này không làm đổi bên kia. Tổ hợp chưa có phiên bản/hết hàng vẫn chọn xem được nhưng hiện “Hết hàng” và khóa nút mua; không cần migration_04 (file đó chỉ để thêm tồn kho mẫu cho đủ tổ hợp).

### ✅ 19. Giao diện tông đỏ kiểu “dienthoaihay” (đợt 4) – không cần sửa CSDL
- **Khung chung** (`includes/header.php`, `navbar.php`, `footer.php`): thanh tiện ích đỏ đậm (Tra cứu bảo hành / Hệ thống cửa hàng / Tra cứu đơn hàng), header đỏ dính trên cùng gồm logo, nút **Danh mục** (lưới các hãng lấy từ bảng `hang`), ô tìm kiếm có **gợi ý trực tiếp** (`search.php` trả JSON), hotline, menu tài khoản, nút giỏ hàng có số lượng; thanh danh mục hãng bên dưới; chân trang 4 cột.
- **Trang chủ `index.php`**: banner hình ảnh 5 máy hot + thanh tab (tự chuyển 5 giây, kéo/vuốt để chuyển; ảnh nền `assets/img/banners/nen-1…5.jpg`, ảnh banner riêng cho một máy đặt tên `sp-<MaDT>.jpg`, cỡ gợi ý 1920 × 640), dải 3 cam kết, khung đỏ **“Máy hot tháng này!”** (lọc Tất cả / Đang giảm giá / Bán chạy), **chuyên mục theo từng hãng** (sắp xếp Mới nhất / Bán chạy / Rẻ nhất, “Xem tất cả”). Khi lọc hãng / tìm kiếm / sắp xếp: khung kết quả có ô sắp xếp (giá tăng, giá giảm, giảm sâu nhất), chip chọn hãng, “Xóa lọc”, phân trang.
- **Thẻ sản phẩm** mới: nhãn góc (Giảm …₫ / Sắp cháy hàng / Bán chạy / Tạm hết hàng), khung thông số Màn – Chip – Pin, giá + giá gốc + %, chấm màu, sao đánh giá, trạng thái kho. Máy chưa có ảnh hiển thị hình điện thoại minh họa bằng CSS.
- Thông tin cửa hàng sửa trong `config/db.php`: `SHOP_SLOGAN`, `HOTLINE`, `HOTLINE_KT`, `OPEN_HOURS`, `SHOP_EMAIL`, `STORES` (danh sách cơ sở, hiện ở chân trang và trang Giới thiệu `#cua-hang`).
- Biểu tượng dùng Font Awesome và phông Inter qua CDN (cần Internet khi xem).

### ✅ 20. Ảnh riêng từng phiên bản + tải nhiều ảnh cùng lúc (đợt 5)
> **CSDL đã có:** import `database/migration_05_anh_phien_ban.sql` **một lần** (thêm cột `hinhanh.MaBT`). Cài mới bằng `phonestore.sql` thì đã có sẵn.
- `hinhanh.MaBT`: NULL = ảnh chung của máy; có giá trị = ảnh riêng của phiên bản đó (xóa phiên bản thì ảnh riêng bị xóa theo).
- **Quản trị → Điện thoại → Sửa**:
  - Bảng *Phiên bản* có cột **Ảnh riêng**: nút **+ Ảnh** chọn nhiều ảnh là tải lên ngay cho đúng phiên bản đó; khi thêm phiên bản mới cũng chọn ảnh kèm được.
  - Khung **Hình ảnh**: chọn/kéo-thả nhiều ảnh (xem trước, cảnh báo ảnh > 2 MB), gắn cho *Ảnh chung*, *mọi phiên bản cùng màu* hoặc *một phiên bản*; có thể nhập đường dẫn ảnh có sẵn (mỗi dòng một ảnh).
  - Mỗi ảnh: **★ Đầu** (đưa lên đầu nhóm), chuyển sang phiên bản khác, xóa; đánh dấu nhiều ảnh rồi **Xóa các ảnh đã đánh dấu**. File trong `assets/img/uploads/` bị xóa khỏi đĩa khi không còn dùng.
- **Trang sản phẩm**: chọn bộ nhớ/màu thì bộ ảnh đổi theo phiên bản (ảnh riêng → ảnh phiên bản cùng màu → ảnh chung), có nút ‹ › và ảnh nhỏ. Giỏ hàng hiện ảnh của đúng phiên bản đã chọn.
- Giới hạn của PHP: mỗi ảnh ≤ 2 MB (`upload_max_filesize`), tổng một lần ≤ `post_max_size` (Wamp/XAMPP mặc định 8M) và ≤ 20 file (`max_file_uploads`). Muốn tải nhiều ảnh lớn hơn mỗi lần thì tăng `post_max_size` trong `php.ini` rồi khởi động lại Apache.

### ✅ 21. Tìm kiếm trong trang quản trị (đợt 6) – không cần sửa CSDL
- **Tổng quan** (`admin.php`): ô tìm nhanh, trả về 5 kết quả mỗi loại (khách hàng, điện thoại, đơn hàng) kèm link “Xem tất cả”.
- **Người dùng**: tìm theo họ tên, email, SĐT, địa chỉ, mã; lọc vai trò (Khách/Admin) và trạng thái (Hoạt động/Đã khóa).
- **Điện thoại**: tìm theo tên máy, hãng, màu phiên bản, mã; lọc hãng, hiển thị (Đang bán/Đã ẩn), tồn kho (Còn hàng / Sắp hết / Hết hàng).
- **Đơn hàng**: tìm theo mã đơn (`12` hoặc `#12`), tên/SĐT/địa chỉ người nhận, email tài khoản, tên máy trong đơn, IMEI đã giao; lọc phương thức thanh toán; các tab trạng thái giữ nguyên từ khóa.
- **Nhập kho**: ô lọc nhanh danh sách phiên bản khi lập phiếu (gõ không dấu vẫn được, vd “oppo nau”); tìm phiếu nhập theo số phiếu, tên máy, màu, ghi chú/nhà cung cấp, người lập.
- Từ khóa được tô vàng trong kết quả; phân trang giữ nguyên bộ lọc; bấm Khóa/Ẩn xong vẫn ở lại kết quả đang lọc. Ký tự `%` và `_` được tìm đúng nghĩa đen (`like_param()` trong `config/db.php`).

### ✅ 22. Quản lý hãng: đổi tên, xóa (không cần sửa CSDL)
- **Quản trị → Điện thoại → “Quản lý hãng”** (bấm để mở): mỗi hãng có số điện thoại (bấm để lọc), ô đổi tên và nút **Xóa**.
- Chỉ xóa được hãng **chưa có điện thoại nào** (kể cả máy đã ẩn). Hãng còn máy: chuyển máy sang hãng khác (Sửa → Hãng) rồi mới xóa, hoặc giữ hãng và ẩn máy.
