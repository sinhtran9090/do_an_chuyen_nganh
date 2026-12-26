<?php
require __DIR__ . '/config/db.php';
require_login();
$uid = (int)$_SESSION['user']['MaND'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    csrf_or_die();
    $id = (int)($_POST['id'] ?? 0);
    if (cancel_order($pdo, $id, $uid, [1])) flash('Đã hủy đơn hàng #' . $id . '.');
    else flash('Không thể hủy đơn này (chỉ hủy được khi đơn đang ở trạng thái Chờ xác nhận).', 'bad');
    redirect('orders.php?id=' . $id);
}

$id = (int)($_GET['id'] ?? 0);
$order = null;
if ($id) {
    $st = $pdo->prepare('SELECT * FROM donhang WHERE MaDH = ? AND MaND = ?');
    $st->execute([$id, $uid]);
    $order = $st->fetch();
    if (!$order) { http_response_code(404); flash('Không tìm thấy đơn hàng.', 'bad'); redirect('orders.php'); }
    $it = $pdo->prepare('SELECT c.MaCT, c.SoLuong, c.DonGia, b.MauSac, b.RAM, b.BoNho, d.MaDT, d.TenDT
        FROM ct_donhang c JOIN bienthe b ON b.MaBT = c.MaBT JOIN dienthoai d ON d.MaDT = b.MaDT WHERE c.MaDH = ?');
    $it->execute([$id]);
    $lines = $it->fetchAll();
    $imeis = in_array((int)$order['TrangThai'], [3, 4], true) ? order_imeis($pdo, $id) : [];
} else {
    $cnt = $pdo->prepare('SELECT COUNT(*) FROM donhang WHERE MaND = ?');
    $cnt->execute([$uid]);
    $total = (int)$cnt->fetchColumn();
    $page = min(page_num(), max(1, (int)ceil($total / PER_PAGE_LIST)));
    $st = $pdo->prepare('SELECT MaDH, NgayTao, TongTien, TrangThai, PhuongThucTT FROM donhang WHERE MaND = ? ORDER BY MaDH DESC LIMIT ' . PER_PAGE_LIST . ' OFFSET ' . page_offset($page, PER_PAGE_LIST));
    $st->execute([$uid]);
    $list = $st->fetchAll();
}

$pageTitle = $order ? 'Đơn hàng #' . $order['MaDH'] : 'Đơn hàng của tôi';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
<?php if ($order): ?>
  <div class="crumb"><a href="orders.php">Đơn hàng của tôi</a> › #<?= (int)$order['MaDH'] ?></div>
  <div class="two">
    <div class="box">
      <h3>Đơn hàng #<?= (int)$order['MaDH'] ?> <?= status_badge($order['TrangThai']) ?></h3>
      <div class="scroll"><table class="tbl">
        <tr><th>Sản phẩm</th><th class="r">Đơn giá</th><th class="r">SL</th><th class="r">Thành tiền</th></tr>
        <?php foreach ($lines as $l): ?>
          <tr><td><a href="product.php?id=<?= (int)$l['MaDT'] ?>"><b><?= e($l['TenDT']) ?></b></a><br><small><?= e(variant_label($l)) ?></small><?php foreach ($imeis[(int)$l['MaCT']] ?? [] as $im): ?><br><small>IMEI: <b><?= e($im) ?></b> · <a href="baohanh.php?imei=<?= e($im) ?>" style="color:var(--ac)">Tra cứu bảo hành</a></small><?php endforeach; ?></td>
            <td class="r"><?= vnd($l['DonGia']) ?></td><td class="r"><?= (int)$l['SoLuong'] ?></td><td class="r"><?= vnd($l['DonGia'] * $l['SoLuong']) ?></td></tr>
        <?php endforeach; ?>
      </table></div>
      <?= order_sum_html($order, $lines) ?>
      <?php if ((int)$order['TrangThai'] === 1): ?>
        <form method="post" onsubmit="return confirm('Bạn chắc chắn muốn hủy đơn này?')">
          <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int)$order['MaDH'] ?>">
          <button class="btn danger sm">Hủy đơn hàng</button>
        </form>
      <?php endif; ?>
    </div>
    <div class="box">
      <h3>Thông tin giao hàng</h3>
      <p><b><?= e($order['NguoiNhan']) ?></b><br><?= e($order['SDTNhan']) ?><br><?= e($order['DiaChiNhan']) ?></p>
      <?php if ($order['GhiChu']): ?><p><small>Ghi chú:</small> <?= e($order['GhiChu']) ?></p><?php endif; ?>
      <p><small>Thanh toán:</small> <?= e(PAYMENT_METHODS[$order['PhuongThucTT']] ?? $order['PhuongThucTT']) ?></p>
      <?php if ($order['PhuongThucTT'] === 'CK' && in_array((int)$order['TrangThai'], [1, 2, 3], true)): ?>
        <div class="hint"><?= e(BANK_INFO) ?><br>Nội dung chuyển khoản: <b>DH<?= (int)$order['MaDH'] ?></b></div>
      <?php endif; ?>
      <p><small>Đặt lúc <?= e(date('H:i d/m/Y', strtotime($order['NgayTao']))) ?></small></p>
    </div>
  </div>
<?php else: ?>
  <h1 style="margin:24px 0 14px">Đơn hàng của tôi</h1>
  <?php if (!$list): ?><div class="empty">Bạn chưa có đơn hàng nào. <a href="index.php">Mua sắm ngay</a></div>
  <?php else: ?>
  <div class="scroll"><table class="tbl">
    <tr><th>Mã đơn</th><th>Ngày đặt</th><th>Thanh toán</th><th class="r">Tổng tiền</th><th>Trạng thái</th><th></th></tr>
    <?php foreach ($list as $o): ?>
      <tr><td>#<?= (int)$o['MaDH'] ?></td><td><?= e(date('d/m/Y H:i', strtotime($o['NgayTao']))) ?></td><td><?= e($o['PhuongThucTT']) ?></td>
        <td class="r"><b><?= vnd($o['TongTien']) ?></b></td><td><?= status_badge($o['TrangThai']) ?></td>
        <td><a class="btn sm ghost" href="orders.php?id=<?= (int)$o['MaDH'] ?>">Chi tiết</a></td></tr>
    <?php endforeach; ?>
  </table></div>
  <?= pager($total, PER_PAGE_LIST, $page) ?>
  <?php endif; ?>
<?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
