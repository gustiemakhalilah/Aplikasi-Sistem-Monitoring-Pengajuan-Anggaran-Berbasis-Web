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

$role = current_role();
$userId = current_user_id();

if ($role === 'pegawai') {
    if ((int) $pengajuan['dibuat_oleh'] !== $userId) {
        flash('error', 'Anda tidak memiliki izin mengubah pengajuan milik pengguna lain.');
        redirect('data_pengajuan.php');
    }
    if (!in_array($pengajuan['status'], ['Menunggu', 'Ditolak'], true)) {
        flash('error', 'Pengajuan yang sedang diproses atau sudah disetujui tidak dapat diedit.');
        redirect('detail_pengajuan.php?id=' . $id);
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $kode = trim($_POST['kode'] ?? '');
    $perangkatDaerah = trim($_POST['perangkat_daerah'] ?? '');
    $namaPengajuan = trim($_POST['nama_pengajuan'] ?? '');
    $jumlah = $_POST['jumlah'] ?? '';
    $tanggal = $_POST['tanggal'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');
    $ajukanUlang = isset($_POST['ajukan_ulang']) && $pengajuan['status'] === 'Ditolak';
    $hapusLampiran = isset($_POST['hapus_lampiran']);

    if ($kode === '' || $perangkatDaerah === '' || $namaPengajuan === '' || $jumlah === '' || $tanggal === '') {
        $error = 'Semua kolom utama wajib diisi.';
    } elseif (!is_numeric($jumlah) || (float) $jumlah <= 0) {
        $error = 'Jumlah anggaran harus berupa angka lebih dari 0.';
    } elseif (!valid_date($tanggal)) {
        $error = 'Tanggal pengajuan tidak valid.';
    } else {
        $oldLampiran = $pengajuan['lampiran'] ?? null;
        $upload = handle_upload_lampiran($_FILES['lampiran'] ?? [], $oldLampiran);

        if ($upload['error'] !== null) {
            $error = $upload['error'];
        } else {
            $finalLampiran = $upload['filename'];
            if ($hapusLampiran && $finalLampiran === $oldLampiran && $oldLampiran) {
                delete_lampiran_file($oldLampiran);
                $finalLampiran = null;
            }

            $statusBaru = $ajukanUlang ? 'Menunggu' : $pengajuan['status'];

            try {
                $pdo->beginTransaction();

                $upd = $pdo->prepare(
                    'UPDATE pengajuan
                     SET kode = ?, perangkat_daerah = ?, nama_pengajuan = ?, jumlah = ?, tanggal = ?,
                         status = ?, catatan = ?, lampiran = ?, updated_at = NOW()
                     WHERE id = ?'
                );
                $upd->execute([
                    $kode,
                    $perangkatDaerah,
                    $namaPengajuan,
                    (float) $jumlah,
                    $tanggal,
                    $statusBaru,
                    $catatan,
                    $finalLampiran,
                    $id,
                ]);

                if ($ajukanUlang) {
                    $rw = $pdo->prepare(
                        'INSERT INTO riwayat_status (pengajuan_id, status_lama, status_baru, catatan, user_id)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    $rw->execute([
                        $id,
                        $pengajuan['status'],
                        'Menunggu',
                        $catatan !== '' ? 'Revisi & diajukan ulang: ' . $catatan : 'Pengajuan direvisi dan diajukan ulang',
                        $userId,
                    ]);
                }

                $pdo->commit();

                flash('success', $ajukanUlang ? 'Pengajuan berhasil direvisi dan diajukan ulang.' : 'Perubahan pengajuan berhasil disimpan.');
                redirect('detail_pengajuan.php?id=' . $id);
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e->getCode() === '23000') {
                    $error = 'Kode pengajuan sudah digunakan oleh pengajuan lain.';
                } else {
                    $error = 'Gagal memperbarui pengajuan.';
                }
            }
        }
    }
}

$opdDb = $pdo->query('SELECT DISTINCT perangkat_daerah FROM pengajuan ORDER BY perangkat_daerah ASC')->fetchAll(PDO::FETCH_COLUMN);
$opdOptions = array_values(array_unique(array_merge(daftar_opd_default(), $opdDb)));
sort($opdOptions);

page_header('Edit Pengajuan ' . $pengajuan['kode'], 'pengajuan');
?>

<div class="page-title-bar">
    <div>
        <h1>Edit / Revisi Pengajuan</h1>
        <p>Perbarui data pengajuan <strong><?= e($pengajuan['kode']) ?></strong>.</p>
    </div>
    <a href="detail_pengajuan.php?id=<?= (int) $pengajuan['id'] ?>" class="btn secondary">← Kembali</a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert error"><?= e($error) ?></div>
<?php endif; ?>

<section class="panel">
    <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="field">
                <label for="kode">Kode Pengajuan</label>
                <input type="text" id="kode" name="kode" maxlength="30" required value="<?= e($_POST['kode'] ?? $pengajuan['kode']) ?>">
            </div>

            <div class="field">
                <label for="perangkat_daerah">Perangkat Daerah</label>
                <input type="text" id="perangkat_daerah" name="perangkat_daerah" list="opdList" maxlength="150" required value="<?= e($_POST['perangkat_daerah'] ?? $pengajuan['perangkat_daerah']) ?>">
                <datalist id="opdList">
                    <?php foreach ($opdOptions as $opd): ?>
                        <option value="<?= e($opd) ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>

            <div class="field">
                <label for="nama_pengajuan">Nama Pengajuan</label>
                <input type="text" id="nama_pengajuan" name="nama_pengajuan" maxlength="200" required value="<?= e($_POST['nama_pengajuan'] ?? $pengajuan['nama_pengajuan']) ?>">
            </div>

            <div class="field">
                <label for="jumlah">Jumlah Anggaran (Rp)</label>
                <input type="number" id="jumlah" name="jumlah" min="1" step="0.01" required value="<?= e($_POST['jumlah'] ?? $pengajuan['jumlah']) ?>">
            </div>

            <div class="field">
                <label for="tanggal">Tanggal Pengajuan</label>
                <input type="date" id="tanggal" name="tanggal" required value="<?= e($_POST['tanggal'] ?? $pengajuan['tanggal']) ?>">
            </div>

            <div class="field">
                <label for="lampiran">Ganti Lampiran (Opsional)</label>
                <input type="file" id="lampiran" name="lampiran" accept=".pdf,.jpg,.jpeg,.png">
                <?php if (!empty($pengajuan['lampiran'])): ?>
                    <small>
                        Lampiran saat ini:
                        <a href="lampiran.php?id=<?= (int) $pengajuan['id'] ?>" target="_blank" rel="noopener">Lihat berkas</a>
                        &nbsp;|&nbsp;
                        <label style="display:inline; font-weight:normal;">
                            <input type="checkbox" name="hapus_lampiran" value="1" style="width:auto;"> Hapus lampiran
                        </label>
                    </small>
                <?php endif; ?>
            </div>

            <div class="field span-2">
                <label for="catatan">Catatan</label>
                <textarea id="catatan" name="catatan" rows="3"><?= e($_POST['catatan'] ?? $pengajuan['catatan']) ?></textarea>
            </div>

            <?php if ($pengajuan['status'] === 'Ditolak'): ?>
                <div class="field span-2">
                    <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                        <input type="checkbox" name="ajukan_ulang" value="1" checked style="width:auto;">
                        Ajukan ulang setelah revisi (ubah status dari Ditolak kembali ke Menunggu)
                    </label>
                </div>
            <?php endif; ?>
        </div>

        <div style="margin-top: 18px;" class="aksi">
            <button type="submit" class="btn primary">Simpan Perubahan</button>
            <a href="detail_pengajuan.php?id=<?= (int) $pengajuan['id'] ?>" class="btn secondary">Batal</a>
        </div>
    </form>
</section>

<?php page_footer(); ?>
