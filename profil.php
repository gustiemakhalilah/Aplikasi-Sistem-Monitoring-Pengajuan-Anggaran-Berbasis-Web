<?php
require_once __DIR__ . '/functions.php';

require_login();

$userId = current_user_id();
$stmt = $pdo->prepare('SELECT id, nama, username, password, role, bidang FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    redirect('logout.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $nama = trim($_POST['nama'] ?? '');
        $bidang = trim($_POST['bidang'] ?? '');

        if ($nama === '') {
            $error = 'Nama lengkap wajib diisi.';
        } else {
            $upd = $pdo->prepare('UPDATE users SET nama = ?, bidang = ? WHERE id = ?');
            $upd->execute([$nama, $bidang !== '' ? $bidang : null, $userId]);

            $_SESSION['nama'] = $nama;
            $_SESSION['bidang'] = $bidang;

            flash('success', 'Profil berhasil diperbarui.');
            redirect('profil.php');
        }
    } elseif ($action === 'change_password') {
        $oldPass = $_POST['old_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        if ($oldPass === '' || $newPass === '' || $confirmPass === '') {
            $error = 'Semua kolom password wajib diisi.';
        } elseif (!password_verify($oldPass, $user['password'])) {
            $error = 'Password saat ini tidak sesuai.';
        } elseif (strlen($newPass) < 8) {
            $error = 'Password baru minimal 8 karakter.';
        } elseif ($newPass !== $confirmPass) {
            $error = 'Konfirmasi password baru tidak cocok.';
        } else {
            $upd = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
            $upd->execute([password_hash($newPass, PASSWORD_DEFAULT), $userId]);

            flash('success', 'Password berhasil diubah.');
            redirect('profil.php');
        }
    }
}

page_header('Profil & Password', 'profil');
?>

<div class="page-title-bar">
    <div>
        <h1>Profil &amp; Keamanan Akun</h1>
        <p>Perbarui informasi akun dan ubah password Anda secara mandiri.</p>
    </div>
</div>

<?php if ($error !== ''): ?>
    <div class="alert error"><?= e($error) ?></div>
<?php endif; ?>

<div class="panel">
    <h3>Informasi Profil</h3>
    <form method="POST" class="form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_profile">

        <div class="field">
            <label for="username">Username</label>
            <input type="text" id="username" value="<?= e($user['username']) ?>" disabled>
        </div>

        <div class="field">
            <label for="role">Role</label>
            <input type="text" id="role" value="<?= e(ucfirst($user['role'])) ?>" disabled>
        </div>

        <div class="field">
            <label for="nama">Nama Lengkap</label>
            <input type="text" id="nama" name="nama" maxlength="100" required value="<?= e($user['nama']) ?>">
        </div>

        <div class="field">
            <label for="bidang">Bidang / Perangkat Daerah</label>
            <input type="text" id="bidang" name="bidang" maxlength="120" value="<?= e($user['bidang'] ?? '') ?>" placeholder="Contoh: Bidang Anggaran">
        </div>

        <div class="span-2">
            <button type="submit" class="btn primary">Simpan Profil</button>
        </div>
    </form>
</div>

<div class="panel">
    <h3>Ubah Password</h3>
    <form method="POST" class="form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="change_password">

        <div class="field span-2">
            <label for="old_password">Password Saat Ini</label>
            <input type="password" id="old_password" name="old_password" required>
        </div>

        <div class="field">
            <label for="new_password">Password Baru (minimal 8 karakter)</label>
            <input type="password" id="new_password" name="new_password" minlength="8" required>
        </div>

        <div class="field">
            <label for="confirm_password">Konfirmasi Password Baru</label>
            <input type="password" id="confirm_password" name="confirm_password" minlength="8" required>
        </div>

        <div class="span-2">
            <button type="submit" class="btn navy">Perbarui Password</button>
        </div>
    </form>
</div>

<?php page_footer(); ?>
