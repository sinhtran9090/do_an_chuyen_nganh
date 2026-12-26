<?php
require __DIR__ . '/config/db.php';
$pageTitle = 'Quên mật khẩu';
if (!empty($_SESSION['user'])) redirect('profile.php');

$err = '';
$sent = false;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    if (!csrf_check()) {
        $err = 'Phiên làm việc hết hạn, vui lòng thử lại.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Email không hợp lệ.';
    } else {
        $st = $pdo->prepare('SELECT MaND FROM nguoidung WHERE Email = ? AND TrangThai = 1');
        $st->execute([$email]);
        $uid = $st->fetchColumn();
        if ($uid) {
            // Chống gửi dồn: mỗi tài khoản tối đa 1 yêu cầu / phút
            $rc = $pdo->prepare('SELECT COUNT(*) FROM datlai_mk WHERE MaND = ? AND NgayTao > DATE_SUB(NOW(), INTERVAL 1 MINUTE)');
            $rc->execute([$uid]);
            if ((int)$rc->fetchColumn() === 0) {
                $token = bin2hex(random_bytes(32));
                $pdo->prepare('DELETE FROM datlai_mk WHERE MaND = ?')->execute([$uid]);
                $pdo->prepare('INSERT INTO datlai_mk (MaND, TokenBam, HetHan) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))')
                    ->execute([$uid, hash('sha256', $token)]);
                $link = base_url() . 'reset.php?token=' . $token;
                send_mail($email, 'PhoneStore – Đặt lại mật khẩu',
                    "Xin chào,\n\nBạn (hoặc ai đó) vừa yêu cầu đặt lại mật khẩu tài khoản PhoneStore.\n"
                    . "Bấm vào liên kết sau trong vòng 30 phút để đặt mật khẩu mới:\n\n$link\n\n"
                    . "Nếu không phải bạn yêu cầu, hãy bỏ qua thư này – mật khẩu hiện tại vẫn an toàn.\n");
            }
        }
        // Luôn báo giống nhau để không lộ email nào đã đăng ký
        $sent = true;
    }
}
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <form class="auth box" method="post" novalidate>
    <h1>Quên mật khẩu</h1>
    <?php if ($sent): ?>
      <div class="alert ok">Nếu email này đã đăng ký, chúng tôi đã gửi liên kết đặt lại mật khẩu (hiệu lực 30 phút). Vui lòng kiểm tra hộp thư.</div>
      <p class="alt"><a href="login.php">← Quay lại đăng nhập</a></p>
    <?php else: ?>
      <?php if ($err): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>
      <?= csrf_field() ?>
      <div class="f"><label for="email">Email đã đăng ký</label><input type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus></div>
      <button class="btn full">Gửi liên kết đặt lại</button>
      <p class="alt"><a href="login.php">← Quay lại đăng nhập</a></p>
    <?php endif; ?>
  </form>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
