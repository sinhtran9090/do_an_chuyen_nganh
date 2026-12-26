<?php
// Gợi ý tìm kiếm trực tiếp (ô tìm kiếm trên header). Trả về JSON, tối đa 8 sản phẩm.
require __DIR__ . '/config/db.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$q = trim(mb_substr($_GET['q'] ?? '', 0, 60));
if (mb_strlen($q) < 1) { echo json_encode(['total' => 0, 'items' => []]); exit; }

$like = '%' . $q . '%';
$cnt = $pdo->prepare('SELECT COUNT(*) FROM dienthoai d JOIN hang h ON h.MaHang = d.MaHang
                      WHERE d.TrangThai = 1 AND (d.TenDT LIKE ? OR h.TenHang LIKE ?)');
$cnt->execute([$like, $like]);
$st = $pdo->prepare('SELECT d.MaDT FROM dienthoai d JOIN hang h ON h.MaHang = d.MaHang
                     WHERE d.TrangThai = 1 AND (d.TenDT LIKE ? OR h.TenHang LIKE ?)
                     ORDER BY (d.TenDT LIKE ?) DESC, d.MaDT DESC LIMIT 8');
$st->execute([$like, $like, $q . '%']);

$items = array_map(fn($c) => [
    'id'   => $c['MaDT'],
    'name' => $c['TenDT'],
    'sub'  => implode(' • ', array_filter([$c['chip'], $c['pin']])) ?: $c['TenHang'],
    'price'=> vnd($c['gia']),
    'old'  => $c['goc'] > 0 ? vnd($c['goc']) : '',
    'img'  => (!empty($c['anh']) && is_file(__DIR__ . '/' . $c['anh'])) ? $c['anh'] : '',
    'out'  => $c['ton'] < 1,
], card_data($pdo, $st->fetchAll(PDO::FETCH_COLUMN)));

echo json_encode(['total' => (int)$cnt->fetchColumn(), 'items' => $items], JSON_UNESCAPED_UNICODE);
