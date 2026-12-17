<?php
require_once __DIR__ . '/functions.php';

require_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    exit('ID pengajuan tidak valid.');
}

$stmt = $pdo->prepare('SELECT id, lampiran, dibuat_oleh FROM pengajuan WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$row = $stmt->fetch();

if (!$row || empty($row['lampiran'])) {
    http_response_code(404);
    exit('Lampiran tidak ditemukan.');
}

if (current_role() === 'pegawai' && (int) $row['dibuat_oleh'] !== current_user_id()) {
    http_response_code(403);
    exit('Anda tidak memiliki izin mengakses lampiran ini.');
}

$filename = basename($row['lampiran']);
$path = __DIR__ . '/uploads/' . $filename;

if (!is_file($path)) {
    http_response_code(404);
    exit('Berkas lampiran tidak ditemukan di server.');
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = $finfo ? finfo_file($finfo, $path) : 'application/octet-stream';
if ($finfo) {
    finfo_close($finfo);
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
