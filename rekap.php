<?php
require_once __DIR__ . '/functions.php';

require_login();

$role = current_role();
$userId = current_user_id();

$q = trim($_GET['q'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$opdFilter = trim($_GET['opd'] ?? '');
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

$where = [];
$params = [];

if ($role === 'pegawai') {
    $where[] = 'p.dibuat_oleh = ?';
    $params[] = $userId;
}

if ($q !== '') {
    $where[] = '(p.kode LIKE ? OR p.perangkat_daerah LIKE ? OR p.nama_pengajuan LIKE ?)';
    array_push($params, "%{$q}%", "%{$q}%", "%{$q}%");
}

if (in_array($statusFilter, daftar_status(), true)) {
    $where[] = 'p.status = ?';
    $params[] = $statusFilter;
}

if ($opdFilter !== '') {
    $where[] = 'p.perangkat_daerah = ?';
    $params[] = $opdFilter;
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

// Ringkasan per status (jumlah & nominal)
$stmtSummary = $pdo->prepare(
    "SELECT p.status, COUNT(*) AS jumlah_item, COALESCE(SUM(p.jumlah), 0) AS total_nilai
     FROM pengajuan p
     {$whereSql}
     GROUP BY p.status"
);
$stmtSummary->execute($params);

$rekapStatus = [];
foreach (daftar_status() as $st) {
    $rekapStatus[$st] = ['count' => 0, 'nilai' => 0.0];
}

$total = 0;
$totalAnggaran = 0.0;
foreach ($stmtSummary->fetchAll() as $row) {
    $cnt = (int) $row['jumlah_item'];
    $val = (float) $row['total_nilai'];
    $rekapStatus[$row['status']] = ['count' => $cnt, 'nilai' => $val];
    $total += $cnt;
    $totalAnggaran += $val;
}

// Rekap per Perangkat Daerah (OPD)
$stmtOpd = $pdo->prepare(
    "SELECT
        p.perangkat_daerah,
        COUNT(*) AS jumlah_pengajuan,
        COALESCE(SUM(p.jumlah), 0) AS total_anggaran,
        SUM(CASE WHEN p.status = 'Disetujui' THEN 1 ELSE 0 END) AS jml_disetujui,
        COALESCE(SUM(CASE WHEN p.status = 'Disetujui' THEN p.jumlah ELSE 0 END), 0) AS nilai_disetujui
     FROM pengajuan p
     {$whereSql}
     GROUP BY p.perangkat_daerah
     ORDER BY total_anggaran DESC"
);
$stmtOpd->execute($params);
$rekapOpd = $stmtOpd->fetchAll();

// Rincian pengajuan
$stmtDetail = $pdo->prepare(
    "SELECT
        p.id,
        p.kode,
        p.perangkat_daerah,
        p.nama_pengajuan,
        p.jumlah,
        p.tanggal,
        p.status,
        u.nama AS nama_pembuat
     FROM pengajuan p
     LEFT JOIN users u ON p.dibuat_oleh = u.id
     {$whereSql}
     ORDER BY p.tanggal DESC, p.id DESC"
);
$stmtDetail->execute($params);
$dataRekap = $stmtDetail->fetchAll();

$opdDb = $pdo->query('SELECT DISTINCT perangkat_daerah FROM pengajuan ORDER BY perangkat_daerah ASC')->fetchAll(PDO::FETCH_COLUMN);
$exportQuery = http_build_query(array_filter([
    'q' => $q,
    'status' => $statusFilter,
    'opd' => $opdFilter,
    'from' => $from,
    'to' => $to,
]));

page_header('Rekapitulasi Anggaran', 'rekap', $q);
?>

<div class="print-only">
    <h2 style="margin:0;">PEMERINTAH PROVINSI KALIMANTAN SELATAN</h2>
    <h3 style="margin:4px 0;">BADAN PENGELOLAAN KEUANGAN DAN ASET DAERAH (BPKAD)</h3>
    <p style="margin:4px 0 0; font-size:12px;">
        Laporan Rekapitulasi Monitoring Pengajuan Anggaran &mdash; Dicetak pada <?= e(tanggal_hari_ini_id()) ?>
    </p>
</div>

<div class="page-title-bar no-print">
    <div>
        <h1>Rekapitulasi Pengajuan Anggaran</h1>
        <p>Ringkasan nilai anggaran berdasarkan status, perangkat daerah, dan periode tanggal.</p>
    </div>
    <div class="aksi">
        <a class="btn success" href="export.php<?= $exportQuery !== '' ? '?' . e($exportQuery) : '' ?>">
            ⬇ Export CSV (Excel)
        </a>
        <button type="button" class="btn navy" onclick="window.print()">
            🖨 Cetak Laporan
        </button>
    </div>
</div>

<section class="panel no-print">
    <form method="GET" action="rekap.php" class="filter-grid" style="margin-bottom:0;">
        <div class="field">
            <label for="rekap_q">Kata Kunci</label>
            <input type="text" id="rekap_q" name="q" value="<?= e($q) ?>" placeholder="Kode / Nama / OPD">
        </div>

        <div class="field">
            <label for="rekap_status">Status</label>
            <select id="rekap_status" name="status">
                <option value="">Semua Status</option>
                <?php foreach (daftar_status() as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="rekap_opd">Perangkat Daerah</label>
            <select id="rekap_opd" name="opd">
                <option value="">Semua OPD</option>
                <?php foreach ($opdDb as $opd): ?>
                    <option value="<?= e($opd) ?>" <?= $opdFilter === $opd ? 'selected' : '' ?>><?= e($opd) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="rekap_from">Dari Tanggal</label>
            <input type="date" id="rekap_from" name="from" value="<?= e($from) ?>">
        </div>

        <div class="field">
            <label for="rekap_to">Sampai Tanggal</label>
            <input type="date" id="rekap_to" name="to" value="<?= e($to) ?>">
        </div>

        <div class="aksi" style="grid-column: 1 / -1;">
            <button type="submit" class="btn primary">Tampilkan Rekap</button>
            <a href="rekap.php" class="btn secondary">Reset Filter</a>
        </div>
    </form>
</section>

<section class="cards cards-4">
    <div class="card">
        <div class="stat-icon icon-blue">▤</div>
        <div class="label">Total Pengajuan (<?= number_format($total, 0, ',', '.') ?>)</div>
        <div class="number"><?= e(format_rupiah($totalAnggaran)) ?></div>
        <div class="note">Akumulasi sesuai filter</div>
    </div>

    <div class="card">
        <div class="stat-icon icon-green">✓</div>
        <div class="label">Disetujui (<?= number_format($rekapStatus['Disetujui']['count'], 0, ',', '.') ?>)</div>
        <div class="number"><?= e(format_rupiah($rekapStatus['Disetujui']['nilai'])) ?></div>
        <div class="note">Total anggaran disetujui</div>
    </div>

    <div class="card">
        <div class="stat-icon icon-yellow">◷</div>
        <div class="label">Menunggu &amp; Diproses (<?= number_format($rekapStatus['Menunggu']['count'] + $rekapStatus['Diproses']['count'], 0, ',', '.') ?>)</div>
        <div class="number"><?= e(format_rupiah($rekapStatus['Menunggu']['nilai'] + $rekapStatus['Diproses']['nilai'])) ?></div>
        <div class="note">Menunggu: <?= $rekapStatus['Menunggu']['count'] ?> | Diproses: <?= $rekapStatus['Diproses']['count'] ?></div>
    </div>

    <div class="card">
        <div class="stat-icon icon-red">✕</div>
        <div class="label">Ditolak (<?= number_format($rekapStatus['Ditolak']['count'], 0, ',', '.') ?>)</div>
        <div class="number"><?= e(format_rupiah($rekapStatus['Ditolak']['nilai'])) ?></div>
        <div class="note">Total anggaran ditolak</div>
    </div>
</section>

<section class="panel">
    <h2>Rekapitulasi per Perangkat Daerah (OPD)</h2>
    <p class="muted">Distribusi jumlah pengajuan dan realisasi persetujuan per instansi pengusul.</p>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Perangkat Daerah</th>
                    <th>Jumlah Pengajuan</th>
                    <th>Total Nilai Diajukan</th>
                    <th>Disetujui</th>
                    <th>Total Nilai Disetujui</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rekapOpd)): ?>
                    <tr>
                        <td colspan="6" class="empty-state">Belum ada data rekap perangkat daerah.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rekapOpd as $idx => $opdRow): ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td><strong><?= e($opdRow['perangkat_daerah']) ?></strong></td>
                            <td><?= number_format((int) $opdRow['jumlah_pengajuan'], 0, ',', '.') ?> pengajuan</td>
                            <td class="amount"><?= e(format_rupiah($opdRow['total_anggaran'])) ?></td>
                            <td><?= number_format((int) $opdRow['jml_disetujui'], 0, ',', '.') ?> pengajuan</td>
                            <td class="amount"><?= e(format_rupiah($opdRow['nilai_disetujui'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel">
    <h2>Rincian Pengajuan Anggaran</h2>
    <div class="table-wrap" style="margin-top:12px;">
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Kode</th>
                    <th>Perangkat Daerah</th>
                    <th>Nama Pengajuan</th>
                    <th>Jumlah Anggaran</th>
                    <th>Tanggal</th>
                    <th>Status</th>
                    <th>Dibuat Oleh</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($dataRekap) > 0): ?>
                    <?php foreach ($dataRekap as $index => $row): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td class="code">
                                <a href="detail_pengajuan.php?id=<?= (int) $row['id'] ?>"><?= e($row['kode']) ?></a>
                            </td>
                            <td><?= e($row['perangkat_daerah']) ?></td>
                            <td><?= e($row['nama_pengajuan']) ?></td>
                            <td class="amount"><?= e(format_rupiah($row['jumlah'])) ?></td>
                            <td><?= e(format_tanggal_id($row['tanggal'])) ?></td>
                            <td>
                                <span class="badge <?= e(status_class($row['status'])) ?>">
                                    <?= e($row['status']) ?>
                                </span>
                            </td>
                            <td><?= e($row['nama_pembuat'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="empty-state">
                            Belum ada data pengajuan untuk direkap.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php page_footer(); ?>
