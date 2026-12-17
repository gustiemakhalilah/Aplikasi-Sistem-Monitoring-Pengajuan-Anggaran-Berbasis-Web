<?php

require_once __DIR__ . '/config.php';

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function current_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function current_role(): string
{
    return (string) ($_SESSION['role'] ?? '');
}

function current_user_name(): string
{
    return (string) ($_SESSION['nama'] ?? 'Pengguna');
}

function require_login(): void
{
    if (!current_user_id()) {
        redirect('login.php');
    }
}

function require_role(array $roles): void
{
    require_login();
    if (!in_array(current_role(), $roles, true)) {
        flash('error', 'Anda tidak memiliki izin mengakses halaman tersebut.');
        redirect('dashboard.php');
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
        http_response_code(403);
        exit('Permintaan tidak valid (token keamanan tidak cocok). Silakan muat ulang halaman.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flashes'][] = [
        'type' => $type,
        'message' => $message,
    ];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $flashes;
}

function valid_date(string $date): bool
{
    if ($date === '') {
        return false;
    }
    $dt = DateTime::createFromFormat('!Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

function format_rupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function format_tanggal_id(?string $date, bool $withTime = false): string
{
    if (!$date) {
        return '-';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return '-';
    }
    return date($withTime ? 'd-m-Y H:i' : 'd-m-Y', $ts);
}

function tanggal_hari_ini_id(): string
{
    $namaHari = [
        'Sunday' => 'Minggu',
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu',
    ];
    $namaBulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
        4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September',
        10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    return ($namaHari[date('l')] ?? date('l')) . ', '
        . date('d') . ' '
        . ($namaBulan[(int) date('n')] ?? date('F')) . ' '
        . date('Y');
}

function tanggal_surat_id(?string $date = null): string
{
    $namaBulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
        4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September',
        10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $ts = $date ? strtotime($date) : time();
    if ($ts === false) {
        return '-';
    }
    return date('d', $ts) . ' ' . ($namaBulan[(int) date('n', $ts)] ?? date('F', $ts)) . ' ' . date('Y', $ts);
}

function status_class(string $status): string
{
    switch ($status) {
        case 'Menunggu':
            return 'menunggu';
        case 'Diproses':
            return 'diproses';
        case 'Disetujui':
            return 'disetujui';
        case 'Ditolak':
            return 'ditolak';
        default:
            return '';
    }
}

function daftar_status(): array
{
    return ['Menunggu', 'Diproses', 'Disetujui', 'Ditolak'];
}

function daftar_opd_default(): array
{
    return [
        'Badan Pengelolaan Keuangan dan Aset Daerah (BPKAD)',
        'Badan Perencanaan Pembangunan Daerah (Bappeda)',
        'Inspektorat Daerah',
        'Sekretariat Daerah',
        'Dinas Pendidikan dan Kebudayaan',
        'Dinas Kesehatan',
        'Dinas Pekerjaan Umum dan Penataan Ruang',
        'Dinas Sosial',
        'Dinas Perhubungan',
        'Dinas Komunikasi dan Informatika',
        'Dinas Perkebunan dan Peternakan',
        'Dinas Pertanian dan Ketahanan Pangan',
        'Dinas Lingkungan Hidup',
        'Dinas Penanaman Modal dan PTSP',
    ];
}

function generate_kode_pengajuan(PDO $pdo): string
{
    $tahun = date('Y');
    $prefix = "PGJ-{$tahun}-";
    $stmt = $pdo->prepare('SELECT kode FROM pengajuan WHERE kode LIKE ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $lastKode = $stmt->fetchColumn();

    $nextNum = 1;
    if ($lastKode && preg_match('/(\d+)$/', (string) $lastKode, $m)) {
        $nextNum = (int) $m[1] + 1;
    } else {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM pengajuan')->fetchColumn();
        $nextNum = $count + 1;
    }

    return $prefix . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
}

/**
 * Validasi dan simpan upload dokumen lampiran pengajuan (PDF / JPG / PNG, maks 5 MB).
 * Mengembalikan ['filename' => ?string, 'error' => ?string].
 */
function handle_upload_lampiran(array $file, ?string $oldFilename = null): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['filename' => $oldFilename, 'error' => null];
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['filename' => null, 'error' => 'Gagal mengunggah berkas lampiran.'];
    }

    $maxBytes = 5 * 1024 * 1024; // 5 MB
    if (($file['size'] ?? 0) > $maxBytes) {
        return ['filename' => null, 'error' => 'Ukuran file lampiran maksimal 5 MB.'];
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $allowedExt = ['pdf', 'jpg', 'jpeg', 'png'];
    if (!in_array($ext, $allowedExt, true)) {
        return ['filename' => null, 'error' => 'Format lampiran harus PDF, JPG, atau PNG.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $allowedMimes = [
        'application/pdf',
        'image/jpeg',
        'image/png',
    ];
    if (!in_array($mime, $allowedMimes, true)) {
        return ['filename' => null, 'error' => 'Tipe file lampiran tidak diizinkan.'];
    }

    $uploadDir = __DIR__ . '/uploads';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $newName = 'lampiran_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    $target = $uploadDir . '/' . $newName;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        return ['filename' => null, 'error' => 'Tidak dapat menyimpan file lampiran ke server.'];
    }

    if ($oldFilename) {
        $oldPath = $uploadDir . '/' . basename($oldFilename);
        if (is_file($oldPath)) {
            @unlink($oldPath);
        }
    }

    return ['filename' => $newName, 'error' => null];
}

function delete_lampiran_file(?string $filename): void
{
    if (!$filename) {
        return;
    }
    $path = __DIR__ . '/uploads/' . basename($filename);
    if (is_file($path)) {
        @unlink($path);
    }
}

function page_header(string $title, string $activeMenu = 'dashboard', string $searchQuery = ''): void
{
    $nama = current_user_name();
    $role = current_role();
    $tanggalHariIni = tanggal_hari_ini_id();
    $flashes = get_flashes();
    $inisial = strtoupper(substr($nama, 0, 1));
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | Monitoring Anggaran BPKAD</title>
    <link rel="stylesheet" href="assets/css/app.css?v=3">
</head>
<body>

<aside class="sidebar">
    <div class="brand">
        <div class="sidebar-logo">
            <img src="assets/img/logo-kalsel.png" alt="Logo Provinsi Kalimantan Selatan">
        </div>
        <div class="sidebar-brand-title">
            MONITORING<br>ANGGARAN
        </div>
        <small>BPKAD Provinsi Kalimantan Selatan</small>
    </div>

    <div class="menu-title">MENU UTAMA</div>
    <nav>
        <a class="nav-link <?= $activeMenu === 'dashboard' ? 'active' : '' ?>" href="dashboard.php">
            <span class="nav-icon">▦</span>
            Dashboard
        </a>
        <a class="nav-link <?= $activeMenu === 'pengajuan' ? 'active' : '' ?>" href="data_pengajuan.php">
            <span class="nav-icon">▤</span>
            Data Pengajuan
        </a>
        <a class="nav-link <?= $activeMenu === 'riwayat' ? 'active' : '' ?>" href="riwayat.php">
            <span class="nav-icon">◷</span>
            Riwayat Status
        </a>
        <a class="nav-link <?= $activeMenu === 'rekap' ? 'active' : '' ?>" href="rekap.php">
            <span class="nav-icon">▥</span>
            Rekapitulasi
        </a>
        <?php if ($role === 'admin'): ?>
            <a class="nav-link <?= $activeMenu === 'users' ? 'active' : '' ?>" href="users.php">
                <span class="nav-icon">♟</span>
                Manajemen Pengguna
            </a>
        <?php endif; ?>
    </nav>

    <div class="menu-title">LAPORAN</div>
    <nav>
        <a class="nav-link <?= $activeMenu === 'lap_pengajuan' ? 'active' : '' ?>" href="laporan_pengajuan.php">
            <span class="nav-icon">⎙</span>
            Laporan Pengajuan
        </a>
        <a class="nav-link <?= $activeMenu === 'lap_opd' ? 'active' : '' ?>" href="laporan_opd.php">
            <span class="nav-icon">⎙</span>
            Laporan per OPD
        </a>
        <a class="nav-link <?= $activeMenu === 'lap_verifikasi' ? 'active' : '' ?>" href="laporan_verifikasi.php">
            <span class="nav-icon">⎙</span>
            Laporan Verifikasi
        </a>
        <a class="nav-link <?= $activeMenu === 'lap_riwayat' ? 'active' : '' ?>" href="laporan_riwayat.php">
            <span class="nav-icon">⎙</span>
            Laporan Riwayat
        </a>
        <?php if (in_array($role, ['admin', 'pimpinan'], true)): ?>
            <a class="nav-link <?= $activeMenu === 'lap_pengguna' ? 'active' : '' ?>" href="laporan_pengguna.php">
                <span class="nav-icon">⎙</span>
                Laporan Pengguna
            </a>
        <?php endif; ?>
    </nav>

    <div class="menu-title">AKUN</div>
    <nav>
        <a class="nav-link <?= $activeMenu === 'profil' ? 'active' : '' ?>" href="profil.php">
            <span class="nav-icon">⚙</span>
            Profil &amp; Password
        </a>
        <a class="nav-link" href="logout.php">
            <span class="nav-icon">⇥</span>
            Keluar
        </a>
    </nav>

    <div class="sidebar-footer">
        <strong>Sistem Informasi Monitoring</strong>
        Pengajuan Anggaran BPKAD<br>
        Provinsi Kalimantan Selatan
        <br><br>
        &copy; <?= date('Y') ?> BPKAD
    </div>
</aside>

<main class="main">
    <header class="topbar">
        <form class="search-box" method="GET" action="data_pengajuan.php">
            <span>⌕</span>
            <input
                type="search"
                name="q"
                value="<?= e($searchQuery) ?>"
                placeholder="Cari kode, OPD, atau nama pengajuan..."
                aria-label="Cari pengajuan"
            >
        </form>

        <div class="user-profile">
            <div class="avatar"><?= e($inisial) ?></div>
            <div class="user-info">
                <strong><?= e($nama) ?></strong>
                <small><?= e(ucfirst($role)) ?></small>
            </div>
            <div class="date-info">
                <?= e($tanggalHariIni) ?><br>
                <strong><?= date('H:i') ?> WITA</strong>
            </div>
        </div>
    </header>

    <div class="content">
        <?php foreach ($flashes as $f): ?>
            <div class="alert <?= e($f['type']) ?>" role="alert">
                <?= e($f['message']) ?>
            </div>
        <?php endforeach; ?>
    <?php
}

function page_footer(): void
{
    ?>
        <footer class="footer">
            &copy; <?= date('Y') ?> BPKAD Provinsi Kalimantan Selatan<br>
            Sistem Informasi Monitoring Pengajuan Anggaran Berbasis Web
        </footer>
    </div>
</main>

</body>
</html>
    <?php
}
