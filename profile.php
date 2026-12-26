<?php
require __DIR__ . '/config/db.php';
require_login();
$uid = (int)$_SESSION['user']['MaND'];
$err = [];

$st = $pdo->prepare('SELECT HoTen, Email, SoDienThoai, DiaChi, MatKhauBam FROM nguoidung WHERE MaND = ?');
$st->execute([$uid]);
$me = $st->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    if (($_POST['action'] ?? '') === 'info') {
        $ten = trim($_POST['HoTen'] ?? ''); $sdt = trim($_POST['SDT'] ?? ''); $dc = trim($_POST['DiaChi'] ?? '');
        if (mb_strlen($ten) < 2 || mb_strlen($ten) > 100) $err['HoTen'] = 'Họ tên từ 2 đến 100 ký tự.';
        if ($sdt !== '' && !preg_match('/^0\d{9,10}$/', $sdt)) $err['SDT'] = 'Số điện thoại gồm 10–11 chữ số, bắt đầu bằng 0.';
        if (mb_strlen($dc) > 255) $err['DiaChi'] = 'Địa chỉ tối đa 255 ký tự.';
        $me['HoTen'] = $ten; $me['SoDienThoai'] = $sdt; $me['DiaChi'] = $dc;
        if (!$err) {
            try {
                $pdo->prepare('UPDATE nguoidung SET HoTen = ?, SoDienThoai = ?, DiaChi = ? WHERE MaND = ?')
                    ->execute([$ten, $sdt ?: null, $dc ?: null, $uid]);
                $_SESSION['user']['HoTen'] = $ten;
                flash('Đã cập nhật thông tin cá nhân.');
                redirect('profile.php');
            } catch (PDOException $ex) {
                $err['SDT'] = $ex->getCode() === '23000' ? 'Số điện thoại đã được sử dụng.' : 'Không lưu được, vui lòng thử lại.';
            }
        }
    } elseif (($_POST['action'] ?? '') === 'pw') {
        $cu = $_POST['cu'] ?? ''; $mk = $_POST['mk'] ?? ''; $mk2 = $_POST['mk2'] ?? '';
        if (!password_verify($cu, $me['MatKhauBam'])) $err['cu'] = 'Mật khẩu hiện tại không đúng.';
        if (strlen($mk) < 8 || !preg_match('/[A-Za-z]/', $mk) || !preg_match('/\d/', $mk)) $err['mk'] = 'Mật khẩu tối thiểu 8 ký tự, gồm cả chữ và số.';
        elseif ($mk !== $mk2) $err['mk2'] = 'Mật khẩu nhập lại không khớp.';
        if (!$err) {
            $pdo->prepare('UPDATE nguoidung SET MatKhauBam = ? WHERE MaND = ?')->execute([password_hash($mk, PASSWORD_BCRYPT), $uid]);
            session_regenerate_id(true);
            flash('Đã đổi mật khẩu.');
            redirect('profile.php');
        }
    }
}
$fe = fn($k) => isset($err[$k]) ? '<div class="err">' . e($err[$k]) . '</div>' : '';
$pageTitle = 'Tài khoản của tôi';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <h1 style="margin:24px 0 0">Tài khoản của tôi</h1>
  <div class="cols" style="grid-template-columns:1fr 1fr;margin-top:20px;align-items:start">
    <form method="post" class="box" novalidate>
      <h3>Thông tin cá nhân</h3><?= csrf_field() ?><input type="hidden" name="action" value="info">
      <div class="f"><label>Email</label><input value="<?= e($me['Email']) ?>" disabled></div>
      <div class="f"><label for="HoTen">Họ tên</label><input id="HoTen" name="HoTen" value="<?= e($me['HoTen']) ?>" required><?= $fe('HoTen') ?></div>
      <div class="f"><label for="SDT">Số điện thoại</label><input id="SDT" name="SDT" value="<?= e($me['SoDienThoai']) ?>"><?= $fe('SDT') ?></div>
      <div class="f"><label for="DiaChi">Địa chỉ</label><input id="DiaChi" name="DiaChi" value="<?= e($me['DiaChi']) ?>"><?= $fe('DiaChi') ?></div>
      <button class="btn">Lưu thay đổi</button>
    </form>
    <form method="post" class="box" novalidate>
      <h3>Đổi mật khẩu</h3><?= csrf_field() ?><input type="hidden" name="action" value="pw">
      <div class="f"><label for="cu">Mật khẩu hiện tại</label><input type="password" id="cu" name="cu" required><?= $fe('cu') ?></div>
      <div class="f"><label for="mk">Mật khẩu mới</label><input type="password" id="mk" name="mk" required><?= $fe('mk') ?></div>
      <div class="f"><label for="mk2">Nhập lại mật khẩu mới</label><input type="password" id="mk2" name="mk2" required><?= $fe('mk2') ?></div>
      <button class="btn">Đổi mật khẩu</button>
    </form>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
