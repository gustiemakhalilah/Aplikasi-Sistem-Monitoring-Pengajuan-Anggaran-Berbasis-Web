<?php
require_once __DIR__ . '/functions.php';

require_login();

$role = current_role();
$userId = current_user_id();
$error = '';

// HAPUS DATA (khusus Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_id'])) {
    verify_csrf();

    if ($role !== 'admin') {
        $error = 'Hanya Admin yang memiliki izin untuk menghapus pengajuan.';
    } else {
        $idHapus = filter_input(INPUT_POST, 'hapus_id', FILTER_VALIDATE_INT);
        if (!$idHapus || $idHapus < 1) {
            $error = 'ID pengajuan tidak valid.';
        } else {
            $stmtCek = $pdo->prepare('SELECT id, lampiran FROM pengajuan WHERE id = ? LIMIT 1');
            $stmtCek->execute([$idHapus]);
            $target = $stmtCek->fetch();

            if (!$target) {
                $error = 'Data pengajuan tidak ditemukan.';
            } else {
                try {
                    $stmt = $pdo->prepare('DELETE FROM pengajuan WHERE id = ?');
                    $stmt->execute([$idHapus]);
                    delete_lampiran_file($target['lampiran'] ?? null);

                    flash('success', 'Data pengajuan berhasil dihapus.');
                    redirect('data_pengajuan.php');
                } catch (PDOException $e) {
                    $error = 'Data gagal dihapus. Periksa hubungan tabel riwayat status.';
                }
            }
        }
    }
}

// TAMBAH DATA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_data'])) {
    verify_csrf();

    if (!in_array($role, ['admin', 'pegawai'], true)) {
        $error = 'Anda tidak memiliki izin untuk menambah pengajuan.';
    } else {
        $kode = trim($_POST['kode'] ?? '');
        $perangkatDaerah = trim($_POST['perangkat_daerah'] ?? '');
        $namaPengajuan = trim($_POST['nama_pengajuan'] ?? '');
        $jumlah = $_POST['jumlah'] ?? '';
        $tanggal = $_POST['tanggal'] ?? '';
        $catatan = trim($_POST['catatan'] ?? '');

        if ($kode === '' || $perangkatDaerah === '' || $namaPengajuan === '' || $jumlah === '' || $tanggal === '') {
            $error = 'Kolom kode, perangkat daerah, nama pengajuan, jumlah, dan tanggal wajib diisi.';
        } elseif (!is_numeric($jumlah) || (float) $jumlah <= 0) {
            $error = 'Jumlah anggaran harus berupa angka lebih dari 0.';
        } elseif (!valid_date($tanggal)) {
            $error = 'Tanggal pengajuan tidak valid.';
        } else {
            $upload = handle_upload_lampiran($_FILES['lampiran'] ?? []);
            if ($upload['error'] !== null) {
                $error = $upload['error'];
            } else {
                try {
                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare(
                        "INSERT INTO pengajuan
                        (kode, perangkat_daerah, nama_pengajuan, jumlah, tanggal, status, catatan, lampiran, dibuat_oleh)
                        VALUES (?, ?, ?, ?, ?, 'Menunggu', ?, ?, ?)"
                    );
                    $stmt->execute([
                        $kode,
                        $perangkatDaerah,
                        $namaPengajuan,
                        (float) $jumlah,
                        $tanggal,
                        $catatan,
                        $upload['filename'],
                        $userId,
                    ]);

                    $pengajuanId = (int) $pdo->lastInsertId();

                    $stmtRiwayat = $pdo->prepare(
                        "INSERT INTO riwayat_status
                        (pengajuan_id, status_lama, status_baru, catatan, user_id)
                        VALUES (?, NULL, 'Menunggu', ?, ?)"
                    );
                    $stmtRiwayat->execute([
                        $pengajuanId,
                        $catatan !== '' ? 'Pengajuan dibuat: ' . $catatan : 'Pengajuan dibuat',
                        $userId,
                    ]);

                    $pdo->commit();

                    flash('success', 'Pengajuan anggaran berhasil disimpan.');
                    redirect('data_pengajuan.php');
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    delete_lampiran_file($upload['filename']);

                    if ($e->getCode() === '23000') {
                        $error = 'Kode pengajuan sudah digunakan. Gunakan kode lain.';
                    } else {
                        $error = 'Pengajuan gagal disimpan. Periksa struktur database.';
                    }
                }
            }
        }
    }
}

// FILTER SERVER-SIDE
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

$stmt = $pdo->prepare(
    "SELECT
        p.id,
        p.kode,
        p.perangkat_daerah,
        p.nama_pengajuan,
        p.jumlah,
        p.tanggal,
        p.status,
        p.catatan,
        p.lampiran,
        p.dibuat_oleh,
        p.created_at,
        u.nama AS nama_pembuat
    FROM pengajuan p
    LEFT JOIN users u ON p.dibuat_oleh = u.id
    {$whereSql}
    ORDER BY p.created_at DESC, p.id DESC"
);
$stmt->execute($params);
$dataPengajuan = $stmt->fetchAll();

// Daftar OPD untuk datalist & dropdown filter
$opdDb = $pdo->query('SELECT DISTINCT perangkat_daerah FROM pengajuan ORDER BY perangkat_daerah ASC')->fetchAll(PDO::FETCH_COLUMN);
$opdOptions = array_values(array_unique(array_merge(daftar_opd_default(), $opdDb)));
sort($opdOptions);

$suggestedKode = generate_kode_pengajuan($pdo);
$exportQuery = http_build_query(array_filter([
    'q' => $q,
    'status' => $statusFilter,
    'opd' => $opdFilter,
    'from' => $from,
    'to' => $to,
]));

page_header('Data Pengajuan Anggaran', 'pengajuan', $q);
?>

<div class="page-title-bar">
    <div>
        <h1>Data Pengajuan Anggaran</h1>
        <p>Kelola pengajuan anggaran, unggah lampiran dokumen, dan pantau status verifikasi.</p>
    </div>
    <div class="aksi">
        <a class="btn success" href="export.php<?= $exportQuery !== '' ? '?' . e($exportQuery) : '' ?>">
            ⬇ Export CSV (Excel)
        </a>
    </div>
</div>

<?php if ($error !== ''): ?>
    <div class="alert error"><?= e($error) ?></div>
<?php endif; ?>

<?php if (in_array($role, ['admin', 'pegawai'], true)): ?>
    <section class="panel no-print">
        <h3>Tambah Pengajuan Anggaran</h3>
        <p class="muted-text">Isi formulir pengajuan baru. Kode pengajuan dibuat otomatis tetapi tetap dapat disesuaikan.</p>

        <form method="POST" action="data_pengajuan.php" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="form-grid">
                <div class="field">
                    <label for="kode">Kode Pengajuan</label>
                    <input
                        type="text"
                        id="kode"
                        name="kode"
                        maxlength="30"
                        value="<?= e($_POST['kode'] ?? $suggestedKode) ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="perangkat_daerah">Perangkat Daerah (SKPD/OPD)</label>
                    <input
                        type="text"
                        id="perangkat_daerah"
                        name="perangkat_daerah"
                        list="opdList"
                        maxlength="150"
                        placeholder="Pilih atau ketik nama perangkat daerah"
                        value="<?= e($_POST['perangkat_daerah'] ?? ($_SESSION['bidang'] ?? '')) ?>"
                        required
                    >
                    <datalist id="opdList">
                        <?php foreach ($opdOptions as $opd): ?>
                            <option value="<?= e($opd) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>

                <div class="field">
                    <label for="nama_pengajuan">Nama Kegiatan / Pengajuan</label>
                    <input
                        type="text"
                        id="nama_pengajuan"
                        name="nama_pengajuan"
                        maxlength="200"
                        placeholder="Contoh: Pengadaan Peralatan Kantor"
                        value="<?= e($_POST['nama_pengajuan'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="jumlah">Jumlah Anggaran (Rp)</label>
                    <input
                        type="number"
                        id="jumlah"
                        name="jumlah"
                        min="1"
                        step="0.01"
                        placeholder="Contoh: 5000000"
                        value="<?= e($_POST['jumlah'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="tanggal">Tanggal Pengajuan</label>
                    <input
                        type="date"
                        id="tanggal"
                        name="tanggal"
                        value="<?= e($_POST['tanggal'] ?? date('Y-m-d')) ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="lampiran">Lampiran Dokumen (Opsional)</label>
                    <input
                        type="file"
                        id="lampiran"
                        name="lampiran"
                        accept=".pdf,.jpg,.jpeg,.png"
                    >
                    <small>Format PDF, JPG, atau PNG (maksimal 5 MB, mis. Nota Dinas / RAB).</small>
                </div>

                <div class="field span-2">
                    <label for="catatan">Keterangan / Catatan Pengusul (Opsional)</label>
                    <textarea
                        id="catatan"
                        name="catatan"
                        rows="2"
                        placeholder="Uraian singkat keperluan anggaran..."
                    ><?= e($_POST['catatan'] ?? '') ?></textarea>
                </div>
            </div>

            <div style="margin-top: 16px;">
                <button type="submit" name="tambah_data" value="1" class="btn primary">
                    + Simpan Pengajuan
                </button>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Daftar Pengajuan Anggaran</h2>
            <p class="muted">Menampilkan <?= count($dataPengajuan) ?> pengajuan sesuai filter.</p>
        </div>
    </div>

    <form method="GET" action="data_pengajuan.php" class="filter-grid no-print">
        <div class="field">
            <label for="filter_q">Kata Kunci</label>
            <input type="text" id="filter_q" name="q" value="<?= e($q) ?>" placeholder="Kode / Nama / OPD">
        </div>

        <div class="field">
            <label for="filter_status">Status</label>
            <select id="filter_status" name="status">
                <option value="">Semua Status</option>
                <?php foreach (daftar_status() as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>>
                        <?= e($st) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="filter_opd">Perangkat Daerah</label>
            <select id="filter_opd" name="opd">
                <option value="">Semua OPD</option>
                <?php foreach ($opdDb as $opd): ?>
                    <option value="<?= e($opd) ?>" <?= $opdFilter === $opd ? 'selected' : '' ?>>
                        <?= e($opd) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="filter_from">Dari Tanggal</label>
            <input type="date" id="filter_from" name="from" value="<?= e($from) ?>">
        </div>

        <div class="field">
            <label for="filter_to">Sampai Tanggal</label>
            <input type="date" id="filter_to" name="to" value="<?= e($to) ?>">
        </div>

        <div class="span-2 aksi" style="grid-column: 1 / -1;">
            <button type="submit" class="btn navy">Terapkan Filter</button>
            <a href="data_pengajuan.php" class="btn secondary">Reset Filter</a>
        </div>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Kode</th>
                    <th>Perangkat Daerah</th>
                    <th>Nama Pengajuan</th>
                    <th>Jumlah</th>
                    <th>Tanggal</th>
                    <th>Lampiran</th>
                    <th>Status</th>
                    <th>Pembuat</th>
                    <th class="no-print">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($dataPengajuan) > 0): ?>
                    <?php foreach ($dataPengajuan as $index => $row): ?>
                        <?php
                        $bolehEdit = ($role === 'admin');
                        $bolehHapus = ($role === 'admin');
                        ?>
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
                                <?php if (!empty($row['lampiran'])): ?>
                                    <a class="btn tiny secondary" href="lampiran.php?id=<?= (int) $row['id'] ?>" target="_blank" rel="noopener">
                                        Lihat Berkas
                                    </a>
                                <?php else: ?>
                                    <span class="muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status <?= e(status_class($row['status'])) ?>">
                                    <?= e($row['status']) ?>
                                </span>
                            </td>
                            <td><?= e($row['nama_pembuat'] ?? '-') ?></td>
                            <td class="no-print">
                                <div class="aksi">
                                    <a class="btn tiny secondary" href="detail_pengajuan.php?id=<?= (int) $row['id'] ?>">
                                        Detail
                                    </a>

                                    <?php if ($bolehEdit): ?>
                                        <a class="btn tiny warning" href="edit_pengajuan.php?id=<?= (int) $row['id'] ?>">
                                            Edit
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($role === 'admin'): ?>
                                        <a class="btn tiny info" href="status.php?id=<?= (int) $row['id'] ?>">
                                            Status
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($bolehHapus): ?>
                                        <form
                                            method="POST"
                                            action="data_pengajuan.php"
                                            onsubmit="return confirm('Yakin ingin menghapus pengajuan ini? Data yang dihapus tidak dapat dikembalikan.');"
                                        >
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="hapus_id" value="<?= (int) $row['id'] ?>">
                                            <button type="submit" class="btn tiny danger">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="10" class="empty-state">
                            Belum ada data pengajuan anggaran yang sesuai.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php page_footer(); ?>
