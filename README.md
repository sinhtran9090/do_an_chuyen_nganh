# PhoneStore – Website bán điện thoại

Đồ án chuyên ngành: website bán điện thoại viết bằng PHP thuần (PDO) và MySQL.

## Chức năng chính
**Khách hàng:** đăng ký, đăng nhập, quên mật khẩu, tìm kiếm và lọc theo hãng, giỏ hàng, đặt hàng (COD hoặc chuyển khoản), theo dõi và hủy đơn, đánh giá, tra cứu bảo hành theo IMEI.

**Quản trị viên:** thống kê, xử lý đơn hàng, nhập IMEI khi giao, quản lý hãng, điện thoại, hình ảnh, nhập kho và tài khoản.

## Cài đặt
1. Cài WampServer và Git, rồi bật WampServer.
2. Tải mã nguồn:
   ```bash
   cd C:\wamp64\www
   git clone https://github.com/sinhtran9090/do_an_chuyen_nganh.git phonestore
   ```
3. Mở phpMyAdmin, vào tab Import và chọn `database/phonestore.sql`.
4. Kiểm tra thông tin kết nối trong `config/db.php`.
5. Truy cập `http://localhost/phonestore/`.

## Tài khoản mẫu
| Vai trò | Email | Mật khẩu |
|---|---|---|
| Quản trị viên | admin@phonestore.local | `Admin@123` |
| Khách hàng | khach@phonestore.local | `Khach@123` |

## Lưu ý
- Thư đặt lại mật khẩu được ghi vào `storage/mail.log` (không gửi email thật).
- Thông tin chuyển khoản trong `config/db.php` là dữ liệu mẫu.
- Giao diện dùng Font Awesome và phông chữ qua CDN nên cần Internet để hiển thị đầy đủ.