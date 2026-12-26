<?php
require __DIR__ . '/config/db.php';
require_role(ROLE_ADMIN);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $act = $_POST['action'] ?? '';
    if ($act === 'toggle') {
        $pdo->prepare('UPDATE dienthoai SET TrangThai = 1 - TrangThai WHERE MaDT = ?')->execute([(int)($_POST['id'] ?? 0)]);
        flash('Đã đổi trạng thái hiển thị.');
    } elseif ($act === 'brand') {
        $ten = trim($_POST['TenHang'] ?? '');
        if ($ten === '' || mb_strlen($ten) > 50) flash('Tên hãng từ 1 đến 50 ký tự.', 'bad');
        else {
            try { $pdo->prepare('INSERT INTO hang (TenHang) VALUES (?)')->execute([$ten]); flash('Đã thêm hãng “' . $ten . '”.'); }
            catch (PDOException $ex) { flash('Hãng này đã tồn tại.', 'bad'); }
        }
    } elseif ($act === 'brand_rename') {
        $ten = trim($_POST['TenHang'] ?? '');
        if ($ten === '' || mb_strlen($ten) > 50) flash('Tên hãng từ 1 đến 50 ký tự.', 'bad');
        else {
            try { $pdo->prepare('UPDATE hang SET TenHang = ? WHERE MaHang = ?')->execute([$ten, (int)($_POST['hang'] ?? 0)]); flash('Đã đổi tên hãng thành “' . $ten . '”.'); }
            catch (PDOException $ex) { flash('Đã có hãng khác tên “' . $ten . '”.', 'bad'); }
        }
    } elseif ($act === 'brand_del') {
        // Chỉ xóa được hãng chưa có điện thoại nào (kể cả máy đã ẩn) – tránh mất dữ liệu sản phẩm/đơn hàng
        $mh = (int)($_POST['hang'] ?? 0);
        $n = $pdo->prepare('SELECT COUNT(*) FROM dienthoai WHERE MaHang = ?');
        $n->execute([$mh]);
        $cnt = (int)$n->fetchColumn();
        if ($cnt > 0) flash('Không xóa được: hãng còn ' . $cnt . ' điện thoại. Hãy chuyển các máy đó sang hãng khác (Sửa → Hãng) hoặc dùng “Ẩn” thay vì xóa.', 'bad');
        else {
            $pdo->prepare('DELETE FROM hang WHERE MaHang = ?')->execute([$mh]);
            flash('Đã xóa hãng.');
        }
    }
    redirect('admin_phones.php' . (!empty($_POST['back']) && preg_match('/^[\\w=&%\\-+.]*$/', $_POST['back']) ? '?' . $_POST['back'] : ''));
}

// Tìm kiếm: tên máy / hãng / màu phiên bản / mã; lọc hãng, hiển thị, tồn kho
$q = search_q();
$brandList = $pdo->query('SELECT h.MaHang, h.TenHang, COUNT(d.MaDT) AS n FROM hang h LEFT JOIN dienthoai d ON d.MaHang = h.MaHang
                          GROUP BY h.MaHang, h.TenHang ORDER BY h.TenHang')->fetchAll();
$where = ' WHERE 1=1'; $args = [];
if ($q !== '') {
    $where .= " AND (d.TenDT LIKE ? ESCAPE '!' OR h.TenHang LIKE ? ESCAPE '!' OR d.MaDT = ?
                OR EXISTS (SELECT 1 FROM bienthe x WHERE x.MaDT = d.MaDT AND x.MauSac LIKE ? ESCAPE '!'))";
    array_push($args, like_param($q), like_param($q), (int)ltrim($q, '#'), like_param($q));
}
$fh = (int)($_GET['hang'] ?? 0);
if ($fh) { $where .= ' AND d.MaHang = ?'; $args[] = $fh; }
$fs = (string)($_GET['hien'] ?? '');
if ($fs === '1' || $fs === '0') { $where .= ' AND d.TrangThai = ?'; $args[] = (int)$fs; }
$fk = (string)($_GET['kho'] ?? '');
$having = ['het' => ' HAVING COALESCE(SUM(b.SoLuongTon),0) = 0', 'sap' => ' HAVING COALESCE(SUM(b.SoLuongTon),0) BETWEEN 1 AND ' . (int)LOW_STOCK, 'con' => ' HAVING COALESCE(SUM(b.SoLuongTon),0) > 0'][$fk] ?? '';
$base = ' FROM dienthoai d JOIN hang h ON h.MaHang = d.MaHang LEFT JOIN bienthe b ON b.MaDT = d.MaDT' . $where . ' GROUP BY d.MaDT, d.TenDT, d.TrangThai, h.TenHang' . $having;
$cnt = $pdo->prepare('SELECT COUNT(*) FROM (SELECT d.MaDT' . $base . ') t');
$cnt->execute($args);
$total = (int)$cnt->fetchColumn();
$page  = min(page_num(), max(1, (int)ceil($total / PER_PAGE_LIST)));
$st = $pdo->prepare('SELECT d.MaDT, d.TenDT, d.TrangThai, h.TenHang, COUNT(b.MaBT) nbt, COALESCE(SUM(b.SoLuongTon),0) ton, MIN(b.GiaBan) gia' . $base
    . ' ORDER BY d.MaDT DESC LIMIT ' . PER_PAGE_LIST . ' OFFSET ' . page_offset($page, PER_PAGE_LIST));
$st->execute($args);
$rows = $st->fetchAll();

$pageTitle = 'Quản lý điện thoại';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <h1 style="margin:24px 0 0">Quản lý điện thoại</h1>
  <?php require __DIR__ . '/includes/admin_nav.php'; ?>
  <div class="row" style="justify-content:space-between;margin-bottom:12px">
    <a class="btn" href="admin_phone_edit.php">+ Thêm điện thoại</a>
    <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="brand">
      <input class="qty" style="width:170px" name="TenHang" placeholder="Tên hãng mới" maxlength="50" required><button class="btn ghost sm">Thêm hãng</button></form>
  </div>
  <details class="box brandmgr" <?= isset($_GET['hangmgr']) ? 'open' : '' ?>>
    <summary><b>Quản lý hãng</b> <span class="muted">(<?= count($brandList) ?> hãng – đổi tên, xóa)</span></summary>
    <div class="scroll"><table class="tbl" style="margin-top:12px"><tr><th>Hãng</th><th class="r">Số điện thoại</th><th>Đổi tên</th><th></th></tr>
      <?php foreach ($brandList as $b): ?><tr>
        <td><b><?= e($b['TenHang']) ?></b></td>
        <td class="r"><a href="?hang=<?= (int)$b['MaHang'] ?>" style="color:var(--red);font-weight:700"><?= (int)$b['n'] ?></a></td>
        <td><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="brand_rename"><input type="hidden" name="hang" value="<?= (int)$b['MaHang'] ?>"><input type="hidden" name="back" value="hangmgr=1">
          <input class="qty" style="width:160px" name="TenHang" value="<?= e($b['TenHang']) ?>" maxlength="50" required aria-label="Tên mới"><button class="btn sm ghost">Lưu</button></form></td>
        <td><?php if ((int)$b['n'] === 0): ?>
          <form method="post" class="inl" onsubmit="return confirm('Xóa hãng “<?= e($b['TenHang']) ?>”?')"><?= csrf_field() ?><input type="hidden" name="action" value="brand_del"><input type="hidden" name="hang" value="<?= (int)$b['MaHang'] ?>"><input type="hidden" name="back" value="hangmgr=1"><button class="btn sm danger">Xóa</button></form>
        <?php else: ?><small class="muted" title="Chuyển hết điện thoại sang hãng khác thì mới xóa được">Còn máy – chưa xóa được</small><?php endif; ?></td>
      </tr><?php endforeach; ?>
    </table></div>
  </details>
  <?= admin_search_bar('Tìm theo tên điện thoại, hãng, màu sắc hoặc mã…', [
        'hang' => ['Hãng' => array_column($brandList, 'TenHang', 'MaHang')],
        'hien' => ['Hiển thị' => ['1' => 'Đang bán', '0' => 'Đã ẩn']],
        'kho'  => ['Tồn kho' => ['con' => 'Còn hàng', 'sap' => 'Sắp hết (≤ ' . LOW_STOCK . ')', 'het' => 'Hết hàng']],
     ], [], $total) ?>
  <div class="scroll"><table class="tbl"><tr><th>Mã</th><th>Tên</th><th>Hãng</th><th>Phiên bản</th><th class="r">Tồn</th><th class="r">Giá từ</th><th>Hiển thị</th><th></th></tr>
    <?php foreach ($rows as $r): ?><tr>
      <td><?= (int)$r['MaDT'] ?></td><td><b><?= hl($r['TenDT'], $q) ?></b></td><td><?= hl($r['TenHang'], $q) ?></td><td><?= (int)$r['nbt'] ?></td><td class="r"><?= (int)$r['ton'] ?></td>
      <td class="r"><?= $r['gia'] !== null ? vnd($r['gia']) : '—' ?></td>
      <td><span class="bd <?= $r['TrangThai'] ? 'ok' : 'x' ?>"><?= $r['TrangThai'] ? 'Đang bán' : 'Đã ẩn' ?></span></td>
      <td><div class="row"><a class="btn sm ghost" href="admin_phone_edit.php?id=<?= (int)$r['MaDT'] ?>">Sửa</a>
        <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="back" value="<?= e($_SERVER['QUERY_STRING'] ?? '') ?>"><input type="hidden" name="id" value="<?= (int)$r['MaDT'] ?>"><button class="btn sm danger"><?= $r['TrangThai'] ? 'Ẩn' : 'Hiện' ?></button></form></div></td>
    </tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8">Không tìm thấy điện thoại phù hợp.</td></tr><?php endif; ?>
  </table></div>
  <?= pager($total, PER_PAGE_LIST, $page) ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
