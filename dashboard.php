<?php
require_once __DIR__ . '/functions.php';

require_login();

$nama = current_user_name();
$role = current_role();
$userId = current_user_id();

$whereSql = '';
$params = [];
if ($role === 'pegawai') {
    $whereSql = ' WHERE dibuat_oleh = ?';
    $params[] = $userId;
}

$fetchScalar = function (string $sql) use ($pdo, $params) {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchColumn();
};

$totalPengajuan = (int) $fetchScalar("SELECT COUNT(*) FROM pengajuan{$whereSql}");

$statusClause = $whereSql ? "{$whereSql} AND status = ?" : ' WHERE status = ?';
$countByStatus = function (string $status) use ($pdo, $params, $statusClause): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM pengajuan{$statusClause}");
    $st->execute(array_merge($params, [$status]));
    return (int) $st->fetchColumn();
};

$totalMenunggu = $countByStatus('Menunggu');
$totalDiproses = $countByStatus('Diproses');
$totalDisetujui = $countByStatus('Disetujui');
$totalDitolak = $countByStatus('Ditolak');

$totalAnggaran = (float) $fetchScalar("SELECT COALESCE(SUM(jumlah), 0) FROM pengajuan{$whereSql}");
$totalAnggaranDisetujui = (float) $fetchScalar(
    "SELECT COALESCE(SUM(jumlah), 0) FROM pengajuan" . ($whereSql ? "{$whereSql} AND status = 'Disetujui'" : " WHERE status = 'Disetujui'")
);

$stmtTerbaru = $pdo->prepare(
    "SELECT id, kode, perangkat_daerah, nama_pengajuan, jumlah, tanggal, status
     FROM pengajuan{$whereSql}
     ORDER BY created_at DESC, id DESC
     LIMIT 5"
);
$stmtTerbaru->execute($params);
$pengajuanTerbaru = $stmtTerbaru->fetchAll();

$nilaiMaksimum = max($totalMenunggu, $totalDiproses, $totalDisetujui, $totalDitolak, 1);

$dashboardLabelMap = [
    'admin' => 'DASHBOARD ADMIN',
    'pegawai' => 'DASHBOARD PEGAWAI',
    'pimpinan' => 'DASHBOARD PIMPINAN',
];
$dashboardEyebrow = $dashboardLabelMap[$role] ?? 'DASHBOARD MONITORING';
$dashboardTitle = 'Dashboard ' . ucfirst($role);

page_header($dashboardTitle, 'dashboard');
?>

<section class="welcome">
    <span class="eyebrow"><?= e($dashboardEyebrow) ?></span>
    <h1>Selamat datang, <?= e($nama) ?>!</h1>
    <p>
        Sistem Informasi Monitoring Pengajuan Anggaran Berbasis Web pada Badan Pengelolaan
        Keuangan dan Aset Daerah (BPKAD) Provinsi Kalimantan Selatan.
        <?php if ($role === 'pegawai'): ?>
            Anda masuk sebagai <strong>Pegawai</strong> &mdash; ringkasan berikut menampilkan pengajuan yang Anda buat.
        <?php elseif ($role === 'pimpinan'): ?>
            Anda masuk sebagai <strong>Pimpinan</strong> &mdash; Anda dapat memantau seluruh perkembangan pengajuan, riwayat status, dan laporan rekapitulasi.
        <?php else: ?>
            Anda masuk sebagai <strong>Admin</strong> &mdash; Anda memiliki akses penuh untuk mengelola data pengajuan, perubahan status, pengguna, dan laporan.
        <?php endif; ?>
    </p>
    <div class="welcome-date">
        ◷ &nbsp; <?= e(tanggal_hari_ini_id()) ?>
    </div>
</section>

<section class="cards">
    <div class="card">
        <div class="stat-icon icon-blue">▤</div>
        <div class="label">Total Pengajuan</div>
        <div class="number"><?= number_format($totalPengajuan, 0, ',', '.') ?></div>
        <div class="note">Seluruh pengajuan tercatat</div>
    </div>

    <div class="card">
        <div class="stat-icon icon-green">Rp</div>
        <div class="label">Total Nilai Pengajuan</div>
        <div class="number"><?= e(format_rupiah($totalAnggaran)) ?></div>
        <div class="note">Disetujui: <?= e(format_rupiah($totalAnggaranDisetujui)) ?></div>
    </div>

    <div class="card">
        <div class="stat-icon icon-yellow">◷</div>
        <div class="label">Menunggu</div>
        <div class="number"><?= number_format($totalMenunggu, 0, ',', '.') ?></div>
        <div class="note">Belum diproses</div>
    </div>

    <div class="card">
        <div class="stat-icon icon-purple">⚙</div>
        <div class="label">Sedang Diproses</div>
        <div class="number"><?= number_format($totalDiproses, 0, ',', '.') ?></div>
        <div class="note">Dalam tahap verifikasi</div>
    </div>

    <div class="card">
        <div class="stat-icon icon-green">✓</div>
        <div class="label">Disetujui</div>
        <div class="number"><?= number_format($totalDisetujui, 0, ',', '.') ?></div>
        <div class="note">Pengajuan disetujui</div>
    </div>

    <div class="card">
        <div class="stat-icon icon-red">✕</div>
        <div class="label">Ditolak</div>
        <div class="number"><?= number_format($totalDitolak, 0, ',', '.') ?></div>
        <div class="note">Perlu revisi / tidak disetujui</div>
    </div>
</section>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Statistik Status Pengajuan</h2>
            <p class="muted">Jumlah pengajuan berdasarkan status terkini.</p>
        </div>
    </div>

    <div class="chart-bars">
        <?php
        $bars = [
            ['label' => 'Menunggu', 'count' => $totalMenunggu, 'color' => '#f2ad27'],
            ['label' => 'Diproses', 'count' => $totalDiproses, 'color' => '#4388ef'],
            ['label' => 'Disetujui', 'count' => $totalDisetujui, 'color' => '#2eaf68'],
            ['label' => 'Ditolak', 'count' => $totalDitolak, 'color' => '#e94b55'],
        ];
        foreach ($bars as $bar):
            $pct = ($bar['count'] / $nilaiMaksimum) * 100;
        ?>
            <div class="chart-row">
                <span class="chart-label"><?= e($bar['label']) ?></span>
                <div class="chart-track">
                    <div class="chart-fill" style="width:<?= $pct ?>%; background:<?= $bar['color'] ?>;"></div>
                </div>
                <span class="chart-count"><?= $bar['count'] ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="chart-caption">
        Statistik diperbarui otomatis sesuai data terkini di database.
    </div>
</section>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>5 Pengajuan Terbaru</h2>
            <p class="muted">Daftar pengajuan anggaran terbaru.</p>
        </div>
        <a class="button-link" href="data_pengajuan.php">Lihat Semua →</a>
    </div>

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
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pengajuanTerbaru)): ?>
                    <tr>
                        <td colspan="7" class="empty-state">
                            <strong>Belum ada data pengajuan</strong><br>
                            Data akan muncul setelah pengajuan ditambahkan ke dalam sistem.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($pengajuanTerbaru as $index => $item): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td class="code">
                                <a href="detail_pengajuan.php?id=<?= (int) $item['id'] ?>"><?= e($item['kode']) ?></a>
                            </td>
                            <td><?= e($item['perangkat_daerah']) ?></td>
                            <td><?= e($item['nama_pengajuan']) ?></td>
                            <td class="amount"><?= e(format_rupiah($item['jumlah'])) ?></td>
                            <td><?= e(format_tanggal_id($item['tanggal'])) ?></td>
                            <td>
                                <span class="status <?= e(status_class($item['status'])) ?>">
                                    <?= e($item['status']) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php page_footer(); ?>
