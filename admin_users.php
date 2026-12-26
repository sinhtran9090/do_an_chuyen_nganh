<?php
require __DIR__ . '/config/db.php';
require_role(ROLE_ADMIN);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $id = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';
    if ($id === (int)$_SESSION['user']['MaND']) {
        flash('Bạn không thể khóa chính tài khoản của mình.', 'bad');
    } elseif ($act === 'toggle') {
        $pdo->prepare('UPDATE nguoidung SET TrangThai = 1 - TrangThai WHERE MaND = ?')->execute([$id]);
        flash('Đã đổi trạng thái tài khoản.');
    } elseif ($act === 'unlock') {
        $pdo->prepare('UPDATE nguoidung SET SoLanSaiMK = 0, KhoaDen = NULL WHERE MaND = ?')->execute([$id]);
        flash('Đã mở khóa đăng nhập tạm thời.');
    }
    redirect('admin_users.php' . (!empty($_POST['back']) && preg_match('/^[\\w=&%\\-+.]*$/', $_POST['back']) ? '?' . $_POST['back'] : ''));
}
// Tìm kiếm: họ tên / email / SĐT / mã; lọc vai trò + trạng thái
$q = search_q();
$where = ' WHERE 1=1'; $args = [];
if ($q !== '') {
    $where .= " AND (n.HoTen LIKE ? ESCAPE '!' OR n.Email LIKE ? ESCAPE '!' OR n.SoDienThoai LIKE ? ESCAPE '!' OR n.DiaChi LIKE ? ESCAPE '!' OR n.MaND = ?)";
    array_push($args, like_param($q), like_param($q), like_param($q), like_param($q), (int)ltrim($q, '#'));
}
$vt = (string)($_GET['vt'] ?? '');
if ($vt === 'admin') { $where .= ' AND n.MaVT = ' . ROLE_ADMIN; } elseif ($vt === 'khach') { $where .= ' AND n.MaVT = ' . ROLE_KHACH; }
$tt = (string)($_GET['tt'] ?? '');
if ($tt === '1' || $tt === '0') { $where .= ' AND n.TrangThai = ?'; $args[] = (int)$tt; }
$cnt = $pdo->prepare('SELECT COUNT(*) FROM nguoidung n' . $where);
$cnt->execute($args);
$total = (int)$cnt->fetchColumn();
$page  = min(page_num(), max(1, (int)ceil($total / PER_PAGE_LIST)));
$st = $pdo->prepare('SELECT n.MaND, n.HoTen, n.Email, n.SoDienThoai, n.TrangThai, n.MaVT, n.NgayTao, (n.KhoaDen IS NOT NULL AND n.KhoaDen > NOW()) AS tam_khoa,
    (SELECT COUNT(*) FROM donhang o WHERE o.MaND = n.MaND) AS sodon FROM nguoidung n' . $where . ' ORDER BY n.MaND LIMIT ' . PER_PAGE_LIST . ' OFFSET ' . page_offset($page, PER_PAGE_LIST));
$st->execute($args);
$users = $st->fetchAll();

$pageTitle = 'Quản lý người dùng';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <h1 style="margin:24px 0 0">Quản lý người dùng</h1>
  <?php require __DIR__ . '/includes/admin_nav.php'; ?>
  <?= admin_search_bar('Tìm theo họ tên, email, số điện thoại, địa chỉ hoặc mã người dùng…', [
        'vt' => ['Vai trò' => ['khach' => 'Khách hàng', 'admin' => 'Admin']],
        'tt' => ['Trạng thái' => ['1' => 'Hoạt động', '0' => 'Đã khóa']],
     ], [], $total) ?>
  <div class="scroll"><table class="tbl"><tr><th>Họ tên</th><th>Email</th><th>SĐT</th><th>Vai trò</th><th class="r">Số đơn</th><th>Trạng thái</th><th></th></tr>
    <?php foreach ($users as $u): ?><tr>
      <td><?= hl($u['HoTen'], $q) ?></td><td><?= hl($u['Email'], $q) ?></td><td><?= hl($u['SoDienThoai'], $q) ?></td><td><?= (int)$u['MaVT'] === ROLE_ADMIN ? 'Admin' : 'Khách' ?></td><td class="r"><?= (int)$u['sodon'] ?></td>
      <td><span class="bd <?= $u['TrangThai'] ? 'ok' : 'x' ?>"><?= $u['TrangThai'] ? 'Hoạt động' : 'Đã khóa' ?></span><?= $u['tam_khoa'] ? ' <span class="bd wait">Tạm khóa đăng nhập</span>' : '' ?></td>
      <td><div class="row">
        <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['MaND'] ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="back" value="<?= e($_SERVER['QUERY_STRING'] ?? '') ?>"><button class="btn sm danger"><?= $u['TrangThai'] ? 'Khóa' : 'Mở khóa' ?></button></form>
        <?php if ($u['tam_khoa']): ?><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['MaND'] ?>"><input type="hidden" name="action" value="unlock"><input type="hidden" name="back" value="<?= e($_SERVER['QUERY_STRING'] ?? '') ?>"><button class="btn sm ghost">Gỡ tạm khóa</button></form><?php endif; ?>
      </div></td></tr><?php endforeach; ?>
    <?php if (!$users): ?><tr><td colspan="7">Không tìm thấy người dùng phù hợp.</td></tr><?php endif; ?>
  </table></div>
  <?= pager($total, PER_PAGE_LIST, $page) ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
