<?php
require __DIR__ . '/config/db.php';
require_login();
$uid   = (int)$_SESSION['user']['MaND'];
$items = cart_items($pdo, $uid);
if (!$items) { flash('Giỏ hàng đang trống.', 'bad'); redirect('cart.php'); }
// Chỉ thanh toán các dòng được tích chọn ở giỏ hàng; khi gửi form thì theo đúng danh sách đang hiện trên trang
if ($_SERVER['REQUEST_METHOD'] === 'POST') $ids = array_map('intval', (array)($_POST['chon'] ?? []));
else $ids = array_map('intval', array_column(cart_selected($items), 'MaBT'));
$pick  = fn(array $rows) => array_values(array_filter($rows, fn($r) => in_array((int)$r['MaBT'], $ids, true)));
$items = $pick($items);
if (!$items) { flash('Hãy tích chọn ít nhất một sản phẩm còn hàng để thanh toán.', 'bad'); redirect('cart.php'); }

$me = $pdo->prepare('SELECT HoTen, SoDienThoai, DiaChi FROM nguoidung WHERE MaND = ?');
$me->execute([$uid]);
$me = $me->fetch();
$old = ['NguoiNhan' => $me['HoTen'], 'SDT' => $me['SoDienThoai'] ?? '', 'DiaChi' => $me['DiaChi'] ?? '', 'GhiChu' => '', 'PT' => 'COD'];
$err = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = [
        'NguoiNhan' => trim($_POST['NguoiNhan'] ?? ''), 'SDT' => trim($_POST['SDT'] ?? ''),
        'DiaChi' => trim($_POST['DiaChi'] ?? ''), 'GhiChu' => trim($_POST['GhiChu'] ?? ''), 'PT' => $_POST['PT'] ?? 'COD',
    ];
    if (!csrf_check()) $err['chung'] = 'Phiên làm việc hết hạn, vui lòng thử lại.';
    if (mb_strlen($old['NguoiNhan']) < 2 || mb_strlen($old['NguoiNhan']) > 100) $err['NguoiNhan'] = 'Họ tên người nhận từ 2 đến 100 ký tự.';
    if (!preg_match('/^0\d{9,10}$/', $old['SDT'])) $err['SDT'] = 'Số điện thoại gồm 10–11 chữ số, bắt đầu bằng 0.';
    if (mb_strlen($old['DiaChi']) < 8 || mb_strlen($old['DiaChi']) > 255) $err['DiaChi'] = 'Vui lòng nhập địa chỉ giao hàng đầy đủ (8–255 ký tự).';
    if (mb_strlen($old['GhiChu']) > 500) $err['GhiChu'] = 'Ghi chú tối đa 500 ký tự.';
    if (!isset(PAYMENT_METHODS[$old['PT']])) $err['PT'] = 'Phương thức thanh toán không hợp lệ.';

    if (!$err) {
        try {
            $pdo->beginTransaction();
            // Khóa các dòng giỏ hàng + tồn kho để tránh bán vượt số lượng khi nhiều người đặt cùng lúc
            $st = $pdo->prepare('SELECT g.MaGH, c.MaBT, c.SoLuong, b.GiaBan, b.SoLuongTon, d.TrangThai, d.TenDT
                FROM giohang g JOIN ct_giohang c ON c.MaGH = g.MaGH
                JOIN bienthe b ON b.MaBT = c.MaBT JOIN dienthoai d ON d.MaDT = b.MaDT
                WHERE g.MaND = ? FOR UPDATE');
            $st->execute([$uid]);
            $rows = $pick($st->fetchAll());
            if (count($rows) !== count($ids)) throw new RuntimeException('Giỏ hàng vừa thay đổi. Vui lòng kiểm tra lại đơn hàng rồi đặt lại.');
            $total = 0;
            foreach ($rows as $r) {
                if (!$r['TrangThai']) throw new RuntimeException('“' . $r['TenDT'] . '” đã ngừng bán. Vui lòng xóa khỏi giỏ hàng.');
                if ($r['SoLuong'] > MAX_PER_ITEM) throw new RuntimeException('“' . $r['TenDT'] . '” tối đa ' . MAX_PER_ITEM . ' máy mỗi đơn. Vui lòng cập nhật giỏ hàng.');
                if ($r['SoLuongTon'] < $r['SoLuong']) throw new RuntimeException('“' . $r['TenDT'] . '” chỉ còn ' . (int)$r['SoLuongTon'] . ' máy. Vui lòng cập nhật giỏ hàng.');
                $total += $r['GiaBan'] * $r['SoLuong'];
            }
            $pdo->prepare('INSERT INTO donhang (MaND, NguoiNhan, SDTNhan, DiaChiNhan, GhiChu, PhuongThucTT, TrangThai, TongTien) VALUES (?, ?, ?, ?, ?, ?, 1, ?)')
                ->execute([$uid, $old['NguoiNhan'], $old['SDT'], $old['DiaChi'], $old['GhiChu'] !== '' ? $old['GhiChu'] : null, $old['PT'], $total + PHI_GIAO_HANG]);
            $maDH = (int)$pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO ct_donhang (MaDH, MaBT, SoLuong, DonGia) VALUES (?, ?, ?, ?)');
            $dec = $pdo->prepare('UPDATE bienthe SET SoLuongTon = SoLuongTon - ? WHERE MaBT = ? AND SoLuongTon >= ?');
            foreach ($rows as $r) {
                $ins->execute([$maDH, $r['MaBT'], $r['SoLuong'], $r['GiaBan']]);
                $dec->execute([$r['SoLuong'], $r['MaBT'], $r['SoLuong']]);
                if ($dec->rowCount() !== 1) throw new RuntimeException('Không đủ hàng cho “' . $r['TenDT'] . '”.');
            }
            $del = $pdo->prepare('DELETE FROM ct_giohang WHERE MaGH = ? AND MaBT = ?');   // máy không chọn vẫn ở lại giỏ
            foreach ($rows as $r) $del->execute([$r['MaGH'], $r['MaBT']]);
            $pdo->prepare('UPDATE nguoidung SET DiaChi = ? WHERE MaND = ? AND DiaChi IS NULL')->execute([$old['DiaChi'], $uid]);
            $pdo->commit();
            flash('Đặt hàng thành công! Mã đơn của bạn là #' . $maDH . '.');
            redirect('orders.php?id=' . $maDH);
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $err['chung'] = $ex->getMessage();
            $items = $pick(cart_items($pdo, $uid));
            if (!$items) { flash('Các sản phẩm này không còn trong giỏ hàng.', 'bad'); redirect('cart.php'); }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $err['chung'] = 'Không thể đặt hàng lúc này, vui lòng thử lại.';
        }
    }
}
$fe = fn($k) => isset($err[$k]) ? '<div class="err">' . e($err[$k]) . '</div>' : '';
$total = 0;
foreach ($items as $it) $total += $it['GiaBan'] * $it['SoLuong'];

$pageTitle = 'Thanh toán';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <h1 style="margin:24px 0 0">Thanh toán</h1>
  <div class="two">
    <form method="post" class="box" novalidate>
      <h3>Thông tin nhận hàng</h3>
      <?php if (isset($err['chung'])): ?><div class="alert"><?= e($err['chung']) ?></div><?php endif; ?>
      <?= csrf_field() ?>
      <?php foreach ($items as $it): ?><input type="hidden" name="chon[]" value="<?= (int)$it['MaBT'] ?>"><?php endforeach; ?>
      <div class="f"><label for="NguoiNhan">Người nhận</label><input id="NguoiNhan" name="NguoiNhan" value="<?= e($old['NguoiNhan']) ?>" required><?= $fe('NguoiNhan') ?></div>
      <div class="f"><label for="SDT">Số điện thoại</label><input id="SDT" name="SDT" type="tel" value="<?= e($old['SDT']) ?>" required><?= $fe('SDT') ?></div>
      <div class="f"><label for="DiaChi">Địa chỉ giao hàng</label><input id="DiaChi" name="DiaChi" value="<?= e($old['DiaChi']) ?>" required><?= $fe('DiaChi') ?></div>
      <div class="f"><label for="GhiChu">Ghi chú (không bắt buộc)</label><textarea id="GhiChu" name="GhiChu" rows="2" maxlength="500"><?= e($old['GhiChu']) ?></textarea><?= $fe('GhiChu') ?></div>
      <div class="f"><label for="PT">Phương thức thanh toán</label>
        <select id="PT" name="PT" required>
          <?php foreach (PAYMENT_METHODS as $k => $label): ?>
            <option value="<?= e($k) ?>" <?= $old['PT'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select><?= $fe('PT') ?>
      </div>
      <button class="btn full">Đặt hàng</button>
    </form>
    <div class="box">
      <h3>Đơn hàng của bạn</h3>
      <?php foreach ($items as $it): ?>
        <div class="rv"><b><?= e($it['TenDT']) ?></b><br><small><?= e(variant_label($it)) ?> × <?= (int)$it['SoLuong'] ?></small>
          <div style="text-align:right"><?= vnd($it['GiaBan'] * $it['SoLuong']) ?></div></div>
      <?php endforeach; ?>
      <div class="gs"><span>Tạm tính</span><span><?= vnd($total) ?></span></div>
      <div class="gs"><span>Phí giao hàng</span><span><?= PHI_GIAO_HANG ? vnd(PHI_GIAO_HANG) : 'Miễn phí' ?></span></div>
      <div class="gs tong"><b>Tổng cộng</b><b><?= vnd($total + PHI_GIAO_HANG) ?></b></div>
      <p><a href="cart.php" style="color:var(--ac)">← Quay lại giỏ hàng</a></p>
    </div>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
