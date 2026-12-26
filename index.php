<?php
require __DIR__ . '/config/db.php';
$pageTitle = 'Trang chủ';

$hangId = (int)($_GET['hang'] ?? 0);
$q      = trim($_GET['q'] ?? '');
$sorts  = ['default' => 'Mới nhất', 'price-asc' => 'Giá thấp đến cao', 'price-desc' => 'Giá cao đến thấp', 'discount' => 'Giảm giá sâu nhất'];
$sort   = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'default';
// Có lọc / tìm kiếm / sắp xếp / xem tất cả / sang trang 2+ => hiện khung "Kết quả"; ngược lại hiện trang chủ đầy đủ
$filtered = $hangId || $q !== '' || $sort !== 'default' || isset($_GET['xem']) || isset($_GET['p']);

if ($filtered) {
    $where = ' WHERE d.TrangThai = 1';
    $args  = [];
    if ($hangId) { $where .= ' AND d.MaHang = ?'; $args[] = $hangId; }
    if ($q !== '') { $where .= ' AND (d.TenDT LIKE ? OR h.TenHang LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; }
    $base = ' FROM dienthoai d JOIN hang h ON h.MaHang = d.MaHang JOIN bienthe b ON b.MaDT = d.MaDT' . $where;

    $cnt = $pdo->prepare('SELECT COUNT(DISTINCT d.MaDT)' . $base);
    $cnt->execute($args);
    $total = (int)$cnt->fetchColumn();
    $page  = min(page_num(), max(1, (int)ceil($total / PER_PAGE)));

    // Giá dùng để sắp xếp = giá phiên bản còn hàng rẻ nhất (khớp với giá hiện trên thẻ)
    $order = [
        'default'    => 'd.MaDT DESC',
        'price-asc'  => 'gia ASC, d.MaDT DESC',
        'price-desc' => 'gia DESC, d.MaDT DESC',
        'discount'   => 'giam DESC, d.MaDT DESC',
    ][$sort];
    $st = $pdo->prepare('SELECT d.MaDT,
            COALESCE(MIN(CASE WHEN b.SoLuongTon > 0 THEN b.GiaBan END), MIN(b.GiaBan)) AS gia,
            MAX(CASE WHEN b.GiaGoc > b.GiaBan THEN (b.GiaGoc - b.GiaBan) / b.GiaGoc ELSE 0 END) AS giam'
        . $base . ' GROUP BY d.MaDT ORDER BY ' . $order . ' LIMIT ' . PER_PAGE . ' OFFSET ' . page_offset($page, PER_PAGE));
    $st->execute($args);
    $products = card_data($pdo, $st->fetchAll(PDO::FETCH_COLUMN));

    $hangName = '';
    if ($hangId) {
        $hn = $pdo->prepare('SELECT TenHang FROM hang WHERE MaHang = ?');
        $hn->execute([$hangId]);
        $hangName = (string)$hn->fetchColumn();
    }
    $heading = $q !== '' ? 'Kết quả tìm kiếm: “' . $q . '”' . ($hangName ? ' – ' . $hangName : '')
             : ($hangName ? 'Điện thoại ' . $hangName : ($sort === 'discount' ? 'Điện thoại đang giảm giá' : 'Tất cả điện thoại'));
} else {
    // Trang chủ: lấy toàn bộ máy đang bán (mới nhất trước) rồi chia khung trong PHP
    $ids = $pdo->query('SELECT d.MaDT FROM dienthoai d WHERE d.TrangThai = 1 AND EXISTS (SELECT 1 FROM bienthe b WHERE b.MaDT = d.MaDT)
                        ORDER BY d.MaDT DESC LIMIT 300')->fetchAll(PDO::FETCH_COLUMN);
    $all = card_data($pdo, $ids);

    // "Máy hot tháng này": còn hàng, ưu tiên bán chạy rồi giảm sâu
    $hot = array_values(array_filter($all, fn($c) => $c['ton'] > 0));
    usort($hot, fn($a, $b) => [$b['daban'], discount_pct($b), $b['MaDT']] <=> [$a['daban'], discount_pct($a), $a['MaDT']]);
    $hot = array_slice($hot, 0, HOT_LIMIT);

    // Banner hình ảnh: 5 máy hot đầu tiên (ảnh nền trong assets/img/banners/, xem hero_bg() + hero_custom() ở config/db.php)
    $slideBadges = ['SIÊU PHẨM ĐÁNG MUA', 'BÁN CHẠY NHẤT THÁNG', 'GIÁ TỐT HÔM NAY', 'HÀNG MỚI VỀ', 'ƯU ĐÃI CÓ HẠN'];
    $slides = card_data($pdo, [12, 11, 9, 8, 10]);// Sửa thứ tự banner điện thoại bằng id

    // Chuyên mục theo hãng (thứ tự như thanh danh mục: hãng nhiều máy trước)
    $byBrand = [];
    foreach ($all as $c) $byBrand[$c['MaHang']][] = $c;
}

require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap main">

<?php if (!$filtered): ?>
  <!-- ===== Banner hình ảnh chuyển động + thanh tab dưới banner ===== -->
  <section class="hero" id="hero" data-autoplay="5000" aria-roledescription="carousel" aria-label="Máy nổi bật">
    <div class="hero-view">
      <?php if (!$slides): ?>
        <div class="hero-slide on">
          <img class="hero-bg" src="<?= e(hero_bg(0)) ?>" alt="" draggable="false">
          <div class="hero-txt">
            <span class="hero-badge"><?= e(SHOP_NAME) ?></span>
            <h1>Chọn đúng chiếc điện thoại cho bạn</h1>
            <p>Xem cấu hình, so sánh giá theo màu và dung lượng, đặt hàng và theo dõi đơn ngay trên một trang.</p>
          </div>
        </div>
      <?php endif; ?>
      <?php foreach ($slides as $i => $s): $pct = discount_pct($s); $link = 'product.php?id=' . (int)$s['MaDT']; ?>
        <?php if ($own = hero_custom((int)$s['MaDT'])): /* ảnh banner thiết kế sẵn: sp-<mã máy>.jpg/png/webp */ ?>
        <div class="hero-slide full <?= $i === 0 ? 'on' : '' ?>" <?= $i ? 'aria-hidden="true"' : '' ?>>
          <a href="<?= e($link) ?>" draggable="false" <?= $i ? 'tabindex="-1"' : '' ?>><img class="hero-bg" src="<?= e($own) ?>" alt="<?= e($s['TenDT'] . ' – ' . vnd($s['gia'])) ?>" draggable="false"></a>
        </div>
        <?php else: ?>
        <div class="hero-slide <?= $i === 0 ? 'on' : '' ?>" <?= $i ? 'aria-hidden="true"' : '' ?>>
          <img class="hero-bg" src="assets/img/banners/<?= e(['bannartet.png', 'bannartet.png', 'bannartet.png', 'bannartet.png', 'bannartet.png'][$i] ?? 'nen-1.jpg') ?>" alt="" draggable="false"><?php /* thay đổi hình nền banner */ ?>
          <div class="hero-txt">
            <span class="hero-badge"><?= e($s['goc'] > 0 ? 'GIẢM ' . $pct . '% • ' . $slideBadges[$i % 5] : $slideBadges[$i % 5]) ?></span>
            <h2 class="hero-title"><?= e(mb_strtoupper($s['TenDT'])) ?></h2>
            <p><?= e(implode(' • ', array_filter([$s['chip'], $s['man'] ? 'Màn ' . $s['man'] : null, $s['pin'] ? 'Pin ' . $s['pin'] : null])) ?: mb_strimwidth($s['MoTa'], 0, 120, '…')) ?></p>
            <div class="hero-buy">
              <b><?= e(vnd($s['gia'])) ?></b>
              <?php if ($s['goc'] > 0): ?><s><?= e(vnd($s['goc'])) ?></s><?php endif; ?>
              <a href="<?= e($link) ?>" class="hero-btn" draggable="false" <?= $i ? 'tabindex="-1"' : '' ?>>Đặt mua ngay <i class="fa-solid fa-arrow-right"></i></a>
            </div>
          </div>
          <div class="hero-pic"><div class="hero-float"><?= hero_phone($s, $i) ?></div></div>
        </div>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if (count($slides) > 1): ?>
        <button type="button" class="hero-arrow prev" data-hero="-1" aria-label="Slide trước"><i class="fa-solid fa-chevron-left"></i></button>
        <button type="button" class="hero-arrow next" data-hero="1" aria-label="Slide sau"><i class="fa-solid fa-chevron-right"></i></button>
      <?php endif; ?>
    </div>
    <?php if (count($slides) > 1): ?>
    <div class="hero-tabs" style="--n:<?= count($slides) ?>">
      <?php foreach ($slides as $i => $s): ?>
        <button type="button" class="hero-tab <?= $i === 0 ? 'on' : '' ?>" data-go="<?= $i ?>">
          <b><?= e($s['TenDT']) ?></b><small><?= e($s['chip'] ?: vnd($s['gia'])) ?></small>
        </button>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>

  <!-- ===== 3 cam kết ===== -->
  <section class="pledges">
    <div class="pledge"><i class="fa-solid fa-truck-fast"></i><div><b>Mua online – Giao tận nhà toàn quốc</b><small>Thanh toán khi nhận hàng (COD) hoặc chuyển khoản</small></div></div>
    <div class="pledge hl"><i class="fa-solid fa-shield-halved"></i><div><b>Bảo hành chính hãng <?= (int)WARRANTY_MONTHS ?> tháng</b><small>Mỗi máy gắn IMEI riêng – tra cứu bảo hành online</small></div></div>
    <div class="pledge"><i class="fa-solid fa-award"></i><div><b>Hàng chính hãng – Giá minh bạch</b><small>Giá theo từng màu &amp; dung lượng, cấu hình đầy đủ</small></div></div>
  </section>

  <!-- ===== Máy hot tháng này ===== -->
  <?php if ($hot): ?>
  <section class="hotbox" data-tabs>
    <div class="hotbox-hd">
      <div class="hotbox-ttl">
        <span class="hotbox-ic"><i class="fa-solid fa-fire-flame-curved"></i></span>
        <div><h2>Máy hot tháng này!</h2><p>Tuyển chọn cấu hình tốt, giá tốt nhất • Sẵn hàng giao ngay</p></div>
      </div>
      <div class="hotbox-tabs" role="tablist">
        <button type="button" class="on" data-hot="all">Tất cả</button>
        <button type="button" data-hot="sale">Đang giảm giá</button>
        <button type="button" data-hot="best">Bán chạy</button>
      </div>
    </div>
    <div class="grid g5" data-grid>
      <?php foreach ($hot as $c) echo product_card($c); ?>
    </div>
    <p class="hot-empty" hidden>Hiện chưa có máy nào trong mục này.</p>
  </section>
  <?php endif; ?>

  <!-- ===== Chuyên mục theo hãng ===== -->
  <?php foreach ($navBrands as $b): $list = $byBrand[(int)$b['MaHang']] ?? []; if (!$list) continue; ?>
  <section class="brandsec" id="hang-<?= (int)$b['MaHang'] ?>">
    <div class="brandsec-hd">
      <div class="brandsec-ttl"><i class="bar"></i><h2><?= e($b['TenHang']) ?></h2><span class="hide-md"><?= count($list) ?> mẫu đang bán</span></div>
      <div class="brandsec-tools">
        <button type="button" class="on" data-sort="new">Mới nhất</button>
        <button type="button" data-sort="best">Bán chạy</button>
        <button type="button" data-sort="cheap">Rẻ nhất</button>
        <a href="index.php?hang=<?= (int)$b['MaHang'] ?>#ket-qua">Xem tất cả <i class="fa-solid fa-angle-right"></i></a>
      </div>
    </div>
    <div class="grid g5" data-grid>
      <?php foreach (array_slice($list, 0, BRAND_LIMIT) as $c) echo product_card($c); ?>
    </div>
  </section>
  <?php endforeach; ?>

<?php else: ?>
  <!-- ===== Kết quả lọc / tìm kiếm ===== -->
  <section class="results" id="ket-qua">
    <div class="results-hd">
      <div class="results-ttl"><i class="bar"></i><h1><?= e($heading) ?></h1><span class="cnt-pill"><?= $total ?> máy</span></div>
      <form class="results-tools" method="get" action="index.php#ket-qua">
        <?php if ($hangId): ?><input type="hidden" name="hang" value="<?= $hangId ?>"><?php endif; ?>
        <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
        <?php if (isset($_GET['xem'])): ?><input type="hidden" name="xem" value="tat-ca"><?php endif; ?>
        <label class="sr" for="sortSel">Sắp xếp</label>
        <select name="sort" id="sortSel" data-autosubmit>
          <?php foreach ($sorts as $k => $label): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <noscript><button class="btn sm">Sắp xếp</button></noscript>
        <a class="btn-soft" href="index.php"><i class="fa-solid fa-rotate-left"></i> Xóa lọc</a>
      </form>
    </div>
    <?php if ($hangId || $q !== ''): ?>
      <div class="brand-chips">
        <a href="index.php?<?= e(http_build_query(array_filter(['q' => $q, 'sort' => $sort !== 'default' ? $sort : null, 'xem' => $q === '' ? 'tat-ca' : null]))) ?>#ket-qua" class="<?= !$hangId ? 'on' : '' ?>">Tất cả hãng</a>
        <?php foreach ($navBrands as $b): if (!$b['n']) continue; ?>
          <a href="index.php?<?= e(http_build_query(array_filter(['hang' => $b['MaHang'], 'q' => $q, 'sort' => $sort !== 'default' ? $sort : null]))) ?>#ket-qua" class="<?= $hangId === (int)$b['MaHang'] ? 'on' : '' ?>"><?= e($b['TenHang']) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if (!$products): ?>
      <div class="empty"><p>Không tìm thấy điện thoại phù hợp<?= $q !== '' ? ' với “' . e($q) . '”' : '' ?>.</p><a class="btn" href="index.php">Xem tất cả sản phẩm</a></div>
    <?php else: ?>
      <div class="grid g5"><?php foreach ($products as $c) echo product_card($c); ?></div>
      <div class="pg"><?= pager($total, PER_PAGE, $page, '#ket-qua') ?></div>
    <?php endif; ?>
  </section>
<?php endif; ?>

</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
