<?php
require __DIR__ . '/config/db.php';
$pageTitle = 'Giới thiệu';
$soMau  = (int)$pdo->query('SELECT COUNT(*) FROM dienthoai WHERE TrangThai = 1')->fetchColumn();
$soHang = (int)$pdo->query('SELECT COUNT(*) FROM hang')->fetchColumn();
$soBT   = (int)$pdo->query('SELECT COUNT(*) FROM bienthe')->fetchColumn();
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <section class="page-hero"><h1>Về PhoneStore</h1><p>Cửa hàng điện thoại trực tuyến, giúp bạn chọn máy theo hãng, màu sắc, RAM và dung lượng với giá rõ ràng.</p></section>
  <div class="stats">
    <div class="box"><b><?= $soMau ?></b><span>Mẫu điện thoại đang bán</span></div>
    <div class="box"><b><?= $soHang ?></b><span>Thương hiệu</span></div>
    <div class="box"><b><?= $soBT ?></b><span>Phiên bản màu, RAM, bộ nhớ</span></div>
  </div>
  <div class="cols">
    <div class="box"><h3>Thanh toán linh hoạt</h3><p>Nhận hàng rồi trả tiền (COD) hoặc chuyển khoản.</p></div>
    <div class="box"><h3>Theo dõi đơn hàng</h3><p>Cập nhật từ “Chờ xác nhận” đến “Hoàn thành”.</p></div>
    <div class="box"><h3>Mã IMEI từng máy</h3><p>Mỗi máy đã bán gắn với số IMEI để tra cứu bảo hành. <a href="baohanh.php" style="color:var(--red);font-weight:700">Tra cứu ngay →</a></p></div>
  </div>
  <div class="box" id="cua-hang">
    <h3><i class="fa-solid fa-location-dot" style="color:var(--red)"></i> Hệ thống cửa hàng</h3>
    <div class="stores">
      <?php foreach (STORES as $i => [$ten, $diachi, $sdt]): ?>
        <div class="store"><b>Cơ sở <?= $i + 1 ?> – <?= e($ten) ?></b><p><?= e($diachi) ?> • <strong><?= e($sdt) ?></strong></p></div>
      <?php endforeach; ?>
    </div>
    <p class="muted" style="margin-bottom:0">Hotline mua hàng: <b><?= e(HOTLINE) ?></b> (<?= e(OPEN_HOURS) ?>) · Email: <?= e(SHOP_EMAIL) ?></p>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
