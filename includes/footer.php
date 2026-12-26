<footer class="ft">
  <div class="wrap ft-in">
    <div class="ft-col">
      <a class="ft-brand" href="index.php"><span class="brand-ic sm">PS</span><b>phone<em>store</em></b></a>
      <p class="ft-desc">Cửa hàng điện thoại chính hãng trực tuyến.</p>
      <?php foreach (STORES as $i => [$ten, $diachi, $sdt]): ?>
        <p class="ft-addr"><i class="fa-solid fa-location-dot"></i><span><b>CS<?= $i + 1 ?>:</b> 180 Cao Lỗ, Phường Chánh Hưng, TP.HCM</span></p>
      <?php endforeach; ?> 
    </div>

    <div class="ft-col">
      <h4>Tổng đài hỗ trợ</h4>
      <div class="ft-call"><small>Gọi mua hàng (<?= e(OPEN_HOURS) ?>)</small><a href="tel:<?= e(preg_replace('/\D/', '', HOTLINE)) ?>" class="t-red"><?= e(HOTLINE) ?></a></div>
      <div class="ft-call"><small>Hỗ trợ kỹ thuật &amp; bảo hành</small><a href="tel:<?= e(preg_replace('/\D/', '', HOTLINE_KT)) ?>"><?= e(HOTLINE_KT) ?></a></div>
      <div class="ft-call"><small>Email</small><a href="mailto:<?= e(SHOP_EMAIL) ?>"><?= e(SHOP_EMAIL) ?></a></div>
    </div>

    <div class="ft-col">
      <h4>Chính sách dịch vụ</h4>
      <ul class="ft-links">
        <li><a href="baohanh.php">Bảo hành <?= (int)WARRANTY_MONTHS ?> tháng – tra cứu bằng IMEI</a></li>
        <li><a href="orders.php">Tra cứu tình trạng đơn hàng</a></li>
        <li><a href="about.php">Giới thiệu cửa hàng</a></li>
        <li><a href="about.php#cua-hang">Hệ thống cửa hàng</a></li>
        <?php if (empty($_SESSION['user'])): ?><li><a href="login.php">Đăng nhập</a> / <a href="register.php">Đăng ký</a></li><?php endif; ?>
      </ul>
    </div>

    <div class="ft-col">
      <h4>Thanh toán &amp; giao hàng</h4>
      <div class="ft-pay">
        <span class="c-orange"><i class="fa-solid fa-hand-holding-dollar"></i> COD</span>
        <span class="c-green"><i class="fa-solid fa-building-columns"></i> Chuyển khoản</span>
        <span class="c-blue"><i class="fa-solid fa-truck-fast"></i> Giao toàn quốc</span>
        <span class="c-red"><i class="fa-solid fa-shield-halved"></i> BH <?= (int)WARRANTY_MONTHS ?> tháng</span>
      </div>
    </div>
  </div>
  <div class="ft-copy">© <?= date('Y') ?> <?= e(SHOP_NAME) ?> – Website bán điện thoại.</div>
</footer>
<script src="assets/js/main.js?v=8"></script>
</body>
</html>
