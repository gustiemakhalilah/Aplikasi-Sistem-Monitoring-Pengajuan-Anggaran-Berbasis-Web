<?php
require_once __DIR__ . '/functions.php';

require_login();

$where = [];
$params = [];

if (current_role() === 'pegawai') {
    $where[] = 'p.dibuat_oleh = ?';
    $params[] = current_user_id();
}

$q = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? '';
$opd = trim($_GET['opd'] ?? '');
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

if ($q !== '') {
    $where[] = '(p.kode LIKE ? OR p.perangkat_daerah LIKE ? OR p.nama_pengajuan LIKE ?)';
    array_push($params, "%{$q}%", "%{$q}%", "%{$q}%");
}

if (in_array($status, daftar_status(), true)) {
    $where[] = 'p.status = ?';
    $params[] = $status;
}

if ($opd !== '') {
    $where[] = 'p.perangkat_daerah = ?';
    $params[] = $opd;
}

if ($from !== '' && valid_date($from)) {
    $where[] = 'p.tanggal >= ?';
    $params[] = $from;
}

if ($to !== '' && valid_date($to)) {
    $where[] = 'p.tanggal <= ?';
    $params[] = $to;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$sql = "
    SELECT
        p.kode,
        p.perangkat_daerah,
        p.nama_pengajuan,
        p.jumlah,
        p.tanggal,
        p.status,
        p.catatan,
        u.nama AS nama_pembuat
    FROM pengajuan p
    LEFT JOIN users u ON u.id = p.dibuat_oleh
    {$whereSql}
    ORDER BY p.tanggal DESC, p.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

function csv_safe($value): string
{
    $value = (string) ($value ?? '');
    if (preg_match('/^[=+@\-\t\r]/', $value)) {
        return "'" . $value;
    }
    return $value;
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="rekap-pengajuan-anggaran-' . date('Ymd-His') . '.csv"');
header('X-Content-Type-Options: nosniff');

$output = fopen('php://output', 'w');
fwrite($output, "\xEF\xBB\xBF");

fputcsv(
    $output,
    [
        'Kode Pengajuan',
        'Perangkat Daerah',
        'Nama Pengajuan',
        'Jumlah Anggaran',
        'Tanggal',
        'Status',
        'Catatan',
        'Dibuat Oleh',
    ],
    ';'
);

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    fputcsv(
        $output,
        [
            csv_safe($row['kode']),
            csv_safe($row['perangkat_daerah']),
            csv_safe($row['nama_pengajuan']),
            $row['jumlah'],
            $row['tanggal'],
            csv_safe($row['status']),
            csv_safe($row['catatan']),
            csv_safe($row['nama_pembuat']),
        ],
        ';'
    );
}

fclose($output);
exit;
