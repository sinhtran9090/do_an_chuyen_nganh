-- PhoneStore – lược đồ CSDL + dữ liệu mẫu (MySQL 5.7+/MariaDB 10.3+)
-- Import: phpMyAdmin > Import, hoặc: mysql -u root < database/phonestore.sql
-- Tài khoản mẫu:  admin@phonestore.local / Admin@123   |   khach@phonestore.local / Khach@123
CREATE DATABASE IF NOT EXISTS phonestore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE phonestore;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS imei_may, datlai_mk, ct_phieunhap, phieunhap, ct_donhang, donhang, ct_giohang, giohang, danhgia, hinhanh, bienthe, dienthoai, hang, nguoidung, vaitro;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE vaitro (
  MaVT   TINYINT PRIMARY KEY,
  TenVT  VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE nguoidung (
  MaND        INT AUTO_INCREMENT PRIMARY KEY,
  HoTen       VARCHAR(100) NOT NULL,
  Email       VARCHAR(150) NOT NULL UNIQUE,
  SoDienThoai VARCHAR(11)  NULL UNIQUE,
  DiaChi      VARCHAR(255) NULL,
  MatKhauBam  VARCHAR(255) NOT NULL,
  TrangThai   TINYINT NOT NULL DEFAULT 1,          -- 1 = hoạt động, 0 = bị khóa
  SoLanSaiMK  INT NOT NULL DEFAULT 0,
  KhoaDen     DATETIME NULL,
  MaVT        TINYINT NOT NULL,
  NgayTao     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (MaVT) REFERENCES vaitro(MaVT)
) ENGINE=InnoDB;

CREATE TABLE hang (
  MaHang  INT AUTO_INCREMENT PRIMARY KEY,
  TenHang VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE dienthoai (
  MaDT      INT AUTO_INCREMENT PRIMARY KEY,
  TenDT     VARCHAR(150) NOT NULL,
  MaHang    INT NOT NULL,
  MoTa      TEXT NULL,
  ThongSo   TEXT NULL,                             -- mỗi dòng: Nhóm|Tên thông số|Giá trị
  TrangThai TINYINT NOT NULL DEFAULT 1,            -- 1 = đang bán, 0 = ẩn
  FOREIGN KEY (MaHang) REFERENCES hang(MaHang)
) ENGINE=InnoDB;

CREATE TABLE bienthe (                              -- phiên bản: màu + RAM + bộ nhớ
  MaBT       INT AUTO_INCREMENT PRIMARY KEY,
  MaDT       INT NOT NULL,
  MauSac     VARCHAR(40) NOT NULL,
  RAM        SMALLINT NOT NULL,                     -- GB
  BoNho      SMALLINT NOT NULL,                     -- GB
  GiaBan     DECIMAL(12,0) NOT NULL,
  GiaGoc     DECIMAL(12,0) NULL,                    -- giá niêm yết trước giảm (NULL = không giảm giá)
  SoLuongTon INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_bt (MaDT, MauSac, RAM, BoNho),
  CHECK (SoLuongTon >= 0),
  FOREIGN KEY (MaDT) REFERENCES dienthoai(MaDT) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE hinhanh (
  MaHA      INT AUTO_INCREMENT PRIMARY KEY,
  MaDT      INT NOT NULL,
  MaBT      INT NULL,                                -- NULL = ảnh chung của điện thoại; có giá trị = ảnh riêng của phiên bản đó
  DuongDan  VARCHAR(255) NOT NULL,                  -- ví dụ assets/img/iphone-15.jpg
  LaAnhChinh TINYINT NOT NULL DEFAULT 0,             -- 1 = ảnh đại diện (đứng đầu) trong nhóm ảnh của nó
  INDEX (MaBT),
  FOREIGN KEY (MaDT) REFERENCES dienthoai(MaDT) ON DELETE CASCADE,
  FOREIGN KEY (MaBT) REFERENCES bienthe(MaBT) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE danhgia (
  MaDG    INT AUTO_INCREMENT PRIMARY KEY,
  MaDT    INT NOT NULL,
  MaND    INT NOT NULL,
  SoSao   TINYINT NOT NULL,
  NoiDung VARCHAR(1000) NULL,
  NgayTao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_dg (MaDT, MaND),
  CHECK (SoSao BETWEEN 1 AND 5),
  FOREIGN KEY (MaDT) REFERENCES dienthoai(MaDT) ON DELETE CASCADE,
  FOREIGN KEY (MaND) REFERENCES nguoidung(MaND) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE giohang (
  MaGH INT AUTO_INCREMENT PRIMARY KEY,
  MaND INT NOT NULL UNIQUE,
  FOREIGN KEY (MaND) REFERENCES nguoidung(MaND) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE ct_giohang (
  MaGH    INT NOT NULL,
  MaBT    INT NOT NULL,
  SoLuong INT NOT NULL,
  PRIMARY KEY (MaGH, MaBT),
  CHECK (SoLuong > 0),
  FOREIGN KEY (MaGH) REFERENCES giohang(MaGH) ON DELETE CASCADE,
  FOREIGN KEY (MaBT) REFERENCES bienthe(MaBT) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE donhang (
  MaDH         INT AUTO_INCREMENT PRIMARY KEY,
  MaND         INT NOT NULL,
  NguoiNhan    VARCHAR(100) NOT NULL,
  SDTNhan      VARCHAR(11)  NOT NULL,
  DiaChiNhan   VARCHAR(255) NOT NULL,
  GhiChu       VARCHAR(500) NULL,
  PhuongThucTT ENUM('COD','CK') NOT NULL DEFAULT 'COD',
  TrangThai    TINYINT NOT NULL DEFAULT 1,          -- 1 chờ xác nhận, 2 đã xác nhận, 3 đang giao, 4 hoàn thành, 5 đã hủy
  TongTien     DECIMAL(14,0) NOT NULL,
  NgayTao      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  NgayCapNhat  DATETIME NULL,
  INDEX (TrangThai), INDEX (MaND),
  FOREIGN KEY (MaND) REFERENCES nguoidung(MaND)
) ENGINE=InnoDB;

CREATE TABLE ct_donhang (
  MaCT    INT AUTO_INCREMENT PRIMARY KEY,
  MaDH    INT NOT NULL,
  MaBT    INT NOT NULL,
  SoLuong INT NOT NULL,
  DonGia  DECIMAL(12,0) NOT NULL,                   -- giá tại thời điểm đặt
  FOREIGN KEY (MaDH) REFERENCES donhang(MaDH) ON DELETE CASCADE,
  FOREIGN KEY (MaBT) REFERENCES bienthe(MaBT)
) ENGINE=InnoDB;

CREATE TABLE phieunhap (
  MaPN    INT AUTO_INCREMENT PRIMARY KEY,
  MaND    INT NOT NULL,                             -- admin lập phiếu
  GhiChu  VARCHAR(255) NULL,
  NgayNhap DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (MaND) REFERENCES nguoidung(MaND)
) ENGINE=InnoDB;

CREATE TABLE ct_phieunhap (
  MaCT    INT AUTO_INCREMENT PRIMARY KEY,
  MaPN    INT NOT NULL,
  MaBT    INT NOT NULL,
  SoLuong INT NOT NULL,
  GiaNhap DECIMAL(12,0) NOT NULL,
  FOREIGN KEY (MaPN) REFERENCES phieunhap(MaPN) ON DELETE CASCADE,
  FOREIGN KEY (MaBT) REFERENCES bienthe(MaBT)
) ENGINE=InnoDB;

CREATE TABLE imei_may (                             -- IMEI từng máy đã giao (gán lúc admin chuyển đơn sang "Đang giao")
  IMEI    CHAR(15) PRIMARY KEY,
  MaCT    INT NOT NULL,                             -- dòng chi tiết đơn hàng chứa máy này
  NgayGan DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,   -- = ngày giao máy, mốc tính bảo hành
  INDEX (MaCT),
  FOREIGN KEY (MaCT) REFERENCES ct_donhang(MaCT) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE datlai_mk (                            -- token đặt lại mật khẩu (chỉ lưu bản băm SHA-256)
  MaDL     INT AUTO_INCREMENT PRIMARY KEY,
  MaND     INT NOT NULL,
  TokenBam CHAR(64) NOT NULL UNIQUE,
  HetHan   DATETIME NOT NULL,
  DaDung   TINYINT NOT NULL DEFAULT 0,
  NgayTao  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (MaND),
  FOREIGN KEY (MaND) REFERENCES nguoidung(MaND) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ===== Dữ liệu mẫu =====
INSERT INTO vaitro VALUES (1,'Admin'),(2,'Khách hàng');
INSERT INTO nguoidung (HoTen,Email,SoDienThoai,DiaChi,MatKhauBam,MaVT) VALUES
 ('Quản trị viên','admin@phonestore.local','0900000001','TP. Hồ Chí Minh','$2y$12$auUVJ1aQj5pAEyFvfHf6DOt74etDY7PDUTE6rLoLAoaQZbACbzJi.',1),
 ('Khách mẫu','khach@phonestore.local','0900000002','12 Nguyễn Huệ, Q.1, TP. Hồ Chí Minh','$2y$12$1ns/BKqkR4FgoNDnKpsJB..pIgvwca.GQFviU23ZMeQc6cLtaQ8Iu',2);
INSERT INTO giohang (MaND) VALUES (1),(2);
INSERT INTO hang (TenHang) VALUES ('Apple'),('Samsung'),('Xiaomi'),('OPPO');
INSERT INTO dienthoai (TenDT,MaHang,MoTa) VALUES
 ('iPhone 15',1,'Màn hình Super Retina XDR 6.1 inch, chip A16 Bionic, camera chính 48MP, cổng USB-C.'),
 ('iPhone 15 Pro Max',1,'Khung titan, màn hình 6.7 inch ProMotion 120Hz, chip A17 Pro, zoom quang 5x.'),
 ('Samsung Galaxy S24',2,'Màn hình Dynamic AMOLED 2X 6.2 inch, Exynos 2400, Galaxy AI, pin 4000 mAh.'),
 ('Samsung Galaxy A55 5G',2,'Màn hình Super AMOLED 6.6 inch 120Hz, khung kim loại, kháng nước IP67.'),
 ('Xiaomi 14',3,'Snapdragon 8 Gen 3, ống kính Leica, sạc nhanh 90W.'),
 ('Redmi Note 13 Pro',3,'Camera 200MP, màn hình AMOLED 120Hz, sạc nhanh 67W.'),
 ('OPPO Reno11 F 5G',4,'Thiết kế mỏng nhẹ, camera chân dung 64MP, sạc nhanh 67W.'),
 ('OPPO Find X7 Ultra',4,'Hai camera tiềm vọng, chip Snapdragon 8 Gen 3, màn hình LTPO 120Hz.');
INSERT INTO bienthe (MaDT,MauSac,RAM,BoNho,GiaBan,SoLuongTon) VALUES
 (1,'Hồng',6,128,19990000,15),(1,'Đen',6,256,22990000,10),(1,'Xanh',6,512,28990000,0),
 (2,'Titan tự nhiên',8,256,34990000,8),(2,'Titan đen',8,512,40990000,5),
 (3,'Đen Onyx',8,256,22990000,12),(3,'Tím Cobalt',8,512,26990000,7),
 (4,'Xanh Navy',8,128,9990000,25),(4,'Tím',8,256,11490000,18),
 (5,'Đen',12,256,21990000,9),(5,'Trắng',12,512,24990000,4),
 (6,'Xanh',8,256,7490000,30),(6,'Đen',12,512,8990000,20),
 (7,'Xanh Ocean',8,256,8990000,16),
 (8,'Nâu',16,512,25990000,3);
INSERT INTO danhgia (MaDT,MaND,SoSao,NoiDung) VALUES (1,2,5,'Máy mượt, camera đẹp, pin ổn cho cả ngày dùng.');
INSERT INTO hinhanh (MaDT,DuongDan,LaAnhChinh) VALUES (1,'assets/img/iphone15.png',1),(8,'assets/img/oppo.png',1);

-- Thông số mẫu (chỉ để trình diễn – hãy kiểm tra/sửa lại trong Quản trị > Điện thoại > Sửa)
UPDATE dienthoai SET ThongSo = 'Màn hình|Kích thước màn hình|6.1 inch\nMàn hình|Công nghệ màn hình|Super Retina XDR (OLED)\nMàn hình|Độ phân giải|2556 × 1179 pixels\nHiệu năng|Chip xử lý|Apple A16 Bionic\nHiệu năng|Hệ điều hành|iOS\nBộ nhớ|Hỗ trợ thẻ nhớ|Không\nCamera|Camera sau|48 MP + 12 MP\nCamera|Camera trước|12 MP\nPin|Dung lượng pin|3349 mAh\nPin|Cổng sạc|USB-C' WHERE MaDT = 1 AND ThongSo IS NULL;
UPDATE dienthoai SET ThongSo = 'Màn hình|Kích thước màn hình|6.7 inch\nMàn hình|Công nghệ màn hình|Super Retina XDR (OLED) 120Hz\nMàn hình|Độ phân giải|2796 × 1290 pixels\nHiệu năng|Chip xử lý|Apple A17 Pro\nHiệu năng|Hệ điều hành|iOS\nBộ nhớ|Hỗ trợ thẻ nhớ|Không\nCamera|Camera sau|48 MP + 12 MP + 12 MP\nCamera|Camera trước|12 MP\nPin|Dung lượng pin|4441 mAh\nPin|Cổng sạc|USB-C' WHERE MaDT = 2 AND ThongSo IS NULL;
UPDATE dienthoai SET ThongSo = 'Màn hình|Kích thước màn hình|6.2 inch\nMàn hình|Công nghệ màn hình|Dynamic AMOLED 2X 120Hz\nMàn hình|Độ phân giải|2340 × 1080 pixels\nHiệu năng|Chip xử lý|Exynos 2400\nHiệu năng|Hệ điều hành|Android\nBộ nhớ|Hỗ trợ thẻ nhớ|Không\nCamera|Camera sau|50 MP + 12 MP + 10 MP\nCamera|Camera trước|12 MP\nPin|Dung lượng pin|4000 mAh\nPin|Cổng sạc|USB-C' WHERE MaDT = 3 AND ThongSo IS NULL;
UPDATE dienthoai SET ThongSo = 'Màn hình|Kích thước màn hình|6.6 inch\nMàn hình|Công nghệ màn hình|Super AMOLED 120Hz\nMàn hình|Độ phân giải|2340 × 1080 pixels\nHiệu năng|Chip xử lý|Exynos 1480\nHiệu năng|Hệ điều hành|Android\nBộ nhớ|Hỗ trợ thẻ nhớ|Có (microSD)\nCamera|Camera sau|50 MP + 12 MP + 5 MP\nCamera|Camera trước|32 MP\nPin|Dung lượng pin|5000 mAh\nPin|Cổng sạc|USB-C' WHERE MaDT = 4 AND ThongSo IS NULL;
UPDATE dienthoai SET ThongSo = 'Màn hình|Kích thước màn hình|6.36 inch\nMàn hình|Công nghệ màn hình|LTPO AMOLED 120Hz\nMàn hình|Độ phân giải|2670 × 1200 pixels\nHiệu năng|Chip xử lý|Snapdragon 8 Gen 3\nHiệu năng|Hệ điều hành|Android (HyperOS)\nBộ nhớ|Hỗ trợ thẻ nhớ|Không\nCamera|Camera sau|50 MP + 50 MP + 50 MP\nCamera|Camera trước|32 MP\nPin|Dung lượng pin|4610 mAh\nPin|Cổng sạc|USB-C, sạc nhanh 90W' WHERE MaDT = 5 AND ThongSo IS NULL;
UPDATE dienthoai SET ThongSo = 'Màn hình|Kích thước màn hình|6.67 inch\nMàn hình|Công nghệ màn hình|AMOLED 120Hz\nMàn hình|Độ phân giải|2400 × 1080 pixels\nHiệu năng|Chip xử lý|Helio G99-Ultra\nHiệu năng|Hệ điều hành|Android (MIUI)\nBộ nhớ|Hỗ trợ thẻ nhớ|Không\nCamera|Camera sau|200 MP + 8 MP + 2 MP\nCamera|Camera trước|16 MP\nPin|Dung lượng pin|5000 mAh\nPin|Cổng sạc|USB-C, sạc nhanh 67W' WHERE MaDT = 6 AND ThongSo IS NULL;
UPDATE dienthoai SET ThongSo = 'Màn hình|Kích thước màn hình|6.7 inch\nMàn hình|Công nghệ màn hình|AMOLED 120Hz\nMàn hình|Độ phân giải|2412 × 1080 pixels\nHiệu năng|Chip xử lý|Dimensity 7050\nHiệu năng|Hệ điều hành|Android (ColorOS)\nBộ nhớ|Hỗ trợ thẻ nhớ|Có (microSD)\nCamera|Camera sau|64 MP + 8 MP + 2 MP\nCamera|Camera trước|32 MP\nPin|Dung lượng pin|5000 mAh\nPin|Cổng sạc|USB-C, sạc nhanh 67W' WHERE MaDT = 7 AND ThongSo IS NULL;
UPDATE dienthoai SET ThongSo = 'Màn hình|Kích thước màn hình|6.82 inch\nMàn hình|Công nghệ màn hình|LTPO AMOLED 120Hz\nMàn hình|Độ phân giải|3168 × 1440 pixels\nHiệu năng|Chip xử lý|Snapdragon 8 Gen 3\nHiệu năng|Hệ điều hành|Android (ColorOS)\nBộ nhớ|Hỗ trợ thẻ nhớ|Không\nCamera|Camera sau|50 MP + 50 MP + 50 MP + 50 MP\nCamera|Camera trước|32 MP\nPin|Dung lượng pin|5000 mAh\nPin|Cổng sạc|USB-C, sạc nhanh 100W' WHERE MaDT = 8 AND ThongSo IS NULL;
-- Giá gốc mẫu (gạch ngang + % giảm) cho một số phiên bản; các máy còn lại không giảm giá
UPDATE bienthe SET GiaGoc = ROUND(GiaBan * 1.08, -4) WHERE MaDT IN (1, 3, 5, 7) AND GiaGoc IS NULL;

-- Mỗi điện thoại có đủ MỌI màu cho MỌI cấu hình RAM/bộ nhớ (để khách chọn màu độc lập với bộ nhớ).
-- Giá lấy theo cấu hình (màu không đổi giá); phiên bản mới thêm tồn kho mẫu = 10, chỉnh lại trong Quản trị > Nhập kho.
-- An toàn khi chạy lại: chỉ thêm tổ hợp còn thiếu, không sửa/xóa phiên bản hiện có.
INSERT INTO bienthe (MaDT, MauSac, RAM, BoNho, GiaBan, GiaGoc, SoLuongTon)
SELECT m.MaDT, c.MauSac, m.RAM, m.BoNho, m.GiaBan, m.GiaGoc, 10
FROM (SELECT MaDT, RAM, BoNho, MIN(GiaBan) AS GiaBan, MIN(GiaGoc) AS GiaGoc FROM bienthe GROUP BY MaDT, RAM, BoNho) m
JOIN (SELECT DISTINCT MaDT, MauSac FROM bienthe) c ON c.MaDT = m.MaDT
WHERE NOT EXISTS (SELECT 1 FROM bienthe x WHERE x.MaDT = m.MaDT AND x.MauSac = c.MauSac AND x.RAM = m.RAM AND x.BoNho = m.BoNho);
