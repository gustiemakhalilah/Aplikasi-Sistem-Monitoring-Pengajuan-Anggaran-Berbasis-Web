<?php
require_once __DIR__ . '/functions.php';

require_login();

$role = current_role();
$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_edit_verifikasi'])) {
    verify_csrf();
    if ($role !== 'admin') {
        flash('error', 'Hanya Admin yang dapat mengubah data hasil verifikasi.');
    } else {
        $editId = filter_input(INPUT_POST, 'edit_id', FILTER_VALIDATE_INT);
        $statusBaru = $_POST['edit_status'] ?? '';
        $catatanBaru = trim($_POST['edit_catatan'] ?? '');

        if (!$editId || !in_array($statusBaru, daftar_status(), true)) {
            flash('error', 'Data verifikasi tidak valid.');
        } elseif ($statusBaru === 'Ditolak' && $catatanBaru === '') {
            flash('error', 'Catatan alasan penolakan wajib diisi jika status Ditolak.');
        } else {
            $stOld = $pdo->prepare('SELECT status FROM pengajuan WHERE id = ? LIMIT 1');
            $stOld->execute([$editId]);
            $oldStatus = $stOld->fetchColumn();

            if ($oldStatus !== false) {
                try {
                    $pdo->beginTransaction();
                    $pdo->prepare('UPDATE pengajuan SET status = ?, catatan = ?, updated_at = NOW() WHERE id = ?')
                        ->execute([$statusBaru, $catatanBaru, $editId]);

                    if ($oldStatus !== $statusBaru) {
                        $pdo->prepare('INSERT INTO riwayat_status (pengajuan_id, status_lama, status_baru, catatan, user_id) VALUES (?, ?, ?, ?, ?)')
                            ->execute([$editId, $oldStatus, $statusBaru, $catatanBaru, $userId]);
                    }
                    $pdo->commit();
                    flash('success', 'Data hasil verifikasi berhasil diperbarui.');
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    flash('error', 'Gagal memperbarui data verifikasi.');
                }
            }
        }
    }
    redirect('laporan_verifikasi.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_id'])) {
    verify_csrf();
    if ($role !== 'admin') {
        flash('error', 'Hanya Admin yang dapat menghapus data verifikasi pengajuan.');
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
    redirect('laporan_verifikasi.php' . ($qs !== '' ? '?' . $qs : ''));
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
} else {
    $where[] = "p.status IN ('Disetujui', 'Ditolak')";
}
if ($opdFilter !== '') {
    $where[] = 'p.perangkat_daerah = ?';
    $params[] = $opdFilter;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT p.id, p.kode, p.tanggal, p.perangkat_daerah, p.nama_pengajuan, p.jumlah, p.status, p.catatan, p.updated_at
     FROM pengajuan p
     {$whereSql}
     ORDER BY p.updated_at DESC, p.id DESC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totalNilai = 0.0;
foreach ($rows as $r) {
    $totalNilai += (float) $r['jumlah'];
}

$opdList = $pdo->query('SELECT DISTINCT perangkat_daerah FROM pengajuan ORDER BY perangkat_daerah ASC')->fetchAll(PDO::FETCH_COLUMN);

$queryParams = http_build_query(array_filter([
    'from' => $validFrom,
    'to' => $validTo,
    'status' => $statusFilter,
    'opd' => $opdFilter,
]));
$printUrl = 'cetak_laporan.php?jenis=verifikasi' . ($queryParams !== '' ? '&' . $queryParams : '');

$editVerifikasiData = null;
if ($role === 'admin' && isset($_GET['edit_id'])) {
    $eid = filter_input(INPUT_GET, 'edit_id', FILTER_VALIDATE_INT);
    if ($eid) {
        $stEdit = $pdo->prepare('SELECT id, kode, perangkat_daerah, nama_pengajuan, status, catatan FROM pengajuan WHERE id = ? LIMIT 1');
        $stEdit->execute([$eid]);
        $editVerifikasiData = $stEdit->fetch() ?: null;
    }
}

page_header('Laporan Hasil Verifikasi', 'lap_verifikasi');
?>

<div class="page-title-bar">
    <div>
        <h1>Laporan Hasil Verifikasi Pengajuan</h1>
        <p>Rekap keputusan verifikasi pengajuan oleh Admin (Disetujui dan Ditolak) beserta catatan verifikasi.</p>
    </div>
    <div class="aksi">
        <a href="<?= e($printUrl) ?>" target="_blank" rel="noopener" class="btn primary">🖨 Cetak / Simpan PDF</a>
    </div>
</div>

<?php if ($role === 'admin' && $editVerifikasiData): ?>
    <section class="panel">
        <h3>Edit Hasil Verifikasi: <?= e($editVerifikasiData['kode']) ?></h3>
        <p class="muted-text"><?= e($editVerifikasiData['perangkat_daerah']) ?> &mdash; <?= e($editVerifikasiData['nama_pengajuan']) ?></p>
        <form method="POST" action="laporan_verifikasi.php" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="simpan_edit_verifikasi" value="1">
            <input type="hidden" name="edit_id" value="<?= (int) $editVerifikasiData['id'] ?>">

            <div class="field">
                <label for="edit_status">Keputusan / Status</label>
                <select id="edit_status" name="edit_status" required>
                    <?php foreach (daftar_status() as $st): ?>
                        <option value="<?= e($st) ?>" <?= $editVerifikasiData['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field span-2">
                <label for="edit_catatan">Catatan Verifikasi</label>
                <textarea id="edit_catatan" name="edit_catatan" rows="3"><?= e($editVerifikasiData['catatan'] ?? '') ?></textarea>
            </div>

            <div class="span-2 aksi">
                <button type="submit" class="btn primary">Simpan Perubahan</button>
                <a href="laporan_verifikasi.php" class="btn secondary">Batal</a>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="panel">
    <form method="GET" action="laporan_verifikasi.php" class="filter-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom:0;">
        <div class="field">
            <label for="status">Keputusan</label>
            <select id="status" name="status">
                <option value="">Disetujui &amp; Ditolak</option>
                <option value="Disetujui" <?= $statusFilter === 'Disetujui' ? 'selected' : '' ?>>Hanya Disetujui</option>
                <option value="Ditolak" <?= $statusFilter === 'Ditolak' ? 'selected' : '' ?>>Hanya Ditolak</option>
                <option value="Diproses" <?= $statusFilter === 'Diproses' ? 'selected' : '' ?>>Sedang Diproses</option>
                <option value="Menunggu" <?= $statusFilter === 'Menunggu' ? 'selected' : '' ?>>Masih Menunggu</option>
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
        <div class="field">
            <label for="from">Dari Tanggal</label>
            <input type="date" id="from" name="from" value="<?= e($validFrom) ?>">
        </div>
        <div class="field">
            <label for="to">Sampai Tanggal</label>
            <input type="date" id="to" name="to" value="<?= e($validTo) ?>">
        </div>
        <div class="aksi" style="grid-column: 1 / -1;">
            <button type="submit" class="btn navy">Tampilkan Data</button>
            <a href="laporan_verifikasi.php" class="btn secondary">Reset</a>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Pratinjau Hasil Verifikasi</h2>
            <p class="muted">Menampilkan <?= count($rows) ?> berkas dengan total nilai <?= e(format_rupiah($totalNilai)) ?>.</p>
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
                    <th>Keputusan</th>
                    <th>Catatan Verifikasi</th>
                    <?php if ($role === 'admin'): ?>
                        <th class="no-print">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="<?= $role === 'admin' ? 9 : 8 ?>" class="empty-state">Belum ada berkas hasil verifikasi sesuai filter.</td>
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
                            <td><?= e($r['catatan'] ?: '-') ?></td>
                            <?php if ($role === 'admin'): ?>
                                <td class="no-print">
                                    <div class="aksi">
                                        <a href="laporan_verifikasi.php?edit_id=<?= (int) $r['id'] ?>" class="btn tiny warning">✎ Edit</a>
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
