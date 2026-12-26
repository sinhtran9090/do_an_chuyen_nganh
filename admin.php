<?php
require __DIR__ . '/config/db.php';
require_role(ROLE_ADMIN); // chỉ Admin được vào; khách bị chuyển sang 403.php, chưa đăng nhập bị chuyển sang login.php
$pageTitle = 'Quản trị';

$byStatus = array_fill_keys(array_keys(ORDER_STATUS), 0);
foreach ($pdo->query('SELECT TrangThai, COUNT(*) n FROM donhang GROUP BY TrangThai') as $r) $byStatus[(int)$r['TrangThai']] = (int)$r['n'];
$revenue  = (float)$pdo->query('SELECT COALESCE(SUM(TongTien),0) FROM donhang WHERE TrangThai = 4')->fetchColumn();
$revMonth = (float)$pdo->query("SELECT COALESCE(SUM(TongTien),0) FROM donhang WHERE TrangThai = 4 AND DATE_FORMAT(NgayCapNhat,'%Y-%m') = DATE_FORMAT(NOW(),'%Y-%m')")->fetchColumn();
$nUsers   = (int)$pdo->query('SELECT COUNT(*) FROM nguoidung WHERE MaVT = ' . ROLE_KHACH)->fetchColumn();
$nPhones  = (int)$pdo->query('SELECT COUNT(*) FROM dienthoai WHERE TrangThai = 1')->fetchColumn();
$low = $pdo->query('SELECT b.MaBT, b.MauSac, b.RAM, b.BoNho, b.SoLuongTon, d.TenDT FROM bienthe b JOIN dienthoai d ON d.MaDT = b.MaDT
                    WHERE d.TrangThai = 1 AND b.SoLuongTon <= 5 ORDER BY b.SoLuongTon, d.TenDT LIMIT 10')->fetchAll();
$top = $pdo->query('SELECT d.TenDT, SUM(c.SoLuong) sl FROM ct_donhang c JOIN donhang o ON o.MaDH = c.MaDH JOIN bienthe b ON b.MaBT = c.MaBT
                    JOIN dienthoai d ON d.MaDT = b.MaDT WHERE o.TrangThai = 4 GROUP BY d.MaDT, d.TenDT ORDER BY sl DESC LIMIT 5')->fetchAll();
$recent = $pdo->query('SELECT o.MaDH, o.NgayTao, o.TongTien, o.TrangThai, o.NguoiNhan FROM donhang o ORDER BY o.MaDH DESC LIMIT 6')->fetchAll();

// Tìm nhanh toàn trang quản trị: khách hàng, điện thoại, đơn hàng (5 kết quả mỗi loại)
$q = search_q();
$gs = null;
if ($q !== '') {
    $lp = like_param($q); $num = (int)ltrim($q, '#');
    $a = $pdo->prepare("SELECT MaND, HoTen, Email, SoDienThoai, MaVT FROM nguoidung
        WHERE HoTen LIKE ? ESCAPE '!' OR Email LIKE ? ESCAPE '!' OR SoDienThoai LIKE ? ESCAPE '!' ORDER BY MaND DESC LIMIT 5");
    $a->execute([$lp, $lp, $lp]);
    $b = $pdo->prepare("SELECT d.MaDT, d.TenDT, d.TrangThai, h.TenHang FROM dienthoai d JOIN hang h ON h.MaHang = d.MaHang
        WHERE d.TenDT LIKE ? ESCAPE '!' OR h.TenHang LIKE ? ESCAPE '!' OR d.MaDT = ? ORDER BY d.MaDT DESC LIMIT 5");
    $b->execute([$lp, $lp, $num]);
    $c = $pdo->prepare("SELECT o.MaDH, o.NguoiNhan, o.SDTNhan, o.TongTien, o.TrangThai FROM donhang o JOIN nguoidung n ON n.MaND = o.MaND
        WHERE o.MaDH = ? OR o.NguoiNhan LIKE ? ESCAPE '!' OR o.SDTNhan LIKE ? ESCAPE '!' OR n.Email LIKE ? ESCAPE '!'
           OR EXISTS (SELECT 1 FROM ct_donhang x JOIN imei_may i ON i.MaCT = x.MaCT WHERE x.MaDH = o.MaDH AND i.IMEI LIKE ? ESCAPE '!')
        ORDER BY o.MaDH DESC LIMIT 5");
    $c->execute([$num, $lp, $lp, $lp, $lp]);
    $gs = ['users' => $a->fetchAll(), 'phones' => $b->fetchAll(), 'orders' => $c->fetchAll()];
}

require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <h1 style="margin:24px 0 0">Trang quản trị</h1>
  <p style="color:var(--mute);margin:4px 0 0">Xin chào <?= e($_SESSION['user']['HoTen']) ?>.</p>
  <?php require __DIR__ . '/includes/admin_nav.php'; ?>
  <?= admin_search_bar('Tìm nhanh khách hàng, điện thoại, đơn hàng (tên, email, SĐT, mã đơn, IMEI)…') ?>
  <?php if ($gs !== null): $qq = e(urlencode($q)); ?>
  <div class="gsr">
    <div class="box"><h3>Khách hàng <a href="admin_users.php?q=<?= $qq ?>">Xem tất cả →</a></h3>
      <?php foreach ($gs['users'] as $u): ?><a class="gi" href="admin_users.php?q=<?= e(urlencode($u['Email'])) ?>"><b><?= hl($u['HoTen'], $q) ?></b><?= (int)$u['MaVT'] === ROLE_ADMIN ? ' <span class="bd info">Admin</span>' : '' ?><small><?= hl($u['Email'], $q) ?> · <?= hl($u['SoDienThoai'], $q) ?></small></a><?php endforeach; ?>
      <?php if (!$gs['users']): ?><p class="muted">Không có kết quả.</p><?php endif; ?></div>
    <div class="box"><h3>Điện thoại <a href="admin_phones.php?q=<?= $qq ?>">Xem tất cả →</a></h3>
      <?php foreach ($gs['phones'] as $ph): ?><a class="gi" href="admin_phone_edit.php?id=<?= (int)$ph['MaDT'] ?>"><b><?= hl($ph['TenDT'], $q) ?></b><?= $ph['TrangThai'] ? '' : ' <span class="bd x">Đã ẩn</span>' ?><small>#<?= (int)$ph['MaDT'] ?> · <?= hl($ph['TenHang'], $q) ?></small></a><?php endforeach; ?>
      <?php if (!$gs['phones']): ?><p class="muted">Không có kết quả.</p><?php endif; ?></div>
    <div class="box"><h3>Đơn hàng <a href="admin_orders.php?q=<?= $qq ?>">Xem tất cả →</a></h3>
      <?php foreach ($gs['orders'] as $o): ?><a class="gi" href="admin_orders.php?id=<?= (int)$o['MaDH'] ?>"><b>#<?= (int)$o['MaDH'] ?> – <?= hl($o['NguoiNhan'], $q) ?></b> <?= status_badge($o['TrangThai']) ?><small><?= hl($o['SDTNhan'], $q) ?> · <?= vnd($o['TongTien']) ?></small></a><?php endforeach; ?>
      <?php if (!$gs['orders']): ?><p class="muted">Không có kết quả.</p><?php endif; ?></div>
  </div>
  <?php endif; ?>
  <div class="stats four">
    <div class="box"><b><?= $byStatus[1] ?></b><span>Đơn chờ xác nhận</span></div>
    <div class="box"><b><?= vnd($revMonth) ?></b><span>Doanh thu tháng này</span></div>
    <div class="box"><b><?= vnd($revenue) ?></b><span>Tổng doanh thu (đơn hoàn thành)</span></div>
    <div class="box"><b><?= $nPhones ?> / <?= $nUsers ?></b><span>Mẫu đang bán / Khách hàng</span></div>
  </div>
  <div class="cols" style="grid-template-columns:1fr 1fr;align-items:start">
    <div class="box"><h3>Đơn theo trạng thái</h3>
      <?php foreach (ORDER_STATUS as $k => $label): ?>
        <div class="row" style="justify-content:space-between;padding:4px 0"><a href="admin_orders.php?st=<?= $k ?>"><?= status_badge($k) ?></a><b><?= $byStatus[$k] ?></b></div>
      <?php endforeach; ?>
    </div>
    <div class="box"><h3>Bán chạy (đơn hoàn thành)</h3>
      <?php if (!$top): ?><p>Chưa có dữ liệu.</p><?php endif; ?>
      <?php foreach ($top as $t): ?><div class="row" style="justify-content:space-between;padding:4px 0"><span><?= e($t['TenDT']) ?></span><b><?= (int)$t['sl'] ?> máy</b></div><?php endforeach; ?>
    </div>
    <div class="box"><h3>Sắp hết hàng (≤ 5)</h3>
      <?php if (!$low): ?><p>Tồn kho ổn định.</p><?php endif; ?>
      <?php foreach ($low as $l): ?><div class="row" style="justify-content:space-between;padding:4px 0"><span><?= e($l['TenDT']) ?> <small><?= e(variant_label($l)) ?></small></span><span class="bd <?= $l['SoLuongTon'] ? 'wait' : 'x' ?>"><?= (int)$l['SoLuongTon'] ?></span></div><?php endforeach; ?>
      <p><a href="admin_stock.php" style="color:var(--ac)">Nhập kho →</a></p>
    </div>
    <div class="box"><h3>Đơn mới nhất</h3>
      <?php foreach ($recent as $o): ?><div class="row" style="justify-content:space-between;padding:4px 0"><a href="admin_orders.php?id=<?= (int)$o['MaDH'] ?>">#<?= (int)$o['MaDH'] ?> · <?= e($o['NguoiNhan']) ?></a><span><?= vnd($o['TongTien']) ?> <?= status_badge($o['TrangThai']) ?></span></div><?php endforeach; ?>
      <?php if (!$recent): ?><p>Chưa có đơn hàng.</p><?php endif; ?>
    </div>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
