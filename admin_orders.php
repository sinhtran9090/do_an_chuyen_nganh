<?php
require __DIR__ . '/config/db.php';
require_role(ROLE_ADMIN);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $id = (int)($_POST['id'] ?? 0); $new = (int)($_POST['to'] ?? 0);
    if (($_POST['action'] ?? '') === 'ship') {
        // Giao hàng: bắt buộc nhập IMEI cho từng máy
        $errShip = ship_order($pdo, $id, (array)($_POST['imei'] ?? []));
        if ($errShip === null) flash('Đơn #' . $id . ' → ' . ORDER_STATUS[3] . ' (đã ghi IMEI từng máy).');
        else flash($errShip, 'bad');
    } elseif (isset(ORDER_STATUS[$new]) && advance_order($pdo, $id, $new)) {
        flash('Đơn #' . $id . ' → ' . ORDER_STATUS[$new] . '.');
    } else {
        flash('Không thể chuyển trạng thái (đơn đã thay đổi hoặc chuyển không hợp lệ).', 'bad');
    }
    redirect('admin_orders.php?id=' . $id);
}

$id = (int)($_GET['id'] ?? 0);
$order = null;
if ($id) {
    $st = $pdo->prepare('SELECT o.*, n.Email FROM donhang o JOIN nguoidung n ON n.MaND = o.MaND WHERE o.MaDH = ?');
    $st->execute([$id]);
    $order = $st->fetch();
    if (!$order) { flash('Không tìm thấy đơn hàng.', 'bad'); redirect('admin_orders.php'); }
    $it = $pdo->prepare('SELECT c.MaCT, c.SoLuong, c.DonGia, b.MauSac, b.RAM, b.BoNho, d.TenDT FROM ct_donhang c
        JOIN bienthe b ON b.MaBT = c.MaBT JOIN dienthoai d ON d.MaDT = b.MaDT WHERE c.MaDH = ?');
    $it->execute([$id]);
    $lines = $it->fetchAll();
    $imeis = order_imeis($pdo, $id);
} else {
    $f = (int)($_GET['st'] ?? 0);
    $q = search_q();
    $pt = (string)($_GET['pt'] ?? '');
    $where = ' WHERE 1=1'; $args = [];
    if (isset(ORDER_STATUS[$f])) { $where .= ' AND o.TrangThai = ?'; $args[] = $f; }
    if (isset(PAYMENT_METHODS[$pt])) { $where .= ' AND o.PhuongThucTT = ?'; $args[] = $pt; }
    if ($q !== '') {
        // mã đơn (#12 hoặc 12), người nhận, SĐT, địa chỉ, email tài khoản, tên máy trong đơn, IMEI đã giao
        $where .= " AND (o.MaDH = ? OR o.NguoiNhan LIKE ? ESCAPE '!' OR o.SDTNhan LIKE ? ESCAPE '!' OR o.DiaChiNhan LIKE ? ESCAPE '!' OR n.Email LIKE ? ESCAPE '!'
                   OR EXISTS (SELECT 1 FROM ct_donhang c JOIN bienthe b ON b.MaBT = c.MaBT JOIN dienthoai d ON d.MaDT = b.MaDT
                              LEFT JOIN imei_may i ON i.MaCT = c.MaCT
                              WHERE c.MaDH = o.MaDH AND (d.TenDT LIKE ? ESCAPE '!' OR i.IMEI LIKE ? ESCAPE '!')))";
        $lp = like_param($q);
        array_push($args, (int)ltrim($q, '#'), $lp, $lp, $lp, $lp, $lp, $lp);
    }
    $from = ' FROM donhang o JOIN nguoidung n ON n.MaND = o.MaND' . $where;
    $cnt = $pdo->prepare('SELECT COUNT(*)' . $from);
    $cnt->execute($args);
    $total = (int)$cnt->fetchColumn();
    $page = min(page_num(), max(1, (int)ceil($total / PER_PAGE_LIST)));
    $st = $pdo->prepare('SELECT o.MaDH, o.NguoiNhan, o.SDTNhan, o.NgayTao, o.TongTien, o.TrangThai, o.PhuongThucTT, n.Email' . $from
        . ' ORDER BY o.MaDH DESC LIMIT ' . PER_PAGE_LIST . ' OFFSET ' . page_offset($page, PER_PAGE_LIST));
    $st->execute($args);
    $list = $st->fetchAll();
}
$pageTitle = 'Quản lý đơn hàng';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <h1 style="margin:24px 0 0">Quản lý đơn hàng</h1>
  <?php require __DIR__ . '/includes/admin_nav.php'; ?>
<?php if ($order): ?>
  <div class="two">
    <div class="box">
      <h3>Đơn #<?= (int)$order['MaDH'] ?> <?= status_badge($order['TrangThai']) ?></h3>
      <div class="scroll"><table class="tbl">
        <tr><th>Sản phẩm</th><th class="r">Đơn giá</th><th class="r">SL</th><th class="r">Thành tiền</th></tr>
        <?php foreach ($lines as $l): ?><tr><td><b><?= e($l['TenDT']) ?></b><br><small><?= e(variant_label($l)) ?></small><?php foreach ($imeis[(int)$l['MaCT']] ?? [] as $im): ?><br><small>IMEI: <b><?= e($im) ?></b></small><?php endforeach; ?></td><td class="r"><?= vnd($l['DonGia']) ?></td><td class="r"><?= (int)$l['SoLuong'] ?></td><td class="r"><?= vnd($l['DonGia'] * $l['SoLuong']) ?></td></tr><?php endforeach; ?>
      </table></div>
      <?= order_sum_html($order, $lines) ?>
      <div class="row">
        <?php foreach (ORDER_NEXT[(int)$order['TrangThai']] ?? [] as $to): if ($to === 3) continue; // "Đang giao" đi qua form IMEI bên dưới ?>
          <form method="post" class="inl" <?= $to === 5 ? 'onsubmit="return confirm(\'Hủy đơn và hoàn lại tồn kho?\')"' : '' ?>>
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$order['MaDH'] ?>"><input type="hidden" name="to" value="<?= $to ?>">
            <button class="btn sm <?= $to === 5 ? 'danger' : '' ?>"><?= $to === 5 ? 'Hủy đơn' : 'Chuyển sang “' . e(ORDER_STATUS[$to]) . '”' ?></button>
          </form>
        <?php endforeach; ?>
        <?php if (!isset(ORDER_NEXT[(int)$order['TrangThai']])): ?><small>Đơn đã kết thúc, không thể thay đổi.</small><?php endif; ?>
      </div>
      <?php if ((int)$order['TrangThai'] === 2): ?>
      <form method="post" class="box" style="margin-top:16px">
        <h3>Giao hàng – nhập IMEI từng máy</h3>
        <?= csrf_field() ?><input type="hidden" name="action" value="ship"><input type="hidden" name="id" value="<?= (int)$order['MaDH'] ?>">
        <?php foreach ($lines as $l): ?>
          <div class="f"><label><?= e($l['TenDT']) ?> <small><?= e(variant_label($l)) ?></small></label>
            <?php for ($i = 1; $i <= (int)$l['SoLuong']; $i++): ?>
              <input name="imei[<?= (int)$l['MaCT'] ?>][]" inputmode="numeric" maxlength="15" pattern="\d{15}" placeholder="IMEI máy <?= $i ?> (15 chữ số)" style="margin-bottom:6px" required>
            <?php endfor; ?>
          </div>
        <?php endforeach; ?>
        <button class="btn sm">Xác nhận giao hàng</button>
      </form>
      <?php endif; ?>
    </div>
    <div class="box"><h3>Khách hàng</h3>
      <p><b><?= e($order['NguoiNhan']) ?></b><br><?= e($order['SDTNhan']) ?><br><?= e($order['DiaChiNhan']) ?><br><small><?= e($order['Email']) ?></small></p>
      <?php if ($order['GhiChu']): ?><p><small>Ghi chú:</small> <?= e($order['GhiChu']) ?></p><?php endif; ?>
      <p><small>Thanh toán:</small> <?= e(PAYMENT_METHODS[$order['PhuongThucTT']] ?? '') ?><br><small>Đặt lúc <?= e(date('H:i d/m/Y', strtotime($order['NgayTao']))) ?></small></p>
      <a class="btn ghost sm" href="admin_orders.php">← Danh sách</a>
    </div>
  </div>
<?php else: ?>
  <?= admin_search_bar('Tìm theo mã đơn, tên / SĐT người nhận, email, địa chỉ, tên máy hoặc IMEI…', [
        'pt' => ['Thanh toán' => PAYMENT_METHODS],
     ], ['st'], $total) ?>
  <?php $tabq = fn($k) => '?' . http_build_query(array_filter(['st' => $k, 'q' => $q, 'pt' => $pt])); ?>
  <div class="anav" style="margin-top:0"><a href="<?= e($tabq(null)) ?>" class="<?= !$f ? 'on' : '' ?>">Tất cả</a>
    <?php foreach (ORDER_STATUS as $k => $l): ?><a href="<?= e($tabq($k)) ?>" class="<?= $f === $k ? 'on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?></div>
  <?php if (!$list): ?><div class="empty">Không có đơn hàng<?= $q !== '' ? ' phù hợp với “' . e($q) . '”' : '' ?>.</div><?php else: ?>
  <div class="scroll"><table class="tbl"><tr><th>Mã</th><th>Người nhận</th><th>Ngày đặt</th><th>TT</th><th class="r">Tổng tiền</th><th>Trạng thái</th><th></th></tr>
    <?php foreach ($list as $o): ?><tr><td>#<?= hl($o['MaDH'], ltrim($q, '#')) ?></td><td><?= hl($o['NguoiNhan'], $q) ?><br><small class="muted"><?= hl($o['SDTNhan'], $q) ?> · <?= hl($o['Email'], $q) ?></small></td><td><?= e(date('d/m/Y H:i', strtotime($o['NgayTao']))) ?></td><td><?= e($o['PhuongThucTT']) ?></td><td class="r"><b><?= vnd($o['TongTien']) ?></b></td><td><?= status_badge($o['TrangThai']) ?></td><td><a class="btn sm ghost" href="?id=<?= (int)$o['MaDH'] ?>">Xử lý</a></td></tr><?php endforeach; ?>
  </table></div><?= pager($total, PER_PAGE_LIST, $page) ?><?php endif; ?>
<?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
