<?php
require __DIR__ . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    $bt  = (int)($_POST['bt'] ?? 0);

    // Chưa đăng nhập mà bấm "Thêm vào giỏ" -> đăng nhập rồi quay lại trang sản phẩm
    if (empty($_SESSION['user'])) {
        $q = $pdo->prepare('SELECT MaDT FROM bienthe WHERE MaBT = ?');
        $q->execute([$bt]);
        $maDT = (int)$q->fetchColumn();
        redirect('login.php?next=' . urlencode($maDT ? 'product.php?id=' . $maDT : 'cart.php'));
    }
    csrf_or_die();
    $uid = (int)$_SESSION['user']['MaND'];
    $cid = get_cart_id($pdo, $uid);

    // Ghi nhớ các ô tích chọn (dòng hết hàng / ngừng bán không tích được nên giữ nguyên trạng thái)
    if (isset($_POST['co_chon'])) {
        $chon = array_map('intval', (array)($_POST['chon'] ?? []));
        $off  = $_SESSION['gio_bo_chon'] ?? [];
        foreach (cart_items($pdo, $uid) as $it) {
            $k = (int)$it['MaBT'];
            if (cart_problem($it) !== '') continue;
            $off = array_diff($off, [$k]);
            if (!in_array($k, $chon, true)) $off[] = $k;
        }
        $_SESSION['gio_bo_chon'] = array_values($off);
    }
    if ($act === 'select') { http_response_code(204); exit; }   // main.js gọi ngầm khi tích / bỏ tích
    if (isset($_POST['xoa'])) { $act = 'remove'; $bt = (int)$_POST['xoa']; }

    if ($act === 'add') {
        $qty = max(1, min(MAX_PER_ITEM, (int)($_POST['qty'] ?? 1)));
        $q = $pdo->prepare('SELECT b.MaDT, b.SoLuongTon FROM bienthe b JOIN dienthoai d ON d.MaDT = b.MaDT WHERE b.MaBT = ? AND d.TrangThai = 1');
        $q->execute([$bt]);
        $v = $q->fetch();
        if (!$v) { flash('Phiên bản này không tồn tại hoặc đã ngừng bán.', 'bad'); redirect('index.php'); }
        if ($v['SoLuongTon'] < 1) { flash('Phiên bản này hiện đã hết hàng.', 'bad'); redirect('product.php?id=' . $v['MaDT']); }

        $q = $pdo->prepare('SELECT SoLuong FROM ct_giohang WHERE MaGH = ? AND MaBT = ?');
        $q->execute([$cid, $bt]);
        $cur = $q->fetchColumn();
        $cap = min((int)$v['SoLuongTon'], MAX_PER_ITEM);
        $new = min((int)$cur + $qty, $cap);
        if ($cur !== false) $pdo->prepare('UPDATE ct_giohang SET SoLuong = ? WHERE MaGH = ? AND MaBT = ?')->execute([$new, $cid, $bt]);
        else $pdo->prepare('INSERT INTO ct_giohang (MaGH, MaBT, SoLuong) VALUES (?, ?, ?)')->execute([$cid, $bt, $new]);
        flash($new < (int)$cur + $qty ? 'Đã thêm vào giỏ (tối đa ' . $cap . ' máy mỗi sản phẩm, tùy tồn kho).' : 'Đã thêm vào giỏ hàng.');
        $_SESSION['gio_bo_chon'] = array_values(array_diff($_SESSION['gio_bo_chon'] ?? [], [$bt]));
        if (($_POST['go'] ?? '') === 'buy') {   // "Mua ngay": chỉ thanh toán máy vừa bấm, máy khác vẫn nằm trong giỏ
            $_SESSION['gio_bo_chon'] = array_values(array_diff(array_map('intval', array_column(cart_items($pdo, $uid), 'MaBT')), [$bt]));
            redirect('checkout.php');
        }
    } elseif ($act === 'update' || $act === 'checkout') {
        $items = [];
        foreach (cart_items($pdo, $uid) as $it) $items[(int)$it['MaBT']] = $it;
        foreach ((array)($_POST['qty'] ?? []) as $k => $n) {
            $k = (int)$k; $n = (int)$n;
            if (!isset($items[$k])) continue;
            if ($n <= 0) {
                $pdo->prepare('DELETE FROM ct_giohang WHERE MaGH = ? AND MaBT = ?')->execute([$cid, $k]);
            } else {
                $n = min($n, MAX_PER_ITEM, max(1, (int)$items[$k]['SoLuongTon']));
                $pdo->prepare('UPDATE ct_giohang SET SoLuong = ? WHERE MaGH = ? AND MaBT = ?')->execute([$n, $cid, $k]);
            }
        }
        if ($act === 'checkout') redirect('checkout.php');
        flash('Đã cập nhật giỏ hàng.');
    } elseif ($act === 'remove') {
        $pdo->prepare('DELETE FROM ct_giohang WHERE MaGH = ? AND MaBT = ?')->execute([$cid, $bt]);
        flash('Đã xóa sản phẩm khỏi giỏ hàng.');
    } elseif ($act === 'remove_sel') {
        $chon = array_map('intval', (array)($_POST['chon'] ?? []));
        $del  = $pdo->prepare('DELETE FROM ct_giohang WHERE MaGH = ? AND MaBT = ?');
        foreach ($chon as $k) $del->execute([$cid, $k]);
        flash($chon ? 'Đã xóa các sản phẩm đã chọn.' : 'Chưa chọn sản phẩm nào.', $chon ? 'ok' : 'bad');
    }
    redirect('cart.php');
}

require_login();
$uid   = (int)$_SESSION['user']['MaND'];
$items = cart_items($pdo, $uid);
$chon  = array_map('intval', array_column(cart_selected($items), 'MaBT'));
$tam   = 0;
foreach ($items as $it) if (in_array((int)$it['MaBT'], $chon, true)) $tam += $it['GiaBan'] * $it['SoLuong'];
$phi   = $chon ? PHI_GIAO_HANG : 0;

$pageTitle = 'Giỏ hàng';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <h1 style="margin:24px 0 14px">Giỏ hàng</h1>
  <?php if (!$items): ?>
    <div class="empty">Giỏ hàng đang trống. <a href="index.php">Tiếp tục mua sắm</a></div>
  <?php else: ?>
  <form method="post" id="gio" class="gio" data-phi="<?= (int)PHI_GIAO_HANG ?>">
    <?= csrf_field() ?><input type="hidden" name="co_chon" value="1"><input type="hidden" name="action" value="update">
    <button class="sr" tabindex="-1" aria-hidden="true">Cập nhật</button><!-- nút mặc định khi nhấn Enter -->

    <section>
      <div class="gio-bar">
        <label><input type="checkbox" id="chonHet"> Chọn tất cả (<?= count($items) ?>)</label>
        <button class="gio-delsel" name="action" value="remove_sel" id="xoaChon"><i class="fa-regular fa-trash-can"></i> Xóa mục đã chọn</button>
      </div>
      <div class="gio-tbl">
        <div class="gio-row gio-hd" aria-hidden="true"><span></span><span>Sản phẩm</span><span class="g-gia">Đơn giá</span><span class="g-sl">Số lượng</span><span class="g-tt">Thành tiền</span><span></span></div>
        <?php foreach ($items as $it): $bt = (int)$it['MaBT']; $loi = cart_problem($it); $on = in_array($bt, $chon, true); $link = 'product.php?id=' . (int)$it['MaDT'] . '&amp;bt=' . $bt; ?>
        <article class="gio-row <?= $on ? 'on' : '' ?>">
          <input type="checkbox" class="g-chk" name="chon[]" value="<?= $bt ?>" data-tien="<?= (int)($it['GiaBan'] * $it['SoLuong']) ?>" aria-label="Chọn <?= e($it['TenDT']) ?>" <?= $on ? 'checked' : '' ?> <?= $loi !== '' ? 'disabled' : '' ?>>
          <div class="g-sp">
            <a class="g-img" href="<?= $link ?>" tabindex="-1"><?= thumb_html($it['anh'], $it['TenDT']) ?></a>
            <div><a class="g-ten" href="<?= $link ?>"><?= e($it['TenDT']) ?></a><small><?= e(variant_label($it)) ?></small>
              <?php if ($loi !== ''): ?><span class="bd x"><?= e($loi) ?></span><?php endif; ?></div>
          </div>
          <div class="g-gia"><?= vnd($it['GiaBan']) ?></div>
          <div class="g-sl"><div class="stepper" data-auto="1">
            <button type="button" data-step="-1" aria-label="Giảm">−</button>
            <input type="number" name="qty[<?= $bt ?>]" value="<?= (int)$it['SoLuong'] ?>" min="1" max="<?= max(1, min(MAX_PER_ITEM, (int)$it['SoLuongTon'])) ?>" aria-label="Số lượng">
            <button type="button" data-step="1" aria-label="Tăng">+</button>
          </div></div>
          <div class="g-tt"><?= vnd($it['GiaBan'] * $it['SoLuong']) ?></div>
          <button class="g-xoa" name="xoa" value="<?= $bt ?>" title="Xóa khỏi giỏ" aria-label="Xóa <?= e($it['TenDT']) ?> khỏi giỏ"><i class="fa-regular fa-trash-can"></i></button>
        </article>
        <?php endforeach; ?>
      </div>
      <a class="gio-back" href="index.php">← Tiếp tục xem sản phẩm</a>
    </section>

    <aside class="box gio-sum">
      <h3>Tóm tắt đơn hàng</h3>
      <div class="gs"><span>Tạm tính (<span id="gSo"><?= count($chon) ?></span> sản phẩm đã chọn)</span><span id="gTam"><?= vnd($tam) ?></span></div>
      <div class="gs"><span>Phí giao hàng</span><span id="gPhi"><?= $chon && !$phi ? 'Miễn phí' : vnd($phi) ?></span></div>
      <div class="gs tong"><b>Tổng cộng</b><b id="gTong"><?= vnd($tam + $phi) ?></b></div>
      <button class="btn full" name="action" value="checkout" id="gMua">Thanh toán</button>
      <p class="muted">Chỉ các sản phẩm được tích chọn mới được thanh toán, sản phẩm còn lại vẫn giữ trong giỏ. Mỗi sản phẩm tối đa <?= MAX_PER_ITEM ?> máy một đơn, mua số lượng lớn vui lòng gọi <b><?= e(HOTLINE) ?></b>.</p>
    </aside>
  </form>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
