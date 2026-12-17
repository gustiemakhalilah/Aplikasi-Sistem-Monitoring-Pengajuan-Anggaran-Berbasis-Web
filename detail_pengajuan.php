<?php
require_once __DIR__ . '/functions.php';

require_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    redirect('data_pengajuan.php');
}

$stmt = $pdo->prepare(
    'SELECT p.*, u.nama AS nama_pembuat
     FROM pengajuan p
     LEFT JOIN users u ON p.dibuat_oleh = u.id
     WHERE p.id = ?
     LIMIT 1'
);
$stmt->execute([$id]);
$pengajuan = $stmt->fetch();

if (!$pengajuan) {
    flash('error', 'Data pengajuan tidak ditemukan.');
    redirect('data_pengajuan.php');
}

$role = current_role();
$userId = current_user_id();

if ($role === 'pegawai' && (int) $pengajuan['dibuat_oleh'] !== $userId) {
    flash('error', 'Anda tidak memiliki izin melihat detail pengajuan ini.');
    redirect('data_pengajuan.php');
}

$stmtRiwayat = $pdo->prepare(
    'SELECT r.*, u.nama AS nama_user
     FROM riwayat_status r
     LEFT JOIN users u ON r.user_id = u.id
     WHERE r.pengajuan_id = ?
     ORDER BY r.created_at DESC, r.id DESC'
);
$stmtRiwayat->execute([$id]);
$riwayatList = $stmtRiwayat->fetchAll();

$bolehEdit = ($role === 'admin');

page_header('Detail Pengajuan ' . $pengajuan['kode'], 'pengajuan');
?>

<div class="page-title-bar">
    <div>
        <h1>Detail Pengajuan: <?= e($pengajuan['kode']) ?></h1>
        <p>Informasi lengkap pengajuan anggaran serta kronologi perubahan status.</p>
    </div>
    <div class="aksi">
        <a href="data_pengajuan.php" class="btn secondary">← Kembali</a>
        <a href="cetak_laporan.php?jenis=detail&amp;id=<?= (int) $pengajuan['id'] ?>" target="_blank" rel="noopener" class="btn navy">🖨 Cetak Lembar</a>
        <?php if ($bolehEdit): ?>
            <a href="edit_pengajuan.php?id=<?= (int) $pengajuan['id'] ?>" class="btn warning">Edit / Revisi</a>
        <?php endif; ?>
        <?php if ($role === 'admin'): ?>
            <a href="status.php?id=<?= (int) $pengajuan['id'] ?>" class="btn primary">Ubah Status</a>
        <?php endif; ?>
    </div>
</div>

<section class="panel">
    <h3>Informasi Pengajuan</h3>
    <div class="detail-grid" style="margin-top: 14px;">
        <div class="detail-item">
            <label>Kode Pengajuan</label>
            <div class="code"><?= e($pengajuan['kode']) ?></div>
        </div>
        <div class="detail-item">
            <label>Status Terkini</label>
            <div>
                <span class="status <?= e(status_class($pengajuan['status'])) ?>">
                    <?= e($pengajuan['status']) ?>
                </span>
            </div>
        </div>
        <div class="detail-item">
            <label>Perangkat Daerah</label>
            <div><?= e($pengajuan['perangkat_daerah']) ?></div>
        </div>
        <div class="detail-item">
            <label>Nama Pengajuan</label>
            <div><?= e($pengajuan['nama_pengajuan']) ?></div>
        </div>
        <div class="detail-item">
            <label>Jumlah Anggaran</label>
            <div class="amount"><?= e(format_rupiah($pengajuan['jumlah'])) ?></div>
        </div>
        <div class="detail-item">
            <label>Tanggal Pengajuan</label>
            <div><?= e(format_tanggal_id($pengajuan['tanggal'])) ?></div>
        </div>
        <div class="detail-item">
            <label>Dibuat Oleh</label>
            <div><?= e($pengajuan['nama_pembuat'] ?? '-') ?></div>
        </div>
        <div class="detail-item">
            <label>Lampiran Dokumen</label>
            <div>
                <?php if (!empty($pengajuan['lampiran'])): ?>
                    <a class="btn tiny secondary" href="lampiran.php?id=<?= (int) $pengajuan['id'] ?>" target="_blank" rel="noopener">
                        Buka / Unduh Lampiran
                    </a>
                <?php else: ?>
                    <span class="muted">Tidak ada lampiran</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="detail-item" style="grid-column: 1 / -1;">
            <label>Catatan Terakhir</label>
            <div style="font-weight: 400;"><?= nl2br(e($pengajuan['catatan'] ?: '-')) ?></div>
        </div>
    </div>
</section>

<section class="panel">
    <h3>Riwayat Perubahan Status</h3>
    <div class="table-wrap" style="margin-top: 12px;">
        <table>
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Status Lama</th>
                    <th>Status Baru</th>
                    <th>Catatan</th>
                    <th>Oleh</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($riwayatList)): ?>
                    <tr>
                        <td colspan="5" class="empty-state">Belum ada catatan riwayat status.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($riwayatList as $rw): ?>
                        <tr>
                            <td><?= e(format_tanggal_id($rw['created_at'], true)) ?></td>
                            <td>
                                <?php if ($rw['status_lama']): ?>
                                    <span class="status <?= e(status_class($rw['status_lama'])) ?>">
                                        <?= e($rw['status_lama']) ?>
                                    </span>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status <?= e(status_class($rw['status_baru'])) ?>">
                                    <?= e($rw['status_baru']) ?>
                                </span>
                            </td>
                            <td><?= e($rw['catatan'] ?: '-') ?></td>
                            <td><?= e($rw['nama_user'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php page_footer(); ?>
