<?php
// Thanh tiện ích + header đỏ + thanh danh mục hãng. Cần $pdo (config/db.php).
$cartCount = 0;
if (!empty($_SESSION['user'])) {
    $st = $pdo->prepare('SELECT COALESCE(SUM(c.SoLuong),0) FROM giohang g JOIN ct_giohang c ON c.MaGH = g.MaGH WHERE g.MaND = ?');
    $st->execute([$_SESSION['user']['MaND']]);
    $cartCount = (int)$st->fetchColumn();
}
// Hãng có nhiều máy đang bán xếp trước; dùng lại ở trang chủ
$navBrands = $pdo->query('SELECT h.MaHang, h.TenHang, COUNT(d.MaDT) AS n FROM hang h
                          LEFT JOIN dienthoai d ON d.MaHang = h.MaHang AND d.TrangThai = 1
                          GROUP BY h.MaHang, h.TenHang ORDER BY n DESC, h.TenHang')->fetchAll();
$cur      = basename($_SERVER['PHP_SELF']);
$curHang  = $cur === 'index.php' ? (int)($_GET['hang'] ?? 0) : 0;
$telHot   = preg_replace('/\D/', '', HOTLINE);
?>
<div class="util">
  <div class="wrap util-in">
    <div class="util-msg"><i class="fa-solid fa-circle-check"></i><span><?= e(SHOP_SLOGAN) ?></span></div>
    <nav class="util-links" aria-label="Tiện ích">
      <a href="baohanh.php" class="hide-sm"><i class="fa-solid fa-shield-halved"></i> Tra cứu bảo hành</a>
      <a href="about.php#cua-hang"><i class="fa-solid fa-location-dot"></i> Hệ thống cửa hàng</a>
      <a href="orders.php"><i class="fa-solid fa-truck-fast"></i> Tra cứu đơn hàng</a>
    </nav>
  </div>
</div>

<header class="hd">
  <div class="wrap hd-in">
    <a class="brand" href="index.php" aria-label="<?= e(SHOP_NAME) ?> – Trang chủ">
      <span class="brand-ic">PS</span>
      <span class="brand-tx"><b>phone<em>store</em></b><small>Giá tốt • Bảo hành <?= (int)WARRANTY_MONTHS ?> tháng</small></span>
    </a>

    <details class="mega" id="megaMenu">
      <summary class="hd-btn"><i class="fa-solid fa-bars"></i><span class="hide-md">Danh mục</span><i class="fa-solid fa-chevron-down hide-md sm-ic"></i></summary>
      <div class="mega-panel">
        <div class="mega-hd"><b><i class="fa-solid fa-mobile-screen-button"></i> Thương hiệu điện thoại</b><a href="index.php?xem=tat-ca#ket-qua">Xem tất cả</a></div>
        <div class="mega-grid">
          <?php foreach ($navBrands as $b): ?>
            <a href="index.php?hang=<?= (int)$b['MaHang'] ?>#ket-qua" class="<?= $curHang === (int)$b['MaHang'] ? 'on' : '' ?>"><?= e($b['TenHang']) ?><small><?= (int)$b['n'] ?> máy</small></a>
          <?php endforeach; ?>
        </div>
        <div class="mega-ft">
          <a href="index.php?sort=discount#ket-qua" class="t-red"><i class="fa-solid fa-tags"></i> Đang giảm giá</a>
          <a href="index.php?sort=price-asc#ket-qua" class="t-amber"><i class="fa-solid fa-arrow-down-short-wide"></i> Giá thấp đến cao</a>
        </div>
      </div>
    </details>

    <form class="hd-search" action="index.php" method="get" role="search" autocomplete="off">
      <input type="search" name="q" id="liveSearch" placeholder="Bạn cần tìm gì? " aria-label="Tìm sản phẩm" value="<?= e($_GET['q'] ?? '') ?>">
      <button aria-label="Tìm kiếm"><i class="fa-solid fa-magnifying-glass"></i></button>
      <div class="ls-drop" id="liveDrop" hidden>
        <div class="ls-hd"><span>Sản phẩm gợi ý</span><span id="liveCount"></span></div>
        <div class="ls-list" id="liveList"></div>
      </div>
    </form>

    <div class="hd-right">
      <a class="hd-hot hide-lg" href="tel:<?= e($telHot) ?>">
        <span class="hd-hot-ic"><i class="fa-solid fa-phone"></i></span>
        <span><small>Gọi mua hàng:</small><b><?= e(HOTLINE) ?></b></span>
      </a>

      <?php if (!empty($_SESSION['user'])): ?>
        <details class="acct">
          <summary class="hd-btn" title="Tài khoản của tôi"><i class="fa-solid fa-circle-user"></i><span class="hide-md acct-name"><?= e($_SESSION['user']['HoTen']) ?></span></summary>
          <div class="acct-panel">
            <div class="acct-hi">Xin chào, <b><?= e($_SESSION['user']['HoTen']) ?></b></div>
            <a href="profile.php" class="<?= $cur === 'profile.php' ? 'on' : '' ?>"><i class="fa-regular fa-user"></i> Tài khoản của tôi</a>
            <a href="orders.php" class="<?= $cur === 'orders.php' ? 'on' : '' ?>"><i class="fa-solid fa-box"></i> Đơn hàng của tôi</a>
            <?php if (is_admin()): ?><a href="admin.php"><i class="fa-solid fa-gauge"></i> Trang quản trị</a><?php endif; ?>
            <form method="post" action="login.php"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button><i class="fa-solid fa-right-from-bracket"></i> Đăng xuất</button></form>
          </div>
        </details>
      <?php else: ?>
        <a class="hd-btn" href="login.php" title="Đăng nhập"><i class="fa-solid fa-circle-user"></i><span class="hide-md">Đăng nhập</span></a>
      <?php endif; ?>

      <a class="hd-cart" href="cart.php" aria-label="Giỏ hàng (<?= $cartCount ?> sản phẩm)">
        <i class="fa-solid fa-cart-shopping"></i><span class="hide-sm">Giỏ hàng</span><b class="cnt"><?= $cartCount ?></b>
      </a>
    </div>
  </div>

  <nav class="ribbon" aria-label="Hãng điện thoại">
    <ul class="wrap ribbon-in">
      <li><a href="index.php" class="<?= $cur === 'index.php' && !$curHang && empty($_GET['q']) ? 'on' : '' ?>"><i class="fa-solid fa-house"></i>Trang chủ</a></li>
      <?php foreach ($navBrands as $b): if (!$b['n']) continue; ?>
        <li><a href="index.php?hang=<?= (int)$b['MaHang'] ?>#ket-qua" class="<?= $curHang === (int)$b['MaHang'] ? 'on' : '' ?>"><i class="<?= e(brand_icon($b['TenHang'])) ?>"></i><?= e($b['TenHang']) ?></a></li>
      <?php endforeach; ?>
      <li><a href="baohanh.php" class="<?= $cur === 'baohanh.php' ? 'on' : '' ?>"><i class="fa-solid fa-shield-halved"></i>Bảo hành</a></li>
      <li><a href="about.php" class="<?= $cur === 'about.php' ? 'on' : '' ?>"><i class="fa-regular fa-newspaper"></i>Giới thiệu</a></li>
    </ul>
  </nav>
</header>
<?php if ($flash = flash()): ?>
<div class="wrap flash"><div class="alert <?= $flash[0] === 'ok' ? 'ok' : '' ?>" role="status"><?= e($flash[1]) ?></div></div>
<?php endif; ?>
