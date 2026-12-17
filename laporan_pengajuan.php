<?php
require_once __DIR__ . '/functions.php';

require_login();

$role = current_role();
$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_id'])) {
    verify_csrf();
    if ($role !== 'admin') {
        flash('error', 'Hanya Admin yang dapat menghapus data pengajuan.');
    } else {
        $hapusId = filter_input(INPUT_POST, 'hapus_id', FILTER_VALIDATE_INT);
        if ($hapusId && $hapusId > 0) {
            $stCek = $pdo->prepare('SELECT id, lampiran FROM pengajuan WHERE id = ? LIMIT 1');
            $stCek->execute([$hapusId]);
            $target = $stCek->fetch();
            if ($target) {
                $pdo->prepare('DELETE FROM pengajuan WHERE id = ?')->execute([$hapusId]);
                delete_lampiran_file($target['lampiran'] ?? null);
                flash('success', 'Data pengajuan berhasil dihapus.');
            } else {
                flash('error', 'Data pengajuan tidak ditemukan.');
            }
        }
    }
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    redirect('laporan_pengajuan.php' . ($qs !== '' ? '?' . $qs : ''));
}

$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$opdFilter = trim($_GET['opd'] ?? '');

$validFrom = ($from !== '' && valid_date($from)) ? $from : '';
$validTo = ($to !== '' && valid_date($to)) ? $to : '';

$where = [];
$params = [];

if ($role === 'pegawai') {
    $where[] = 'p.dibuat_oleh = ?';
    $params[] = $userId;
}
if ($validFrom !== '') {
    $where[] = 'p.tanggal >= ?';
    $params[] = $validFrom;
}
if ($validTo !== '') {
    $where[] = 'p.tanggal <= ?';
    $params[] = $validTo;
}
if (in_array($statusFilter, daftar_status(), true)) {
    $where[] = 'p.status = ?';
    $params[] = $statusFilter;
}
if ($opdFilter !== '') {
    $where[] = 'p.perangkat_daerah = ?';
    $params[] = $opdFilter;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT p.id, p.kode, p.tanggal, p.perangkat_daerah, p.nama_pengajuan, p.jumlah, p.status, u.nama AS nama_pembuat
     FROM pengajuan p
     LEFT JOIN users u ON p.dibuat_oleh = u.id
     {$whereSql}
     ORDER BY p.tanggal DESC, p.id DESC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$grandTotal = 0.0;
foreach ($rows as $r) {
    $grandTotal += (float) $r['jumlah'];
}

$opdList = $pdo->query('SELECT DISTINCT perangkat_daerah FROM pengajuan ORDER BY perangkat_daerah ASC')->fetchAll(PDO::FETCH_COLUMN);

$queryParams = http_build_query(array_filter([
    'from' => $validFrom,
    'to' => $validTo,
    'status' => $statusFilter,
    'opd' => $opdFilter,
]));

$printUrl = 'cetak_laporan.php?jenis=pengajuan' . ($queryParams !== '' ? '&' . $queryParams : '');
$exportUrl = 'export.php' . ($queryParams !== '' ? '?' . $queryParams : '');

page_header('Laporan Pengajuan Anggaran', 'lap_pengajuan');
?>

<div class="page-title-bar">
    <div>
        <h1>Laporan Pengajuan Anggaran</h1>
        <p>Rincian daftar pengajuan anggaran berdasarkan periode tanggal, status, dan Perangkat Daerah.</p>
    </div>
    <div class="aksi">
        <a href="<?= e($exportUrl) ?>" class="btn success">⬇ Export CSV</a>
        <a href="<?= e($printUrl) ?>" target="_blank" rel="noopener" class="btn primary">🖨 Cetak / Simpan PDF</a>
    </div>
</div>

<section class="panel">
    <form method="GET" action="laporan_pengajuan.php" class="filter-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom:0;">
        <div class="field">
            <label for="from">Dari Tanggal</label>
            <input type="date" id="from" name="from" value="<?= e($validFrom) ?>">
        </div>
        <div class="field">
            <label for="to">Sampai Tanggal</label>
            <input type="date" id="to" name="to" value="<?= e($validTo) ?>">
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">Semua Status</option>
                <?php foreach (daftar_status() as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="opd">Perangkat Daerah</label>
            <select id="opd" name="opd">
                <option value="">Semua OPD</option>
                <?php foreach ($opdList as $opd): ?>
                    <option value="<?= e($opd) ?>" <?= $opdFilter === $opd ? 'selected' : '' ?>><?= e($opd) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="aksi" style="grid-column: 1 / -1;">
            <button type="submit" class="btn navy">Tampilkan Data</button>
            <a href="laporan_pengajuan.php" class="btn secondary">Reset</a>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Pratinjau Daftar Pengajuan</h2>
            <p class="muted">Total <?= count($rows) ?> pengajuan dengan akumulasi <?= e(format_rupiah($grandTotal)) ?>.</p>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Kode</th>
                    <th>Tanggal</th>
                    <th>Perangkat Daerah</th>
                    <th>Nama Pengajuan</th>
                    <th>Jumlah Anggaran</th>
                    <th>Status</th>
                    <th>Pengusul</th>
                    <?php if ($role === 'admin'): ?>
                        <th class="no-print">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="<?= $role === 'admin' ? 9 : 8 ?>" class="empty-state">Tidak ada data pengajuan yang sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $r): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td class="code">
                                <a href="detail_pengajuan.php?id=<?= (int) $r['id'] ?>"><?= e($r['kode']) ?></a>
                            </td>
                            <td><?= e(format_tanggal_id($r['tanggal'])) ?></td>
                            <td><?= e($r['perangkat_daerah']) ?></td>
                            <td><?= e($r['nama_pengajuan']) ?></td>
                            <td class="amount"><?= e(format_rupiah($r['jumlah'])) ?></td>
                            <td>
                                <span class="badge <?= e(status_class($r['status'])) ?>"><?= e($r['status']) ?></span>
                            </td>
                            <td><?= e($r['nama_pembuat'] ?? '-') ?></td>
                            <?php if ($role === 'admin'): ?>
                                <td class="no-print">
                                    <div class="aksi">
                                        <a href="edit_pengajuan.php?id=<?= (int) $r['id'] ?>" class="btn tiny warning">✎ Edit</a>
                                        <form method="POST" onsubmit="return confirm('Yakin ingin menghapus pengajuan <?= e($r['kode']) ?>?');" style="margin:0;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="hapus_id" value="<?= (int) $r['id'] ?>">
                                            <button type="submit" class="btn tiny danger">🗑 Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php page_footer(); ?>
