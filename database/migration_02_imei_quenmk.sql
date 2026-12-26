-- Nâng cấp CSDL đã import từ bản cũ: thêm bảng IMEI và đặt lại mật khẩu (KHÔNG xóa dữ liệu hiện có).
-- Chạy: phpMyAdmin > chọn CSDL phonestore > Import file này.
USE phonestore;

CREATE TABLE IF NOT EXISTS imei_may (
  IMEI    CHAR(15) PRIMARY KEY,
  MaCT    INT NOT NULL,
  NgayGan DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (MaCT),
  FOREIGN KEY (MaCT) REFERENCES ct_donhang(MaCT) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS datlai_mk (
  MaDL     INT AUTO_INCREMENT PRIMARY KEY,
  MaND     INT NOT NULL,
  TokenBam CHAR(64) NOT NULL UNIQUE,
  HetHan   DATETIME NOT NULL,
  DaDung   TINYINT NOT NULL DEFAULT 0,
  NgayTao  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (MaND),
  FOREIGN KEY (MaND) REFERENCES nguoidung(MaND) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Ảnh mẫu cho 2 sản phẩm (chỉ thêm nếu chưa có ảnh chính)
INSERT INTO hinhanh (MaDT, DuongDan, LaAnhChinh)
SELECT 1, 'assets/img/iphone15.png', 1 FROM DUAL WHERE EXISTS (SELECT 1 FROM dienthoai WHERE MaDT = 1) AND NOT EXISTS (SELECT 1 FROM hinhanh WHERE MaDT = 1 AND LaAnhChinh = 1);
INSERT INTO hinhanh (MaDT, DuongDan, LaAnhChinh)
SELECT 8, 'assets/img/oppo.png', 1 FROM DUAL WHERE EXISTS (SELECT 1 FROM dienthoai WHERE MaDT = 8) AND NOT EXISTS (SELECT 1 FROM hinhanh WHERE MaDT = 8 AND LaAnhChinh = 1);
