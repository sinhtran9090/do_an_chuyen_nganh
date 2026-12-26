<?php
require __DIR__ . '/config/db.php';
$pageTitle = 'Tra cứu bảo hành';

$imei = preg_replace('/\s+/', '', trim($_GET['imei'] ?? ''));
$res = null;
$msg = '';
if ($imei !== '') {
    if (!imei_valid($imei)) {
        $msg = 'IMEI gồm 15 chữ số và phải đúng mã kiểm tra. Bấm *#06# trên máy để xem IMEI.';
    } else {
        $st = $pdo->prepare('SELECT i.IMEI, i.NgayGan, d.TenDT, b.MauSac, b.RAM, b.BoNho, o.MaDH, o.TrangThai,
                DATE_ADD(i.NgayGan, INTERVAL ' . (int)WARRANTY_MONTHS . ' MONTH) AS het_bh, (DATE_ADD(i.NgayGan, INTERVAL ' . (int)WARRANTY_MONTHS . ' MONTH) >= NOW()) AS con_bh
            FROM imei_may i JOIN ct_donhang c ON c.MaCT = i.MaCT JOIN donhang o ON o.MaDH = c.MaDH
            JOIN bienthe b ON b.MaBT = c.MaBT JOIN dienthoai d ON d.MaDT = b.MaDT WHERE i.IMEI = ?');
        $st->execute([$imei]);
        $res = $st->fetch() ?: null;
        if (!$res) $msg = 'Không tìm thấy IMEI này trong dữ liệu bán hàng của PhoneStore.';
    }
}
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <section class="page-hero"><h1>Tra cứu bảo hành</h1><p>Nhập số IMEI của máy mua tại PhoneStore để xem thông tin và thời hạn bảo hành (<?= (int)WARRANTY_MONTHS ?> tháng kể từ ngày giao máy).</p></section>
  <form method="get" class="box row" style="max-width:560px;margin-bottom:16px">
    <input class="qty" style="flex:1;width:auto" name="imei" inputmode="numeric" maxlength="20" placeholder="Nhập IMEI (15 chữ số)" value="<?= e($imei) ?>" aria-label="IMEI" required>
    <button class="btn">Tra cứu</button>
  </form>
  <?php if ($msg): ?><div class="alert" style="max-width:560px"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($res): ?>
  <div class="box" style="max-width:560px">
    <h3><?= e($res['TenDT']) ?> <span class="bd <?= $res['con_bh'] ? 'ok' : 'x' ?>"><?= $res['con_bh'] ? 'Còn bảo hành' : 'Hết bảo hành' ?></span></h3>
    <p><small>Phiên bản:</small> <?= e(variant_label($res)) ?><br>
       <small>IMEI:</small> <b><?= e($res['IMEI']) ?></b><br>
       <small>Ngày giao máy:</small> <?= e(date('d/m/Y', strtotime($res['NgayGan']))) ?><br>
       <small>Bảo hành đến:</small> <b><?= e(date('d/m/Y', strtotime($res['het_bh']))) ?></b></p>
  </div>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
