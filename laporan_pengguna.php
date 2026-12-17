<?php
require_once __DIR__ . '/functions.php';

require_role(['admin', 'pimpinan']);

$role = current_role();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_edit_user'])) {
    verify_csrf();
    if ($role !== 'admin') {
        flash('error', 'Hanya Admin yang dapat mengubah data pengguna.');
    } else {
        $editUserId = filter_input(INPUT_POST, 'edit_user_id', FILTER_VALIDATE_INT);
        $namaBaru = trim($_POST['edit_nama'] ?? '');
        $usernameBaru = trim($_POST['edit_username'] ?? '');
        $bidangBaru = trim($_POST['edit_bidang'] ?? '');
        $roleBaru = $_POST['edit_role'] ?? 'pegawai';
        $activeBaru = (int) ($_POST['edit_is_active'] ?? 1) ? 1 : 0;
        $passBaru = $_POST['edit_password'] ?? '';

        if (!$editUserId || $namaBaru === '' || $usernameBaru === '') {
            flash('error', 'Nama dan username wajib diisi.');
        } elseif (!in_array($roleBaru, ['admin', 'pegawai', 'pimpinan'], true)) {
            flash('error', 'Role pengguna tidak valid.');
        } elseif ($passBaru !== '' && strlen($passBaru) < 8) {
            flash('error', 'Password baru minimal 8 karakter.');
        } else {
            if ($editUserId === current_user_id()) {
                $roleBaru = 'admin';
                $activeBaru = 1;
            }
            try {
                if ($passBaru !== '') {
                    $pdo->prepare('UPDATE users SET nama = ?, username = ?, bidang = ?, role = ?, is_active = ?, password = ? WHERE id = ?')
                        ->execute([$namaBaru, $usernameBaru, $bidangBaru !== '' ? $bidangBaru : null, $roleBaru, $activeBaru, password_hash($passBaru, PASSWORD_DEFAULT), $editUserId]);
                } else {
                    $pdo->prepare('UPDATE users SET nama = ?, username = ?, bidang = ?, role = ?, is_active = ? WHERE id = ?')
                        ->execute([$namaBaru, $usernameBaru, $bidangBaru !== '' ? $bidangBaru : null, $roleBaru, $activeBaru, $editUserId]);
                }
                if ($editUserId === current_user_id()) {
                    $_SESSION['nama'] = $namaBaru;
                    $_SESSION['username'] = $usernameBaru;
                    $_SESSION['bidang'] = $bidangBaru;
                }
                flash('success', 'Data pengguna berhasil diperbarui.');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    flash('error', 'Username sudah digunakan oleh pengguna lain.');
                } else {
                    flash('error', 'Gagal memperbarui data pengguna.');
                }
            }
        }
    }
    redirect('laporan_pengguna.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_user_id'])) {
    verify_csrf();
    if ($role !== 'admin') {
        flash('error', 'Hanya Admin yang dapat menghapus data pengguna.');
    } else {
        $hapusUserId = filter_input(INPUT_POST, 'hapus_user_id', FILTER_VALIDATE_INT);
        if (!$hapusUserId || $hapusUserId === current_user_id()) {
            flash('error', 'Akun yang sedang aktif login tidak dapat dihapus.');
        } else {
            $stDel = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $stDel->execute([$hapusUserId]);
            if ($stDel->rowCount() > 0) {
                flash('success', 'Data pengguna berhasil dihapus.');
            } else {
                flash('error', 'Data pengguna tidak ditemukan.');
            }
        }
    }
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    redirect('laporan_pengguna.php' . ($qs !== '' ? '?' . $qs : ''));
}

$roleFilter = $_GET['role_filter'] ?? '';
$activeFilter = $_GET['active_filter'] ?? '';

$where = [];
$params = [];

if (in_array($roleFilter, ['admin', 'pegawai', 'pimpinan'], true)) {
    $where[] = 'u.role = ?';
    $params[] = $roleFilter;
}
if ($activeFilter === '0' || $activeFilter === '1') {
    $where[] = 'u.is_active = ?';
    $params[] = (int) $activeFilter;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT
        u.id,
        u.nama,
        u.username,
        u.bidang,
        u.role,
        u.is_active,
        u.created_at,
        COUNT(p.id) AS jumlah_pengajuan,
        COALESCE(SUM(p.jumlah), 0) AS total_usulan
     FROM users u
     LEFT JOIN pengajuan p ON p.dibuat_oleh = u.id
     {$whereSql}
     GROUP BY u.id, u.nama, u.username, u.bidang, u.role, u.is_active, u.created_at
     ORDER BY u.role ASC, u.nama ASC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totalUsulan = 0.0;
foreach ($rows as $r) {
    $totalUsulan += (float) $r['total_usulan'];
}

$queryParams = http_build_query(array_filter([
    'role_filter' => $roleFilter,
    'active_filter' => $activeFilter,
], static fn($v) => $v !== ''));

$printUrl = 'cetak_laporan.php?jenis=pengguna' . ($queryParams !== '' ? '&' . $queryParams : '');

$editUserData = null;
if ($role === 'admin' && isset($_GET['edit_user'])) {
    $euid = filter_input(INPUT_GET, 'edit_user', FILTER_VALIDATE_INT);
    if ($euid) {
        $stEditU = $pdo->prepare('SELECT id, nama, username, bidang, role, is_active FROM users WHERE id = ? LIMIT 1');
        $stEditU->execute([$euid]);
        $editUserData = $stEditU->fetch() ?: null;
    }
}

page_header('Laporan Data Pengguna', 'lap_pengguna');
?>

<div class="page-title-bar">
    <div>
        <h1>Laporan Data Pengguna &amp; Aktivitas Pengusul</h1>
        <p>Daftar seluruh akun pengguna sistem beserta jumlah berkas pengajuan dan total nilai anggaran yang diusulkan.</p>
    </div>
    <div class="aksi">
        <a href="<?= e($printUrl) ?>" target="_blank" rel="noopener" class="btn primary">🖨 Cetak / Simpan PDF</a>
    </div>
</div>

<?php if ($role === 'admin' && $editUserData): ?>
    <section class="panel">
        <h3>Edit Pengguna: <?= e($editUserData['username']) ?></h3>
        <form method="POST" action="laporan_pengguna.php" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="simpan_edit_user" value="1">
            <input type="hidden" name="edit_user_id" value="<?= (int) $editUserData['id'] ?>">

            <div class="field">
                <label for="edit_nama">Nama Lengkap</label>
                <input type="text" id="edit_nama" name="edit_nama" maxlength="100" required value="<?= e($editUserData['nama']) ?>">
            </div>

            <div class="field">
                <label for="edit_username">Username</label>
                <input type="text" id="edit_username" name="edit_username" maxlength="50" required value="<?= e($editUserData['username']) ?>">
            </div>

            <div class="field">
                <label for="edit_bidang">Bidang / Instansi</label>
                <input type="text" id="edit_bidang" name="edit_bidang" maxlength="120" value="<?= e($editUserData['bidang'] ?? '') ?>">
            </div>

            <div class="field">
                <label for="edit_role">Role</label>
                <select id="edit_role" name="edit_role" <?= (int) $editUserData['id'] === current_user_id() ? 'disabled' : '' ?>>
                    <option value="pegawai" <?= $editUserData['role'] === 'pegawai' ? 'selected' : '' ?>>Pegawai</option>
                    <option value="pimpinan" <?= $editUserData['role'] === 'pimpinan' ? 'selected' : '' ?>>Pimpinan</option>
                    <option value="admin" <?= $editUserData['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                </select>
                <?php if ((int) $editUserData['id'] === current_user_id()): ?>
                    <input type="hidden" name="edit_role" value="admin">
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="edit_is_active">Status Akun</label>
                <select id="edit_is_active" name="edit_is_active" <?= (int) $editUserData['id'] === current_user_id() ? 'disabled' : '' ?>>
                    <option value="1" <?= $editUserData['is_active'] ? 'selected' : '' ?>>Aktif</option>
                    <option value="0" <?= !$editUserData['is_active'] ? 'selected' : '' ?>>Nonaktif</option>
                </select>
                <?php if ((int) $editUserData['id'] === current_user_id()): ?>
                    <input type="hidden" name="edit_is_active" value="1">
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="edit_password">Password Baru (Opsional)</label>
                <input type="password" id="edit_password" name="edit_password" minlength="8" placeholder="Kosongkan jika tidak diubah">
            </div>

            <div class="span-2 aksi">
                <button type="submit" class="btn primary">Simpan Perubahan</button>
                <a href="laporan_pengguna.php" class="btn secondary">Batal</a>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="panel">
    <form method="GET" action="laporan_pengguna.php" class="filter-grid" style="grid-template-columns: 1fr 1fr auto; margin-bottom:0;">
        <div class="field">
            <label for="role_filter">Role Pengguna</label>
            <select id="role_filter" name="role_filter">
                <option value="">Semua Role</option>
                <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
                <option value="pegawai" <?= $roleFilter === 'pegawai' ? 'selected' : '' ?>>Pegawai</option>
                <option value="pimpinan" <?= $roleFilter === 'pimpinan' ? 'selected' : '' ?>>Pimpinan</option>
            </select>
        </div>
        <div class="field">
            <label for="active_filter">Status Akun</label>
            <select id="active_filter" name="active_filter">
                <option value="">Semua Status</option>
                <option value="1" <?= $activeFilter === '1' ? 'selected' : '' ?>>Aktif</option>
                <option value="0" <?= $activeFilter === '0' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>
        <div class="aksi">
            <button type="submit" class="btn navy">Tampilkan</button>
            <a href="laporan_pengguna.php" class="btn secondary">Reset</a>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Pratinjau Data Pengguna</h2>
            <p class="muted">Menampilkan <?= count($rows) ?> pengguna dengan total usulan <?= e(format_rupiah($totalUsulan)) ?>.</p>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Nama Lengkap</th>
                    <th>Username</th>
                    <th>Bidang / Instansi</th>
                    <th>Role</th>
                    <th>Status Akun</th>
                    <th>Jumlah Pengajuan</th>
                    <th>Total Nilai Diusulkan</th>
                    <th>Terdaftar</th>
                    <?php if ($role === 'admin'): ?>
                        <th class="no-print">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="<?= $role === 'admin' ? 10 : 9 ?>" class="empty-state">Tidak ada data pengguna sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $r): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= e($r['nama']) ?></strong></td>
                            <td class="code"><?= e($r['username']) ?></td>
                            <td><?= e($r['bidang'] ?: '-') ?></td>
                            <td><?= e(ucfirst($r['role'])) ?></td>
                            <td>
                                <span class="badge <?= $r['is_active'] ? 'approved' : 'rejected' ?>">
                                    <?= $r['is_active'] ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                            <td><?= (int) $r['jumlah_pengajuan'] ?></td>
                            <td class="amount"><?= e(format_rupiah($r['total_usulan'])) ?></td>
                            <td><?= e(format_tanggal_id($r['created_at'])) ?></td>
                            <?php if ($role === 'admin'): ?>
                                <td class="no-print">
                                    <div class="aksi">
                                        <a href="laporan_pengguna.php?edit_user=<?= (int) $r['id'] ?>" class="btn tiny warning">✎ Edit</a>
                                        <?php if ((int) $r['id'] !== current_user_id()): ?>
                                            <form method="POST" onsubmit="return confirm('Yakin ingin menghapus akun pengguna <?= e($r['username']) ?>?');" style="margin:0;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="hapus_user_id" value="<?= (int) $r['id'] ?>">
                                                <button type="submit" class="btn tiny danger">🗑 Hapus</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="badge diproses">Akun Anda</span>
                                        <?php endif; ?>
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
