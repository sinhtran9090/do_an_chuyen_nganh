-- Ảnh riêng cho từng phiên bản (màu/RAM/bộ nhớ) + tải nhiều ảnh cùng lúc.
-- CHỈ CHẠY MỘT LẦN trên CSDL đã có (chạy lại sẽ báo "Duplicate column 'MaBT'" – khi đó bỏ qua là được).
-- Cài mới bằng phonestore.sql thì KHÔNG cần file này.
USE phonestore;

ALTER TABLE hinhanh
  ADD COLUMN MaBT INT NULL AFTER MaDT,          -- NULL = ảnh chung; có giá trị = ảnh riêng của phiên bản
  ADD INDEX idx_hinhanh_mabt (MaBT),
  ADD CONSTRAINT fk_hinhanh_bienthe FOREIGN KEY (MaBT) REFERENCES bienthe(MaBT) ON DELETE CASCADE;
