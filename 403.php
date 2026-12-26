<?php
require __DIR__ . '/config/db.php';
http_response_code(403);
$pageTitle = 'Không có quyền truy cập';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="wrap">
  <div class="auth box" style="text-align:center">
    <h1>403 – Không có quyền</h1>
    <p>Tài khoản của bạn không được phép truy cập trang này.</p>
    <a class="btn" href="index.php">Về trang chủ</a>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
