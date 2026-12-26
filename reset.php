<?php
require __DIR__ . '/config/db.php';
$pageTitle = 'Đặt lại mật khẩu';
if (!empty($_SESSION['user'])) redirect('profile.php');

$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$row = false;
if (preg_match('/^[0-9a-f]{64}$/', $token)) {
    $st = $pdo->prepare('SELECT MaDL, MaND FROM datlai_mk WHERE TokenBam = ? AND DaDung = 0 AND HetHan > NOW()');
    $st->execute([hash('sha256', $token)]);
    $row = $st->fetch();
}

$err = [];
if ($row && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $mk = $_POST['mk'] ?? ''; $mk2 = $_POST['mk2'] ?? '';
    if (!csrf_check()) $err['chung'] = 'Phiên làm việc hết hạn, vui lòng thử lại.';
    if (strlen($mk) < 8 || !preg_match('/[A-Za-z]/', $mk) || !preg_match('/\d/', $mk)) $err['mk'] = 'Mật khẩu tối thiểu 8 ký tự, gồm cả chữ và số.';
    elseif ($mk !== $mk2) $err['mk2'] = 'Mật khẩu nhập lại không khớp.';
    if (!$err) {
        try {
            $pdo->beginTransaction();
            // Đánh dấu đã dùng trước; nếu ai đó dùng trước thì rowCount = 0
            $u = $pdo->prepare('UPDATE datlai_mk SET DaDung = 1 WHERE MaDL = ? AND DaDung = 0 AND HetHan > NOW()');
            $u->execute([$row['MaDL']]);
            if ($u->rowCount() !== 1) throw new RuntimeException('Liên kết đã được sử dụng hoặc hết hạn.');
            $pdo->prepare('UPDATE nguoidung SET MatKhauBam = ?, SoLanSaiMK = 0, KhoaDen = NULL WHERE MaND = ?')
                ->execute([password_hash($mk, PASSWORD_BCRYPT), $row['MaND']]);
            $pdo->commit();
            flash('Đã đặt lại mật khẩu. Hãy đăng nhập bằng mật khẩu mới.');
            redirect('login.php');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $row = false;
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $err['chung'] = 'Không thể đặt lại mật khẩu lúc này, vui lòng thử lại.';
        }
    }
}
$fe = fn($k) => isset($err[$k]) ? '<div class="err">' . e($err[$k]) . '</div>' : '';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
<?php if (!$row): ?>
  <div class="auth box">
    <h1>Liên kết không hợp lệ</h1>
    <div class="alert">Liên kết đặt lại mật khẩu không đúng, đã được dùng hoặc đã hết hạn (30 phút).</div>
    <p class="alt"><a href="forgot.php">Yêu cầu liên kết mới</a></p>
  </div>
<?php else: ?>
  <form class="auth box" method="post" novalidate>
    <h1>Đặt mật khẩu mới</h1>
    <?php if (isset($err['chung'])): ?><div class="alert"><?= e($err['chung']) ?></div><?php endif; ?>
    <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
    <div class="f"><label for="mk">Mật khẩu mới</label><input type="password" id="mk" name="mk" required autofocus><?= $fe('mk') ?></div>
    <div class="f"><label for="mk2">Nhập lại mật khẩu mới</label><input type="password" id="mk2" name="mk2" required><?= $fe('mk2') ?></div>
    <label class="chk"><input type="checkbox" id="showpw"> Hiện mật khẩu</label>
    <button class="btn full">Đổi mật khẩu</button>
  </form>
<?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
