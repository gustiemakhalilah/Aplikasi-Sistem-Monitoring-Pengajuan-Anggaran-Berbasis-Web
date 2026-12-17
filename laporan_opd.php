<?php
require_once __DIR__ . '/functions.php';

require_login();

$role = current_role();
$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_opd_lama'])) {
    verify_csrf();
    if ($role !== 'admin') {
        flash('error', 'Hanya Admin yang dapat mengubah nama Perangkat Daerah.');
    } else {
        $opdLama = trim($_POST['edit_opd_lama'] ?? '');
        $opdBaru = trim($_POST['edit_opd_baru'] ?? '');
        if ($opdLama === '' || $opdBaru === '') {
            flash('error', 'Nama Perangkat Daerah baru wajib diisi.');
        } else {
            $stUpd = $pdo->prepare('UPDATE pengajuan SET perangkat_daerah = ?, updated_at = NOW() WHERE perangkat_daerah = ?');
            $stUpd->execute([$opdBaru, $opdLama]);
            flash('success', 'Nama Perangkat Daerah berhasil diperbarui menjadi "' . $opdBaru . '".');
        }
    }
    redirect('laporan_opd.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_opd'])) {
    verify_csrf();
    if ($role !== 'admin') {
        flash('error', 'Hanya Admin yang dapat menghapus data rekap OPD.');
    } else {
        $hapusOpd = trim($_POST['hapus_opd'] ?? '');
        if ($hapusOpd !== '') {
            $stFiles = $pdo->prepare('SELECT lampiran FROM pengajuan WHERE perangkat_daerah = ?');
            $stFiles->execute([$hapusOpd]);
            $files = $stFiles->fetchAll(PDO::FETCH_COLUMN);

            $stDel = $pdo->prepare('DELETE FROM pengajuan WHERE perangkat_daerah = ?');
            $stDel->execute([$hapusOpd]);

            foreach ($files as $f) {
                delete_lampiran_file($f);
            }

            if ($stDel->rowCount() > 0) {
                flash('success', 'Seluruh data pengajuan untuk OPD "' . $hapusOpd . '" berhasil dihapus.');
            } else {
                flash('error', 'Data OPD tidak ditemukan.');
            }
        }
    }
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    redirect('laporan_opd.php' . ($qs !== '' ? '?' . $qs : ''));
}

$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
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

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT
        p.perangkat_daerah,
        COUNT(*) AS jml_total,
        COALESCE(SUM(p.jumlah), 0) AS nilai_total,
        SUM(CASE WHEN p.status IN ('Menunggu','Diproses') THEN 1 ELSE 0 END) AS jml_proses,
        SUM(CASE WHEN p.status = 'Disetujui' THEN 1 ELSE 0 END) AS jml_disetujui,
        COALESCE(SUM(CASE WHEN p.status = 'Disetujui' THEN p.jumlah ELSE 0 END), 0) AS nilai_disetujui,
        SUM(CASE WHEN p.status = 'Ditolak' THEN 1 ELSE 0 END) AS jml_ditolak
     FROM pengajuan p
     {$whereSql}
     GROUP BY p.perangkat_daerah
     ORDER BY nilai_total DESC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totalDiajukan = 0.0;
$totalDisetujui = 0.0;
foreach ($rows as $r) {
    $totalDiajukan += (float) $r['nilai_total'];
    $totalDisetujui += (float) $r['nilai_disetujui'];
}

$queryParams = http_build_query(array_filter([
    'from' => $validFrom,
    'to' => $validTo,
]));
$printUrl = 'cetak_laporan.php?jenis=opd' . ($queryParams !== '' ? '&' . $queryParams : '');

$editOpdTarget = ($role === 'admin') ? trim($_GET['edit_opd'] ?? '') : '';

page_header('Laporan Rekapitulasi per OPD', 'lap_opd');
?>

<div class="page-title-bar">
    <div>
        <h1>Laporan Rekapitulasi per Perangkat Daerah (OPD)</h1>
        <p>Ringkasan jumlah usulan, total anggaran diajukan, nilai disetujui, dan persentase persetujuan tiap OPD.</p>
    </div>
    <div class="aksi">
        <a href="<?= e($printUrl) ?>" target="_blank" rel="noopener" class="btn primary">🖨 Cetak / Simpan PDF</a>
    </div>
</div>

<?php if ($role === 'admin' && $editOpdTarget !== ''): ?>
    <section class="panel">
        <h3>Edit Nama Perangkat Daerah (OPD)</h3>
        <p class="muted-text">Perubahan nama OPD akan otomatis diperbarui pada seluruh pengajuan yang menggunakan nama OPD ini.</p>
        <form method="POST" action="laporan_opd.php" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="edit_opd_lama" value="<?= e($editOpdTarget) ?>">
            <div class="field">
                <label>Nama OPD Sebelumnya</label>
                <input type="text" value="<?= e($editOpdTarget) ?>" disabled>
            </div>
            <div class="field">
                <label for="edit_opd_baru">Nama OPD Baru</label>
                <input type="text" id="edit_opd_baru" name="edit_opd_baru" maxlength="150" required value="<?= e($editOpdTarget) ?>">
            </div>
            <div class="span-2 aksi">
                <button type="submit" class="btn primary">Simpan Perubahan</button>
                <a href="laporan_opd.php" class="btn secondary">Batal</a>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="panel">
    <form method="GET" action="laporan_opd.php" class="filter-grid" style="grid-template-columns: 1fr 1fr auto; margin-bottom:0;">
        <div class="field">
            <label for="from">Dari Tanggal</label>
            <input type="date" id="from" name="from" value="<?= e($validFrom) ?>">
        </div>
        <div class="field">
            <label for="to">Sampai Tanggal</label>
            <input type="date" id="to" name="to" value="<?= e($validTo) ?>">
        </div>
        <div class="aksi">
            <button type="submit" class="btn navy">Tampilkan Data</button>
            <a href="laporan_opd.php" class="btn secondary">Reset</a>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Pratinjau Rekapitulasi OPD</h2>
            <p class="muted">
                <?= count($rows) ?> Perangkat Daerah &mdash; Total Diajukan: <strong><?= e(format_rupiah($totalDiajukan)) ?></strong> |
                Total Disetujui: <strong><?= e(format_rupiah($totalDisetujui)) ?></strong>
            </p>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Perangkat Daerah (OPD)</th>
                    <th>Jumlah Pengajuan</th>
                    <th>Total Diajukan</th>
                    <th>Menunggu / Diproses</th>
                    <th>Disetujui</th>
                    <th>Total Disetujui</th>
                    <th>Ditolak</th>
                    <th>% Disetujui</th>
                    <?php if ($role === 'admin'): ?>
                        <th class="no-print">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="<?= $role === 'admin' ? 10 : 9 ?>" class="empty-state">Tidak ada data rekapitulasi OPD pada periode ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $r):
                        $jml = (int) $r['jml_total'];
                        $dis = (int) $r['jml_disetujui'];
                        $persen = $jml > 0 ? round(($dis / $jml) * 100, 1) : 0;
                    ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= e($r['perangkat_daerah']) ?></strong></td>
                            <td><?= $jml ?></td>
                            <td class="amount"><?= e(format_rupiah($r['nilai_total'])) ?></td>
                            <td><?= (int) $r['jml_proses'] ?></td>
                            <td><?= $dis ?></td>
                            <td class="amount"><?= e(format_rupiah($r['nilai_disetujui'])) ?></td>
                            <td><?= (int) $r['jml_ditolak'] ?></td>
                            <td><strong><?= $persen ?>%</strong></td>
                            <?php if ($role === 'admin'): ?>
                                <td class="no-print">
                                    <div class="aksi">
                                        <a href="laporan_opd.php?edit_opd=<?= urlencode($r['perangkat_daerah']) ?>" class="btn tiny warning">✎ Edit</a>
                                        <form method="POST" onsubmit="return confirm('Yakin ingin menghapus seluruh pengajuan milik OPD ini?');" style="margin:0;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="hapus_opd" value="<?= e($r['perangkat_daerah']) ?>">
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
