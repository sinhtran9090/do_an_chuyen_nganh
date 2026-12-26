<?php
require __DIR__ . '/config/db.php';

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT d.*, h.TenHang FROM dienthoai d JOIN hang h ON h.MaHang = d.MaHang WHERE d.MaDT = ? AND d.TrangThai = 1');
$st->execute([$id]);
$p = $st->fetch();
if (!$p) {
    http_response_code(404);
    $pageTitle = 'Không tìm thấy';
    require __DIR__ . '/includes/header.php';
    require __DIR__ . '/includes/navbar.php';
    echo '<main class="wrap"><div class="empty" style="margin-top:30px">Không tìm thấy điện thoại này. <a href="index.php">Về trang chủ</a></div></main>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$uid = current_user()['MaND'] ?? null;

// Chỉ khách đã nhận hàng (đơn "Hoàn thành") mới được đánh giá
$canReview = false;
if ($uid) {
    $c = $pdo->prepare('SELECT 1 FROM donhang o JOIN ct_donhang c ON c.MaDH = o.MaDH JOIN bienthe b ON b.MaBT = c.MaBT
                        WHERE o.MaND = ? AND o.TrangThai = 4 AND b.MaDT = ? LIMIT 1');
    $c->execute([$uid, $id]);
    $canReview = (bool)$c->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'review') {
    if (!$uid) redirect('login.php?next=' . urlencode('product.php?id=' . $id));
    csrf_or_die();
    $sao = (int)($_POST['sao'] ?? 0);
    $nd  = mb_substr(trim($_POST['nd'] ?? ''), 0, 1000);
    if (!$canReview) {
        flash('Bạn chỉ có thể đánh giá sau khi đã nhận hàng (đơn ở trạng thái Hoàn thành).', 'bad');
    } elseif ($sao < 1 || $sao > 5) {
        flash('Vui lòng chọn số sao từ 1 đến 5.', 'bad');
    } else {
        $pdo->prepare('INSERT INTO danhgia (MaDT, MaND, SoSao, NoiDung) VALUES (?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE SoSao = VALUES(SoSao), NoiDung = VALUES(NoiDung), NgayTao = NOW()')
            ->execute([$id, $uid, $sao, $nd !== '' ? $nd : null]);
        flash('Cảm ơn bạn đã đánh giá!');
    }
    redirect('product.php?id=' . $id . '#danh-gia');
}

$vs = $pdo->prepare('SELECT * FROM bienthe WHERE MaDT = ? ORDER BY GiaBan, MaBT');
$vs->execute([$id]);
$variants = $vs->fetchAll();

$imgs = phone_images($pdo, $id);   // ảnh chung + ảnh riêng từng phiên bản

// Phiên bản được chọn sẵn: ?bt=... nếu hợp lệ, nếu không thì phiên bản còn hàng rẻ nhất, cuối cùng là phiên bản đầu tiên
$sel = (int)($_GET['bt'] ?? 0);
if (!in_array($sel, array_map('intval', array_column($variants, 'MaBT')), true)) {
    $sel = 0;
    foreach ($variants as $v) { if ($v['SoLuongTon'] > 0) { $sel = (int)$v['MaBT']; break; } }
    if (!$sel && $variants) $sel = (int)$variants[0]['MaBT'];
}
$curV = null;
foreach ($variants as $v) if ((int)$v['MaBT'] === $sel) $curV = $v;
$gallery = $curV ? variant_gallery($imgs, $variants, (int)$curV['MaBT'], $curV['MauSac']) : ($imgs['gen'] ?: $imgs['all']);

$rv = $pdo->prepare('SELECT r.SoSao, r.NoiDung, r.NgayTao, n.HoTen FROM danhgia r JOIN nguoidung n ON n.MaND = r.MaND WHERE r.MaDT = ? ORDER BY r.NgayTao DESC LIMIT 30');
$rv->execute([$id]);
$reviews = $rv->fetchAll();
$agg = $pdo->prepare('SELECT ROUND(AVG(SoSao), 1) AS tb, COUNT(*) AS n FROM danhgia WHERE MaDT = ?');
$agg->execute([$id]);
$agg = $agg->fetch();
$avg = $agg['n'] ? $agg['tb'] : null;

$mine = null;
if ($uid) {
    $m = $pdo->prepare('SELECT SoSao, NoiDung FROM danhgia WHERE MaDT = ? AND MaND = ?');
    $m->execute([$id, $uid]);
    $mine = $m->fetch() ?: null;
}

$specs = parse_specs($p['ThongSo'] ?? null);
$specCount = 0; foreach ($specs as $rows) $specCount += count($rows);

// Sản phẩm liên quan: cùng hãng trước, thiếu thì bổ sung máy khác
$relIds = $pdo->prepare('SELECT d.MaDT FROM dienthoai d WHERE d.TrangThai = 1 AND d.MaDT <> ? AND EXISTS (SELECT 1 FROM bienthe b WHERE b.MaDT = d.MaDT)
                         ORDER BY (d.MaHang = ?) DESC, d.MaDT LIMIT 5');
$relIds->execute([$id, (int)$p['MaHang']]);
$related = card_data($pdo, $relIds->fetchAll(PDO::FETCH_COLUMN));

$pd = ['pid' => $id, 'sel' => $sel, 'max' => MAX_PER_ITEM, 'low' => LOW_STOCK, 'v' => array_map(fn($v) => [
    'id' => (int)$v['MaBT'], 'mau' => $v['MauSac'], 'ram' => (int)$v['RAM'], 'bn' => (int)$v['BoNho'],
    'gia' => (int)$v['GiaBan'], 'goc' => (int)($v['GiaGoc'] ?? 0), 'ton' => (int)$v['SoLuongTon'], 'css' => color_css($v['MauSac']),
], $variants), 'img' => ['gen' => $imgs['gen'], 'all' => $imgs['all'], 'own' => (object)$imgs['own']]];

$pageTitle = $p['TenDT'];
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';

$curGoc = $curV && (int)($curV['GiaGoc'] ?? 0) > (int)$curV['GiaBan'] ? (int)$curV['GiaGoc'] : 0;
$curTon = $curV ? (int)$curV['SoLuongTon'] : 0;
?>
<main class="wrap">
  <div class="crumb"><a href="index.php">Trang chủ</a> › <a href="index.php?hang=<?= (int)$p['MaHang'] ?>"><?= e($p['TenHang']) ?></a> › <?= e($p['TenDT']) ?></div>
  <section class="pd">
    <div class="gal">
      <div class="th" id="mainbox">
        <?php if ($gallery): ?><img id="mainimg" src="<?= e($gallery[0]) ?>" alt="<?= e($p['TenDT']) ?>">
        <?php else: ?><?= phone_visual(['MaDT' => $id, 'TenDT' => $p['TenDT'], 'TenHang' => $p['TenHang'], 'anh' => null], 'lg pd-mock') ?><?php endif; ?>
        <button type="button" class="gal-nav prev" data-gal="-1" aria-label="Ảnh trước" <?= count($gallery) > 1 ? '' : 'hidden' ?>>‹</button>
        <button type="button" class="gal-nav next" data-gal="1" aria-label="Ảnh sau" <?= count($gallery) > 1 ? '' : 'hidden' ?>>›</button>
      </div>
      <div class="thumbs" id="thumbs" <?= count($gallery) > 1 ? '' : 'hidden' ?>>
        <?php foreach ($gallery as $i => $g): ?>
          <button type="button" class="<?= $i === 0 ? 'on' : '' ?>" data-src="<?= e($g) ?>" aria-label="Xem ảnh <?= $i + 1 ?>"><img src="<?= e($g) ?>" alt=""></button>
        <?php endforeach; ?>
      </div>
    </div>
    <div>
      <small><?= e($p['TenHang']) ?></small>
      <h1><?= e($p['TenDT']) ?></h1>
      <div><?= $avg ? stars_html($avg) . ' ' . e($avg) . '/5 · <a href="#danh-gia">' . (int)$agg['n'] . ' đánh giá</a>' : '<a href="#danh-gia">Chưa có đánh giá</a>' ?></div>
      <?php if ($p['MoTa']): ?><p class="desc"><?= nl2br(e($p['MoTa'])) ?></p><?php endif; ?>

      <?php if (!$variants || !$curV): ?>
        <div class="empty">Sản phẩm chưa có phiên bản để bán.</div>
      <?php else: ?>
      <form method="post" action="cart.php" id="buyform">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="bt" id="bt" value="<?= $sel ?>">

        <div class="priceblk">
          <b class="bigp" id="pr"><?= e(vnd($curV['GiaBan'])) ?></b>
          <s id="pg"><?= $curGoc ? e(vnd($curGoc)) : '' ?></s>
          <span class="pct" id="pp"><?= $curGoc ? '-' . (int)round(($curGoc - $curV['GiaBan']) / $curGoc * 100) . '%' : '' ?></span>
        </div>
        <div class="stockrow" id="stock">
          <?php if ($curTon < 1): ?><span class="bd x">Hết hàng</span>
          <?php else: ?><span class="stk">✔ Sẵn hàng</span><?= $curTon <= LOW_STOCK ? '<span class="bd wait">Sắp cháy hàng</span>' : '' ?><?php endif; ?>
        </div>

        <div class="opt"><b>Bộ nhớ</b><div class="chips" id="memchips"></div></div>
        <div class="opt"><b>Màu sắc</b><div class="chips" id="colchips"></div></div>
        <noscript>
          <div class="opt"><b>Chọn phiên bản</b>
            <select name="bt"><?php foreach ($variants as $v): ?><option value="<?= (int)$v['MaBT'] ?>" <?= (int)$v['MaBT'] === $sel ? 'selected' : '' ?> <?= $v['SoLuongTon'] < 1 ? 'disabled' : '' ?>><?= e(variant_label($v)) ?> – <?= e(vnd($v['GiaBan'])) ?></option><?php endforeach; ?></select>
          </div>
        </noscript>

        <div class="opt row">
          <b>Số lượng</b>
          <div class="stepper">
            <button type="button" data-step="-1" aria-label="Giảm">−</button>
            <input type="number" id="qty" name="qty" value="1" min="1" max="<?= max(1, min(MAX_PER_ITEM, $curTon)) ?>" inputmode="numeric" aria-label="Số lượng">
            <button type="button" data-step="1" aria-label="Tăng">+</button>
          </div>
          <small>Tối đa <?= MAX_PER_ITEM ?> máy mỗi đơn</small>
        </div>

        <div class="promo">
          <div class="ph2"><b>🎟 Khuyến mãi</b><span><?= count(PROMOS) ?> ưu đãi</span></div>
          <ul><?php foreach (PROMOS as $pr): ?><li><?= e($pr) ?></li><?php endforeach; ?></ul>
        </div>

        <div class="buyrow">
          <button class="btn lg sale-btn" name="go" value="buy" id="btnbuy" <?= $curTon < 1 ? 'disabled' : '' ?>>Mua ngay</button>
        </div>
        <div class="buyrow two2">
          <button class="btn lg outline" name="go" value="cart" id="btncart" <?= $curTon < 1 ? 'disabled' : '' ?>>🛒 Thêm vào giỏ</button>
          <a class="btn lg outline sq" href="tel:<?= e(preg_replace('/\D/', '', HOTLINE)) ?>" title="Gọi mua hàng: <?= e(HOTLINE) ?>" aria-label="Gọi mua hàng">📞</a>
        </div>
      </form>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($specCount): ?>
  <section class="box specbox" id="thong-so">
    <h3>Thông số kỹ thuật</h3>
    <table class="spt">
      <?php $shown = 0; foreach ($specs as $rows) foreach ($rows as [$k, $v]) { if ($shown++ >= 8) break 2; ?>
        <tr><th><?= e($k) ?></th><td><?= e($v) ?></td></tr>
      <?php } ?>
    </table>
    <?php if ($specCount > 8): ?><button type="button" class="btn ghost full" data-open-dialog="specdlg">Xem thêm cấu hình chi tiết ⌄</button><?php endif; ?>
  </section>
  <dialog id="specdlg" class="dlg" aria-labelledby="specttl">
    <div class="dlg-in">
      <div class="dlg-hd"><h3 id="specttl">Thông số kỹ thuật chi tiết</h3><button type="button" class="x" data-close aria-label="Đóng">✕</button></div>
      <div class="dlg-bd">
        <?php foreach ($specs as $group => $rows): ?>
          <h4><?= e($group) ?></h4>
          <table class="spt"><?php foreach ($rows as [$k, $v]): ?><tr><th><?= e($k) ?></th><td><?= e($v) ?></td></tr><?php endforeach; ?></table>
        <?php endforeach; ?>
      </div>
    </div>
  </dialog>
  <?php endif; ?>

  <section class="rvgrid" id="danh-gia">
    <div>
      <h2>Đánh giá &amp; bình luận</h2>
      <div class="rvsum">
        <?php if ($avg): ?><b class="rvn"><?= e($avg) ?></b> <?= stars_html($avg) ?> <small><?= (int)$agg['n'] ?> đánh giá</small>
        <?php else: ?><?= stars_html(0) ?><p><b>Chưa có đánh giá nào cho sản phẩm này.</b></p><?php endif; ?>
      </div>
      <?php foreach ($reviews as $r): ?>
        <div class="rv">
          <b><?= e($r['HoTen']) ?></b> <?= stars_html($r['SoSao']) ?>
          <small><?= e(date('d/m/Y', strtotime($r['NgayTao']))) ?></small>
          <?php if ($r['NoiDung']): ?><div><?= nl2br(e($r['NoiDung'])) ?></div><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <aside class="rvform">
      <h3>Đánh giá sản phẩm</h3>
      <?php if ($canReview): ?>
        <form method="post" class="f">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="review">
          <label>Chấm sao</label>
          <div class="starin">
            <?php for ($i = 5; $i >= 1; $i--): ?>
              <input type="radio" name="sao" id="s<?= $i ?>" value="<?= $i ?>" <?= (int)($mine['SoSao'] ?? 0) === $i ? 'checked' : '' ?> required><label for="s<?= $i ?>" title="<?= $i ?> sao">★</label>
            <?php endfor; ?>
          </div>
          <label for="nd" style="margin-top:12px">Nội dung</label>
          <textarea id="nd" name="nd" rows="4" maxlength="1000" placeholder="Cảm nhận khi dùng máy…"><?= e($mine['NoiDung'] ?? '') ?></textarea>
          <button class="btn full" style="margin-top:12px"><?= $mine ? 'Cập nhật đánh giá' : 'Gửi đánh giá' ?></button>
        </form>
      <?php elseif ($uid): ?>
        <p><small>Bạn có thể đánh giá sau khi đơn hàng chứa sản phẩm này ở trạng thái <b>Hoàn thành</b>.</small></p>
      <?php else: ?>
        <p><small>Đăng nhập và mua máy để chia sẻ cảm nhận của bạn.</small></p>
        <a class="btn full" href="login.php?next=<?= e(urlencode('product.php?id=' . $id)) ?>">Đăng nhập</a>
      <?php endif; ?>
    </aside>
  </section>

  <?php if ($related): ?>
  <section class="relsec">
    <h2>Sản phẩm liên quan</h2>
    <div class="grid"><?php foreach ($related as $c) echo product_card($c); ?></div>
  </section>
  <?php endif; ?>
</main>
<?php if ($variants && $curV): ?>
<script type="application/json" id="pd-data"><?= json_encode($pd, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="assets/js/product.js"></script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
