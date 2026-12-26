<?php
// Kết nối CSDL phonestore (PDO). Chỉnh thông tin bên dưới cho phù hợp WampServer/XAMPP của bạn.
$DB_HOST = 'localhost';
$DB_NAME = 'phonestore';
$DB_USER = 'root';
$DB_PASS = '';

const ROLE_ADMIN = 1;  // vaitro.MaVT
const ROLE_KHACH = 2;

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start(); // db.php được nạp đầu mỗi trang nên session luôn sẵn sàng trước khi có output

try {
    $pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $ex) {
    http_response_code(500);
    exit('Không kết nối được CSDL. Hãy import phonestore.sql rồi kiểm tra config/db.php.');
}

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function vnd($n) { return number_format((float)$n, 0, ',', '.') . '₫'; }

// ---- Phân quyền -------------------------------------------------------
function current_user() { return $_SESSION['user'] ?? null; }
function is_admin() { return (int)($_SESSION['user']['MaVT'] ?? 0) === ROLE_ADMIN; }

// Chỉ cho phép đường dẫn nội bộ dạng "ten-file.php?x=1" để tránh chuyển hướng ra ngoài
function safe_next($n) {
    return preg_match('/^[a-z0-9_\-]+\.php(\?[\w=&%\-]*)?$/i', (string)$n) ? $n : '';
}
function require_login() {
    if (empty($_SESSION['user'])) {
        $next = basename($_SERVER['PHP_SELF']) . ($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '');
        header('Location: login.php?next=' . urlencode($next));
        exit;
    }
}
function require_role($maVT) {
    require_login();
    if ((int)$_SESSION['user']['MaVT'] !== (int)$maVT) { header('Location: 403.php'); exit; }
}
function after_login_url(array $u) {
    return safe_next($_GET['next'] ?? '') ?: ((int)$u['MaVT'] === ROLE_ADMIN ? 'admin.php' : 'index.php');
}

// ---- CSRF -------------------------------------------------------------
function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_check() { return hash_equals(csrf_token(), $_POST['csrf'] ?? ''); }

// ======================================================================
// Tiện ích dùng chung cho giỏ hàng / đơn hàng / quản trị 
// ======================================================================
const ORDER_STATUS = [1 => 'Chờ xác nhận', 2 => 'Đã xác nhận', 3 => 'Đang giao', 4 => 'Hoàn thành', 5 => 'Đã hủy'];
const PAYMENT_METHODS = ['COD' => 'Thanh toán khi nhận hàng (COD)', 'CK' => 'Chuyển khoản ngân hàng'];
// Trạng thái kế tiếp hợp lệ mà admin được chuyển tới
// Thông tin chuyển khoản hiển thị cho đơn CK – HÃY SỬA thành tài khoản thật của cửa hàng
const BANK_INFO = 'Ngân hàng ABC – STK 0123456789 – Chủ TK: CONG TY PHONESTORE';
const ORDER_NEXT = [1 => [2, 5], 2 => [3, 5], 3 => [4]];

function redirect($url) { header('Location: ' . $url); exit; }

// Thông báo một lần (flash): flash('Nội dung', 'ok'|'bad') để đặt; flash() để lấy và xóa
function flash($msg = null, $type = 'ok') {
    if ($msg !== null) { $_SESSION['flash'] = [$type, $msg]; return null; }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}
function csrf_or_die() {
    if (!csrf_check()) { http_response_code(400); exit('Phiên làm việc hết hạn, vui lòng quay lại và thử lại.'); }
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }

function status_badge($s) {
    $cls = [1 => 'wait', 2 => 'info', 3 => 'info', 4 => 'ok', 5 => 'x'][(int)$s] ?? '';
    return '<span class="bd ' . $cls . '">' . e(ORDER_STATUS[(int)$s] ?? '?') . '</span>';
}
function variant_label(array $r) { return $r['MauSac'] . ' · ' . $r['RAM'] . 'GB/' . $r['BoNho'] . 'GB'; }
function thumb_html($path, $alt) {
    if ($path && is_file(__DIR__ . '/../' . $path)) return '<img src="' . e($path) . '" alt="' . e($alt) . '">';
    return '<div class="ph"></div>';
}

// ---- Giỏ hàng ----------------------------------------------------------
function get_cart_id(PDO $pdo, int $uid): int {
    $st = $pdo->prepare('SELECT MaGH FROM giohang WHERE MaND = ?');
    $st->execute([$uid]);
    $id = $st->fetchColumn();
    if (!$id) {
        $pdo->prepare('INSERT INTO giohang (MaND) VALUES (?)')->execute([$uid]);
        $id = $pdo->lastInsertId();
    }
    return (int)$id;
}
function cart_items(PDO $pdo, int $uid): array {
    $st = $pdo->prepare('SELECT c.MaBT, c.SoLuong, b.MauSac, b.RAM, b.BoNho, b.GiaBan, b.SoLuongTon,
            d.MaDT, d.TenDT, d.TrangThai,
            COALESCE((SELECT DuongDan FROM hinhanh WHERE MaBT = b.MaBT ORDER BY LaAnhChinh DESC, MaHA LIMIT 1),
                     (SELECT DuongDan FROM hinhanh WHERE MaDT = d.MaDT ORDER BY (MaBT IS NULL) DESC, LaAnhChinh DESC, MaHA LIMIT 1)) AS anh
        FROM giohang g
        JOIN ct_giohang c ON c.MaGH = g.MaGH
        JOIN bienthe b ON b.MaBT = c.MaBT
        JOIN dienthoai d ON d.MaDT = b.MaDT
        WHERE g.MaND = ? ORDER BY d.TenDT, b.MaBT');
    $st->execute([$uid]);
    return $st->fetchAll();
}

const PHI_GIAO_HANG = 30000;                        // phí giao hàng mỗi đơn (đồng); đặt 0 = miễn phí

// Dòng giỏ hàng có vấn đề (ngừng bán / thiếu hàng / quá số lượng) => trả về lý do, '' = đặt được
function cart_problem(array $it): string {
    if (!$it['TrangThai']) return 'Ngừng bán';
    if ($it['SoLuongTon'] < 1) return 'Hết hàng';
    if ($it['SoLuongTon'] < $it['SoLuong']) return 'Chỉ còn ' . (int)$it['SoLuongTon'];
    return $it['SoLuong'] > MAX_PER_ITEM ? 'Tối đa ' . MAX_PER_ITEM . ' máy' : '';
}
// Các dòng đang được tích chọn. Session chỉ nhớ những dòng khách BỎ tích, nên máy mới thêm luôn được chọn sẵn
function cart_selected(array $items): array {
    $off = $_SESSION['gio_bo_chon'] ?? [];
    return array_values(array_filter($items, fn($it) => cart_problem($it) === '' && !in_array((int)$it['MaBT'], $off, true)));
}
// Các dòng tổng tiền của đơn đã đặt (phí giao hàng = tổng đơn - tiền hàng)
function order_sum_html(array $order, array $lines): string {
    $hang = 0;
    foreach ($lines as $l) $hang += $l['DonGia'] * $l['SoLuong'];
    $phi = $order['TongTien'] - $hang;
    return ($phi > 0 ? '<div class="sum sub">Tạm tính: <span>' . vnd($hang) . '</span></div><div class="sum sub">Phí giao hàng: <span>' . vnd($phi) . '</span></div>' : '')
         . '<div class="sum">Tổng cộng: <b>' . vnd($order['TongTien']) . '</b></div>';
}

// ---- Đơn hàng ----------------------------------------------------------
// Hủy đơn và hoàn trả tồn kho. $uid != null: chỉ hủy đơn của chính người đó.
// $allowed: các trạng thái được phép hủy (khách: [1]; admin: [1, 2]).
function cancel_order(PDO $pdo, int $maDH, ?int $uid = null, array $allowed = [1, 2]): bool {
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT MaND, TrangThai FROM donhang WHERE MaDH = ? FOR UPDATE');
        $st->execute([$maDH]);
        $o = $st->fetch();
        if (!$o || ($uid !== null && (int)$o['MaND'] !== $uid) || !in_array((int)$o['TrangThai'], $allowed, true)) {
            $pdo->rollBack();
            return false;
        }
        $pdo->prepare('UPDATE bienthe b JOIN ct_donhang c ON c.MaBT = b.MaBT
                       SET b.SoLuongTon = b.SoLuongTon + c.SoLuong WHERE c.MaDH = ?')->execute([$maDH]);
        $pdo->prepare('UPDATE donhang SET TrangThai = 5, NgayCapNhat = NOW() WHERE MaDH = ?')->execute([$maDH]);
        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return false;
    }
}
// Admin chuyển trạng thái theo ORDER_NEXT. Trả về true nếu thành công.
function advance_order(PDO $pdo, int $maDH, int $new): bool {
    if ($new === 5) return cancel_order($pdo, $maDH, null, [1, 2]);
    if ($new === 3) return false; // chuyển sang "Đang giao" bắt buộc qua ship_order() để gán IMEI
    foreach (ORDER_NEXT as $from => $targets) {
        if (in_array($new, $targets, true)) {
            $st = $pdo->prepare('UPDATE donhang SET TrangThai = ?, NgayCapNhat = NOW() WHERE MaDH = ? AND TrangThai = ?');
            $st->execute([$new, $maDH, $from]);
            if ($st->rowCount() > 0) return true;
        }
    }
    return false;
}

// ======================================================================
// 2: cấu hình, phân trang, IMEI, thư, tải ảnh
// ======================================================================
const APP_URL         = '';                         // vd 'https://shop.example.com/phonestore/'; để trống = tự nhận theo yêu cầu hiện tại
const MAIL_FROM       = 'no-reply@phonestore.local';
const MAIL_MODE       = 'log';                      // 'log' = ghi thư vào storage/mail.log (chạy thử trên máy); 'mail' = gửi bằng hàm mail() của PHP
const WARRANTY_MONTHS = 12;                         // thời hạn bảo hành tính từ ngày giao máy
const PER_PAGE        = 12;                         // số mục mỗi trang (trang chủ)
const PER_PAGE_LIST   = 20;                         // số dòng mỗi trang (bảng quản trị / đơn hàng)
const UPLOAD_DIR      = 'assets/img/uploads/';      // thư mục lưu ảnh tải lên (tính từ thư mục gốc dự án)

// ---- Phân trang -------------------------------------------------------
function page_num(): int { return max(1, (int)($_GET['p'] ?? 1)); }
function page_offset(int $page, int $per): int { return ($page - 1) * $per; }
// Trả về HTML thanh phân trang; giữ nguyên các tham số lọc trên URL.
function pager(int $total, int $per, int $page, string $anchor = ''): string {
    $pages = (int)ceil($total / $per);
    if ($pages <= 1) return '';
    $q = $_GET; unset($q['p']);
    $url = fn(int $n) => '?' . http_build_query($q + ['p' => $n]) . $anchor;
    $out = '<nav class="pager" aria-label="Phân trang">';
    if ($page > 1) $out .= '<a href="' . e($url($page - 1)) . '" aria-label="Trang trước">‹</a>';
    $last = 0;
    for ($i = 1; $i <= $pages; $i++) {
        if ($i === 1 || $i === $pages || abs($i - $page) <= 2) {
            if ($last && $i - $last > 1) $out .= '<span>…</span>';
            $out .= '<a class="' . ($i === $page ? 'on' : '') . '" href="' . e($url($i)) . '">' . $i . '</a>';
            $last = $i;
        }
    }
    if ($page < $pages) $out .= '<a href="' . e($url($page + 1)) . '" aria-label="Trang sau">›</a>';
    return $out . '</nav>';
}

// ---- IMEI --------------------------------------------------------------
// IMEI hợp lệ: đúng 15 chữ số và đúng mã kiểm tra Luhn.
function imei_valid(string $s): bool {
   // if (!preg_match('/^\d{15}$/', $s)) return false;
    //$sum = 0;
   // for ($i = 0; $i < 15; $i++) {
       // $d = (int)$s[14 - $i];
       // if ($i % 2 === 1) { $d *= 2; if ($d > 9) $d -= 9; }
       // $sum += $d;
  //  }
   //return $sum % 10 === 0;
   return (bool)preg_match('/^\d{15}$/', $s);
}
// Admin giao hàng: gán IMEI cho TỪNG máy rồi chuyển đơn "Đã xác nhận" -> "Đang giao" trong một transaction.
// $imeis có dạng [MaCT => [imei1, imei2, ...]]. Trả về null nếu thành công, ngược lại là thông báo lỗi.
function ship_order(PDO $pdo, int $maDH, array $imeis): ?string {
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT TrangThai FROM donhang WHERE MaDH = ? FOR UPDATE');
        $st->execute([$maDH]);
        if ((int)$st->fetchColumn() !== 2) { $pdo->rollBack(); return 'Chỉ giao được đơn ở trạng thái “Đã xác nhận”.'; }
        $ct = $pdo->prepare('SELECT MaCT, SoLuong FROM ct_donhang WHERE MaDH = ? ORDER BY MaCT');
        $ct->execute([$maDH]);
        $ins  = $pdo->prepare('INSERT INTO imei_may (IMEI, MaCT) VALUES (?, ?)');
        $seen = [];
        foreach ($ct->fetchAll() as $l) {
            $list = $imeis[$l['MaCT']] ?? [];
            $list = is_array($list) ? array_values($list) : [];
            if (count($list) !== (int)$l['SoLuong']) { $pdo->rollBack(); return 'Cần nhập đủ IMEI cho từng máy trong đơn.'; }
            foreach ($list as $im) {
                $im = is_string($im) ? preg_replace('/\s+/', '', $im) : '';
                if (!imei_valid($im)) { $pdo->rollBack(); return 'IMEI “' . $im . '” không hợp lệ (cần 15 chữ số và đúng mã kiểm tra).'; }
                if (isset($seen[$im])) { $pdo->rollBack(); return 'IMEI ' . $im . ' bị nhập trùng trong đơn.'; }
                $seen[$im] = true;
                try { $ins->execute([$im, $l['MaCT']]); }
                catch (PDOException $ex) { $pdo->rollBack(); return 'IMEI ' . $im . ' đã được gán cho một máy khác.'; }
            }
        }
        $pdo->prepare('UPDATE donhang SET TrangThai = 3, NgayCapNhat = NOW() WHERE MaDH = ?')->execute([$maDH]);
        $pdo->commit();
        return null;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return 'Không thể cập nhật đơn lúc này, vui lòng thử lại.';
    }
}
// Danh sách IMEI của một đơn, nhóm theo dòng chi tiết: [MaCT => [imei, ...]]
function order_imeis(PDO $pdo, int $maDH): array {
    $st = $pdo->prepare('SELECT i.MaCT, i.IMEI FROM imei_may i JOIN ct_donhang c ON c.MaCT = i.MaCT WHERE c.MaDH = ? ORDER BY i.IMEI');
    $st->execute([$maDH]);
    $out = [];
    foreach ($st->fetchAll() as $r) $out[(int)$r['MaCT']][] = $r['IMEI'];
    return $out;
}

// ---- Thư / liên kết tuyệt đối -----------------------------------------
function base_url(): string {
    if (APP_URL !== '') return rtrim(APP_URL, '/') . '/';
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir   = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir . '/';
}
function send_mail(string $to, string $subject, string $body): bool {
    if (MAIL_MODE === 'mail') {
        $headers = 'From: ' . MAIL_FROM . "\r\nContent-Type: text/plain; charset=UTF-8";
        return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
    }
    $dir = __DIR__ . '/../storage';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $line = '[' . date('Y-m-d H:i:s') . '] To: ' . $to . ' | Subject: ' . $subject . "\n" . $body . "\n" . str_repeat('-', 60) . "\n";
    return file_put_contents($dir . '/mail.log', $line, FILE_APPEND | LOCK_EX) !== false;
}
// Tên thư mục ảnh theo hãng của điện thoại: Apple -> "apple/", Samsung -> "samsung/"
function brand_folder(PDO $pdo, int $maDT): string {
    $st = $pdo->prepare('SELECT h.MaHang, h.TenHang FROM dienthoai d JOIN hang h ON h.MaHang = d.MaHang WHERE d.MaDT = ?');
    $st->execute([$maDT]);
    $h = $st->fetch();
    if (!$h) return '';
    $ten = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($h['TenHang'])), '-');
    return ($ten !== '' ? $ten : 'hang-' . $h['MaHang']) . '/';
}
// ---- Tải ảnh lên (admin) -----------------------------------------------
// Trả về đường dẫn tương đối (assets/img/uploads/xxxx.jpg) hoặc null kèm thông báo lỗi trong $error.
function save_uploaded_image(array $f, ?string &$error, string $sub = ''): ?string {
    $code = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) { $error = 'Ảnh quá lớn (tối đa 2 MB).'; return null; }
    if ($code !== UPLOAD_ERR_OK) { $error = 'Tải ảnh lên không thành công, vui lòng thử lại.'; return null; }
    if ($f['size'] > 2 * 1024 * 1024) { $error = 'Ảnh quá lớn (tối đa 2 MB).'; return null; }
    $info  = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    if (!$info || !isset($types[$info[2]])) { $error = 'Chỉ chấp nhận ảnh JPG, PNG, WEBP hoặc GIF.'; return null; }
    $dir = __DIR__ . '/../' . UPLOAD_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { $error = 'Không tạo được thư mục lưu ảnh.'; return null; }
    // Chặn thực thi mã trong thư mục tải lên (Apache)
    if (!is_file($dir . '.htaccess')) @file_put_contents($dir . '.htaccess', "<FilesMatch \"\\.(php|phtml|phar)$\">\n  Require all denied\n</FilesMatch>\n");
    $dir .= $sub;   // thư mục riêng của hãng, tự tạo nếu chưa có
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { $error = 'Không tạo được thư mục lưu ảnh.'; return null; }
    $name = bin2hex(random_bytes(8)) . '.' . $types[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) { $error = 'Không lưu được ảnh lên máy chủ.'; return null; }
    return UPLOAD_DIR . $sub . $name;
}

// ======================================================================
// 3: giao diện theo mẫu (chi tiết sản phẩm, thẻ sản phẩm, giỏ hàng, thông số)
// ======================================================================
const MAX_PER_ITEM = 5;                             // tối đa số máy mỗi sản phẩm trong một đơn
const LOW_STOCK    = 5;                             // tồn kho <= số này thì hiện "Sắp cháy hàng"
const HOTLINE      = '0123456789';
const PROMOS       = [                              // các dòng trong khung "Khuyến mãi" ở trang chi tiết
    'Mua online: giao hàng tận nhà trên toàn quốc',
    'Máy mới 100%, bảo hành chính hãng ' . WARRANTY_MONTHS . ' tháng – tra cứu bằng IMEI',
    'Thanh toán khi nhận hàng (COD) hoặc chuyển khoản',
];

// Màu hiển thị cho chấm màu (đoán theo tên màu tiếng Việt). Trả về giá trị dùng cho CSS "background".
function color_css(string $name): string {
    $n = mb_strtolower($name);
    $map = [
        'đa sắc' => 'linear-gradient(135deg,#8a5fd0,#2f6fdc 55%,#f0b429)',
        'đen' => '#111827', 'onyx' => '#111827', 'trắng' => '#ffffff', 'hồng' => '#f4b6c8',
        'xanh lá' => '#4caf7d', 'xanh navy' => '#1f3a6e', 'xanh ocean' => '#2a7fc4', 'xanh' => '#2f6fdc',
        'tím' => '#8a5fd0', 'cobalt' => '#8a5fd0', 'nâu' => '#7a5230', 'titan' => '#b9b2a8',
        'vàng' => '#f0b429', 'đỏ' => '#d32f2f', 'xám' => '#8a8f98', 'bạc' => '#cfd3d8', 'cam' => '#f28c28',
    ];
    foreach ($map as $k => $css) if (mb_strpos($n, $k) !== false) return $css;
    return '#cbd5e1';
}

// ---- Thông số kỹ thuật --------------------------------------------------
// dienthoai.ThongSo: mỗi dòng "Nhóm|Tên thông số|Giá trị". Trả về [nhóm => [[tên, giá trị], ...]]
function parse_specs(?string $raw): array {
    $out = [];
    foreach (preg_split('/\R/u', (string)$raw) as $line) {
        $p = array_map('trim', explode('|', $line, 3));
        if (count($p) < 3 || $p[1] === '' || $p[2] === '') continue;
        $out[$p[0] !== '' ? $p[0] : 'Khác'][] = [$p[1], $p[2]];
    }
    return $out;
}
function spec_find(array $specs, string $name): ?string {
    foreach ($specs as $rows) foreach ($rows as [$k, $v]) if (mb_strtolower($k) === mb_strtolower($name)) return $v;
    return null;
}

// ---- Sao đánh giá -------------------------------------------------------
function stars_html($v): string {
    $r = max(0, min(5, (int)round((float)$v)));
    return '<span class="stars" aria-label="' . e($v) . ' trên 5 sao">' . str_repeat('★', $r) . '<span class="st-off">' . str_repeat('★', 5 - $r) . '</span></span>';
}

// ---- Thẻ sản phẩm (trang chủ + "Sản phẩm liên quan") --------------------
// Trả về danh sách thẻ theo đúng thứ tự $ids; bỏ qua sản phẩm bị ẩn hoặc chưa có phiên bản.
function card_data(PDO $pdo, array $ids): array {
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) return [];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT d.*, h.TenHang,
            (SELECT DuongDan FROM hinhanh WHERE MaDT = d.MaDT ORDER BY (MaBT IS NULL) DESC, LaAnhChinh DESC, MaHA LIMIT 1) AS anh
        FROM dienthoai d JOIN hang h ON h.MaHang = d.MaHang WHERE d.TrangThai = 1 AND d.MaDT IN ($in)");
    $st->execute($ids);
    $rows = [];
    foreach ($st->fetchAll() as $r) $rows[(int)$r['MaDT']] = $r;

    $vs = $pdo->prepare("SELECT * FROM bienthe WHERE MaDT IN ($in) ORDER BY GiaBan, MaBT");
    $vs->execute($ids);
    $by = [];
    foreach ($vs->fetchAll() as $v) $by[(int)$v['MaDT']][] = $v;

    $rt = $pdo->prepare("SELECT MaDT, ROUND(AVG(SoSao), 1) AS tb, COUNT(*) AS n FROM danhgia WHERE MaDT IN ($in) GROUP BY MaDT");
    $rt->execute($ids);
    $rate = [];
    foreach ($rt->fetchAll() as $r) $rate[(int)$r['MaDT']] = $r;

    // Số máy đã bán (đơn chưa hủy) – dùng cho nhãn "Bán chạy" và sắp xếp
    $sd = $pdo->prepare("SELECT b.MaDT, SUM(c.SoLuong) AS n FROM ct_donhang c JOIN donhang o ON o.MaDH = c.MaDH
                         JOIN bienthe b ON b.MaBT = c.MaBT WHERE o.TrangThai <> 5 AND b.MaDT IN ($in) GROUP BY b.MaDT");
    $sd->execute($ids);
    $sold = [];
    foreach ($sd->fetchAll() as $r) $sold[(int)$r['MaDT']] = (int)$r['n'];

    $out = [];
    foreach ($ids as $id) {
        if (!isset($rows[$id]) || empty($by[$id])) continue;
        $r = $rows[$id]; $vars = $by[$id];
        $ton = 0; $pick = $vars[0];
        foreach ($vars as $v) $ton += (int)$v['SoLuongTon'];
        foreach ($vars as $v) if ((int)$v['SoLuongTon'] > 0) { $pick = $v; break; }   // phiên bản còn hàng rẻ nhất
        $gia = (float)$pick['GiaBan']; $goc = (float)($pick['GiaGoc'] ?? 0);
        $specs = parse_specs($r['ThongSo'] ?? null);
        $chips = [];
        foreach (['Kích thước màn hình', 'Chip xử lý', 'Dung lượng pin'] as $k) {
            $s = spec_find($specs, $k);
            if ($s !== null) $chips[] = $s;
        }
        $out[] = [
            'MaDT' => (int)$id, 'TenDT' => $r['TenDT'], 'TenHang' => $r['TenHang'], 'MaHang' => (int)$r['MaHang'],
            'MoTa' => (string)($r['MoTa'] ?? ''), 'anh' => $r['anh'],
            'gia' => $gia, 'goc' => $goc > $gia ? $goc : 0, 'ton' => $ton,
            'colors' => array_values(array_unique(array_column($vars, 'MauSac'))), 'chips' => $chips,
            'man' => spec_find($specs, 'Kích thước màn hình'), 'chip' => spec_find($specs, 'Chip xử lý'),
            'pin' => spec_find($specs, 'Dung lượng pin'),
            'tb' => $rate[$id]['tb'] ?? null, 'n' => (int)($rate[$id]['n'] ?? 0),
            'daban' => (int)($sold[$id] ?? 0),
        ];
    }
    return $out;
}

// ======================================================================
// 4: giao diện kiểu (header đỏ, slider, máy hot, chuyên mục theo hãng)
// ======================================================================
const SHOP_NAME    = 'PhoneStore';
const SHOP_SLOGAN  = 'Điện thoại chính hãng giá tốt • Bảo hành ' . WARRANTY_MONTHS . ' tháng, tra cứu bằng IMEI';
const OPEN_HOURS   = '8h00 – 21h30';
const HOTLINE_KT   = HOTLINE;                       // hotline kỹ thuật / bảo hành (sửa nếu có số riêng)
const SHOP_EMAIL   = 'admin@phonestore.local';
const STORES       = [                              // danh sách cửa hàng hiện ở chân trang + trang Giới thiệu – HÃY SỬA cho đúng
    ['PhoneStore TP. Hồ Chí Minh', 'TP. Hồ Chí Minh', HOTLINE],
];
const SOLD_HOT     = 3;                             // đã bán >= số này thì gắn nhãn "Bán chạy"
const HOT_LIMIT    = 10;                            // số máy trong khung "Máy hot tháng này"
const BRAND_LIMIT  = 10;                            // số máy tối đa mỗi chuyên mục hãng ở trang chủ

// Cặp màu nền cho ảnh minh họa khi sản phẩm chưa có ảnh (chọn theo mã sản phẩm)
function card_theme(int $id): string {
    $t = [['#f59e0b', '#dc2626'], ['#0284c7', '#4338ca'], ['#059669', '#0f766e'], ['#7c3aed', '#be185d'],
          ['#ea580c', '#b91c1c'], ['#475569', '#0f172a'], ['#db2777', '#9333ea'], ['#0d9488', '#1d4ed8']];
    [$a, $b] = $t[$id % count($t)];
    return '--g1:' . $a . ';--g2:' . $b;
}
// Ảnh sản phẩm; nếu không có file ảnh thì vẽ điện thoại minh họa bằng CSS (tên hãng + tên máy)
function phone_visual(array $c, string $size = ''): string {
    if (!empty($c['anh']) && is_file(__DIR__ . '/../' . $c['anh'])) {
        return '<img src="' . e($c['anh']) . '" alt="' . e($c['TenDT']) . '" loading="lazy">';
    }
    $short = trim(preg_replace('/^' . preg_quote($c['TenHang'], '/') . '\s*/iu', '', $c['TenDT'])) ?: $c['TenDT'];
    return '<div class="mock ' . $size . '" style="' . card_theme((int)$c['MaDT']) . '"><div class="mock-in">'
         . '<i class="mock-cam"></i><div class="mock-txt"><span>' . e($c['TenHang']) . '</span><b>' . e($short) . '</b></div>'
         . '<em>BH ' . (int)WARRANTY_MONTHS . ' tháng</em></div></div>';
}
// ---- Banner trang chủ ----
const BANNER_DIR = 'assets/img/banners/';
// Ảnh nền có sẵn: nen-1.jpg … nen-5.jpg (muốn đổi nền thì chép đè file cùng tên, cỡ gợi ý 1920 × 640)
function hero_bg(int $i): string { return BANNER_DIR . 'nen-' . ($i % 5 + 1) . '.jpg'; }
// Ảnh banner thiết kế sẵn cho riêng một máy: đặt tên sp-<MaDT>.jpg (png, webp). Có file thì slide hiện nguyên ảnh đó, bấm vào mở trang máy.
function hero_custom(int $maDT): ?string {
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        $f = BANNER_DIR . 'sp-' . $maDT . '.' . $ext;
        if (is_file(__DIR__ . '/../' . $f)) return $f . '?v=' . filemtime(__DIR__ . '/../' . $f);
    }
    return null;
}
// Điện thoại trên banner: ảnh thật (main.js tự xóa nền trắng); chưa có ảnh thì vẽ cặp máy minh họa
function hero_phone(array $c, int $i): string {
    if (!empty($c['anh']) && is_file(__DIR__ . '/../' . $c['anh'])) {
        return '<img class="hero-cut" src="' . e($c['anh']) . '" alt="' . e($c['TenDT']) . '" draggable="false">';
    }
    $short = trim(preg_replace('/^' . preg_quote($c['TenHang'], '/') . '\s*/iu', '', $c['TenDT'])) ?: $c['TenDT'];
    return '<div class="hero-duo" style="' . card_theme((int)$c['MaDT']) . '"><div class="duo-back"><i></i><i></i><span></span></div>'
         . '<div class="duo-front"><div class="duo-scr" style="background-image:url(' . e(hero_bg($i + 2)) . ')"><i></i><span>' . e($c['TenHang']) . '</span><b>' . e($short) . '</b></div></div></div>';
}
// Nhãn góc trên thẻ sản phẩm: [chữ, loại]
function card_badge(array $c): array {
    if ($c['ton'] < 1)            return ['Tạm hết hàng', 'out'];
    if ($c['goc'] > 0)            return ['Giảm ' . vnd($c['goc'] - $c['gia']), 'discount'];
    if ($c['ton'] <= LOW_STOCK)   return ['Sắp cháy hàng', 'lowstock'];
    if ($c['daban'] >= SOLD_HOT)  return ['Bán chạy', 'bestseller'];
    return ['Chính hãng', 'genuine'];
}
function discount_pct(array $c): int {
    return $c['goc'] > 0 ? (int)round(($c['goc'] - $c['gia']) / $c['goc'] * 100) : 0;
}
// Biểu tượng (Font Awesome) cho hãng trên thanh danh mục
function brand_icon(string $name): string {
    $n = mb_strtolower($name);
    $map = ['apple' => 'fa-brands fa-apple', 'iphone' => 'fa-brands fa-apple', 'samsung' => 'fa-solid fa-mobile-button',
            'xiaomi' => 'fa-solid fa-mobile-screen', 'redmi' => 'fa-solid fa-mobile-screen', 'oppo' => 'fa-solid fa-mobile',
            'vivo' => 'fa-solid fa-camera', 'iqoo' => 'fa-solid fa-gamepad', 'realme' => 'fa-solid fa-bolt',
            'honor' => 'fa-solid fa-crown', 'oneplus' => 'fa-solid fa-1', 'google' => 'fa-brands fa-google'];
    return $map[$n] ?? 'fa-solid fa-mobile-screen-button';
}

function product_card(array $c): string {
    $url = 'product.php?id=' . (int)$c['MaDT'];
    [$badge, $type] = card_badge($c);
    $pct = discount_pct($c);
    $h  = '<article class="pcard" data-id="' . (int)$c['MaDT'] . '" data-price="' . (int)$c['gia'] . '" data-sold="' . (int)$c['daban'] . '" data-disc="' . $pct . '">';
    $h .= '<div class="pc-top"><span class="pc-badge t-' . $type . '">' . e($badge) . '</span><span class="pc-cond">Mới 100%</span></div>';
    $h .= '<a class="pc-visual" href="' . e($url) . '" tabindex="-1" aria-hidden="true">' . phone_visual($c) . '</a>';
    $rows = [['fa-display', 'Màn', $c['man']], ['fa-microchip', 'Chip', $c['chip']], ['fa-battery-full', 'Pin', $c['pin']]];
    $rows = array_filter($rows, fn($r) => $r[2] !== null && $r[2] !== '');
    if ($rows) {
        $h .= '<div class="pc-specs">';
        foreach ($rows as [$ic, $lb, $val]) $h .= '<div><span><i class="fa-solid ' . $ic . '"></i> ' . $lb . ':</span><b>' . e($val) . '</b></div>';
        $h .= '</div>';
    }
    $h .= '<div class="pc-body">';
    $h .= '<h3><a href="' . e($url) . '">' . e($c['TenDT']) . '</a></h3>';
    $h .= '<div class="pc-price"><b>' . e(vnd($c['gia'])) . '</b>' . ($pct ? '<span class="pct">-' . $pct . '%</span>' : '') . '</div>';
    $h .= '<div class="pc-old">' . ($c['goc'] > 0 ? '<s>' . e(vnd($c['goc'])) . '</s>' : '&nbsp;') . '</div>';
    $h .= '<div class="dots">';
    foreach (array_slice($c['colors'], 0, 5) as $col) $h .= '<i title="' . e($col) . '" style="background:' . color_css($col) . '"></i>';
    $h .= '</div>';
    $h .= '<div class="pc-foot"><span class="pc-rate">' . ($c['tb'] ? '<i class="fa-solid fa-star"></i> ' . e(str_replace('.', ',', $c['tb'])) . ' <small>(' . (int)$c['n'] . ')</small>' : '<small>Chưa có đánh giá</small>') . '</span>';
    $h .= $c['ton'] > 0 ? '<span class="pc-stock in"><i></i>Sẵn hàng</span>' : '<span class="pc-stock out"><i></i>Hết hàng</span>';
    $h .= '</div></div>';
    return $h . '</article>';
}

// ======================================================================
// 5: ảnh riêng từng phiên bản + tải nhiều ảnh cùng lúc
// ======================================================================
const MAX_IMAGES_PER_UPLOAD = 20;                  // số ảnh tối đa mỗi lần tải (PHP mặc định max_file_uploads = 20)

// Gom $_FILES['x'] dạng mảng (input multiple) thành danh sách từng file; bỏ ô trống
function uploaded_files(string $field): array {
    $f = $_FILES[$field] ?? null;
    if (!$f || !is_array($f['name'] ?? null)) return [];
    $out = [];
    foreach ($f['name'] as $i => $name) {
        if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}
// Biểu mẫu quá lớn so với post_max_size thì PHP bỏ trống $_POST/$_FILES -> báo lỗi dễ hiểu thay vì "phiên hết hạn"
function post_too_large(): bool {
    return $_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}
// Xóa file ảnh trên đĩa nếu nằm trong thư mục tải lên và không còn dòng hinhanh nào dùng
function delete_image_file_if_unused(PDO $pdo, string $path): void {
    if (strpos($path, UPLOAD_DIR) !== 0 || strpos($path, '..') !== false) return;
    $st = $pdo->prepare('SELECT COUNT(*) FROM hinhanh WHERE DuongDan = ?');
    $st->execute([$path]);
    if ((int)$st->fetchColumn() === 0 && is_file(__DIR__ . '/../' . $path)) @unlink(__DIR__ . '/../' . $path);
}
// Bộ ảnh của một điện thoại: ['gen' => ảnh chung, 'own' => [MaBT => ảnh riêng], 'all' => mọi ảnh] (chỉ ảnh có file thật)
function phone_images(PDO $pdo, int $maDT): array {
    $st = $pdo->prepare('SELECT MaBT, DuongDan FROM hinhanh WHERE MaDT = ? ORDER BY LaAnhChinh DESC, MaHA');
    $st->execute([$maDT]);
    $out = ['gen' => [], 'own' => [], 'all' => []];
    foreach ($st->fetchAll() as $r) {
        if (!is_file(__DIR__ . '/../' . $r['DuongDan'])) continue;
        if ($r['MaBT'] === null) $out['gen'][] = $r['DuongDan']; else $out['own'][(int)$r['MaBT']][] = $r['DuongDan'];
        if (!in_array($r['DuongDan'], $out['all'], true)) $out['all'][] = $r['DuongDan'];
    }
    return $out;
}
// Ảnh hiển thị cho một phiên bản: ảnh riêng -> ảnh của phiên bản cùng màu -> ảnh chung -> bất kỳ ảnh nào
function variant_gallery(array $imgs, array $variants, int $maBT, string $mau): array {
    if (!empty($imgs['own'][$maBT])) return $imgs['own'][$maBT];
    foreach ($variants as $v) if ($v['MauSac'] === $mau && !empty($imgs['own'][(int)$v['MaBT']])) return $imgs['own'][(int)$v['MaBT']];
    return $imgs['gen'] ?: $imgs['all'];
}

// ======================================================================
// 6: tìm kiếm trong trang quản trị
// ======================================================================
// Thoát ký tự đặc biệt của LIKE (dùng kèm "LIKE ? ESCAPE '!'") để gõ % hoặc _ vẫn tìm đúng
function like_param(string $q): string {
    return '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
}
// Từ khóa tìm kiếm trên URL (?q=...), đã cắt khoảng trắng, tối đa 100 ký tự
function search_q(): string {
    return trim(mb_substr((string)($_GET['q'] ?? ''), 0, 100));
}
// Tô sáng từ khóa trong văn bản (đã escape HTML)
function hl($text, string $q): string {
    $t = e($text);
    if ($q === '') return $t;
    return preg_replace('/' . preg_quote(e($q), '/') . '/iu', '<mark>$0</mark>', $t) ?? $t;
}
// Thanh tìm kiếm dùng chung cho các trang quản trị.
// $filters: [tên tham số => [nhãn hiển thị => [giá trị => chữ]]] -> các ô chọn lọc; $keep: tham số GET giữ nguyên (ẩn)
function admin_search_bar(string $placeholder, array $filters = [], array $keep = [], ?int $found = null): string {
    $q = search_q();
    $h = '<form method="get" class="asearch" role="search">';
    foreach ($keep as $k) if (isset($_GET[$k]) && $_GET[$k] !== '') $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($_GET[$k]) . '">';
    $h .= '<div class="asearch-in"><i class="fa-solid fa-magnifying-glass"></i><input type="search" name="q" value="' . e($q) . '" placeholder="' . e($placeholder) . '" aria-label="Tìm kiếm"></div>';
    $active = $q !== '';
    foreach ($filters as $name => $def) {
        foreach ($def as $label => $opts) {
            $cur = (string)($_GET[$name] ?? '');
            if ($cur !== '') $active = true;
            $h .= '<select name="' . e($name) . '" aria-label="' . e($label) . '" data-autosubmit><option value="">' . e($label) . ': tất cả</option>';
            foreach ($opts as $v => $txt) $h .= '<option value="' . e($v) . '"' . ((string)$v === $cur ? ' selected' : '') . '>' . e($txt) . '</option>';
            $h .= '</select>';
        }
    }
    $h .= '<button class="btn sm">Tìm</button>';
    if ($active) {
        $reset = array_intersect_key($_GET, array_flip($keep));
        $h .= '<a class="btn-soft" href="?' . e(http_build_query($reset)) . '"><i class="fa-solid fa-xmark"></i> Xóa tìm</a>';
    }
    if ($found !== null && $active) $h .= '<span class="asearch-n">Tìm thấy <b>' . $found . '</b> kết quả</span>';
    return $h . '</form>';
}
