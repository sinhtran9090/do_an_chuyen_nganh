<?php
require __DIR__ . '/config/db.php';
$pageTitle = 'Đăng nhập';

// Đăng xuất chỉ chấp nhận POST + CSRF (tránh bị ép đăng xuất bằng liên kết/ảnh từ trang khác)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout') {
    if (csrf_check()) { $_SESSION = []; session_destroy(); }
    header('Location: index.php'); exit;
}
if (!empty($_SESSION['user'])) { header('Location: index.php'); exit; }
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

$err = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $mk    = $_POST['mk'] ?? '';
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $err = 'Phiên làm việc hết hạn, vui lòng thử lại.';
    } else {
        $st = $pdo->prepare('SELECT *, (KhoaDen IS NOT NULL AND KhoaDen > NOW()) AS dang_khoa FROM nguoidung WHERE Email = ?');
        $st->execute([$email]);
        $u = $st->fetch();
        if (!$u) {
            $err = 'Sai email hoặc mật khẩu.';
        } elseif (!$u['TrangThai']) {
            $err = 'Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.';
        } elseif ($u['dang_khoa']) {
            $err = 'Bạn nhập sai quá nhiều lần. Tài khoản tạm khóa đến ' . date('H:i d/m', strtotime($u['KhoaDen'])) . '.';
        } elseif (password_verify($mk, $u['MatKhauBam'])) {
            $pdo->prepare('UPDATE nguoidung SET SoLanSaiMK = 0, KhoaDen = NULL WHERE MaND = ?')->execute([$u['MaND']]);
            session_regenerate_id(true);
            $_SESSION['user'] = ['MaND' => $u['MaND'], 'HoTen' => $u['HoTen'], 'MaVT' => $u['MaVT']];
            header('Location: ' . after_login_url($_SESSION['user'])); exit;
        } else {
            $n = $u['SoLanSaiMK'] + 1;
            if ($n >= 5) { // sai 5 lần: khóa 15 phút
                $pdo->prepare('UPDATE nguoidung SET SoLanSaiMK = 0, KhoaDen = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE MaND = ?')->execute([$u['MaND']]);
                $err = 'Bạn nhập sai 5 lần. Tài khoản bị khóa tạm thời 15 phút.';
            } else {
                $pdo->prepare('UPDATE nguoidung SET SoLanSaiMK = ? WHERE MaND = ?')->execute([$n, $u['MaND']]);
                $err = 'Sai email hoặc mật khẩu. Còn ' . (5 - $n) . ' lần thử.';
            }
        }
    }
}
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <form class="auth box" method="post" novalidate>
    <h1>Đăng nhập</h1>
    <?php if ($err): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <div class="f"><label for="email">Email</label><input type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus></div>
    <div class="f"><label for="mk">Mật khẩu</label><input type="password" id="mk" name="mk" required></div>
    <label class="chk"><input type="checkbox" id="showpw"> Hiện mật khẩu</label>
    <button class="btn full">Đăng nhập</button>
    <p class="alt" style="margin-top:10px"><a href="forgot.php">Quên mật khẩu?</a></p>
    <p class="alt">Chưa có tài khoản? <a href="register.php">Đăng ký</a></p>
  </form>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
