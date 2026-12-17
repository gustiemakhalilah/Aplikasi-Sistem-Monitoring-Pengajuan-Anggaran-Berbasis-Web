<?php
require_once __DIR__ . '/functions.php';

require_login();

$role = current_role();
$userId = current_user_id();

$q = trim($_GET['q'] ?? '');
$statusFilter = $_GET['status'] ?? '';

$where = [];
$params = [];

if ($role === 'pegawai') {
    $where[] = 'p.dibuat_oleh = ?';
    $params[] = $userId;
}

if ($q !== '') {
    $where[] = '(p.kode LIKE ? OR p.nama_pengajuan LIKE ? OR p.perangkat_daerah LIKE ? OR r.catatan LIKE ?)';
    array_push($params, "%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%");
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
        r.status_lama,
        r.status_baru,
        r.catatan,
        r.created_at,
        p.kode,
        p.nama_pengajuan,
        p.perangkat_daerah,
        u.nama AS nama_user
    FROM riwayat_status r
    LEFT JOIN pengajuan p ON r.pengajuan_id = p.id
    LEFT JOIN users u ON r.user_id = u.id
    {$whereSql}
    ORDER BY r.created_at DESC, r.id DESC"
);
$stmt->execute($params);
$daftarRiwayat = $stmt->fetchAll();

page_header('Riwayat Status Pengajuan', 'riwayat', $q);
?>

<div class="page-title-bar">
    <div>
        <h1>Riwayat Status Pengajuan</h1>
        <p>Jejak audit perubahan status setiap pengajuan anggaran.</p>
    </div>
</div>

<section class="panel">
    <form method="GET" action="riwayat.php" class="filter-grid no-print" style="grid-template-columns: 2fr 1fr auto;">
        <div class="field">
            <label for="riwayat_q">Cari Kode / Nama / Catatan</label>
            <input type="text" id="riwayat_q" name="q" value="<?= e($q) ?>" placeholder="Cari kode, nama pengajuan, OPD, atau catatan...">
        </div>

        <div class="field">
            <label for="riwayat_status">Status Baru</label>
            <select id="riwayat_status" name="status">
                <option value="">Semua Status</option>
                <?php foreach (daftar_status() as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="aksi">
            <button type="submit" class="btn navy">Filter</button>
            <a href="riwayat.php" class="btn secondary">Reset</a>
        </div>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Kode</th>
                    <th>Nama Pengajuan</th>
                    <th>Perangkat Daerah</th>
                    <th>Status Lama</th>
                    <th>Status Baru</th>
                    <th>Catatan</th>
                    <th>Diubah Oleh</th>
                    <th>Waktu Perubahan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($daftarRiwayat) > 0): ?>
                    <?php foreach ($daftarRiwayat as $index => $row): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td class="code">
                                <?php if (!empty($row['pengajuan_id'])): ?>
                                    <a href="detail_pengajuan.php?id=<?= (int) $row['pengajuan_id'] ?>"><?= e($row['kode'] ?? '-') ?></a>
                                <?php else: ?>
                                    <?= e($row['kode'] ?? '-') ?>
                                <?php endif; ?>
                            </td>
                            <td><?= e($row['nama_pengajuan'] ?? '-') ?></td>
                            <td><?= e($row['perangkat_daerah'] ?? '-') ?></td>
                            <td>
                                <?php if ($row['status_lama']): ?>
                                    <span class="badge <?= e(status_class($row['status_lama'])) ?>">
                                        <?= e($row['status_lama']) ?>
                                    </span>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e(status_class($row['status_baru'])) ?>">
                                    <?= e($row['status_baru']) ?>
                                </span>
                            </td>
                            <td><?= e($row['catatan'] ?: '-') ?></td>
                            <td><?= e($row['nama_user'] ?? '-') ?></td>
                            <td><?= e(format_tanggal_id($row['created_at'], true)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" class="empty-state">
                            Belum ada riwayat perubahan status pengajuan.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php page_footer(); ?>
