<?php
require_once __DIR__ . '/functions.php';

require_role(['admin']);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $nama = trim($_POST['nama'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'pegawai';
        $bidang = trim($_POST['bidang'] ?? '');

        if ($nama === '' || $username === '' || $password === '') {
            $error = 'Nama, username, dan password wajib diisi.';
        } elseif (!in_array($role, ['admin', 'pegawai', 'pimpinan'], true)) {
            $error = 'Role tidak valid.';
        } elseif (strlen($password) < 8) {
            $error = 'Password minimal 8 karakter.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (nama, username, password, role, bidang, is_active)
                     VALUES (?, ?, ?, ?, ?, 1)'
                );
                $stmt->execute([
                    $nama,
                    $username,
                    password_hash($password, PASSWORD_DEFAULT),
                    $role,
                    $bidang !== '' ? $bidang : null,
                ]);

                flash('success', 'Pengguna berhasil ditambahkan.');
                redirect('users.php');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $error = 'Username sudah digunakan.';
                } else {
                    $error = 'Pengguna gagal ditambahkan.';
                }
            }
        }
    } elseif ($action === 'toggle') {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $active = (int) ($_POST['active'] ?? 0);

        if (!$id || $id === current_user_id()) {
            $error = 'Akun yang sedang digunakan tidak dapat dinonaktifkan.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?');
            $stmt->execute([$active ? 1 : 0, $id]);
            flash('success', 'Status akun berhasil diperbarui.');
            redirect('users.php');
        }
    } elseif ($action === 'reset_password') {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $newPassword = $_POST['new_password'] ?? '';

        if (!$id) {
            $error = 'Pengguna tidak valid.';
        } elseif (strlen($newPassword) < 8) {
            $error = 'Password baru minimal 8 karakter.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
            $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $id]);
            flash('success', 'Password pengguna berhasil direset.');
            redirect('users.php');
        }
    }
}

$stmt = $pdo->query(
    'SELECT id, nama, username, role, bidang, is_active, created_at
     FROM users
     ORDER BY created_at DESC, id DESC'
);
$rows = $stmt->fetchAll();

page_header('Manajemen Pengguna', 'users');
?>

<div class="page-title-bar">
    <div>
        <h1>Manajemen Pengguna</h1>
        <p>Kelola akun Admin, Pegawai, dan Pimpinan beserta status aktifnya.</p>
    </div>
</div>

<?php if ($error !== ''): ?>
    <div class="alert error"><?= e($error) ?></div>
<?php endif; ?>

<div class="panel">
    <h3>Tambah Pengguna Baru</h3>
    <p class="muted-text">Buat akun untuk Admin, Pegawai, atau Pimpinan.</p>

    <form method="POST" class="form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">

        <div class="field">
            <label for="nama">Nama Lengkap</label>
            <input type="text" id="nama" name="nama" maxlength="100" required value="<?= e($_POST['nama'] ?? '') ?>">
        </div>

        <div class="field">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" maxlength="50" required value="<?= e($_POST['username'] ?? '') ?>">
        </div>

        <div class="field">
            <label for="password">Password (minimal 8 karakter)</label>
            <input type="password" id="password" name="password" minlength="8" required>
        </div>

        <div class="field">
            <label for="role">Role Pengguna</label>
            <select id="role" name="role">
                <option value="pegawai">Pegawai (Pengusul)</option>
                <option value="pimpinan">Pimpinan (Monitoring)</option>
                <option value="admin">Admin (Pengelola &amp; Status)</option>
            </select>
        </div>

        <div class="field span-2">
            <label for="bidang">Bidang / Perangkat Daerah (Opsional)</label>
            <input type="text" id="bidang" name="bidang" maxlength="120" placeholder="Contoh: Bidang Anggaran / Dinas Pendidikan" value="<?= e($_POST['bidang'] ?? '') ?>">
        </div>

        <div class="span-2">
            <button class="btn primary" type="submit">+ Tambah Pengguna</button>
        </div>
    </form>
</div>

<div class="panel">
    <h3>Daftar Pengguna</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Username</th>
                    <th>Bidang / Instansi</th>
                    <th>Role</th>
                    <th>Status Akun</th>
                    <th>Dibuat</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><strong><?= e($row['nama']) ?></strong></td>
                        <td class="code"><?= e($row['username']) ?></td>
                        <td><?= e($row['bidang'] ?: '-') ?></td>
                        <td><?= e(ucfirst($row['role'])) ?></td>
                        <td>
                            <span class="badge <?= $row['is_active'] ? 'approved' : 'rejected' ?>">
                                <?= $row['is_active'] ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </td>
                        <td><?= e(format_tanggal_id($row['created_at'])) ?></td>
                        <td>
                            <div class="aksi">
                                <?php if ((int) $row['id'] !== current_user_id()): ?>
                                    <form method="POST">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <input type="hidden" name="active" value="<?= $row['is_active'] ? 0 : 1 ?>">
                                        <button class="btn tiny <?= $row['is_active'] ? 'danger' : 'success' ?>" type="submit">
                                            <?= $row['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge diproses">Akun Anda</span>
                                <?php endif; ?>

                                <form method="POST" style="display:flex; gap:6px; align-items:center;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="reset_password">
                                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                    <input
                                        type="password"
                                        name="new_password"
                                        minlength="8"
                                        placeholder="Password baru (min 8)"
                                        required
                                        style="padding:5px 8px; border:1px solid #cbd5e1; border-radius:6px; font-size:11px; width:145px;"
                                    >
                                    <button class="btn tiny secondary" type="submit">Reset</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php page_footer(); ?>
