<?php
require __DIR__ . '/config/db.php';
require_role(ROLE_ADMIN);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $bt = (int)($_POST['bt'] ?? 0); $sl = (int)($_POST['sl'] ?? 0); $gia = (int)($_POST['gia'] ?? 0);
    $gc = mb_substr(trim($_POST['gc'] ?? ''), 0, 255);
    if ($sl < 1 || $sl > 100000 || $gia < 0) {
        flash('Số lượng phải từ 1 và giá nhập không âm.', 'bad');
    } else {
        try {
            $pdo->beginTransaction();
            $ok = $pdo->prepare('SELECT 1 FROM bienthe WHERE MaBT = ? FOR UPDATE');
            $ok->execute([$bt]);
            if (!$ok->fetchColumn()) throw new RuntimeException('Phiên bản không tồn tại.');
            $pdo->prepare('INSERT INTO phieunhap (MaND, GhiChu) VALUES (?, ?)')->execute([$_SESSION['user']['MaND'], $gc !== '' ? $gc : null]);
            $pn = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO ct_phieunhap (MaPN, MaBT, SoLuong, GiaNhap) VALUES (?, ?, ?, ?)')->execute([$pn, $bt, $sl, $gia]);
            $pdo->prepare('UPDATE bienthe SET SoLuongTon = SoLuongTon + ? WHERE MaBT = ?')->execute([$sl, $bt]);
            $pdo->commit();
            flash('Đã lập phiếu nhập #' . $pn . ' (+' . $sl . ' máy).');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash($ex instanceof RuntimeException ? $ex->getMessage() : 'Không lập được phiếu nhập.', 'bad');
        }
    }
    redirect('admin_stock.php');
}

$vars = $pdo->query('SELECT b.MaBT, b.MauSac, b.RAM, b.BoNho, b.SoLuongTon, d.TenDT FROM bienthe b JOIN dienthoai d ON d.MaDT = b.MaDT ORDER BY d.TenDT, b.GiaBan')->fetchAll();
// Tìm phiếu nhập: số phiếu, tên máy, màu, ghi chú/nhà cung cấp, người lập
$q = search_q();
$where = ''; $args = [];
if ($q !== '') {
    $where = " WHERE (p.MaPN = ? OR d.TenDT LIKE ? ESCAPE '!' OR b.MauSac LIKE ? ESCAPE '!' OR p.GhiChu LIKE ? ESCAPE '!' OR n.HoTen LIKE ? ESCAPE '!')";
    $lp = like_param($q);
    $args = [(int)ltrim($q, '#'), $lp, $lp, $lp, $lp];
}
$hst = $pdo->prepare('SELECT p.MaPN, p.NgayNhap, p.GhiChu, n.HoTen, c.SoLuong, c.GiaNhap, b.MauSac, b.RAM, b.BoNho, d.TenDT
    FROM phieunhap p JOIN ct_phieunhap c ON c.MaPN = p.MaPN JOIN bienthe b ON b.MaBT = c.MaBT JOIN dienthoai d ON d.MaDT = b.MaDT
    JOIN nguoidung n ON n.MaND = p.MaND' . $where . ' ORDER BY p.MaPN DESC LIMIT ' . ($q !== '' ? 100 : 20));
$hst->execute($args);
$hist = $hst->fetchAll();

$pageTitle = 'Nhập kho';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <h1 style="margin:24px 0 0">Nhập kho</h1>
  <?php require __DIR__ . '/includes/admin_nav.php'; ?>
  <form method="post" class="box" style="margin-bottom:20px;max-width:640px"><?= csrf_field() ?>
    <div class="f"><label for="bt">Phiên bản</label>
      <div class="asearch-in sel-filter"><i class="fa-solid fa-magnifying-glass"></i><input type="search" data-filter-select="bt" placeholder="Gõ để lọc: tên máy, màu, dung lượng…" aria-label="Lọc danh sách phiên bản"></div>
      <select id="bt" name="bt" required size="1">
      <?php foreach ($vars as $v): ?><option value="<?= (int)$v['MaBT'] ?>"><?= e($v['TenDT'] . ' – ' . variant_label($v) . ' (tồn ' . $v['SoLuongTon'] . ')') ?></option><?php endforeach; ?></select></div>
    <div class="row"><div class="f"><label for="sl">Số lượng nhập</label><input class="qty" type="number" id="sl" name="sl" min="1" max="100000" required></div>
      <div class="f"><label for="gia">Giá nhập / máy (₫)</label><input class="qty" style="width:160px" type="number" id="gia" name="gia" min="0" step="1000" value="0" required></div></div>
    <div class="f"><label for="gc">Ghi chú / nhà cung cấp</label><input id="gc" name="gc" maxlength="255"></div>
    <button class="btn">Lập phiếu nhập</button>
  </form>
  <h2><?= $q !== '' ? 'Phiếu nhập tìm thấy' : '20 phiếu nhập gần nhất' ?></h2>
  <?= admin_search_bar('Tìm phiếu nhập theo số phiếu, tên máy, màu, nhà cung cấp/ghi chú, người lập…', [], [], count($hist)) ?>
  <div class="scroll"><table class="tbl"><tr><th>Phiếu</th><th>Ngày</th><th>Sản phẩm</th><th class="r">SL</th><th class="r">Giá nhập</th><th>Người lập</th><th>Ghi chú</th></tr>
    <?php foreach ($hist as $h): ?><tr><td>#<?= (int)$h['MaPN'] ?></td><td><?= e(date('d/m/Y H:i', strtotime($h['NgayNhap']))) ?></td><td><?= hl($h['TenDT'], $q) ?> <small><?= hl(variant_label($h), $q) ?></small></td><td class="r"><?= (int)$h['SoLuong'] ?></td><td class="r"><?= vnd($h['GiaNhap']) ?></td><td><?= hl($h['HoTen'], $q) ?></td><td><?= hl($h['GhiChu'], $q) ?></td></tr><?php endforeach; ?>
    <?php if (!$hist): ?><tr><td colspan="7"><?= $q !== '' ? 'Không tìm thấy phiếu nhập phù hợp.' : 'Chưa có phiếu nhập.' ?></td></tr><?php endif; ?>
  </table></div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
