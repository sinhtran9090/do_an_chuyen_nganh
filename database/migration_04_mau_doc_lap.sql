-- Dành cho CSDL đã import: bổ sung các tổ hợp màu × bộ nhớ còn thiếu. Cần đã chạy migration_03 (cột GiaGoc).
USE phonestore;

-- Mỗi điện thoại có đủ MỌI màu cho MỌI cấu hình RAM/bộ nhớ (để khách chọn màu độc lập với bộ nhớ).
-- Giá lấy theo cấu hình (màu không đổi giá); phiên bản mới thêm tồn kho mẫu = 10, chỉnh lại trong Quản trị > Nhập kho.
-- An toàn khi chạy lại: chỉ thêm tổ hợp còn thiếu, không sửa/xóa phiên bản hiện có.
INSERT INTO bienthe (MaDT, MauSac, RAM, BoNho, GiaBan, GiaGoc, SoLuongTon)
SELECT m.MaDT, c.MauSac, m.RAM, m.BoNho, m.GiaBan, m.GiaGoc, 10
FROM (SELECT MaDT, RAM, BoNho, MIN(GiaBan) AS GiaBan, MIN(GiaGoc) AS GiaGoc FROM bienthe GROUP BY MaDT, RAM, BoNho) m
JOIN (SELECT DISTINCT MaDT, MauSac FROM bienthe) c ON c.MaDT = m.MaDT
WHERE NOT EXISTS (SELECT 1 FROM bienthe x WHERE x.MaDT = m.MaDT AND x.MauSac = c.MauSac AND x.RAM = m.RAM AND x.BoNho = m.BoNho);
