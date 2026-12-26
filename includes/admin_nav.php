<?php $ac = basename($_SERVER['PHP_SELF']); $tabs = ['admin.php' => 'Tổng quan', 'admin_orders.php' => 'Đơn hàng', 'admin_phones.php' => 'Điện thoại', 'admin_stock.php' => 'Nhập kho', 'admin_users.php' => 'Người dùng']; ?>
<nav class="anav" aria-label="Quản trị">
  <?php foreach ($tabs as $f => $t): ?><a href="<?= $f ?>" class="<?= ($ac === $f || ($f === 'admin_phones.php' && $ac === 'admin_phone_edit.php')) ? 'on' : '' ?>"><?= $t ?></a><?php endforeach; ?>
</nav>
