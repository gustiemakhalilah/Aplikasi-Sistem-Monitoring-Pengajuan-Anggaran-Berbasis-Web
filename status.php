<?php
require_once __DIR__ . '/functions.php';

require_role(['admin']);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    redirect('data_pengajuan.php');
}

$stmt = $pdo->prepare('SELECT * FROM pengajuan WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$pengajuan = $stmt->fetch();

if (!$pengajuan) {
    flash('error', 'Data pengajuan tidak ditemukan.');
    redirect('data_pengajuan.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $statusBaru = $_POST['status'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');

    if (!in_array($statusBaru, daftar_status(), true)) {
        $error = 'Status yang dipilih tidak valid.';
    } elseif ($statusBaru === $pengajuan['status']) {
        $error = 'Status baru sama dengan status saat ini.';
    } elseif ($statusBaru === 'Ditolak' && $catatan === '') {
        $error = 'Harap sertakan catatan/alasan penolakan.';
    } else {
        try {
            $pdo->beginTransaction();

            $update = $pdo->prepare(
                'UPDATE pengajuan SET status = ?, catatan = ?, updated_at = NOW() WHERE id = ?'
            );
            $update->execute([$statusBaru, $catatan, $id]);

            $riwayat = $pdo->prepare(
                'INSERT INTO riwayat_status (pengajuan_id, status_lama, status_baru, catatan, user_id)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $riwayat->execute([
                $id,
                $pengajuan['status'],
                $statusBaru,
                $catatan,
                current_user_id(),
            ]);

            $pdo->commit();

            flash('success', 'Status pengajuan berhasil diperbarui menjadi ' . $statusBaru . '.');
            redirect('detail_pengajuan.php?id=' . $id);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Status gagal diperbarui.';
        }
    }
}

page_header('Ubah Status Pengajuan', 'pengajuan');
?>

<div class="page-title-bar">
    <div>
        <h1>Ubah Status Pengajuan</h1>
        <p>Verifikasi pengajuan dan catat perubahan ke dalam riwayat status.</p>
    </div>
    <a href="detail_pengajuan.php?id=<?= (int) $pengajuan['id'] ?>" class="btn secondary">← Kembali</a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert error"><?= e($error) ?></div>
<?php endif; ?>

<section class="panel">
    <div class="detail-grid" style="margin-bottom: 22px;">
        <div class="detail-item">
            <label>Kode Pengajuan</label>
            <div class="code"><?= e($pengajuan['kode']) ?></div>
        </div>
        <div class="detail-item">
            <label>Status Saat Ini</label>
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
            <label>Lampiran</label>
            <div>
                <?php if (!empty($pengajuan['lampiran'])): ?>
                    <a class="btn tiny secondary" href="lampiran.php?id=<?= (int) $pengajuan['id'] ?>" target="_blank" rel="noopener">
                        Buka Lampiran
                    </a>
                <?php else: ?>
                    <span class="muted">Tidak ada</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <form method="POST">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="field span-2">
                <label for="status">Status Baru</label>
                <select name="status" id="status" required>
                    <option value="">-- Pilih Status --</option>
                    <?php foreach (daftar_status() as $st): ?>
                        <option value="<?= e($st) ?>" <?= ($_POST['status'] ?? '') === $st ? 'selected' : '' ?>>
                            <?= e($st) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field span-2">
                <label for="catatan">Catatan Verifikasi / Persetujuan</label>
                <textarea name="catatan" id="catatan" rows="3" placeholder="Masukkan catatan perubahan status (wajib diisi jika status Ditolak)..."><?= e($_POST['catatan'] ?? '') ?></textarea>
            </div>
        </div>

        <div style="margin-top: 18px;" class="aksi">
            <button type="submit" class="btn primary">Simpan Perubahan Status</button>
            <a href="data_pengajuan.php" class="btn secondary">Batal</a>
        </div>
    </form>
</section>

<?php page_footer(); ?>
