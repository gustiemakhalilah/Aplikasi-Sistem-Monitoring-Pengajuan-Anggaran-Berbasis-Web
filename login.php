<?php
require_once __DIR__ . '/functions.php';

if (current_user_id()) {
    redirect('dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT id, nama, username, password, role, bidang, is_active
             FROM users
             WHERE username = :username
             LIMIT 1'
        );

        $stmt->execute(['username' => $username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ((int) ($user['is_active'] ?? 1) !== 1) {
                $error = 'Akun Anda sedang dinonaktifkan. Hubungi Administrator.';
            } else {
                session_regenerate_id(true);

                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['nama'] = $user['nama'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['bidang'] = $user['bidang'] ?? '';

                redirect('dashboard.php');
            }
        } else {
            $error = 'Username atau password salah.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Monitoring Anggaran BPKAD</title>

    <link rel="stylesheet" href="assets/css/style.css?v=4">
    <script src="assets/js/script.js?v=4" defer></script>
</head>

<body>

    <div class="login-shell">

        <section class="brand-panel">
            <div class="brand-top">
                <span class="agency-badge">Pemerintah Provinsi Kalimantan Selatan</span>
            </div>

            <div class="brand-hero">
                <div class="logo-badge">
                    <img
                        src="assets/img/logo-kalsel.png"
                        alt="Logo Provinsi Kalimantan Selatan"
                        class="logo-bpkad"
                        onerror="this.style.display='none'; document.getElementById('logo-fallback').style.display='grid';"
                    >

                    <div id="logo-fallback" class="logo-fallback">
                        <svg viewBox="0 0 24 24" width="38" height="38"
                             fill="none" stroke="currentColor"
                             stroke-width="1.8" stroke-linecap="round"
                             stroke-linejoin="round" aria-hidden="true">
                            <path d="M3 9h18L12 3 3 9Z"/>
                            <path d="M5 10v8M9 10v8M15 10v8M19 10v8"/>
                            <path d="M3 20h18M2 22h20"/>
                        </svg>
                    </div>
                </div>

                <div class="agency-code">BPKAD</div>
                <p class="agency-name">
                    Badan Pengelolaan Keuangan dan Aset Daerah<br>
                    Provinsi Kalimantan Selatan
                </p>

                <div class="brand-divider"></div>

                <h2>Sistem Informasi Monitoring Pengajuan Anggaran</h2>
            </div>

            <div class="brand-bottom">
                <span>&copy; <?= date('Y') ?> BPKAD Provinsi Kalimantan Selatan</span>
            </div>
        </section>

        <main class="form-panel">
            <div class="login-card">
                <div class="card-header">
                    <div class="card-accent"></div>
                    <h1>Masuk ke Sistem</h1>
                    <p>Gunakan username dan kata sandi akun Anda untuk mengakses dashboard monitoring.</p>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert-error" role="alert">
                        <span class="alert-badge" aria-hidden="true">!</span>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <?= csrf_field() ?>

                    <div class="form-group">
                        <label for="username">Username</label>
                        <div class="input-wrapper">
                            <span class="input-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="19" height="19"
                                     fill="none" stroke="currentColor"
                                     stroke-width="1.8" stroke-linecap="round"
                                     stroke-linejoin="round">
                                    <circle cx="12" cy="8" r="4"/>
                                    <path d="M4 21v-2a8 8 0 0 1 16 0v2Z"/>
                                </svg>
                            </span>

                            <input
                                type="text"
                                id="username"
                                name="username"
                                placeholder="Masukkan username Anda"
                                value="<?= e($_POST['username'] ?? '') ?>"
                                autocomplete="username"
                                required
                                autofocus
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="password">Kata Sandi</label>
                        <div class="input-wrapper">
                            <span class="input-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="19" height="19"
                                     fill="none" stroke="currentColor"
                                     stroke-width="1.8" stroke-linecap="round"
                                     stroke-linejoin="round">
                                    <rect x="4" y="10" width="16" height="11" rx="2"/>
                                    <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
                                    <circle cx="12" cy="15" r="1"/>
                                    <path d="M12 16v2"/>
                                </svg>
                            </span>

                            <input
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Masukkan kata sandi"
                                autocomplete="current-password"
                                required
                            >

                            <button
                                type="button"
                                id="togglePassword"
                                class="toggle-password"
                                aria-label="Tampilkan password"
                                aria-pressed="false"
                            >
                                <svg id="eyeIcon" viewBox="0 0 24 24"
                                     width="19" height="19"
                                     fill="none" stroke="currentColor"
                                     stroke-width="1.8" stroke-linecap="round"
                                     stroke-linejoin="round" aria-hidden="true">
                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="login-button">
                        <span>Masuk ke Sistem</span>
                        <svg viewBox="0 0 24 24" width="18" height="18"
                             fill="none" stroke="currentColor"
                             stroke-width="2" stroke-linecap="round"
                             stroke-linejoin="round" aria-hidden="true">
                            <path d="M5 12h14"/>
                            <path d="m13 6 6 6-6 6"/>
                        </svg>
                    </button>
                </form>

                <footer class="login-footer">
                    <strong>BPKAD Provinsi Kalimantan Selatan</strong><br>
                    Sistem Informasi Monitoring Pengajuan Anggaran
                </footer>
            </div>
        </main>

    </div>

</body>
</html>
