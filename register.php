<?php
require __DIR__ . '/config/db.php';
$pageTitle = 'Đăng ký';
if (!empty($_SESSION['user'])) { header('Location: index.php'); exit; }

$err = [];
$old = ['HoTen' => '', 'Email' => '', 'SDT' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = ['HoTen' => trim($_POST['HoTen'] ?? ''), 'Email' => trim($_POST['Email'] ?? ''), 'SDT' => trim($_POST['SDT'] ?? '')];
    $mk  = $_POST['mk'] ?? '';
    $mk2 = $_POST['mk2'] ?? '';

    if (!csrf_check()) $err['chung'] = 'Phiên làm việc hết hạn, vui lòng thử lại.';
    if (mb_strlen($old['HoTen']) < 2 || mb_strlen($old['HoTen']) > 100) $err['HoTen'] = 'Họ tên từ 2 đến 100 ký tự.';
    if (!filter_var($old['Email'], FILTER_VALIDATE_EMAIL) || strlen($old['Email']) > 150) $err['Email'] = 'Email không hợp lệ.';
    if ($old['SDT'] !== '' && !preg_match('/^0\d{9,10}$/', $old['SDT'])) $err['SDT'] = 'Số điện thoại gồm 10–11 chữ số, bắt đầu bằng 0.';
    if (strlen($mk) < 8 || !preg_match('/[A-Za-z]/', $mk) || !preg_match('/\d/', $mk)) $err['mk'] = 'Mật khẩu tối thiểu 8 ký tự, gồm cả chữ và số.';
    elseif ($mk !== $mk2) $err['mk2'] = 'Mật khẩu nhập lại không khớp.';

    if (!$err) {
        $st = $pdo->prepare('SELECT 1 FROM nguoidung WHERE Email = ?');
        $st->execute([$old['Email']]);
        if ($st->fetch()) $err['Email'] = 'Email này đã được đăng ký.';
    }

    if (!$err) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO nguoidung (HoTen, Email, SoDienThoai, MatKhauBam, TrangThai, MaVT) VALUES (?, ?, ?, ?, 1, ?)')
                ->execute([$old['HoTen'], $old['Email'], $old['SDT'] ?: null, password_hash($mk, PASSWORD_BCRYPT), ROLE_KHACH]);
            $id = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO giohang (MaND) VALUES (?)')->execute([$id]); // mỗi khách có một giỏ hàng
            $pdo->commit();

            session_regenerate_id(true);
            $_SESSION['user'] = ['MaND' => $id, 'HoTen' => $old['HoTen'], 'MaVT' => ROLE_KHACH];
            header('Location: index.php'); exit;
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $err['chung'] = $ex->getCode() === '23000' ? 'Email hoặc số điện thoại đã được sử dụng.' : 'Không tạo được tài khoản, vui lòng thử lại.';
        }
    }
}
$fe = fn($k) => isset($err[$k]) ? '<div class="err">' . e($err[$k]) . '</div>' : '';

require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <form class="auth box" method="post" novalidate>
    <h1>Tạo tài khoản</h1>
    <?php if (isset($err['chung'])): ?><div class="alert"><?= e($err['chung']) ?></div><?php endif; ?>
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <div class="f"><label for="HoTen">Họ tên</label><input id="HoTen" name="HoTen" value="<?= e($old['HoTen']) ?>" required autofocus><?= $fe('HoTen') ?></div>
    <div class="f"><label for="Email">Email</label><input type="email" id="Email" name="Email" value="<?= e($old['Email']) ?>" required><?= $fe('Email') ?></div>
    <div class="f"><label for="SDT">Số điện thoại (không bắt buộc)</label><input type="tel" id="SDT" name="SDT" value="<?= e($old['SDT']) ?>"><?= $fe('SDT') ?></div>
    <div class="f"><label for="mk">Mật khẩu</label><input type="password" id="mk" name="mk" required><?= $fe('mk') ?></div>
    <div class="f"><label for="mk2">Nhập lại mật khẩu</label><input type="password" id="mk2" name="mk2" required><?= $fe('mk2') ?></div>
    <label class="chk"><input type="checkbox" id="showpw"> Hiện mật khẩu</label>
    <button class="btn full">Đăng ký</button>
    <p class="alt">Đã có tài khoản? <a href="login.php">Đăng nhập</a></p>
  </form>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
