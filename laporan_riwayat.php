<?php
require_once __DIR__ . '/functions.php';

require_login();

$role = current_role();
$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_edit_riwayat'])) {
    verify_csrf();
    if ($role !== 'admin') {
        flash('error', 'Hanya Admin yang dapat mengubah data riwayat status.');
    } else {
        $editRiwayatId = filter_input(INPUT_POST, 'edit_riwayat_id', FILTER_VALIDATE_INT);
        $statusLama = trim($_POST['edit_status_lama'] ?? '');
        $statusBaru = $_POST['edit_status_baru'] ?? '';
        $catatanBaru = trim($_POST['edit_catatan'] ?? '');

        if (!$editRiwayatId || !in_array($statusBaru, daftar_status(), true)) {
            flash('error', 'Data riwayat tidak valid.');
        } elseif ($statusLama !== '' && !in_array($statusLama, daftar_status(), true)) {
            flash('error', 'Status lama tidak valid.');
        } else {
            $pdo->prepare('UPDATE riwayat_status SET status_lama = ?, status_baru = ?, catatan = ? WHERE id = ?')
                ->execute([$statusLama !== '' ? $statusLama : null, $statusBaru, $catatanBaru, $editRiwayatId]);
            flash('success', 'Catatan riwayat status berhasil diperbarui.');
        }
    }
    redirect('laporan_riwayat.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_riwayat_id'])) {
    verify_csrf();
    if ($role !== 'admin') {
        flash('error', 'Hanya Admin yang dapat menghapus data riwayat status.');
    } else {
        $hapusId = filter_input(INPUT_POST, 'hapus_riwayat_id', FILTER_VALIDATE_INT);
        if ($hapusId && $hapusId > 0) {
            $stDel = $pdo->prepare('DELETE FROM riwayat_status WHERE id = ?');
            $stDel->execute([$hapusId]);
            if ($stDel->rowCount() > 0) {
                flash('success', 'Data riwayat status berhasil dihapus.');
            } else {
                flash('error', 'Data riwayat tidak ditemukan.');
            }
        }
    }
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    redirect('laporan_riwayat.php' . ($qs !== '' ? '?' . $qs : ''));
}

$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$statusFilter = $_GET['status'] ?? '';

$validFrom = ($from !== '' && valid_date($from)) ? $from : '';
$validTo = ($to !== '' && valid_date($to)) ? $to : '';

$where = [];
$params = [];

if ($role === 'pegawai') {
    $where[] = 'p.dibuat_oleh = ?';
    $params[] = $userId;
}
if ($validFrom !== '') {
    $where[] = 'DATE(r.created_at) >= ?';
    $params[] = $validFrom;
}
if ($validTo !== '') {
    $where[] = 'DATE(r.created_at) <= ?';
    $params[] = $validTo;
}
if (in_array($statusFilter, daftar_status(), true)) {
    $where[] = 'r.status_baru = ?';
    $params[] = $statusFilter;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT
        r.id,
        r.pengajuan_id,
        r.created_at,
        p.kode,
        p.perangkat_daerah,
        p.nama_pengajuan,
        r.status_lama,
        r.status_baru,
        r.catatan,
        u.nama AS nama_user
     FROM riwayat_status r
     LEFT JOIN pengajuan p ON r.pengajuan_id = p.id
     LEFT JOIN users u ON r.user_id = u.id
     {$whereSql}
     ORDER BY r.created_at DESC, r.id DESC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$queryParams = http_build_query(array_filter([
    'from' => $validFrom,
    'to' => $validTo,
    'status' => $statusFilter,
]));
$printUrl = 'cetak_laporan.php?jenis=riwayat' . ($queryParams !== '' ? '&' . $queryParams : '');

$editRiwayatData = null;
if ($role === 'admin' && isset($_GET['edit_riwayat'])) {
    $erid = filter_input(INPUT_GET, 'edit_riwayat', FILTER_VALIDATE_INT);
    if ($erid) {
        $stEditRw = $pdo->prepare(
            'SELECT r.id, r.status_lama, r.status_baru, r.catatan, p.kode, p.nama_pengajuan
             FROM riwayat_status r
             LEFT JOIN pengajuan p ON r.pengajuan_id = p.id
             WHERE r.id = ? LIMIT 1'
        );
        $stEditRw->execute([$erid]);
        $editRiwayatData = $stEditRw->fetch() ?: null;
    }
}

page_header('Laporan Riwayat Perubahan Status', 'lap_riwayat');
?>

<div class="page-title-bar">
    <div>
        <h1>Laporan Riwayat Perubahan Status</h1>
        <p>Audit trail kronologis setiap perubahan status berkas pengajuan beserta catatan dan petugasnya.</p>
    </div>
    <div class="aksi">
        <a href="<?= e($printUrl) ?>" target="_blank" rel="noopener" class="btn primary">🖨 Cetak / Simpan PDF</a>
    </div>
</div>

<?php if ($role === 'admin' && $editRiwayatData): ?>
    <section class="panel">
        <h3>Edit Riwayat Status: <?= e($editRiwayatData['kode'] ?? '-') ?></h3>
        <p class="muted-text"><?= e($editRiwayatData['nama_pengajuan'] ?? '') ?></p>
        <form method="POST" action="laporan_riwayat.php" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="simpan_edit_riwayat" value="1">
            <input type="hidden" name="edit_riwayat_id" value="<?= (int) $editRiwayatData['id'] ?>">

            <div class="field">
                <label for="edit_status_lama">Status Lama</label>
                <select id="edit_status_lama" name="edit_status_lama">
                    <option value="">- (Awal Pengajuan)</option>
                    <?php foreach (daftar_status() as $st): ?>
                        <option value="<?= e($st) ?>" <?= ($editRiwayatData['status_lama'] ?? '') === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="edit_status_baru">Status Baru</label>
                <select id="edit_status_baru" name="edit_status_baru" required>
                    <?php foreach (daftar_status() as $st): ?>
                        <option value="<?= e($st) ?>" <?= ($editRiwayatData['status_baru'] ?? '') === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field span-2">
                <label for="edit_catatan">Catatan</label>
                <textarea id="edit_catatan" name="edit_catatan" rows="2"><?= e($editRiwayatData['catatan'] ?? '') ?></textarea>
            </div>

            <div class="span-2 aksi">
                <button type="submit" class="btn primary">Simpan Perubahan</button>
                <a href="laporan_riwayat.php" class="btn secondary">Batal</a>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="panel">
    <form method="GET" action="laporan_riwayat.php" class="filter-grid" style="grid-template-columns: 1fr 1fr 1fr auto; margin-bottom:0;">
        <div class="field">
            <label for="from">Dari Tanggal</label>
            <input type="date" id="from" name="from" value="<?= e($validFrom) ?>">
        </div>
        <div class="field">
            <label for="to">Sampai Tanggal</label>
            <input type="date" id="to" name="to" value="<?= e($validTo) ?>">
        </div>
        <div class="field">
            <label for="status">Status Baru</label>
            <select id="status" name="status">
                <option value="">Semua Status</option>
                <?php foreach (daftar_status() as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="aksi">
            <button type="submit" class="btn navy">Tampilkan</button>
            <a href="laporan_riwayat.php" class="btn secondary">Reset</a>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Pratinjau Riwayat Perubahan Status</h2>
            <p class="muted">Menampilkan <?= count($rows) ?> aktivitas perubahan status.</p>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Waktu</th>
                    <th>Kode</th>
                    <th>Perangkat Daerah</th>
                    <th>Nama Pengajuan</th>
                    <th>Status Lama</th>
                    <th>Status Baru</th>
                    <th>Catatan</th>
                    <th>Petugas</th>
                    <?php if ($role === 'admin'): ?>
                        <th class="no-print">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="<?= $role === 'admin' ? 10 : 9 ?>" class="empty-state">Belum ada riwayat perubahan status sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $r): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= e(format_tanggal_id($r['created_at'], true)) ?></td>
                            <td class="code">
                                <?php if (!empty($r['pengajuan_id'])): ?>
                                    <a href="detail_pengajuan.php?id=<?= (int) $r['pengajuan_id'] ?>"><?= e($r['kode'] ?? '-') ?></a>
                                <?php else: ?>
                                    <?= e($r['kode'] ?? '-') ?>
                                <?php endif; ?>
                            </td>
                            <td><?= e($r['perangkat_daerah'] ?? '-') ?></td>
                            <td><?= e($r['nama_pengajuan'] ?? '-') ?></td>
                            <td>
                                <?php if ($r['status_lama']): ?>
                                    <span class="badge <?= e(status_class($r['status_lama'])) ?>"><?= e($r['status_lama']) ?></span>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e(status_class($r['status_baru'])) ?>"><?= e($r['status_baru']) ?></span>
                            </td>
                            <td><?= e($r['catatan'] ?: '-') ?></td>
                            <td><?= e($r['nama_user'] ?? '-') ?></td>
                            <?php if ($role === 'admin'): ?>
                                <td class="no-print">
                                    <div class="aksi">
                                        <a href="laporan_riwayat.php?edit_riwayat=<?= (int) $r['id'] ?>" class="btn tiny warning">✎ Edit</a>
                                        <form method="POST" onsubmit="return confirm('Yakin ingin menghapus catatan riwayat status ini?');" style="margin:0;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="hapus_riwayat_id" value="<?= (int) $r['id'] ?>">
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
