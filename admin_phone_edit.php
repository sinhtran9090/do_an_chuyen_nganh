<?php
require __DIR__ . '/config/db.php';
require_role(ROLE_ADMIN);

$id = (int)($_GET['id'] ?? 0);
$brands = $pdo->query('SELECT MaHang, TenHang FROM hang ORDER BY TenHang')->fetchAll();
$p = ['TenDT' => '', 'MaHang' => $brands[0]['MaHang'] ?? 0, 'MoTa' => '', 'ThongSo' => '', 'TrangThai' => 1];
if ($id) {
    $st = $pdo->prepare('SELECT * FROM dienthoai WHERE MaDT = ?');
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) { flash('Không tìm thấy điện thoại.', 'bad'); redirect('admin_phones.php'); }
}
$err = [];

// Lưu ảnh tải lên (input name="imgs[]", chọn được nhiều file) + đường dẫn nhập tay (mỗi dòng một ảnh).
// $targets: danh sách MaBT nhận ảnh; [null] = ảnh chung. Trả về [số ảnh đã thêm, danh sách lỗi].
function add_images(PDO $pdo, int $maDT, array $targets): array {
    $paths = []; $errors = [];
    $files = uploaded_files('imgs');
    if (count($files) > MAX_IMAGES_PER_UPLOAD) { $errors[] = 'Mỗi lần tải tối đa ' . MAX_IMAGES_PER_UPLOAD . ' ảnh.'; $files = array_slice($files, 0, MAX_IMAGES_PER_UPLOAD); }
    foreach ($files as $f) {
        $e = null;
                $saved = save_uploaded_image($f, $e, brand_folder($pdo, $maDT));
        if ($saved === null) $errors[] = '“' . $f['name'] . '”: ' . $e; else $paths[] = $saved;
    }
    foreach (preg_split('/\R/', trim($_POST['paths'] ?? '')) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (strpos($line, '..') !== false || !preg_match('#^assets/img/[\w\-./]+\.(jpe?g|png|webp|gif)$#i', $line)) { $errors[] = '“' . $line . '”: đường dẫn phải có dạng assets/img/ten-anh.jpg'; continue; }
        if (!is_file(__DIR__ . '/' . $line)) { $errors[] = '“' . $line . '”: không tìm thấy file trong thư mục dự án.'; continue; }
        $paths[] = $line;
    }
    $ins = $pdo->prepare('INSERT INTO hinhanh (MaDT, MaBT, DuongDan, LaAnhChinh) VALUES (?, ?, ?, 0)');
    foreach ($targets as $bt) foreach ($paths as $path) $ins->execute([$maDT, $bt, $path]);
    return [count($paths), $errors];
}
function images_flash(int $n, array $errors, string $where): void {
    $msg = $n ? 'Đã thêm ' . $n . ' ảnh ' . $where . '.' : '';
    if ($errors) $msg .= ($msg ? ' ' : '') . 'Bỏ qua: ' . implode(' • ', $errors);
    flash($msg !== '' ? $msg : 'Chưa chọn ảnh nào.', $n && !$errors ? 'ok' : 'bad');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post_too_large()) {
        flash('Tổng dung lượng ảnh vượt giới hạn của máy chủ (post_max_size = ' . ini_get('post_max_size') . '). Hãy chọn ít ảnh hơn mỗi lần.', 'bad');
        redirect('admin_phone_edit.php' . ($id ? '?id=' . $id : ''));
    }
    csrf_or_die();
    $act = $_POST['action'] ?? 'save';

    if ($act === 'save') {
        $p = ['TenDT' => trim($_POST['TenDT'] ?? ''), 'MaHang' => (int)($_POST['MaHang'] ?? 0), 'MoTa' => trim($_POST['MoTa'] ?? ''), 'ThongSo' => trim($_POST['ThongSo'] ?? ''), 'TrangThai' => empty($_POST['TrangThai']) ? 0 : 1];
        if (mb_strlen($p['ThongSo']) > 8000) $err['ThongSo'] = 'Thông số tối đa 8000 ký tự.';
        if (mb_strlen($p['TenDT']) < 2 || mb_strlen($p['TenDT']) > 150) $err['TenDT'] = 'Tên từ 2 đến 150 ký tự.';
        if (!in_array($p['MaHang'], array_map('intval', array_column($brands, 'MaHang')), true)) $err['MaHang'] = 'Hãng không hợp lệ.';
        if (!$err) {
            if ($id) {
                $pdo->prepare('UPDATE dienthoai SET TenDT = ?, MaHang = ?, MoTa = ?, ThongSo = ?, TrangThai = ? WHERE MaDT = ?')
                    ->execute([$p['TenDT'], $p['MaHang'], $p['MoTa'] ?: null, $p['ThongSo'] ?: null, $p['TrangThai'], $id]);
                flash('Đã lưu thông tin điện thoại.');
            } else {
                $pdo->prepare('INSERT INTO dienthoai (TenDT, MaHang, MoTa, ThongSo, TrangThai) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$p['TenDT'], $p['MaHang'], $p['MoTa'] ?: null, $p['ThongSo'] ?: null, $p['TrangThai']]);
                $id = (int)$pdo->lastInsertId();
                [$n, $errs] = add_images($pdo, $id, [null]);   // ảnh chung chọn ngay lúc tạo máy
                flash('Đã tạo điện thoại' . ($n ? ' và thêm ' . $n . ' ảnh chung' : '') . '. Thêm phiên bản (màu/RAM/bộ nhớ) bên dưới, tải ảnh cho từng phiên bản rồi nhập kho để bán.'
                    . ($errs ? ' Ảnh bị bỏ qua: ' . implode(' • ', $errs) : ''), $errs ? 'bad' : 'ok');
            }
            redirect('admin_phone_edit.php?id=' . $id);
        }
    } elseif ($id) {
        $bt = (int)($_POST['bt'] ?? 0);
        $btOk = function (int $bt) use ($pdo, $id): bool {
            $q = $pdo->prepare('SELECT 1 FROM bienthe WHERE MaBT = ? AND MaDT = ?');
            $q->execute([$bt, $id]);
            return (bool)$q->fetchColumn();
        };

        if ($act === 'var_add') {
            $mau = trim($_POST['MauSac'] ?? ''); $ram = (int)($_POST['RAM'] ?? 0); $bn = (int)($_POST['BoNho'] ?? 0); $gia = (int)($_POST['GiaBan'] ?? 0);
            if ($mau === '' || mb_strlen($mau) > 40 || $ram < 1 || $ram > 64 || $bn < 1 || $bn > 4096 || $gia < 1000) flash('Thông tin phiên bản không hợp lệ.', 'bad');
            else {
                try {
                    $pdo->prepare('INSERT INTO bienthe (MaDT, MauSac, RAM, BoNho, GiaBan, SoLuongTon) VALUES (?, ?, ?, ?, ?, 0)')->execute([$id, $mau, $ram, $bn, $gia]);
                    $newBt = (int)$pdo->lastInsertId();
                    [$n, $errs] = add_images($pdo, $id, [$newBt]);
                    flash('Đã thêm phiên bản' . ($n ? ' kèm ' . $n . ' ảnh' : '') . ' (tồn kho 0 – hãy nhập kho).' . ($errs ? ' Ảnh bị bỏ qua: ' . implode(' • ', $errs) : ''), $errs ? 'bad' : 'ok');
                } catch (PDOException $ex) { flash('Phiên bản này đã tồn tại.', 'bad'); }
            }
        } elseif ($act === 'var_prices') {
            // Lưu giá của mọi phiên bản cùng lúc; sai một dòng thì không lưu dòng nào
            $rows = []; $loi = '';
            foreach ((array)($_POST['gia'] ?? []) as $k => $r) {
                $gia = (int)($r['ban'] ?? 0); $goc = (int)($r['goc'] ?? 0);   // giá gốc trống / 0 = không giảm giá
                if ($gia < 1000) $loi = 'Có phiên bản nhập giá bán không hợp lệ.';
                elseif ($goc !== 0 && $goc <= $gia) $loi = 'Giá gốc phải lớn hơn giá bán (' . vnd($gia) . '), hoặc để trống nếu không giảm giá.';
                $rows[] = [$gia, $goc ?: null, (int)$k, $id];
            }
            if ($loi !== '') flash($loi . ' Chưa lưu giá nào.', 'bad');
            else {
                $up = $pdo->prepare('UPDATE bienthe SET GiaBan = ?, GiaGoc = ? WHERE MaBT = ? AND MaDT = ?');
                $pdo->beginTransaction();
                foreach ($rows as $r) $up->execute($r);
                $pdo->commit();
                flash('Đã lưu giá các phiên bản.');
            }
        } elseif ($act === 'var_del') {
            $q = $pdo->prepare('SELECT DuongDan FROM hinhanh WHERE MaBT = ? AND MaDT = ?');
            $q->execute([$bt, $id]);
            $paths = $q->fetchAll(PDO::FETCH_COLUMN);
            try {
                // ảnh riêng của phiên bản bị xóa theo (FOREIGN KEY ... ON DELETE CASCADE)
                $pdo->prepare('DELETE FROM bienthe WHERE MaBT = ? AND MaDT = ?')->execute([$bt, $id]);
                foreach (array_unique($paths) as $path) delete_image_file_if_unused($pdo, $path);
                flash('Đã xóa phiên bản.');
            } catch (PDOException $ex) { flash('Không xóa được: phiên bản đã có đơn hàng/phiếu nhập. Hãy ẩn sản phẩm thay vì xóa.', 'bad'); }

        // ----- Ảnh -----
        } elseif ($act === 'img_add') {
            // Đích: "gen" = ảnh chung, "bt:12" = một phiên bản, "mau:Đen" = mọi phiên bản màu Đen
            $target = (string)($_POST['target'] ?? 'gen');
            $targets = []; $where = 'chung';
            if (strpos($target, 'bt:') === 0 && $btOk((int)substr($target, 3))) {
                $targets = [(int)substr($target, 3)]; $where = 'cho phiên bản';
            } elseif (strpos($target, 'mau:') === 0) {
                $q = $pdo->prepare('SELECT MaBT FROM bienthe WHERE MaDT = ? AND MauSac = ?');
                $q->execute([$id, substr($target, 4)]);
                $targets = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
                $where = 'cho ' . count($targets) . ' phiên bản màu ' . substr($target, 4);
            } elseif ($target === 'gen') {
                $targets = [null];
            }
            if (!$targets) flash('Chưa chọn đúng nơi gắn ảnh.', 'bad');
            else { [$n, $errs] = add_images($pdo, $id, $targets); images_flash($n, $errs, $where); }
        } elseif ($act === 'img_main') {
            $q = $pdo->prepare('SELECT MaBT FROM hinhanh WHERE MaHA = ? AND MaDT = ?');
            $q->execute([(int)($_POST['ha'] ?? 0), $id]);
            $row = $q->fetch();
            if ($row) {
                if ($row['MaBT'] === null) $pdo->prepare('UPDATE hinhanh SET LaAnhChinh = 0 WHERE MaDT = ? AND MaBT IS NULL')->execute([$id]);
                else $pdo->prepare('UPDATE hinhanh SET LaAnhChinh = 0 WHERE MaDT = ? AND MaBT = ?')->execute([$id, $row['MaBT']]);
                $pdo->prepare('UPDATE hinhanh SET LaAnhChinh = 1 WHERE MaHA = ?')->execute([(int)$_POST['ha']]);
                flash('Đã đặt làm ảnh đầu tiên.');
            }
        } elseif ($act === 'img_move') {
            $to = (string)($_POST['to'] ?? 'gen');
            $newBt = $to === 'gen' ? null : (int)substr($to, 3);
            if ($newBt !== null && !$btOk($newBt)) flash('Phiên bản không hợp lệ.', 'bad');
            else {
                $pdo->prepare('UPDATE hinhanh SET MaBT = ?, LaAnhChinh = 0 WHERE MaHA = ? AND MaDT = ?')->execute([$newBt, (int)($_POST['ha'] ?? 0), $id]);
                flash('Đã chuyển ảnh.');
            }
        } elseif ($act === 'img_del') {
            $ids = array_map('intval', (array)($_POST['ha'] ?? []));
            $n = 0;
            foreach ($ids as $ha) {
                $q = $pdo->prepare('SELECT DuongDan FROM hinhanh WHERE MaHA = ? AND MaDT = ?');
                $q->execute([$ha, $id]);
                $path = $q->fetchColumn();
                if ($path === false) continue;
                $pdo->prepare('DELETE FROM hinhanh WHERE MaHA = ?')->execute([$ha]);
                delete_image_file_if_unused($pdo, $path);
                $n++;
            }
            flash($n ? 'Đã xóa ' . $n . ' ảnh.' : 'Chưa chọn ảnh nào để xóa.', $n ? 'ok' : 'bad');
        }
        redirect('admin_phone_edit.php?id=' . $id . (strpos($act, 'var_') === 0 || !empty($_POST['tu_bang']) ? '#phienban' : '#hinhanh'));
    }
}

$variants = []; $images = [];
if ($id) {
    $vs = $pdo->prepare('SELECT * FROM bienthe WHERE MaDT = ? ORDER BY MauSac, RAM, BoNho, MaBT');
    $vs->execute([$id]);
    $variants = $vs->fetchAll();
    $is = $pdo->prepare('SELECT * FROM hinhanh WHERE MaDT = ? ORDER BY LaAnhChinh DESC, MaHA');
    $is->execute([$id]);
    foreach ($is->fetchAll() as $r) $images[$r['MaBT'] === null ? 0 : (int)$r['MaBT']][] = $r;   // 0 = ảnh chung
}
$colors = array_values(array_unique(array_column($variants, 'MauSac')));
$vlabel = fn($v) => $v['MauSac'] . ' · ' . (int)$v['RAM'] . 'GB/' . (int)$v['BoNho'] . 'GB';
$fe = fn($k) => isset($err[$k]) ? '<div class="err">' . e($err[$k]) . '</div>' : '';
$fileHint = 'JPG, PNG, WEBP, GIF – mỗi ảnh ≤ 2 MB, tối đa ' . MAX_IMAGES_PER_UPLOAD . ' ảnh/lần (giữ Ctrl hoặc Shift để chọn nhiều ảnh)';
$accept = 'image/jpeg,image/png,image/webp,image/gif';

// Một ô ảnh trong lưới quản lý
$tile = function (array $r) use ($variants, $vlabel) {
    $ok = is_file(__DIR__ . '/' . $r['DuongDan']);
    $h  = '<figure class="itile' . ($r['LaAnhChinh'] ? ' main' : '') . '">';
    $h .= '<label class="itile-pick"><input type="checkbox" name="ha[]" value="' . (int)$r['MaHA'] . '" form="imgdel" aria-label="Chọn ảnh để xóa"></label>';
    $h .= $ok ? '<img src="' . e($r['DuongDan']) . '" alt="" loading="lazy">' : '<div class="itile-miss">Thiếu file</div>';
    if ($r['LaAnhChinh']) $h .= '<span class="itile-badge">Ảnh đầu</span>';
    $h .= '<figcaption title="' . e($r['DuongDan']) . '">' . e(basename($r['DuongDan'])) . '</figcaption>';
    $h .= '<div class="itile-act">';
    if (!$r['LaAnhChinh']) $h .= '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="img_main"><input type="hidden" name="ha" value="' . (int)$r['MaHA'] . '"><button title="Đưa lên đầu">★ Đầu</button></form>';
    $h .= '<form method="post" class="itile-move">' . csrf_field() . '<input type="hidden" name="action" value="img_move"><input type="hidden" name="ha" value="' . (int)$r['MaHA'] . '">'
        . '<select name="to" data-autosubmit aria-label="Chuyển ảnh sang"><option value="gen"' . ($r['MaBT'] === null ? ' selected' : '') . '>Ảnh chung</option>';
    foreach ($variants as $v) $h .= '<option value="bt:' . (int)$v['MaBT'] . '"' . ((int)$r['MaBT'] === (int)$v['MaBT'] ? ' selected' : '') . '>' . e($vlabel($v)) . '</option>';
    $h .= '</select><noscript><button>Chuyển</button></noscript></form>';
    $h .= '<form method="post" onsubmit="return confirm(\'Xóa ảnh này?\')">' . csrf_field() . '<input type="hidden" name="action" value="img_del"><input type="hidden" name="ha[]" value="' . (int)$r['MaHA'] . '"><button class="del" title="Xóa ảnh">✕</button></form>';
    return $h . '</div></figure>';
};

$pageTitle = $id ? 'Sửa điện thoại' : 'Thêm điện thoại';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<style>
.pe-hd{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin:22px 0 0}.pe-hd h1{margin:0;font-size:26px}.pe-hd span:last-child{margin-left:auto;display:flex;gap:8px}
.pe-tabs{display:flex;gap:4px;border-bottom:1px solid var(--line);margin-bottom:16px;overflow-x:auto}
.pe-tabs a{padding:10px 16px;font-weight:700;color:var(--mute);border-bottom:3px solid transparent;margin-bottom:-1px;white-space:nowrap}
.pe-tabs a:hover{color:var(--ink)}.pe-tabs a.on{color:var(--red);border-color:var(--red)}.pe-tabs small{font-weight:600}
.pe{margin-bottom:24px}.pe .f:last-child{margin-bottom:0}
.pe-2{display:grid;grid-template-columns:1fr 1fr;gap:0 24px}.pe-2>div{display:flex;flex-direction:column}.pe-2 .grow{flex:1;display:flex;flex-direction:column}.pe-2 .grow textarea{flex:1;min-height:110px}
.pe-nh{display:grid;grid-template-columns:2fr 1fr;gap:0 12px}
.pe-ft{display:flex;flex-wrap:wrap;align-items:center;gap:12px;border-top:1px solid var(--line);margin-top:16px;padding-top:16px}.pe-ft .chk{margin:0}.pe-ft .btn{margin-left:auto}
.pe-tbl{border:0;border-radius:0}.pe-tbl th,.pe-tbl td{padding:7px 10px}.pe-tbl input[type=number]{width:128px}.pe-tbl .vimg img,.pe-tbl .vimg-none{width:36px;height:36px}
.pe-tbl .icon{border:0;background:none;color:var(--mute);cursor:pointer;padding:6px 8px;border-radius:8px}.pe-tbl .icon:hover{background:#fee2e2;color:var(--bad)}
.pe-add{display:flex;flex-wrap:wrap;align-items:center;gap:8px;background:#f9fafb;border-radius:12px;padding:12px;margin-top:16px}.pe-add b{margin-right:4px}.pe-add .qty{padding:7px 10px;width:104px}
.pe-up{display:grid;grid-template-columns:1fr 280px auto;gap:12px;align-items:center}.pe-up .drop{min-height:44px;padding:9px 12px;margin:0}.pe-up .f{margin:0}
.pe details{margin:8px 0 0}.pe summary{cursor:pointer;color:var(--mute);font-size:13px}.pe details .f{margin-top:8px}
.pe .igrid{grid-template-columns:repeat(auto-fill,minmax(136px,1fr))}.pe .itile img,.pe .itile-miss{height:96px}.pe .itile-act{padding:6px}.pe .itile.main{padding:0;gap:0}
@media (max-width:900px){.pe-2,.pe-up{grid-template-columns:1fr}.pe-up .btn{justify-self:start}}
@media (max-width:560px){.pe-nh{grid-template-columns:1fr}.pe-tabs a{padding:10px 11px}}
</style>
<main class="wrap">
  <div class="pe-hd"><h1><?= $id ? e($p['TenDT']) : 'Thêm điện thoại' ?></h1>
    <?php if ($id): ?><span class="bd <?= $p['TrangThai'] ? 'ok' : 'x' ?>"><?= $p['TrangThai'] ? 'Đang bán' : 'Đang ẩn' ?></span><?php endif; ?>
    <span><?php if ($id && $p['TrangThai'] && $variants): ?><a class="btn sm ghost" href="product.php?id=<?= $id ?>" target="_blank">Xem trên web ↗</a><?php endif; ?><a class="btn sm ghost" href="admin_phones.php">← Danh sách</a></span></div>
  <?php require __DIR__ . '/includes/admin_nav.php'; ?>
  <?php if ($id): $soAnh = array_sum(array_map('count', $images)); ?>
  <nav class="pe-tabs" aria-label="Phần cần sửa">
    <a href="#thongtin" class="on">Thông tin</a>
    <a href="#phienban">Phiên bản &amp; giá <small>(<?= count($variants) ?>)</small></a>
    <a href="#hinhanh">Hình ảnh <small>(<?= $soAnh ?>)</small></a>
  </nav>
  <?php endif; ?>

  <!-- ===== 1. Thông tin ===== -->
  <form method="post" class="box pe" id="tab-thongtin" novalidate enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="action" value="save">
    <div class="pe-2">
      <div>
        <div class="pe-nh">
          <div class="f"><label for="TenDT">Tên điện thoại</label><input id="TenDT" name="TenDT" value="<?= e($p['TenDT']) ?>" required><?= $fe('TenDT') ?></div>
          <div class="f"><label for="MaHang">Hãng</label><select id="MaHang" name="MaHang"><?php foreach ($brands as $b): ?><option value="<?= (int)$b['MaHang'] ?>" <?= (int)$p['MaHang'] === (int)$b['MaHang'] ? 'selected' : '' ?>><?= e($b['TenHang']) ?></option><?php endforeach; ?></select><?= $fe('MaHang') ?></div>
        </div>
        <?php if (!$id): ?>
        <div class="f"><label for="imgs0">Ảnh chung (chọn được nhiều ảnh)</label>
          <input type="file" id="imgs0" name="imgs[]" multiple accept="<?= $accept ?>" data-preview="pv0"><small class="muted">Mỗi ảnh ≤ 2 MB. Phiên bản và ảnh riêng thêm sau khi lưu.</small>
          <div class="upv" id="pv0"></div></div>
        <?php endif; ?>
        <div class="f grow"><label for="MoTa">Mô tả</label><textarea id="MoTa" name="MoTa" rows="4"><?= e($p['MoTa']) ?></textarea></div>
      </div>
      <div class="f"><label for="ThongSo">Thông số kỹ thuật <span class="muted">– mỗi dòng: Nhóm|Tên|Giá trị</span></label><textarea id="ThongSo" name="ThongSo" rows="11" placeholder="Màn hình|Kích thước màn hình|6.1 inch&#10;Hiệu năng|Chip xử lý|Apple A16 Bionic&#10;Pin|Dung lượng pin|3349 mAh"><?= e($p['ThongSo'] ?? '') ?></textarea><?= $fe('ThongSo') ?></div>
    </div>
    <div class="pe-ft"><label class="chk"><input type="checkbox" name="TrangThai" value="1" <?= $p['TrangThai'] ? 'checked' : '' ?>> Đang bán (hiển thị trên website)</label><button class="btn"><?= $id ? 'Lưu thông tin' : 'Tạo điện thoại' ?></button></div>
  </form>

<?php if ($id): ?>
  <!-- ===== 2. Phiên bản & giá ===== -->
  <section class="box pe" id="tab-phienban">
    <form method="post" id="gia"><?= csrf_field() ?><input type="hidden" name="action" value="var_prices"></form>
    <div class="scroll"><table class="tbl pe-tbl"><tr><th>Phiên bản</th><th>Ảnh riêng</th><th>Giá bán (₫)</th><th>Giá gốc (₫)</th><th class="r">Tồn</th><th></th></tr>
      <?php foreach ($variants as $v): $bt = (int)$v['MaBT']; $own = $images[$bt] ?? []; ?><tr>
        <td><i class="dot" style="background:<?= color_css($v['MauSac']) ?>"></i> <b><?= e($v['MauSac']) ?></b> <span class="muted"><?= (int)$v['RAM'] ?>GB/<?= (int)$v['BoNho'] ?>GB</span></td>
        <td><form method="post" enctype="multipart/form-data" class="vimg"><?= csrf_field() ?><input type="hidden" name="action" value="img_add"><input type="hidden" name="tu_bang" value="1"><input type="hidden" name="target" value="bt:<?= $bt ?>">
          <?php if ($own && is_file(__DIR__ . '/' . $own[0]['DuongDan'])): ?><img src="<?= e($own[0]['DuongDan']) ?>" alt=""><?php endif; ?>
          <label class="btn sm ghost" style="cursor:pointer" title="Tải ảnh cho phiên bản này (chọn được nhiều ảnh)">+ Ảnh<?= $own ? ' (' . count($own) . ')' : '' ?><input type="file" name="imgs[]" multiple accept="<?= $accept ?>" data-autosubmit-file hidden></label></form></td>
        <td><input type="number" form="gia" name="gia[<?= $bt ?>][ban]" min="1000" step="1000" value="<?= (int)$v['GiaBan'] ?>" aria-label="Giá bán <?= e($vlabel($v)) ?>" required></td>
        <td><input type="number" form="gia" name="gia[<?= $bt ?>][goc]" min="0" step="1000" value="<?= (int)($v['GiaGoc'] ?? 0) ?: '' ?>" placeholder="Không giảm" aria-label="Giá gốc <?= e($vlabel($v)) ?>"></td>
        <td class="r"><?= (int)$v['SoLuongTon'] > 0 ? (int)$v['SoLuongTon'] : '<span class="bd x">Hết</span>' ?></td>
        <td class="r"><form method="post" onsubmit="return confirm('Xóa phiên bản này (kèm ảnh riêng của nó)?')"><?= csrf_field() ?><input type="hidden" name="action" value="var_del"><input type="hidden" name="bt" value="<?= $bt ?>"><button class="icon" title="Xóa phiên bản" aria-label="Xóa phiên bản <?= e($vlabel($v)) ?>"><i class="fa-regular fa-trash-can"></i></button></form></td>
      </tr><?php endforeach; ?>
      <?php if (!$variants): ?><tr><td colspan="6">Chưa có phiên bản. Thêm ở khung bên dưới để bán được máy này.</td></tr><?php endif; ?>
    </table></div>
    <?php if ($variants): ?><div class="pe-ft" style="margin-top:0"><small class="muted">Giá gốc là giá gạch ngang, để trống nếu không giảm. Tồn kho sửa ở <a href="admin_stock.php" style="color:var(--red);font-weight:700">Nhập kho</a>.</small><button class="btn" form="gia">Lưu tất cả giá</button></div><?php endif; ?>
    <form method="post" class="pe-add" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="var_add">
      <b>Thêm phiên bản</b>
      <input class="qty" style="width:130px" name="MauSac" placeholder="Màu sắc" aria-label="Màu sắc" maxlength="40" required list="dsmau">
      <datalist id="dsmau"><?php foreach ($colors as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
      <input class="qty" type="number" name="RAM" placeholder="RAM (GB)" aria-label="RAM (GB)" min="1" max="64" required>
      <input class="qty" type="number" name="BoNho" placeholder="Bộ nhớ (GB)" aria-label="Bộ nhớ (GB)" min="1" max="4096" style="width:122px" required>
      <input class="qty" type="number" name="GiaBan" placeholder="Giá bán" aria-label="Giá bán" min="1000" step="1000" style="width:130px" required>
      <label class="btn sm ghost" style="cursor:pointer" title="Ảnh riêng (không bắt buộc, chọn được nhiều ảnh)">+ Ảnh<input type="file" name="imgs[]" multiple accept="<?= $accept ?>" hidden data-count="vcount"></label><small class="muted" id="vcount"></small>
      <button class="btn sm">Thêm</button>
    </form>
  </section>

  <!-- ===== 3. Hình ảnh ===== -->
  <section class="box pe" id="tab-hinhanh">
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="action" value="img_add">
      <div class="pe-up">
        <label class="drop" for="imgs1"><input type="file" id="imgs1" name="imgs[]" multiple accept="<?= $accept ?>" data-preview="pv1"><span>📁 Bấm để chọn hoặc kéo-thả ảnh vào đây</span></label>
        <div class="f"><select id="target" name="target" aria-label="Gắn ảnh cho">
          <option value="gen">Ảnh chung (mọi phiên bản)</option>
          <?php if ($colors): ?><optgroup label="Tất cả phiên bản cùng màu"><?php foreach ($colors as $c): ?><option value="mau:<?= e($c) ?>">Màu <?= e($c) ?> (mọi dung lượng)</option><?php endforeach; ?></optgroup><?php endif; ?>
          <?php if ($variants): ?><optgroup label="Một phiên bản"><?php foreach ($variants as $v): ?><option value="bt:<?= (int)$v['MaBT'] ?>"><?= e($vlabel($v)) ?></option><?php endforeach; ?></optgroup><?php endif; ?>
        </select></div>
        <button class="btn">Tải ảnh lên</button>
      </div>
      <div class="upv" id="pv1" style="margin-top:12px"></div>
      <details><summary>Cách chọn ảnh hiển thị, giới hạn dung lượng, dùng ảnh có sẵn trong dự án</summary>
        <p class="muted"><?= e($fileHint) ?>. Khách xem ảnh riêng của phiên bản trước; nếu chưa có thì lấy ảnh cùng màu, rồi tới ảnh chung.</p>
        <div class="f"><label for="paths">Đường dẫn ảnh có sẵn (mỗi dòng một ảnh), rồi bấm “Tải ảnh lên”</label><textarea id="paths" name="paths" rows="2" placeholder="assets/img/iphone15.png"></textarea></div>
      </details>
    </form>

    <form method="post" id="imgdel" onsubmit="return confirm('Xóa các ảnh đã chọn?')"><?= csrf_field() ?><input type="hidden" name="action" value="img_del"></form>
    <?php if (!$images): ?><p class="muted" style="margin:16px 0 0">Chưa có ảnh nào.</p><?php endif; ?>
    <?php if (!empty($images[0])): ?>
      <div class="igroup"><h3>Ảnh chung <small>(<?= count($images[0]) ?>)</small></h3><div class="igrid"><?php foreach ($images[0] as $r) echo $tile($r); ?></div></div>
    <?php endif; ?>
    <?php foreach ($variants as $v): if (empty($images[(int)$v['MaBT']])) continue; ?>
      <div class="igroup"><h3><i class="dot" style="background:<?= color_css($v['MauSac']) ?>"></i> <?= e($vlabel($v)) ?> <small>(<?= count($images[(int)$v['MaBT']]) ?>)</small></h3>
        <div class="igrid"><?php foreach ($images[(int)$v['MaBT']] as $r) echo $tile($r); ?></div></div>
    <?php endforeach; ?>
    <?php if ($images): ?><button class="btn sm danger" form="imgdel" id="xoaAnh" style="margin-top:14px">Xóa các ảnh đã đánh dấu</button><?php endif; ?>
  </section>
  <script>
  // Chuyển thẻ theo phần # trên địa chỉ; tắt JavaScript thì cả ba phần cùng hiện
  (function () {
    const ten = ['thongtin', 'phienban', 'hinhanh'];
    const mo = () => {
      const t = ten.includes(location.hash.slice(1)) ? location.hash.slice(1) : ten[0];
      ten.forEach(x => { document.getElementById('tab-' + x).hidden = x !== t; });
      document.querySelectorAll('.pe-tabs a').forEach(a => a.classList.toggle('on', a.hash === '#' + t));
    };
    addEventListener('hashchange', mo); mo();
    // Nút xóa nhiều ảnh chỉ hiện khi có đánh dấu
    const nut = document.getElementById('xoaAnh'), o = document.querySelectorAll('input[form=imgdel]');
    if (nut) { const xem = () => { nut.hidden = ![...o].some(c => c.checked); }; o.forEach(c => c.addEventListener('change', xem)); xem(); }
  })();
  </script>
<?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
